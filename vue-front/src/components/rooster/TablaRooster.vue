<script setup>
import { computed, ref, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage } from 'element-plus'
import { estiloLetra, diasDe, mesesDe, fechaCorta } from '@/utils/rooster'

/**
 * La tabla del rooster, como el modelo: DESDE / HASTA / MES arriba; ÍTEM,
 * CÓDIGO, NOMBRES Y APELLIDOS, DNI, CARGO, TIPO DE TRABAJADOR, un día por
 * columna con la letra y su color, y CONTEO (GUARDIA, LIBRES).
 *
 * - datos: el rooster (resumen del servidor).
 * - pendientes: { 'filaId|fecha': { leyenda_id|null } } aún sin guardar
 *   (borde naranja; ya cuentan en el conteo).
 * - editando: las casillas se pueden pulsar.
 * - pincel: id de la letra, 'vaciar' o null (null = «Teclado»: el clic solo
 *   elige la casilla).
 * Emite «pintar» ([{ fila, fecha, leyenda_id }]) con las casillas a cambiar.
 *
 * Formas rápidas de llenar (solo editando):
 * - Pulsar el número de un día: pone la letra del pincel a todos en ese día,
 *   solo en las casillas vacías.
 * - Apretar el clic y arrastrar: al soltar se pinta el rectángulo.
 * - Teclado, como en Excel: se pulsa una casilla (marco azul) y se escribe la
 *   abreviatura; pasa a la siguiente (al final de la fila, a la siguiente
 *   fila). Flechas, Supr / Retroceso (vaciar) y Esc (soltar).
 */
const props = defineProps({
  datos: { type: Object, required: true },
  pendientes: { type: Object, default: () => ({}) },
  editando: { type: Boolean, default: false },
  pincel: { type: [Number, String], default: null },
})
const emit = defineEmits(['pintar'])

const leyenda = computed(() => Object.fromEntries(props.datos.leyenda.map((l) => [l.id, l])))
const dias = computed(() => diasDe(props.datos.fechas))
const meses = computed(() => mesesDe(props.datos.fechas))

const filas = computed(() => props.datos.trabajadores.map((t) => {
  const casillas = { ...t.dias }
  const vaciadas = {}
  for (const [clave, c] of Object.entries(props.pendientes)) {
    const [id, fecha] = clave.split('|')
    if (Number(id) !== t.id) continue
    if (!c.leyenda_id) {
      if (casillas[fecha]) vaciadas[fecha] = true
      delete casillas[fecha]
    } else casillas[fecha] = { leyenda_id: c.leyenda_id, abreviatura: leyenda.value[c.leyenda_id]?.abreviatura, pendiente: true }
  }
  const conteo = { guardia: 0, libres: 0 }
  for (const c of Object.values(casillas)) {
    const cuenta = leyenda.value[c.leyenda_id]?.cuenta
    if (cuenta === 'guardia') conteo.guardia++
    else if (cuenta === 'libre') conteo.libres++
  }
  return { ...t, casillas, vaciadas, conteo }
}))

const leyendaActiva = computed(() => props.datos.leyenda.filter((l) => l.activo))
const letraPincel = computed(() => (props.pincel && props.pincel !== 'vaciar' ? leyenda.value[props.pincel] || null : null))
const valorPincel = () => (props.pincel === 'vaciar' ? null : props.pincel)

// ── Clic en una casilla: la elige (cursor) y, con un pincel, la pinta ──
function pulsar(f, d) {
  if (!props.editando) return
  if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur()
  soltarLetras(false)
  cursor.value = { filaId: f.id, fecha: d.fecha }
  if (props.pincel) emit('pintar', [{ fila: f, fecha: d.fecha, leyenda_id: valorPincel() }])
}

// ── Número del día: la letra a todos, solo en las vacías ──
function tituloDia(d) {
  if (!props.editando) return ''
  if (!letraPincel.value) return `Elige una letra del pincel y pulsa aquí para ponerla a todos en el día ${d.dia}.`
  return `Poner «${letraPincel.value.abreviatura}» (${letraPincel.value.descripcion}) a todos en el día ${d.dia}: solo en las casillas vacías.`
}
function llenarDia(d) {
  if (!props.editando) return
  if (!letraPincel.value) return ElMessage.warning('Elige primero una letra del pincel: esa letra se pone a todos en el día.')
  const lista = filas.value.filter((f) => !f.casillas[d.fecha]).map((f) => ({ fila: f, fecha: d.fecha, leyenda_id: props.pincel }))
  if (!filas.value.length) return ElMessage.info('No hay trabajadores en este rooster.')
  if (!lista.length) return ElMessage.info(`El día ${d.dia} ya tiene letra en todos los trabajadores: no se cambió nada.`)
  emit('pintar', lista)
  ElMessage.success(`Se puso «${letraPincel.value.abreviatura}» a ${lista.length} trabajador(es) en el día ${d.dia}. Pulsa «Guardar» para guardarlo.`)
}

// ── Arrastrar: rectángulo de filas × días ──
const arrastre = ref(null) // { f0, d0, f1, d1 }
function empezarArrastre(e, fi, di) {
  if (!props.editando || !props.pincel || e.button !== 0) return
  e.preventDefault()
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
function soltarArrastre() {
  const a = arrastre.value
  arrastre.value = null
  if (!a || (a.f0 === a.f1 && a.d0 === a.d1)) return // una sola casilla: la pinta el clic
  const lista = []
  for (let fi = Math.min(a.f0, a.f1); fi <= Math.max(a.f0, a.f1); fi++) {
    for (let di = Math.min(a.d0, a.d1); di <= Math.max(a.d0, a.d1); di++) {
      if (filas.value[fi] && dias.value[di]) lista.push({ fila: filas.value[fi], fecha: dias.value[di].fecha, leyenda_id: valorPincel() })
    }
  }
  if (lista.length) emit('pintar', lista)
}

// ── Teclado ──
const caja = ref(null)
const cursor = ref(null) // { filaId, fecha }
const letras = ref('')
let espera = null
const ESPERA_MS = 800
const abreviaturas = computed(() => leyendaActiva.value.map((l) => l.abreviatura.toUpperCase()))
const filaCursor = computed(() => (cursor.value ? filas.value.find((f) => f.id === cursor.value.filaId) || null : null))
const esCursor = (f, d) => !!cursor.value && cursor.value.filaId === f.id && cursor.value.fecha === d.fecha
const cursorValido = () => !!filaCursor.value && dias.value.some((d) => d.fecha === cursor.value.fecha)

function soltarTeclado() {
  clearTimeout(espera)
  letras.value = ''
  cursor.value = null
}
function moverCursor(df, dd, siguiente = false) {
  if (!cursor.value) return
  let fi = filas.value.findIndex((f) => f.id === cursor.value.filaId)
  let di = dias.value.findIndex((d) => d.fecha === cursor.value.fecha)
  if (fi < 0 || di < 0) return soltarTeclado()
  if (siguiente) {
    di++
    if (di >= dias.value.length) {
      if (fi + 1 < filas.value.length) { fi++; di = 0 } else di = dias.value.length - 1
    }
  } else {
    fi = Math.min(Math.max(fi + df, 0), filas.value.length - 1)
    di = Math.min(Math.max(di + dd, 0), dias.value.length - 1)
  }
  cursor.value = { filaId: filas.value[fi].id, fecha: dias.value[di].fecha }
}
function ponerPorTeclado(leyendaId, mover) {
  if (!cursorValido()) return soltarTeclado()
  emit('pintar', [{ fila: filaCursor.value, fecha: cursor.value.fecha, leyenda_id: leyendaId }])
  if (mover) moverCursor(0, 0, true)
}
function soltarLetras(mover = true) {
  clearTimeout(espera)
  const escrito = letras.value
  letras.value = ''
  if (!escrito) return
  const l = leyendaActiva.value.find((x) => x.abreviatura.toUpperCase() === escrito)
  if (!l) return ElMessage.warning(`No hay ninguna letra «${escrito}» en la leyenda.`)
  ponerPorTeclado(l.id, mover)
}
function teclear(ch) {
  let escrito = letras.value + ch
  if (!abreviaturas.value.some((a) => a.startsWith(escrito))) {
    soltarLetras(true)
    escrito = ch
    if (!abreviaturas.value.some((a) => a.startsWith(escrito))) return ElMessage.warning(`Ninguna letra de la leyenda empieza con «${ch}».`)
  }
  letras.value = escrito
  clearTimeout(espera)
  const exacta = abreviaturas.value.includes(escrito)
  const masLargas = abreviaturas.value.some((a) => a !== escrito && a.startsWith(escrito))
  if (exacta && !masLargas) return soltarLetras(true)
  espera = setTimeout(() => soltarLetras(true), ESPERA_MS)
}
const hayVentanaAbierta = () => [...document.querySelectorAll('.el-overlay')].some((o) => getComputedStyle(o).display !== 'none')
function alTeclear(e) {
  if (!props.editando || !cursor.value || e.ctrlKey || e.metaKey || e.altKey) return
  const activo = document.activeElement
  if (activo && activo.matches('input, textarea, select, [contenteditable="true"]')) return
  if (hayVentanaAbierta()) return
  if (!cursorValido()) return soltarTeclado()
  const mover = { ArrowRight: [0, 1], ArrowLeft: [0, -1], ArrowDown: [1, 0], ArrowUp: [-1, 0] }[e.key]
  if (mover) {
    e.preventDefault()
    soltarLetras(false)
    return moverCursor(...mover)
  }
  if (e.key === 'Escape') return soltarTeclado()
  if (e.key === 'Delete' || e.key === 'Backspace') {
    e.preventDefault()
    if (letras.value) {
      letras.value = letras.value.slice(0, -1)
      clearTimeout(espera)
      if (letras.value) espera = setTimeout(() => soltarLetras(true), ESPERA_MS)
      return
    }
    return ponerPorTeclado(null, false)
  }
  if (e.key.length === 1 && /[\p{L}\p{N}]/u.test(e.key)) {
    e.preventDefault()
    teclear(e.key.toUpperCase())
  }
}
watch(() => props.editando, (v) => { if (!v) soltarTeclado() })
watch(() => props.datos.id, () => soltarTeclado())
watch(cursor, async (c) => {
  if (!c) return
  await nextTick()
  caja.value?.querySelector('td.casilla.cursor')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
})
onMounted(() => window.addEventListener('keydown', alTeclear))
onBeforeUnmount(() => {
  window.removeEventListener('keydown', alTeclear)
  window.removeEventListener('mouseup', soltarArrastre)
  clearTimeout(espera)
})

function titulo(vaciada, c) {
  if (!c) return vaciada ? 'Se vaciará al guardar' : 'Vacía'
  const partes = [leyenda.value[c.leyenda_id]?.descripcion || c.abreviatura]
  if (c.actualizado) partes.push(`Puesto por ${c.actualizado}${c.area ? ` (${c.area})` : ''}`)
  if (c.pendiente) partes.push('(sin guardar)')
  return partes.join(' · ')
}
</script>

<template>
  <div v-if="editando" class="text-xs rounded px-2 py-1 mb-2" :class="cursor ? 'bg-blue-100 text-blue-900 dark:bg-blue-900/40 dark:text-blue-100' : 'text-gray-500'" data-teclado>
    <template v-if="cursor && filaCursor">
      ⌨ <b>{{ filaCursor.codigo }} {{ filaCursor.nombre_completo }} · {{ fechaCorta(cursor.fecha) }}</b>
      <span v-if="letras" class="ml-1 px-1.5 rounded bg-white dark:bg-gray-800 font-bold" data-letras>{{ letras }}…</span>
      — escribe la letra y pasa sola a la siguiente; flechas para moverte, Supr borra, Esc suelta.
    </template>
    <template v-else>⌨ Con el teclado: pulsa una casilla y escribe la letra, como en Excel. También puedes arrastrar con el clic apretado o pulsar el número de un día para llenarlo a todos (solo las vacías).</template>
  </div>
  <div ref="caja" class="overflow-auto border border-gray-300 dark:border-gray-700 rounded max-h-[70vh]" data-tabla-rooster>
    <table class="rooster text-xs border-collapse">
      <thead>
        <tr>
          <th class="fijo c-item rango">DESDE</th>
          <th class="fijo c-codigo rango" data-desde>{{ fechaCorta(datos.desde) }}</th>
          <th class="fijo c-nombre rango">HASTA <span class="ml-2" data-hasta>{{ fechaCorta(datos.hasta) }}</span></th>
          <th colspan="3" class="rango text-right">MES</th>
          <th v-for="m in meses" :key="m.mes" :colspan="m.dias" class="mes" data-mes>{{ m.mes }}</th>
          <th colspan="2" class="conteo">CONTEO</th>
        </tr>
        <tr>
          <th class="fijo c-item">ÍTEM</th>
          <th class="fijo c-codigo">CÓDIGO</th>
          <th class="fijo c-nombre">NOMBRES Y APELLIDOS</th>
          <th>DNI</th>
          <th>CARGO</th>
          <th>TIPO DE TRABAJADOR</th>
          <th v-for="d in dias" :key="d.fecha" class="dia" :class="{ domingo: d.domingo, hoy: d.fecha === datos.hoy, pulsable: editando }" :data-dia="d.fecha"
            :title="tituloDia(d)" @click="llenarDia(d)">
            <div>{{ d.dia }}</div><div class="font-normal opacity-70">{{ d.inicial }}</div>
          </th>
          <th class="conteo">GUARDIA</th>
          <th class="conteo">LIBRES</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(f, fi) in filas" :key="f.id" :data-fila="f.codigo">
          <td class="fijo c-item text-center">{{ f.item }}</td>
          <td class="fijo c-codigo font-semibold">{{ f.codigo }}</td>
          <td class="fijo c-nombre whitespace-nowrap">{{ f.nombre_completo }}</td>
          <td>{{ f.dni || '' }}</td>
          <td class="whitespace-nowrap">{{ f.cargo || '' }}</td>
          <td>{{ f.tipo_texto ? f.tipo_texto.toUpperCase() : '' }}</td>
          <td v-for="(d, di) in dias" :key="d.fecha" class="casilla"
            :class="{ cursor: esCursor(f, d), arrastre: enArrastre(fi, di), pendiente: f.casillas[d.fecha]?.pendiente || f.vaciadas[d.fecha], pulsable: editando, domingo: d.domingo && !f.casillas[d.fecha] }"
            :style="estiloLetra(leyenda[f.casillas[d.fecha]?.leyenda_id])"
            :title="titulo(f.vaciadas[d.fecha], f.casillas[d.fecha])"
            :data-celda="`${f.codigo}-${d.fecha}`"
            @mousedown="empezarArrastre($event, fi, di)" @mouseenter="moverArrastre(fi, di)"
            @click="pulsar(f, d)">
            {{ f.casillas[d.fecha]?.abreviatura || '' }}
          </td>
          <td class="text-center font-semibold" :data-guardia="f.codigo">{{ f.conteo.guardia }}</td>
          <td class="text-center font-semibold" :data-libres="f.codigo">{{ f.conteo.libres }}</td>
        </tr>
        <tr v-if="!filas.length">
          <td :colspan="8 + dias.length" class="text-center text-gray-500 py-6" data-sin-trabajadores>
            No hay trabajadores activos de este régimen en el proyecto. Ponles el régimen en «Trabajadores de obra».
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.rooster th,
.rooster td { border: 1px solid #cbd5e1; padding: 3px 6px; }
.rooster thead th { background: #0b1f5c; color: #fff; font-weight: 600; text-align: center; position: sticky; top: 0; z-index: 2; }
.rooster thead tr:nth-child(2) th { top: 26px; }
.rooster th.rango { background: #1d6fb8; text-align: left; }
.rooster th.mes { background: #1d6fb8; }
.rooster th.dia { background: #2b8fd6; }
.rooster th.dia.domingo { background: #5aaee6; }
.rooster th.dia.hoy { background: #16a34a; }
.rooster th.dia.pulsable { cursor: pointer; }
.rooster th.dia.pulsable:hover { box-shadow: inset 0 0 0 2px #fff; filter: brightness(1.1); }
.rooster th.conteo { background: #0ea5e9; min-width: 64px; }
.rooster .fijo { position: sticky; background: #fff; z-index: 1; }
.rooster thead .fijo { z-index: 3; }
.rooster thead tr:first-child .fijo { background: #1d6fb8; }
.rooster thead tr:nth-child(2) .fijo { background: #0b1f5c; }
.rooster .c-item { left: 0; min-width: 52px; }
.rooster .c-codigo { left: 52px; min-width: 80px; }
.rooster .c-nombre { left: 132px; min-width: 200px; }
.rooster td.casilla { min-width: 34px; height: 26px; text-align: center; font-weight: 700; user-select: none; }
.rooster td.casilla.pulsable { cursor: pointer; }
.rooster td.casilla.pulsable:hover { outline: 2px solid #6366f1; outline-offset: -2px; }
.rooster td.casilla.domingo { background: #f1f5f9; }
.rooster td.casilla.pendiente { outline: 2px dashed #ea580c; outline-offset: -3px; }
.rooster td.casilla.cursor { box-shadow: inset 0 0 0 3px #2563eb; }
.rooster td.casilla.arrastre { box-shadow: inset 0 0 0 999px rgba(99, 102, 241, 0.35); outline: 1px solid #4f46e5; outline-offset: -1px; }
:global(.dark) .rooster .fijo { background: #111827; }
</style>
