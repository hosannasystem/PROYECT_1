<script setup>
import { computed, ref, watch, nextTick, onBeforeUnmount } from 'vue'
import { colorDe, MESES, INICIAL_DIA, fechaDe, diaSemana, horasTexto, horasEntre } from '@/utils/tareo'

/**
 * La tabla del tareo, como el modelo: ítem, código, nombres, DNI, cargo,
 * (categoría en construcción civil), tipo de trabajador, un día por columna
 * con la letra y su color, conteo de días por letra y horas trabajadas,
 * proyectadas y sobrantes.
 *
 * - datos: el tareo (resumen del servidor).
 * - pendientes: { 'ttId|fecha': cambio } aún sin guardar (se ven con borde
 *   naranja y ya cuentan en los totales).
 * - desde / hasta: días del mes que se muestran (los totales son del mes).
 * - editando: las casillas se pueden pulsar para marcar, y el número de
 *   cada día también (llena ese día a todos con la letra del pincel).
 * - pincel: la letra elegida ({ abreviatura, descripcion }) o null; solo
 *   sirve para el aviso del número del día.
 * - cursor: { filaId, fecha } de la casilla elegida para escribir con el
 *   teclado (marco azul) o null.
 * - arrastrar: con el pincel de una letra (o «Vaciar») se puede apretar el
 *   clic y arrastrar: al soltar se pinta todo el rectángulo.
 * - comentaComo: tipos de comentario que puede dejar quien mira
 *   ('produccion', 'residente'); su columna se puede pulsar.
 * Emite «celda» (fila, fecha) al pulsar una casilla, «dia» (fecha) al pulsar
 * el número de un día, «pintar» ([{ fila, fecha }]) al soltar un arrastre de
 * más de una casilla (sin los días futuros) y «comentar» (fila, tipo).
 */
const props = defineProps({
  datos: { type: Object, required: true },
  pendientes: { type: Object, default: () => ({}) },
  desde: { type: Number, default: 1 },
  hasta: { type: Number, default: 31 },
  editando: { type: Boolean, default: false },
  pincel: { type: Object, default: null },
  arrastrar: { type: Boolean, default: false },
  cursor: { type: Object, default: null },
  comentaComo: { type: Array, default: () => [] },
})
const emit = defineEmits(['celda', 'dia', 'pintar', 'comentar'])
// La oficina central no tiene Producción ni Residente que comenten.
const TIPOS_COMENTARIO = computed(() => (props.datos.corporativo ? [] : [['produccion', 'PRODUCCIÓN'], ['residente', 'RESIDENTE DE OBRA']]))

const leyenda = computed(() => Object.fromEntries(props.datos.leyenda.map((l) => [l.id, l])))
const rcc = computed(() => props.datos.regimen === 'construccion_civil')
const hoy = computed(() => props.datos.hoy)

const dias = computed(() => {
  const r = []
  for (let d = Math.max(1, props.desde); d <= Math.min(props.datos.dias_mes, props.hasta); d++) {
    const s = diaSemana(props.datos.anio, props.datos.mes, d)
    r.push({ dia: d, fecha: fechaDe(props.datos.anio, props.datos.mes, d), inicial: INICIAL_DIA[s], domingo: s === 0 })
  }
  return r
})

/** Horas que cuenta un cambio pendiente: a mano, entre entrada y salida, o las de la leyenda según el régimen. */
function horasDe(c, turno) {
  if (c.horas !== null && c.horas !== undefined && c.horas !== '') return Number(c.horas)
  if (c.hora_entrada && c.hora_salida) return horasEntre(c.hora_entrada, c.hora_salida, turno)
  const l = leyenda.value[c.leyenda_id]
  return l ? Number(rcc.value ? l.horas_rcc : l.horas_comun) : 0
}

/** Cada trabajador con sus casillas ya mezcladas con lo pendiente, y sus totales del mes. */
const filas = computed(() => props.datos.trabajadores.map((t) => {
  const casillas = { ...t.dias }
  const vaciadas = {} // casillas con letra que se vaciarán al guardar
  for (const [clave, c] of Object.entries(props.pendientes)) {
    const [id, fecha] = clave.split('|')
    if (Number(id) !== t.id) continue
    if (!c.leyenda_id) {
      if (casillas[fecha]) vaciadas[fecha] = true
      delete casillas[fecha]
    }
    else casillas[fecha] = { ...(t.dias[fecha] || {}), leyenda_id: c.leyenda_id, abreviatura: leyenda.value[c.leyenda_id]?.abreviatura, horas: horasDe(c, t.turno), motivo: c.motivo, hora_entrada: c.hora_entrada, hora_salida: c.hora_salida, pendiente: true }
  }
  const conteo = {}
  let horas = 0
  for (const c of Object.values(casillas)) {
    conteo[c.leyenda_id] = (conteo[c.leyenda_id] || 0) + 1
    horas += Number(c.horas || 0)
  }
  horas = Math.round(horas * 100) / 100
  return { ...t, casillas, vaciadas, conteo, horas, sobrantes: Math.round((props.datos.horas_mes - horas) * 100) / 100 }
}))

/** Columnas del conteo: las letras activas y las que ya se usaron en el mes. */
const columnasConteo = computed(() => props.datos.leyenda.filter((l) => l.activo || filas.value.some((f) => f.conteo[l.id])))

function titulo(vaciada, c) {
  if (!c) return vaciada ? 'Se vaciará al guardar' : 'Vacía'
  const l = leyenda.value[c.leyenda_id]
  const partes = [l?.descripcion || c.abreviatura, `${horasTexto(c.horas)} h`]
  if (c.hora_entrada) partes.push(`${c.hora_entrada} a ${c.hora_salida}`)
  if (c.motivo) partes.push(`Motivo: ${c.motivo}`)
  if (c.justificacion) partes.push(`Justificación del trabajador: ${{ abierta: 'por responder', aceptada: 'aceptada', improcedente: 'improcedente' }[c.justificacion]}`)
  if (c.bloqueado) partes.push('BLOQUEADA: falta improcedente')
  if (c.pendiente) partes.push('(sin guardar)')
  return partes.join(' · ')
}
const futura = (fecha) => fecha > hoy.value

/** ¿Se puede pulsar el número de ese día? (editando y el día ya pasó o es hoy). */
const diaPulsable = (d) => props.editando && !futura(d.fecha)

// ── Arrastrar el pincel: rectángulo de filas × días ──
const arrastre = ref(null) // { f0, d0, f1, d1 } índices de fila y de día
function empezarArrastre(e, fi, di) {
  if (!props.editando || !props.arrastrar || e.button !== 0 || futura(dias.value[di].fecha)) return
  e.preventDefault() // sin seleccionar texto
  arrastre.value = { f0: fi, d0: di, f1: fi, d1: di }
  window.addEventListener('mouseup', soltarArrastre, { once: true })
}
function moverArrastre(fi, di) {
  if (arrastre.value) Object.assign(arrastre.value, { f1: fi, d1: di })
}
function enArrastre(fi, di) {
  const a = arrastre.value
  return !!a && fi >= Math.min(a.f0, a.f1) && fi <= Math.max(a.f0, a.f1) && di >= Math.min(a.d0, a.d1) && di <= Math.max(a.d0, a.d1)
}
/** Al soltar: una sola casilla sigue como el clic de siempre; varias se pintan juntas. */
function soltarArrastre() {
  const a = arrastre.value
  arrastre.value = null
  if (!a || (a.f0 === a.f1 && a.d0 === a.d1)) return
  const lista = []
  for (let fi = Math.min(a.f0, a.f1); fi <= Math.max(a.f0, a.f1); fi++) {
    for (let di = Math.min(a.d0, a.d1); di <= Math.max(a.d0, a.d1); di++) {
      const d = dias.value[di]
      if (d && filas.value[fi] && !futura(d.fecha)) lista.push({ fila: filas.value[fi], fecha: d.fecha })
    }
  }
  if (lista.length) emit('pintar', lista)
}
onBeforeUnmount(() => window.removeEventListener('mouseup', soltarArrastre))

// ── Cursor del teclado: se ve con marco azul y se mantiene a la vista ──
const caja = ref(null)
const esCursor = (f, d) => !!props.cursor && props.cursor.filaId === f.id && props.cursor.fecha === d.fecha
watch(() => props.cursor, async (c) => {
  if (!c) return
  await nextTick()
  caja.value?.querySelector('td.casilla.cursor')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
})
function tituloDia(d) {
  if (!props.editando) return ''
  if (futura(d.fecha)) return 'Este día aún no pasa: no se marca.'
  if (!props.pincel) return `Elige una letra del pincel y pulsa aquí para ponerla a todos en el día ${d.dia}.`
  return `Poner «${props.pincel.abreviatura}» (${props.pincel.descripcion}) a todos en el día ${d.dia}: solo en las casillas vacías.`
}
</script>

<template>
  <div ref="caja" class="overflow-auto border border-gray-300 dark:border-gray-700 rounded max-h-[70vh]" data-tabla-tareo>
    <table class="tareo text-xs border-collapse">
      <thead>
        <tr>
          <th :colspan="rcc ? 7 : 6" class="titulo-modelo">MODELO DE TAREO PARA {{ rcc ? 'RÉGIMEN CONSTRUCCIÓN CIVIL' : 'RÉGIMEN COMÚN' }}</th>
          <th :colspan="dias.length || 1" class="mes">MES: {{ MESES[datos.mes - 1] }} {{ datos.anio }}</th>
          <th :colspan="columnasConteo.length" class="conteo">CONTEO DE DÍAS</th>
          <th colspan="3" class="horas">HORAS</th>
          <th v-if="TIPOS_COMENTARIO.length" colspan="2" class="comentarios">COMENTARIOS</th>
        </tr>
        <tr>
          <th class="fijo c-item">ÍTEM</th>
          <th class="fijo c-codigo">CÓDIGO</th>
          <th class="fijo c-nombre">NOMBRES Y APELLIDOS</th>
          <th>DNI</th>
          <th>CARGO</th>
          <th v-if="rcc">CATEGORÍA</th>
          <th>TIPO DE TRABAJADOR</th>
          <th v-for="d in dias" :key="d.dia" class="dia" :class="{ domingo: d.domingo, hoy: d.fecha === hoy, pulsable: diaPulsable(d) }" :data-dia="d.dia"
            :title="tituloDia(d)" @click="diaPulsable(d) && emit('dia', d.fecha)">
            <div>{{ d.dia }}</div><div class="font-normal opacity-70">{{ d.inicial }}</div>
          </th>
          <th v-if="!dias.length" class="dia">—</th>
          <th v-for="l in columnasConteo" :key="l.id" class="conteo" :title="l.descripcion">{{ l.descripcion }}<div class="font-normal">({{ l.abreviatura }})</div></th>
          <th class="horas">TRABAJADAS</th>
          <th class="horas">PROYECTADAS AL MES</th>
          <th class="horas">SOBRANTES</th>
          <th v-for="[tipo, titulo] in TIPOS_COMENTARIO" :key="tipo" class="comentarios">{{ titulo }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(f, fi) in filas" :key="f.id" :data-fila="f.codigo">
          <td class="fijo c-item text-center">{{ f.item }}</td>
          <td class="fijo c-codigo font-semibold">{{ f.codigo }}</td>
          <td class="fijo c-nombre whitespace-nowrap">{{ f.nombre_completo }}</td>
          <td>{{ f.dni || '' }}</td>
          <td class="whitespace-nowrap">{{ f.cargo || '' }}</td>
          <td v-if="rcc" class="whitespace-nowrap">{{ f.categoria || '' }}</td>
          <td>{{ f.tipo_trabajador ? f.tipo_trabajador.toUpperCase() : '' }}</td>
          <td v-for="(d, di) in dias" :key="d.dia" class="casilla"
            :class="{ cursor: esCursor(f, d), arrastre: enArrastre(fi, di), pendiente: f.casillas[d.fecha]?.pendiente || f.vaciadas[d.fecha], futura: futura(d.fecha), pulsable: !futura(d.fecha), bloqueada: f.casillas[d.fecha]?.bloqueado, justificada: f.casillas[d.fecha]?.justificacion === 'abierta', domingo: d.domingo && !f.casillas[d.fecha] }"
            :style="f.casillas[d.fecha] ? colorDe(f.casillas[d.fecha].abreviatura) : null"
            :title="titulo(f.vaciadas[d.fecha], f.casillas[d.fecha])"
            :data-celda="`${f.codigo}-${d.dia}`"
            @mousedown="empezarArrastre($event, fi, di)" @mouseenter="moverArrastre(fi, di)"
            @click="!futura(d.fecha) && emit('celda', f, d.fecha)">
            {{ f.casillas[d.fecha]?.abreviatura || '' }}<span v-if="f.casillas[d.fecha]?.motivo" class="marca-motivo" />
          </td>
          <td v-if="!dias.length" />
          <td v-for="l in columnasConteo" :key="l.id" class="text-center" :data-conteo="`${f.codigo}-${l.abreviatura}`">{{ f.conteo[l.id] || 0 }}</td>
          <td class="text-center font-semibold" :data-horas-trabajadas="f.codigo">{{ horasTexto(f.horas) }}</td>
          <td class="text-center">{{ horasTexto(datos.horas_mes) }}</td>
          <td class="text-center" :class="{ 'text-red-600': f.sobrantes < 0 }" :data-horas-sobrantes="f.codigo">{{ horasTexto(f.sobrantes) }}</td>
          <td v-for="[tipo] in TIPOS_COMENTARIO" :key="tipo" class="comentario" :class="{ pulsable: comentaComo.includes(tipo) }"
            :title="f.comentarios?.[tipo] ? `${f.comentarios[tipo].texto} — ${f.comentarios[tipo].autor || ''}` : ''"
            :data-comentario="`${f.codigo}-${tipo}`" @click="comentaComo.includes(tipo) && emit('comentar', f, tipo)">
            <span v-if="f.comentarios?.[tipo]">{{ f.comentarios[tipo].texto }}</span>
            <span v-else-if="comentaComo.includes(tipo)" class="text-indigo-500">+ comentar</span>
          </td>
        </tr>
        <tr v-if="!filas.length">
          <td :colspan="(rcc ? 7 : 6) + (dias.length || 1) + columnasConteo.length + 3 + TIPOS_COMENTARIO.length" class="text-center text-gray-500 py-6" data-sin-trabajadores>
            <template v-if="datos.corporativo">No hay empleados corporativos activos en ese mes.</template>
            <template v-else>No hay personal activo de este régimen en el proyecto. Los trabajadores salen al ponerles el régimen en «Trabajadores de obra»; los empleados del proyecto salen solos en el régimen común.</template>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.tareo th,
.tareo td { border: 1px solid #cbd5e1; padding: 3px 6px; }
.tareo thead th { background: #0b1f5c; color: #fff; font-weight: 600; text-align: center; position: sticky; top: 0; z-index: 2; }
.tareo thead tr:nth-child(2) th { top: 26px; }
.tareo th.titulo-modelo { background: #dc2626; }
.tareo th.mes, .tareo th.dia { background: #f59e0b; color: #111827; }
.tareo th.dia.domingo { background: #fcd34d; }
.tareo th.dia.hoy { background: #16a34a; color: #fff; }
.tareo th.dia.pulsable { cursor: pointer; }
.tareo th.dia.pulsable:hover { box-shadow: inset 0 0 0 2px #4f46e5; filter: brightness(1.08); }
.tareo th.horas { background: #fbbf24; color: #111827; }
.tareo th.comentarios { background: #475569; min-width: 150px; }
.tareo td.comentario { max-width: 220px; min-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tareo td.comentario.pulsable { cursor: pointer; }
.tareo td.comentario.pulsable:hover { background: #eef2ff; }
.tareo th.conteo { min-width: 64px; font-size: 10px; }
.tareo .fijo { position: sticky; background: #fff; z-index: 1; }
.tareo thead .fijo { z-index: 3; background: #0b1f5c; }
.tareo .c-item { left: 0; min-width: 40px; }
.tareo .c-codigo { left: 40px; min-width: 76px; }
.tareo .c-nombre { left: 116px; min-width: 200px; }
.tareo td.casilla { min-width: 30px; height: 26px; text-align: center; font-weight: 700; position: relative; user-select: none; }
.tareo td.casilla.pulsable { cursor: pointer; }
.tareo td.casilla.pulsable:hover { outline: 2px solid #6366f1; outline-offset: -2px; }
.tareo td.casilla.futura { background: repeating-linear-gradient(45deg, #f3f4f6, #f3f4f6 4px, #e5e7eb 4px, #e5e7eb 8px); }
.tareo td.casilla.domingo { background: #fef3c7; }
.tareo td.casilla.pendiente { outline: 2px dashed #ea580c; outline-offset: -3px; }
.tareo td.casilla.cursor { box-shadow: inset 0 0 0 3px #2563eb; }
.tareo td.casilla.arrastre { box-shadow: inset 0 0 0 999px rgba(99, 102, 241, 0.35); outline: 1px solid #4f46e5; outline-offset: -1px; }
.tareo td.casilla.bloqueada { box-shadow: inset 0 0 0 2px #7f1d1d; }
.tareo td.casilla.justificada::before { content: ''; position: absolute; top: 0; left: 0; border-top: 9px solid #f97316; border-right: 9px solid transparent; }
.tareo .marca-motivo { position: absolute; top: 2px; right: 2px; width: 5px; height: 5px; border-radius: 9999px; background: #1f2937; }
:global(.dark) .tareo .fijo { background: #111827; }
</style>
