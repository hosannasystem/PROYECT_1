<script setup>
import { computed } from 'vue'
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
 * Emite «celda» (fila, fecha) al pulsar una casilla.
 */
const props = defineProps({
  datos: { type: Object, required: true },
  pendientes: { type: Object, default: () => ({}) },
  editando: { type: Boolean, default: false },
})
const emit = defineEmits(['celda'])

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

function titulo(vaciada, c) {
  if (!c) return vaciada ? 'Se vaciará al guardar' : 'Vacía'
  const partes = [leyenda.value[c.leyenda_id]?.descripcion || c.abreviatura]
  if (c.actualizado) partes.push(`Puesto por ${c.actualizado}${c.area ? ` (${c.area})` : ''}`)
  if (c.pendiente) partes.push('(sin guardar)')
  return partes.join(' · ')
}
</script>

<template>
  <div class="overflow-auto border border-gray-300 dark:border-gray-700 rounded max-h-[70vh]" data-tabla-rooster>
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
          <th v-for="d in dias" :key="d.fecha" class="dia" :class="{ domingo: d.domingo, hoy: d.fecha === datos.hoy }" :data-dia="d.fecha">
            <div>{{ d.dia }}</div><div class="font-normal opacity-70">{{ d.inicial }}</div>
          </th>
          <th class="conteo">GUARDIA</th>
          <th class="conteo">LIBRES</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="f in filas" :key="f.id" :data-fila="f.codigo">
          <td class="fijo c-item text-center">{{ f.item }}</td>
          <td class="fijo c-codigo font-semibold">{{ f.codigo }}</td>
          <td class="fijo c-nombre whitespace-nowrap">{{ f.nombre_completo }}</td>
          <td>{{ f.dni || '' }}</td>
          <td class="whitespace-nowrap">{{ f.cargo || '' }}</td>
          <td>{{ f.tipo_texto ? f.tipo_texto.toUpperCase() : '' }}</td>
          <td v-for="d in dias" :key="d.fecha" class="casilla"
            :class="{ pendiente: f.casillas[d.fecha]?.pendiente || f.vaciadas[d.fecha], pulsable: editando, domingo: d.domingo && !f.casillas[d.fecha] }"
            :style="estiloLetra(leyenda[f.casillas[d.fecha]?.leyenda_id])"
            :title="titulo(f.vaciadas[d.fecha], f.casillas[d.fecha])"
            :data-celda="`${f.codigo}-${d.fecha}`"
            @click="editando && emit('celda', f, d.fecha)">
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
:global(.dark) .rooster .fijo { background: #111827; }
</style>
