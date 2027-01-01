<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import GastoPartida from './GastoPartida.vue'
import FueraGasto from './FueraGasto.vue'
import ControlGastosGenerales from './ControlGastosGenerales.vue'
import HorasTym from './HorasTym.vue'
import HorasApu from './HorasApu.vue'
import { opcionesControlGasto, verControlGasto } from '@/api/controlGasto'
import { numeroS10, simboloMoneda, nombreProyecto, sumarMontos as sumar, GRUPOS_COSTO } from '@/utils/presupuesto'
import { nombreQuincena } from '@/utils/planilla'

/**
 * «Control del gasto» (gerente y administrador corporativo): el costo directo de los APUs
 * contra las órdenes de compra, por partida y para los grupos marcados. La mano de
 * obra y los equipos propios van por sus horas: en cada partida, las de sus reportes diarios; en el total, las de toda la obra. En las quincenas con planilla, la mano de obra es lo que se pagó. Al tocar una partida se ve cada
 * insumo con sus pedidos y órdenes. En otras pestañas, los gastos generales y lo que se compró fuera del presupuesto. Un
 * presupuesto TYM no tiene APUs: su costo directo se ve por monto.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const proyectos = ref([])
const proyectoId = ref(null)
const datos = ref(null)
const cargando = ref(false)
const soloMovidas = ref(false)
const vista = ref('materiales') // materiales | gastos | horas | fuera
const grupos = ref(GRUPOS_COSTO.map((g) => g.valor)) // los marcados
const abierta = ref(null)
const viendo = ref(false)

onMounted(async () => {
  cargando.value = true
  try {
    proyectos.value = (await opcionesControlGasto(props.quien)).proyectos
    if (proyectos.value.length === 1) {
      proyectoId.value = proyectos.value[0].id
      await cargar()
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los proyectos.')
  } finally {
    cargando.value = false
  }
})
async function cargar() {
  const id = proyectoId.value
  cargando.value = true
  datos.value = null
  try {
    const r = await verControlGasto(props.quien, id)
    if (id !== proyectoId.value) return
    datos.value = r
    if (!r.tym && vista.value === 'horas') vista.value = 'materiales'
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el control del gasto.')
  } finally {
    cargando.value = false
  }
}
/** Vuelve a leer los totales sin cerrar la pestaña de horas. */
async function recargar() {
  const id = proyectoId.value
  const r = await verControlGasto(props.quien, id).catch(() => null)
  if (r && id === proyectoId.value) datos.value = r
}
const conMovimiento = (p) => p.gastado || p.en_tramite || p.pasa_cantidad || p.fuera || p.sin_cambio
const marcado = (g) => grupos.value.includes(g)
const presupuestoDe = (g) => sumar((datos.value?.partidas || []).map((p) => p.grupos[g]?.presupuestado))
const MONTOS = ['presupuestado', 'gastado', 'en_tramite', 'saldo']
/** Cada partida con solo los grupos marcados. */
const porGrupos = computed(() => (datos.value?.partidas || []).filter((p) => grupos.value.some((g) => g in p.grupos)).map((p) => {
  const suyos = grupos.value.map((g) => p.grupos[g]).filter(Boolean)
  return {
    ...p,
    ...Object.fromEntries(MONTOS.map((c) => [c, sumar(suyos.map((x) => x[c]))])),
    ...Object.fromEntries(['pasa_costo', 'pasa_cantidad'].map((c) => [c, suyos.some((x) => x[c])])),
    ...Object.fromEntries(['fuera', 'sin_cambio'].map((c) => [c, suyos.reduce((s, x) => s + x[c], 0)])),
  }
}))
const dinero = (v) => `${simboloMoneda(datos.value.moneda)} ${numeroS10(v)}`
/** Lo que cuestan las horas de los grupos marcados en toda la obra. Las de los reportes diarios ya están en sus partidas: son parte de las del tareo, no otras. */
const HORAS = { mano_obra: { gasto_de: 'Mano de obra', segun: 'el tareo', faltan: ['cargo del tareo', 'cargos del tareo'] }, equipo: { gasto_de: 'Equipos propios', segun: 'los partes de equipos', faltan: ['equipo de los partes', 'equipos de los partes'] } }
const horas = computed(() => Object.entries(datos.value?.horas || {}).filter(([g]) => marcado(g)).map(([g, h]) => ({ ...h, ...HORAS[g], grupo: g, sin_partida: Math.max(0, sumar([h.gasto, -h.en_partidas])), pagado_sin_partida: Math.max(0, sumar([h.pagado, -h.pagado_en_partidas, g === 'mano_obra' ? -datos.value.planillas.en_adicionales : 0])) })))
/** Las horas y lo pagado se dividen con decimales: hasta 5 céntimos no son una diferencia. */
const DIFERENCIA = 0.05
/** Lo que falta sumar a las partidas para tener todas las horas de la obra. */
/** Las órdenes de equipos alquilados (o la parte de ellas) que ningún reporte diario aprobado tiene en una partida: solo cuentan en el total. */
const alquiler = computed(() => (marcado('equipo') ? datos.value?.alquiler_sin_partida : null))
const ordenesAlquiler = computed(() => [...new Set((alquiler.value?.compras || []).filter((c) => c.monto !== null).map((c) => `${c.orden.numero} (${c.descripcion})`))].join('; '))
const sinPartida = computed(() => sumar(horas.value.flatMap((h) => [h.sin_partida, h.pagado_sin_partida])))
const conHoras = computed(() => horas.value.some((h) => Number(h.gasto) || Number(h.en_partidas) || Number(h.pagado) || Number(h.pagado_en_partidas)))
/** Los grupos marcados sin órdenes ni horas: su saldo es todo lo presupuestado. */
const sinGasto = computed(() => GRUPOS_COSTO.filter((g) => marcado(g.valor) && presupuestoDe(g.valor) && !Number(datos.value.horas[g.valor]?.gasto) && !Number(datos.value.horas[g.valor]?.pagado) && !(g.valor === 'equipo' && ordenesAlquiler.value) && !datos.value.partidas.some((p) => Number(p.grupos[g.valor]?.gastado) || Number(p.grupos[g.valor]?.en_tramite))).map((g) => g.texto))
const avisosGasto = computed(() => [
  ordenesAlquiler.value && `Equipos alquilados: ${dinero(sumar([alquiler.value.gastado, alquiler.value.en_tramite]))} de ${ordenesAlquiler.value} son de horas que no están en ningún reporte diario aprobado de esas fechas. Cuentan solo en el total de arriba, sin partida.`,
  marcado('equipo') && datos.value.alquiler_doble?.length && `Revisa que no sea el mismo alquiler dos veces: ${datos.value.alquiler_doble.join('; ')} tiene una orden de su requerimiento y otra de su valorización.`,
  sinGasto.value.length && `${sinGasto.value.join(', ')}: todavía sin gasto registrado. Su saldo es todo lo presupuestado.`,
  ...horas.value.filter((h) => Number(h.pagado)).map((h) => `Mano de obra según la planilla: se pagó ${dinero(h.pagado)}. ${dinero(h.pagado_en_partidas)} ya están en sus partidas, por los reportes diarios aprobados${Number(datos.value.planillas.en_adicionales) ? `; ${dinero(datos.value.planillas.en_adicionales)} son de sus adicionales` : ''}${h.pagado_sin_partida > DIFERENCIA ? `; los otros ${dinero(h.pagado_sin_partida)} no tienen partida y están solo en el total de arriba` : ''}.`),
  ...horas.value.filter((h) => Number(h.pagado) && sumar([h.pagado_en_partidas, datos.value.planillas.en_adicionales, -h.pagado]) > DIFERENCIA).map(() => 'Mano de obra: los reportes diarios tienen más horas que el tareo en alguna quincena con planilla. Revisa el tareo: el costo de las partidas sale más alto que lo pagado.'),
  marcado('mano_obra') && horas.value.some((h) => Number(h.pagado) || Number(h.pagado_en_partidas)) && datos.value.planillas.faltan.length && `Mano de obra estimada con el precio del APU, porque falta la planilla: ${datos.value.planillas.faltan.map(nombreQuincena).join('; ')}.`,
  ...horas.value.filter((h) => h.sin_partida).map((h) => `${h.gasto_de}${Number(h.pagado) ? ' sin planilla' : ''}: ${h.segun} suma ${dinero(h.gasto)}. ${dinero(h.en_partidas)} ya están en sus partidas, por los reportes diarios aprobados; los otros ${dinero(h.sin_partida)} están solo en el total de arriba.`.replace('equipos suma ', 'equipos suman ')),
  ...horas.value.filter((h) => sumar([h.en_partidas, -h.gasto]) > 0).map((h) => `${h.gasto_de}${Number(h.pagado) ? ' sin planilla' : ''}: los reportes diarios aprobados suman ${dinero(h.en_partidas)} y ${h.segun}, ${dinero(h.gasto)}. Revisa si falta llenar algo; el total lleva lo de los reportes.`),
  ...horas.value.filter((h) => h.sin_enlazar).map((h) => `Falta decir a qué recurso ${h.sin_enlazar === 1 ? 'va' : 'van'} ${h.sin_enlazar} ${h.faltan[h.sin_enlazar === 1 ? 0 : 1]}: sus horas no se suman.`),
].filter(Boolean))
const filas = computed(() => porGrupos.value.filter((p) => !soloMovidas.value || conMovimiento(p)))
const tarjetas = computed(() => {
  const t = Object.fromEntries(MONTOS.map((c) => [c, sumar(porGrupos.value.map((p) => p[c]))]))
  const a = alquiler.value || {}
  t.gastado = sumar([t.gastado, sinPartida.value, a.gastado])
  t.en_tramite = sumar([t.en_tramite, a.en_tramite])
  t.saldo = sumar([t.saldo, -sinPartida.value, a.saldo])
  return [
    { clave: 'presupuestado', texto: 'Costo presupuestado', valor: t.presupuestado },
    { clave: 'gastado', texto: conHoras.value ? 'Gastado (órdenes aprobadas y horas)' : 'Gastado (órdenes aprobadas)', valor: t.gastado },
    { clave: 'en_tramite', texto: 'En trámite (por aprobar o recibido sin orden)', valor: t.en_tramite },
    { clave: 'saldo', texto: 'Saldo', valor: t.saldo, rojo: Number(t.saldo) < 0 },
  ]
})
/** El total de las partidas que se ven. */
const pie = ({ columns }) => columns.map((c) => (c.property === 'item' ? 'Total' : c.label === 'Partida' ? `${filas.value.length} ${filas.value.length === 1 ? 'partida' : 'partidas'}` : MONTOS.includes(c.columnKey) ? numeroS10(sumar(filas.value.map((p) => p[c.columnKey]))) : ''))
function abrir(p) {
  abierta.value = p
  viendo.value = true
}
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Control del gasto</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">El presupuesto contra las órdenes de compra y de servicio. Todo sin IGV.</p>
      </div>
      <el-select v-model="proyectoId" filterable placeholder="Elige el proyecto" class="!w-96 max-w-full" data-proyecto @change="cargar">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="nombreProyecto(p)" />
      </el-select>
    </div>

    <div v-loading="cargando" class="min-h-40">
      <template v-if="datos">
        <el-radio-group v-model="vista" class="mb-3" data-vista-control>
          <el-radio-button value="materiales">Costo directo</el-radio-button>
          <el-radio-button value="gastos">Gastos generales</el-radio-button>
          <el-radio-button value="horas">Horas (HH y HM)</el-radio-button>
          <el-radio-button value="fuera">Fuera de presupuesto<template v-if="datos.fuera.compras.length"> ({{ datos.fuera.compras.length }})</template></el-radio-button>
        </el-radio-group>
        <ControlGastosGenerales v-if="vista === 'gastos'" :datos="datos.gastos_generales" :moneda="datos.moneda" :proyecto-id="proyectoId" :puede-editar="quien === 'empleado'" @cambio="recargar" />
        <FueraGasto v-else-if="vista === 'fuera'" :datos="datos.fuera" :moneda="datos.moneda" :puede-decidir="quien === 'empleado'" />
        <HorasApu v-else-if="vista === 'horas' && !datos.tym" :quien="quien" :proyecto-id="proyectoId" :puede-editar="quien === 'empleado'" @cambio="recargar" />
        <HorasTym v-else-if="vista === 'horas'" :quien="quien" :proyecto-id="proyectoId" :puede-editar="quien === 'empleado'" />
        <template v-else-if="datos.tym">
          <el-alert v-if="datos.alquiler_sin_partida.compras.length" class="!mb-3" type="info" show-icon :closable="false" data-aviso="alquiler-tym" :title="`El total incluye ${dinero(sumar([datos.alquiler_sin_partida.gastado, datos.alquiler_sin_partida.en_tramite]))} de órdenes de equipos alquilados, sin fila propia.`" />
          <ControlGastosGenerales directo :datos="datos.costo_directo" :moneda="datos.moneda" />
        </template>
        <template v-else>
          <el-checkbox-group v-model="grupos" class="mb-3 flex flex-wrap gap-x-6 gap-y-1" aria-label="Grupos del costo directo" data-grupos-costo>
            <el-checkbox v-for="g in GRUPOS_COSTO" :key="g.valor" :value="g.valor" class="!mr-0" :data-grupo="g.valor">{{ g.texto }} <span class="text-gray-500">{{ dinero(presupuestoDe(g.valor)) }}</span></el-checkbox>
          </el-checkbox-group>
          <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div v-for="t in tarjetas" :key="t.clave" class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
              <div class="text-xs text-gray-500">{{ t.texto }}</div>
              <div class="text-lg font-semibold" :class="{ 'text-red-600': t.rojo }" :data-total="t.clave">{{ dinero(t.valor) }}</div>
            </div>
          </div>
          <el-alert v-if="avisosGasto.length" class="!mb-3" type="info" show-icon :closable="false" data-aviso="sin-gasto">
            <template #title><div v-for="a in avisosGasto" :key="a">{{ a }}</div></template>
          </el-alert>
          <el-alert v-if="porGrupos.some((p) => p.sin_cambio) || alquiler?.sin_cambio" class="!mb-3" type="warning" show-icon :closable="false" data-aviso="sin-cambio"
            title="Hay compras en otra moneda que no se sumaron porque falta el tipo de cambio de su fecha. Pide a Contabilidad o Logística que lo registre." />
          <el-checkbox v-model="soloMovidas" class="mb-1" data-solo-movidas>Ver solo las partidas con pedidos o gasto</el-checkbox>
          <el-table :data="filas" border size="small" max-height="62vh" row-class-name="cursor-pointer" :empty-text="grupos.length ? 'No hay partidas para mostrar' : 'Marca al menos un grupo'" show-summary :summary-method="pie" data-tabla-gasto @row-click="abrir">
            <el-table-column label="Ítem" prop="item" width="100" />
            <el-table-column label="Partida" min-width="240">
              <template #default="{ row }">
                <span :data-partida-gasto="row.item">{{ row.descripcion }}</span>
                <div class="flex flex-wrap gap-1">
                  <el-tag v-if="!row.valoriza" size="small" type="info">No se valoriza</el-tag>
                  <el-tag v-if="row.pasa_costo" size="small" type="danger">Pasa el costo</el-tag>
                  <el-tag v-if="row.pasa_cantidad" size="small" type="warning">Pasa la cantidad</el-tag>
                  <el-tag v-if="row.fuera" size="small" type="warning">{{ row.fuera }} fuera de presupuesto</el-tag>
                  <el-tag v-if="row.sin_cambio" size="small" type="danger">Falta tipo de cambio</el-tag>
                </div>
              </template>
            </el-table-column>
            <el-table-column label="Metrado" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.metrado, 4) }} {{ row.unidad }}</template></el-table-column>
            <el-table-column label="Costo presupuestado" column-key="presupuestado" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
            <el-table-column label="Gastado" column-key="gastado" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.gastado) }}</template></el-table-column>
            <el-table-column label="En trámite" column-key="en_tramite" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.en_tramite) }}</template></el-table-column>
            <el-table-column label="Saldo" column-key="saldo" width="120" align="right"><template #default="{ row }"><b :class="{ 'text-red-600': Number(row.saldo) < 0 }">{{ numeroS10(row.saldo) }}</b></template></el-table-column>
            <el-table-column width="80" align="center"><template #default="{ row }"><el-button link type="primary" size="small" :data-ver-gasto="row.item" @click.stop="abrir(row)">Ver</el-button></template></el-table-column>
          </el-table>
        </template>

      </template>
      <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige un proyecto' : 'Todavía no hay proyectos con presupuesto'" />
    </div>
    <GastoPartida v-model="viendo" :quien="quien" :proyecto-id="proyectoId" :partida="abierta" :grupos="grupos" />
  </div>
</template>
