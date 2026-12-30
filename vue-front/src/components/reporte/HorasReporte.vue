<script setup>
import { computed, inject } from 'vue'
import { Delete } from '@element-plus/icons-vue'
import { numeroS10 } from '@/utils/presupuesto'
import { horasApu, horasEscritas, sumaHoras, partesDe, partesSinFila, cuadrillaEscrita, refuerzoDe } from '@/utils/reporteDiario'
import PersonalReporte from './PersonalReporte.vue'

/** Horas de cada partida con metrado hoy: a la izquierda las del APU para ese metrado, a la derecha las reales. */
const props = defineProps({
  partidas: { type: Array, required: true },
  escrito: { type: Object, required: true }, // el de DiaReporte: aquí se escriben .horas, .cuadrilla, .refuerzo y .otros
  edita: { type: Boolean, default: false },
  sola: { type: Boolean, default: false }, // en la ventana de una partida: sin su nombre ni el total del día
  otros: { type: Array, default: () => [] },
  personal: { type: Array, default: () => [] }, // los trabajadores de la obra
  avisos: { type: Object, default: () => ({}) },
  reparto: { type: Object, default: () => ({}) }, // de repartoPersonal
  errores: { type: Object, default: () => ({}) },
})
const pasarPersonal = inject('pasarPersonal', null) // de DiaReporte
const TIPOS = { mano_obra: 'Mano de obra', equipo: 'Equipo' }

/** Una fila por cargo o equipo; la primera de cada partida lleva su nombre. */
const filas = computed(() => props.partidas.flatMap((p) => {
  const x = props.escrito[p.id]
  const suyas = props.edita
    ? [...p.recursos.map((r) => ({ ...r, apu: horasApu(r, x.metrado), reales: horasEscritas(x.horas[r.clave]) })), ...x.otros.map((r) => ({ ...r, agregado: true, apu: 0, reales: horasEscritas(x.horas[r.clave]) }))]
    : p.horas.map((h) => ({ ...h, apu: Number(h.apu), reales: Number(h.reales) }))
  const todas = props.edita ? [...suyas, { agregar: true, clave: '+' }] : suyas
  return todas.map((r, i) => ({ ...r, id: `${p.id} ${r.clave}`, partida: p, primera: i === 0, alto: todas.length }))
}))
const juntar = ({ row, columnIndex }) => (columnIndex > 0 || props.sola ? undefined : row.primera ? [row.alto, 1] : [0, 0])
const porAgregar = (p) => props.otros.filter((o) => ![...p.recursos, ...props.escrito[p.id].otros].some((r) => r.clave === o.clave))
function agregar(p, clave) {
  props.escrito[p.id].personal[clave] = []
  props.escrito[p.id].otros.push(props.otros.find((o) => o.clave === clave))
}
function quitar(p, clave) {
  props.escrito[p.id].otros = props.escrito[p.id].otros.filter((o) => o.clave !== clave)
  for (const c of ['horas', 'cuadrilla', 'refuerzo']) delete props.escrito[p.id][c][clave]
  delete props.escrito[p.id].personal[clave]
}
const gente = (f) => (props.edita ? props.escrito[f.partida.id].personal[f.clave] || [] : f.partida.personal.filter((x) => x.clave === f.clave))
/** Con nombres, las horas del cargo son la suma de las suyas. */
function sumar(f) {
  props.escrito[f.partida.id].horas[f.clave] = sumaHoras(gente(f))
  delete props.errores[f.partida.id]
}
/** Cuántas personas trabajaron: las de los nombres o, si no hay, lo escrito. */
const cuadrillaReal = (f) => (!props.edita ? f.cuadrilla_real : gente(f).length || cuadrillaEscrita(props.escrito[f.partida.id].cuadrilla[f.clave]))
/** La del APU; 0 si el cargo no está en él. Al mirar, la que tenía al guardar. La de un detalle es lo que queda de la de su original. */
const cuadrillaApu = (f) => (!props.edita ? f.cuadrilla : enApu(f)?.detalle ? queda(f) : enApu(f) ? enApu(f).cuadrilla : 0)
function queda(f) {
  const { recursos } = f.partida
  const original = recursos.find((r) => r.clave === enApu(f).detalle_de)
  if (!original || original.cuadrilla === null) return null
  const x = props.escrito[f.partida.id]
  const enOriginal = cuadrillaReal({ partida: f.partida, clave: original.clave }) || (horasEscritas(x.horas[original.clave]) > 0 ? null : 0)
  if (enOriginal === null) return null
  const hermanos = recursos.filter((r) => r.detalle_de === original.clave)
  return hermanos.slice(0, hermanos.findIndex((r) => r.clave === f.clave)).reduce((q, r) => Math.max(0, q - (cuadrillaReal({ partida: f.partida, clave: r.clave }) || 0)), Math.max(0, Number(original.cuadrilla) - enOriginal))
}
const refuerzo = (f) => (f.agregar || f.tipo !== 'mano_obra' ? 0 : refuerzoDe(cuadrillaReal(f), cuadrillaApu(f)))
/** Un detalle del APU cuenta contra las horas de su original. */
const originalDe = (f) => (f.agregar ? null : f.partida.recursos.find((r) => r.clave === enApu(f)?.detalle_de))
const detallesDe = (f) => filas.value.filter((d) => d.partida.id === f.partida.id && !d.agregar && enApu(d)?.detalle_de === f.clave)
/** El total del día de cada cargo y equipo, con lo de sus detalles. */
const totales = computed(() => {
  const t = new Map()
  for (const f of filas.value) {
    if (f.agregar) continue
    const o = originalDe(f) || f
    const x = t.get(o.clave) || { clave: o.clave, tipo: o.tipo, descripcion: o.descripcion, unidad: o.unidad, apu: 0, reales: 0 }
    x.apu += f.apu
    x.reales += f.reales || 0
    t.set(o.clave, x)
  }
  return [...t.values()].sort((a, b) => (a.tipo === b.tipo ? a.descripcion.localeCompare(b.descripcion) : a.tipo === 'mano_obra' ? -1 : 1))
})
const enApu = (f) => f.partida.recursos.find((r) => r.clave === f.clave)
/** Las horas del APU para todo el metrado de la partida. */
const delTotal = (f) => {
  const x = enApu(f)
  return x && !x.detalle ? numeroS10(horasApu(x, f.partida.metrado)) : '-'
}
const redondo = (n) => Math.round(n * 100) / 100
/** Las horas reales de un cargo con las de sus detalles. */
const conDetalles = (f) => detallesDe(f).reduce((s, d) => s + (d.reales || 0), f.reales || 0)
/** Lo que dicen los partes diarios de ese equipo en la partida; sus horas son null si no hay o el operador no las repartió. */
const partes = (f) => (f.agregar || f.tipo !== 'equipo' ? [] : partesDe(f.partida.partes_equipos, f.descripcion))
const horasParte = (f) => {
  const con = partes(f).filter((x) => x.horas !== null)
  return con.length ? redondo(con.reduce((s, x) => s + x.horas, 0)) : null
}
function usarParte(f) {
  props.escrito[f.partida.id].horas[f.clave] = String(horasParte(f))
  delete props.errores[f.partida.id]
}
/** Equipos con parte en la partida que no están en su lista. */
const sinFila = computed(() => props.partidas.flatMap((p) => partesSinFila(p.partes_equipos, filas.value.filter((f) => f.partida.id === p.id && f.tipo === 'equipo').map((f) => f.descripcion)).map((x) => ({ ...x, item: p.item }))))
const detalleParte = (x) => `Parte n.º ${x.numero} · ${x.codigo} · ${x.operador} · turno ${x.turno.toLowerCase()}${x.aprobado ? '' : ' · por aprobar'}`
const demas = (f) => redondo(conDetalles(f)) > f.apu
</script>

<template>
  <div data-horas>
    <p v-if="edita && !sola" class="mb-2 text-sm text-gray-600 dark:text-gray-300">Escribe las horas que de verdad se trabajaron en cada partida. Si un cargo o equipo no trabajó, escribe 0. Lo que trabajó un detalle cuenta contra las horas de su original.</p>
    <el-table :data="filas" row-key="id" border size="small" max-height="55vh" :span-method="juntar" data-tabla-horas>
      <el-table-column v-if="!sola" label="Partida" min-width="200">
        <template #default="{ row }">
          <b>{{ row.partida.item }}</b> {{ row.partida.descripcion }}
          <div class="text-xs text-gray-500">Metrado de hoy: {{ numeroS10(edita ? escrito[row.partida.id].metrado : row.partida.hoy, 4) }} {{ row.partida.unidad }}</div>
          <div v-if="errores[row.partida.id]" class="text-xs text-red-600 dark:text-red-400" data-error-horas>{{ errores[row.partida.id] }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Cargo o equipo" min-width="190">
        <template #default="{ row }">
          <el-select v-if="row.agregar" :model-value="null" filterable size="small" placeholder="Agregar otro cargo o equipo" :data-agregar-recurso="row.partida.item" @change="(c) => agregar(row.partida, c)">
            <el-option v-for="o in porAgregar(row.partida)" :key="o.clave" :value="o.clave" :label="`${o.descripcion} (${TIPOS[o.tipo].toLowerCase()})`" />
          </el-select>
          <template v-else>
            {{ row.descripcion }}
            <span class="text-xs text-gray-500">{{ TIPOS[row.tipo] }}</span>
            <div v-if="originalDe(row)" class="text-xs text-green-700 dark:text-green-400" :data-detalle-horas="row.descripcion">Detalle de {{ originalDe(row).descripcion }}</div>
            <el-button v-if="row.agregado" link type="danger" size="small" :icon="Delete" class="ml-1" aria-label="Quitar" @click="quitar(row.partida, row.clave)" />
            <PersonalReporte v-if="row.tipo === 'mano_obra' && (edita || gente(row).length)" :gente="gente(row)" :cargo="row.descripcion" :lista="personal" :avisos="avisos" :reparto="reparto" :edita="edita" @cambio="sumar(row)" @pasar="(persona) => pasarPersonal?.({ partida: row.partida, clave: row.clave, cargo: row.descripcion, persona })" />
            <template v-if="refuerzo(row)">
              <el-input v-if="edita" v-model="escrito[row.partida.id].refuerzo[row.clave]" size="small" maxlength="200" placeholder="Motivo del refuerzo (opcional)" class="mt-1 max-w-80" :data-motivo-refuerzo="row.descripcion" @input="delete errores[row.partida.id]" />
              <div v-else-if="row.motivo_refuerzo" class="text-xs text-gray-500" :data-motivo-refuerzo="row.descripcion">Refuerzo: {{ row.motivo_refuerzo }}</div>
            </template>
          </template>
        </template>
      </el-table-column>
      <el-table-column label="Und." width="55"><template #default="{ row }">{{ row.unidad }}</template></el-table-column>
      <el-table-column label="Cuadrilla APU" width="85" align="right"><template #default="{ row }"><span v-if="!row.agregar" :data-cuadrilla="row.descripcion">{{ numeroS10(enApu(row)?.cuadrilla) || '-' }}</span></template></el-table-column>
      <el-table-column label="Cuadrilla real" width="95" align="right">
        <template #default="{ row }">
          <template v-if="!row.agregar && row.tipo === 'mano_obra'">
            <b v-if="!edita || gente(row).length" title="Cuántas personas trabajaron" :data-cuadrilla-real="row.descripcion">{{ cuadrillaReal(row) ?? '' }}</b>
            <el-input v-else v-model="escrito[row.partida.id].cuadrilla[row.clave]" size="small" inputmode="numeric" maxlength="3" class="derecha" :class="{ 'con-error': Number.isNaN(cuadrillaReal(row)) }" :aria-label="`Cuadrilla real de ${row.descripcion}`" :data-cuadrilla-real="row.descripcion" @input="delete errores[row.partida.id]" />
            <div v-if="refuerzo(row)" class="text-xs text-amber-600 dark:text-amber-400" :data-refuerzo="row.descripcion">+{{ refuerzo(row) }} de refuerzo</div>
          </template>
        </template>
      </el-table-column>
      <el-table-column :label="sola ? `APU total (${numeroS10(partidas[0].metrado, 4)} ${partidas[0].unidad})` : 'APU total de la partida'" width="115" align="right"><template #default="{ row }"><span v-if="!row.agregar" :data-horas-total="row.descripcion">{{ delTotal(row) }}</span></template></el-table-column>
      <el-table-column v-if="!sola" label="APU de hoy" width="80" align="right"><template #default="{ row }">{{ row.agregar ? '' : originalDe(row) ? '-' : numeroS10(row.apu) }}</template></el-table-column>
      <el-table-column label="Parte diario del equipo" width="130" align="right">
        <template #default="{ row }">
          <template v-if="partes(row).length">
            <b v-if="horasParte(row) !== null" :data-horas-parte="`${row.partida.item} ${row.descripcion}`">{{ numeroS10(horasParte(row)) }}</b>
            <div v-for="x in partes(row)" :key="x.numero" class="text-xs text-gray-500" :title="detalleParte(x)">N.º {{ x.numero }} · {{ x.codigo }}<span v-if="x.horas === null" class="text-amber-600 dark:text-amber-400"> · sin repartir</span><span v-if="!x.aprobado" class="text-amber-600 dark:text-amber-400"> · por aprobar</span></div>
            <el-button v-if="edita && horasParte(row) !== null && row.reales !== horasParte(row)" link type="primary" size="small" :data-usar-parte="`${row.partida.item} ${row.descripcion}`" @click="usarParte(row)">Usar estas horas</el-button>
          </template>
          <template v-else-if="row.tipo === 'equipo'">-</template>
        </template>
      </el-table-column>
      <el-table-column label="Horas reales" width="105" align="right">
        <template #default="{ row }">
          <template v-if="row.agregar" />
          <b v-else-if="edita && row.tipo === 'mano_obra' && gente(row).length" title="La suma de las horas de su personal" :data-suma="`${row.partida.item} ${row.descripcion}`">{{ numeroS10(row.reales) }}</b>
          <el-input v-else-if="edita" v-model="escrito[row.partida.id].horas[row.clave]" size="small" inputmode="decimal" maxlength="8" class="derecha" :class="{ 'con-error': Number.isNaN(row.reales) }" :data-real="`${row.partida.item} ${row.descripcion}`" @input="delete errores[row.partida.id]" />
          <b v-else>{{ numeroS10(row.reales) }}</b>
        </template>
      </el-table-column>
      <el-table-column v-if="!sola" label="Diferencia" width="95" align="right">
        <template #default="{ row }"><span v-if="!row.agregar && !originalDe(row) && conDetalles(row) >= 0 && (row.reales !== null || conDetalles(row) > 0)" :data-diferencia="`${row.partida.item} ${row.descripcion}`" :class="{ 'text-amber-600 dark:text-amber-400': demas(row) }">{{ demas(row) ? '+' : '' }}{{ numeroS10(redondo(conDetalles(row) - row.apu)) }}</span></template>
      </el-table-column>
      <template #empty>{{ edita ? 'Primero escribe el metrado de hoy en «Metrados».' : 'Este reporte no tiene horas.' }}</template>
    </el-table>
    <p v-for="x in sinFila" :key="`${x.item} ${x.numero}`" class="mt-2 text-sm text-amber-600 dark:text-amber-400" data-parte-sin-fila>
      {{ x.equipo }} trabajó en la {{ x.item }}{{ x.horas === null ? '' : ` ${numeroS10(x.horas)} h` }} según su parte diario, pero no está en la lista de equipos de la partida. {{ detalleParte(x) }}.
    </p>
    <template v-if="totales.length && !sola">
      <h3 class="mb-2 mt-4 text-sm font-semibold">Total del día</h3>
      <el-table :data="totales" row-key="clave" border size="small" class="max-w-2xl" data-total-horas>
        <el-table-column label="Cargo o equipo" min-width="200"><template #default="{ row }">{{ row.descripcion }} <span class="text-xs text-gray-500">{{ TIPOS[row.tipo] }}</span></template></el-table-column>
        <el-table-column label="Horas según APU" width="130" align="right"><template #default="{ row }">{{ numeroS10(redondo(row.apu)) }}</template></el-table-column>
        <el-table-column label="Horas reales" width="130" align="right"><template #default="{ row }"><b>{{ numeroS10(redondo(row.reales)) }}</b></template></el-table-column>
      </el-table>
    </template>
  </div>
</template>

<style scoped>
.derecha :deep(input) { text-align: right; }
.con-error :deep(.el-input__wrapper) { box-shadow: 0 0 0 1px var(--el-color-danger) inset; }
</style>
