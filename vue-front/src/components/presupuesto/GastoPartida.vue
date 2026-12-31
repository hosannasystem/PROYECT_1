<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { verGastoPartida } from '@/api/controlGasto'
import { numeroS10, simboloMoneda, sumarMontos, GRUPOS_COSTO } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import ComprasGasto from './ComprasGasto.vue'

/** Una partida del control del gasto, con los grupos marcados: cada insumo, su complemento, lo pedido y sus órdenes; y los demás recursos del APU, por monto; los que van por horas, con las de sus reportes diarios. */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyectoId: { type: Number, default: null }, partida: { type: Object, default: null }, grupos: { type: Array, required: true } })
const visible = defineModel({ type: Boolean, default: false })
const datos = ref(null)
const cargando = ref(false)

watch(visible, async (v) => {
  if (!v) return
  datos.value = null
  cargando.value = true
  try {
    datos.value = await verGastoPartida(props.quien, props.proyectoId, props.partida.id)
  } catch {
    ElMessage.error('No se pudo cargar la partida.')
  } finally {
    cargando.value = false
  }
})
const conMateriales = computed(() => props.grupos.includes('material') && !!datos.value?.insumos.length)
const fuera = computed(() => (datos.value?.fuera || []).filter((l) => props.grupos.includes(l.grupo)))
const secciones = computed(() => GRUPOS_COSTO.filter((g) => props.grupos.includes(g.valor)).map((g) => ({ ...g, filas: (datos.value?.recursos || []).filter((r) => r.tipo === g.valor) })).map((s) => ({ ...s, porHoras: s.filas.some((r) => r.horas) })).filter((s) => s.filas.length))
/**
 * Los materiales, cada uno con sus detalles adentro: lo pedido y gastado en ellos es del material, así que
 * baja su saldo. Las cantidades no se suman, porque cada detalle tiene su unidad. El detalle cuyo material
 * ya no está en la lista va en su propia fila.
 */
const materiales = computed(() => {
  const todos = datos.value?.insumos || []
  const suMaterial = (x) => (x.detalle ? todos.find((m) => !m.detalle && m.insumo === x.detalle_de) : undefined)
  return todos.filter((x) => !suMaterial(x)).map((m) => {
    const detalles = todos.filter((x) => suMaterial(x) === m)
    if (!detalles.length) return { ...m, detalles }
    const suma = (c) => sumarMontos([m, ...detalles].map((x) => x[c]))
    const saldo = sumarMontos([suma('presupuestado'), -suma('gastado'), -suma('en_tramite')])
    return {
      ...m, detalles, gastado: suma('gastado'), en_tramite: suma('en_tramite'), saldo, pasa_costo: Number(saldo) < 0,
      sin_cambio: [m, ...detalles].reduce((n, x) => n + (x.sin_cambio || 0), 0),
      compras: [...m.compras, ...detalles.flatMap((x) => x.compras.map((c) => ({ ...c, detalle: x.insumo })))],
    }
  })
})
const detallesPedidos = (row) => row.detalles.filter((x) => Number(x.pedido))
/** Los precios de esos detalles, en su mismo orden; vacío si ninguno se compró. */
const preciosDetalle = (row) => (detallesPedidos(row).some((x) => x.precio_compra !== null) ? detallesPedidos(row) : [])
const detallesSinPedir = (row) => row.detalles.filter((x) => !x.compras.length).map((x) => `${x.insumo} (${x.unidad})`).join(', ')
const pasaPrecio = (row, x) => row.precio_apu !== null && x.unidad === row.unidad && Number(x.precio_compra) > Number(row.precio_apu)
const MONTOS = ['presupuestado', 'gastado', 'en_tramite', 'saldo']
/** La fila de total de un cuadro; su saldo cuenta también lo comprado como detalle. De la mano de obra, además las horas. */
const pie = (filas) => ({ columns }) => {
  const t = Object.fromEntries(MONTOS.map((c) => [c, sumarMontos(filas.map((f) => f[c]))]))
  t.saldo = sumarMontos([t.presupuestado, -t.gastado, -t.en_tramite])
  if (filas.every((f) => f.tipo === 'mano_obra' && f.horas)) Object.assign(t, { previstas: sumarMontos(filas.map((f) => f.cantidad)), reales: sumarMontos(filas.map((f) => f.horas.reales)) })
  return columns.map((c) => (['Insumo', 'Recurso'].includes(c.label) ? 'Total' : c.columnKey in t ? numeroS10(t[c.columnKey]) : ''))
}
/** Lo de los grupos marcados: lo mismo que su fila en la lista de partidas. */
const total = computed(() => {
  const suyos = props.grupos.map((g) => datos.value?.grupos[g]).filter(Boolean)
  return Object.fromEntries(MONTOS.map((c) => [c, sumarMontos(suyos.map((x) => x[c]))]))
})
/** La cuadrilla real según el día: «2», o «1 a 3» si cambió. Vacía si nadie la escribió. */
const cuadrillaReal = (row) => {
  // Un día puede tener varias filas: la del cargo y las de sus detalles.
  const n = Object.values(row.horas.dias.reduce((s, d) => ({ ...s, [d.fecha]: (s[d.fecha] || 0) + (d.cuadrilla || 0) }), {})).filter(Boolean)
  const [a, b] = [Math.min(...n), Math.max(...n)]
  return !n.length ? '' : a === b ? String(a) : `${a} a ${b}`
}
/** De dónde sale el costo de sus horas: la planilla, el precio del APU o los dos. */
const segun = (row) => (!row.horas || row.horas.con_orden || !Number(row.horas.reales) || row.tipo !== 'mano_obra' ? '' : !Number(row.horas.horas_pagadas) ? 'estimado' : Number(row.horas.horas_pagadas) < Number(row.horas.reales) ? 'en parte estimado' : 'pagado')
const conRefuerzo = (row) => row.horas.dias.some((d) => d.refuerzo > 0)
const NOMBRES = 3 // los demás salen al abrir la fila
const TOTALES = { presupuestado: 'Costo presupuestado', gastado: 'Gastado', en_tramite: 'En trámite', saldo: 'Saldo' }
const dinero = (v) => `${simboloMoneda(datos.value.moneda)} ${numeroS10(v)}`
</script>

<template>
  <el-dialog v-model="visible" :title="partida ? `${partida.item} ${partida.descripcion}` : ''" width="min(1200px, 97vw)" top="4vh" data-gasto-partida>
    <div v-loading="cargando" class="min-h-24">
      <template v-if="datos">
        <template v-if="conMateriales">
        <h4 class="mb-1 font-semibold">Insumos materiales</h4>
        <el-table :data="materiales" border size="small" :row-key="(x) => `${x.insumo}|${x.unidad}`" empty-text="Sin insumos materiales" show-summary :summary-method="pie(materiales)" data-tabla-gasto-insumos>
          <el-table-column type="expand">
            <template #default="{ row }">
              <div class="space-y-2 px-4 py-2">
                <div v-if="row.complemento.length" data-complemento-gasto>
                  <b>Cómo se previó comprar</b><template v-if="Number(row.complemento_costo)"> ({{ dinero(row.complemento_costo) }})</template>:
                  <span v-for="(c, i) in row.complemento" :key="i">{{ i ? '; ' : '' }}{{ numeroS10(c.cantidad, 4) }} {{ c.unidad_compra }} de {{ c.descripcion }}{{ Number(c.precio) ? ` a ${numeroS10(c.precio, 4)}` : '' }}</span>
                </div>
                <ComprasGasto v-if="row.compras.length" :compras="row.compras" :moneda="datos.moneda" />
                <div v-else class="text-gray-500">Todavía nadie lo pidió.</div>
                <div v-if="row.compras.length && detallesSinPedir(row)" class="text-xs text-gray-500" data-detalles-sin-pedir>Detalles que todavía nadie pidió: {{ detallesSinPedir(row) }}</div>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="Insumo" min-width="170">
            <template #default="{ row }">{{ row.insumo }} <span class="text-gray-500">({{ row.unidad }})</span><div v-if="row.quitado" class="text-xs text-gray-500">Ya no está en el APU</div><div v-for="x in detallesPedidos(row)" :key="x.insumo + x.unidad" class="text-xs text-gray-500" data-nombre-detalle>Pedido como {{ x.insumo }} ({{ x.unidad }})</div></template>
          </el-table-column>
          <el-table-column label="Cantidad presupuestada" width="115" align="right"><template #default="{ row }">{{ row.detalle ? 'Detalle' : numeroS10(row.necesita, 4) }}</template></el-table-column>
          <el-table-column label="Cantidad pedida" width="90" align="right">
            <template #default="{ row }">
              <span v-if="Number(row.pedido) || !detallesPedidos(row).length" :class="{ 'text-red-600 font-semibold': row.pasa_cantidad }">{{ numeroS10(row.pedido, 4) }}</span>
              <div v-for="x in detallesPedidos(row)" :key="x.insumo + x.unidad" class="leading-4" data-pedido-detalle>{{ numeroS10(x.pedido, 4) }}<div class="text-xs text-gray-500">{{ x.unidad }}</div></div>
            </template>
          </el-table-column>
          <el-table-column label="Precio APU" width="95" align="right"><template #default="{ row }">{{ numeroS10(row.precio_apu, 4) }}</template></el-table-column>
          <el-table-column label="Precio de compra" width="135" align="right">
            <template #default="{ row }">
              <span v-if="row.precio_compra !== null" :class="{ 'text-red-600 font-semibold': pasaPrecio(row, row) }">{{ numeroS10(row.precio_compra, 4) }}</span>
              <div v-for="x in preciosDetalle(row)" :key="x.insumo + x.unidad" class="leading-4" data-precio-detalle>
                <span :class="{ 'text-red-600 font-semibold': pasaPrecio(row, x) }">{{ x.precio_compra === null ? '—' : numeroS10(x.precio_compra, 4) }}</span>
                <div class="text-xs text-gray-500">por {{ x.unidad }}</div>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="Costo presupuestado" column-key="presupuestado" width="115" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
          <el-table-column label="Gastado" column-key="gastado" width="105" align="right"><template #default="{ row }"><span :data-gastado="row.insumo">{{ numeroS10(row.gastado) }}</span></template></el-table-column>
          <el-table-column label="En trámite" column-key="en_tramite" width="105" align="right"><template #default="{ row }">{{ numeroS10(row.en_tramite) }}</template></el-table-column>
          <el-table-column label="Saldo" column-key="saldo" width="105" align="right">
            <template #default="{ row }"><b :class="{ 'text-red-600': row.pasa_costo }" data-saldo-insumo>{{ numeroS10(row.saldo) }}</b><div v-if="row.sin_cambio" class="text-xs text-red-600">falta tipo de cambio</div></template>
          </el-table-column>
        </el-table>
        <p class="mt-2 text-xs text-gray-500">Los precios de compra están sin IGV y por cada unidad del APU, para compararlos con el precio del APU. Lo que se compra como detalle de un material se cuenta en ese material: baja su saldo, y su cantidad y su precio salen con la unidad del detalle.</p>
        </template>
        <section v-for="s in secciones" :key="s.valor" class="mt-4" :data-seccion-gasto="s.valor">
          <h4 class="font-semibold">{{ s.texto }}</h4>
          <p v-if="s.valor === 'mano_obra'" class="mb-1 text-xs text-gray-500">Horas de los reportes diarios aprobados. Son las mismas del tareo, vistas por partida: en el total de la obra no se cuentan dos veces. En las quincenas con planilla, cada hora cuesta lo que se pagó en promedio por ese cargo; en las demás es un estimado con el precio del APU.</p>
          <p v-else-if="s.valor === 'equipo'" class="mb-1 text-xs text-gray-500">Horas de los reportes diarios aprobados. El equipo alquilado se cuenta por su orden, no por sus horas; mientras no tiene orden, sus horas dan un estimado.</p>
          <el-table :data="s.filas" border size="small" row-key="clave" show-summary :summary-method="pie(s.filas)" :data-tabla-recursos="s.valor">
            <el-table-column type="expand">
              <template #default="{ row }">
                <div class="space-y-2 px-4 py-2">
                  <div v-if="row.horas" :data-dias-horas="row.descripcion">
                    <template v-if="row.horas.dias.length">
                      <p class="mb-1"><b>Horas de los reportes diarios</b><template v-if="row.horas.con_orden">: no se cobran aquí, porque su costo ya está en su orden</template><template v-else-if="Number(row.horas.horas_pagadas)">: {{ numeroS10(row.horas.horas_pagadas) }} cuestan lo pagado en la planilla<template v-if="segun(row) !== 'pagado'">; las demás{{ row.horas.costo === null ? ' no tienen precio' : `, ${dinero(row.horas.costo)} cada una${row.horas.cambiado ? ' (costo cambiado en la pestaña «Horas»)' : ''}, estimado` }}</template></template><template v-else-if="row.horas.costo !== null">, a {{ dinero(row.horas.costo) }} cada una{{ row.horas.cambiado ? ' (costo cambiado en la pestaña «Horas»)' : '' }}</template><template v-else>: no tiene precio en ningún APU, así que no se suma su costo</template></p>
                      <el-table v-if="row.tipo === 'mano_obra'" :data="row.horas.dias" border size="small" class="max-w-4xl">
                        <el-table-column label="Fecha" width="100"><template #default="{ row: d }">{{ fechaCorta(d.fecha) }}<div v-if="d.detalle" class="text-xs text-green-700 dark:text-green-400" data-dia-detalle>{{ d.detalle }}</div></template></el-table-column>
                        <el-table-column label="Horas" width="80" align="right"><template #default="{ row: d }">{{ numeroS10(d.horas) }}</template></el-table-column>
                        <el-table-column label="Costo por hora" width="120" align="right"><template #default="{ row: d }">{{ numeroS10(d.costo) }}<div class="text-xs" :class="d.real ? 'text-green-700 dark:text-green-400' : 'text-gray-500'" :data-segun-dia="d.fecha">{{ d.real ? 'planilla' : d.costo === null ? '' : 'estimado' }}</div></template></el-table-column>
                        <el-table-column label="Cuadrilla APU" width="110" align="center"><template #default="{ row: d }">{{ d.cuadrilla_apu === null ? '—' : Number(d.cuadrilla_apu) }}</template></el-table-column>
                        <el-table-column label="Cuadrilla real" width="130" align="center"><template #default="{ row: d }">{{ d.cuadrilla || '—' }}<b v-if="d.refuerzo" class="text-amber-600 dark:text-amber-400"> (+{{ d.refuerzo }})</b></template></el-table-column>
                        <el-table-column label="Personal" min-width="200"><template #default="{ row: d }"><div v-for="(g, i) in d.personal" :key="i">{{ g.nombre }} ({{ numeroS10(g.horas) }})</div><span v-if="!d.personal.length" class="text-gray-500">Sin nombres</span></template></el-table-column>
                        <el-table-column label="Motivo del refuerzo" min-width="150"><template #default="{ row: d }">{{ d.motivo }}</template></el-table-column>
                      </el-table>
                      <ul v-else class="list-disc pl-5"><li v-for="(d, i) in row.horas.dias" :key="i">{{ fechaCorta(d.fecha) }}: <b>{{ numeroS10(d.horas) }}</b> {{ row.unidad }}<template v-if="d.detalle"> · {{ d.detalle }}</template><span v-if="d.orden" class="text-gray-500" data-dia-orden> · su costo está en la orden {{ d.orden }}</span></li></ul>
                    </template>
                    <div v-else class="text-gray-500">Todavía no hay horas en reportes diarios aprobados.</div>
                  </div>
                  <ComprasGasto v-if="row.compras.length" :compras="row.compras" :moneda="datos.moneda" />
                  <div v-else-if="!row.horas" class="text-gray-500">Todavía nadie lo pidió.</div>
                </div>
              </template>
            </el-table-column>
            <el-table-column label="Recurso" :min-width="s.valor === 'mano_obra' ? 135 : 220"><template #default="{ row }">{{ row.descripcion }} <span v-if="row.porcentaje === null" class="text-gray-500">({{ row.unidad }})</span><div v-if="row.quitado" class="text-xs text-gray-500">Ya no está en el APU</div><div v-else-if="row.detalle" class="text-xs text-gray-500">Detalle del APU, sin recurso original</div><div v-else-if="row.agregado" class="text-xs text-gray-500">Agregado en el reporte diario: no está en el APU</div></template></el-table-column>
            <template v-if="s.valor === 'mano_obra' && s.porHoras">
              <el-table-column label="Cuadrilla" width="95" align="center">
                <template #header><div class="leading-4">Cuadrilla<div class="text-xs font-normal">APU → real</div></div></template>
                <template #default="{ row }"><span v-if="row.horas" :data-cuadrilla="row.descripcion">{{ row.cuadrilla ? Number(row.cuadrilla) : '—' }} → <span :class="{ 'font-semibold text-amber-600 dark:text-amber-400': conRefuerzo(row) }">{{ cuadrillaReal(row) || '—' }}</span></span></template>
              </el-table-column>
              <el-table-column label="Personal" min-width="185">
                <template #default="{ row }">
                  <div v-if="row.horas" class="leading-5" :data-personal="row.descripcion">
                    <div v-for="(g, i) in row.horas.personal.slice(0, NOMBRES)" :key="i">{{ g.nombre }} ({{ numeroS10(g.horas) }})</div>
                    <div v-if="row.horas.personal.length > NOMBRES" class="text-xs text-gray-500">y {{ row.horas.personal.length - NOMBRES }} más</div>
                    <span v-if="row.horas.dias.length && !row.horas.personal.length" class="text-gray-500">Sin nombres</span>
                  </div>
                </template>
              </el-table-column>
            </template>
            <el-table-column :label="s.porHoras ? 'Horas presupuestadas' : 'Cantidad presupuestada'" column-key="previstas" :width="s.valor === 'mano_obra' ? 115 : 190" align="right"><template #default="{ row }">{{ row.porcentaje === null ? numeroS10(row.cantidad, 4) : `${numeroS10(row.porcentaje, 2)} % de la mano de obra` }}</template></el-table-column>
            <el-table-column v-if="s.porHoras" label="Horas reales" column-key="reales" :width="s.valor === 'mano_obra' ? 95 : 110" align="right"><template #default="{ row }"><span v-if="row.horas" :class="{ 'text-red-600 font-semibold': row.horas.pasa }" :data-horas-reales="row.descripcion">{{ numeroS10(row.horas.reales) }}</span></template></el-table-column>
            <el-table-column label="Precio APU" :width="s.valor === 'mano_obra' ? 90 : 120" align="right"><template #default="{ row }">{{ row.porcentaje === null ? numeroS10(row.precio, 4) : '' }}</template></el-table-column>
            <el-table-column label="Costo presupuestado" column-key="presupuestado" width="115" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
            <el-table-column label="Gastado" column-key="gastado" width="105" align="right"><template #default="{ row }"><span :data-gastado="row.descripcion">{{ numeroS10(row.gastado) }}</span><div v-if="segun(row)" class="text-xs" :class="segun(row) === 'pagado' ? 'text-green-700 dark:text-green-400' : 'text-gray-500'" :data-segun="row.descripcion">{{ segun(row) }}</div></template></el-table-column>
            <el-table-column v-if="s.valor !== 'mano_obra'" label="En trámite" column-key="en_tramite" width="105" align="right"><template #default="{ row }">{{ numeroS10(row.en_tramite) }}</template></el-table-column>
            <el-table-column label="Saldo" column-key="saldo" width="105" align="right">
              <template #default="{ row }"><b :class="{ 'text-red-600': row.pasa_costo }" :data-saldo-recurso="row.descripcion">{{ numeroS10(row.saldo) }}</b><div v-if="row.sin_cambio" class="text-xs text-red-600">falta tipo de cambio</div></template>
            </el-table-column>
          </el-table>
        </section>
        <template v-if="fuera.length">
          <h4 class="mb-1 mt-4 font-semibold">Pedido para esta partida, fuera de presupuesto</h4>
          <ComprasGasto :compras="fuera" :moneda="datos.moneda" />
        </template>
        <div class="mt-4 flex flex-wrap items-baseline justify-end gap-x-6 gap-y-1 rounded-lg bg-gray-50 px-4 py-2 dark:bg-gray-800" data-total-partida>
          <b class="mr-auto">Total de la partida</b>
          <span v-for="(texto, c) in TOTALES" :key="c">{{ texto }}: <b :class="{ 'text-red-600': c === 'saldo' && total.saldo < 0 }">{{ dinero(total[c]) }}</b></span>
        </div>
      </template>
    </div>
  </el-dialog>
</template>
