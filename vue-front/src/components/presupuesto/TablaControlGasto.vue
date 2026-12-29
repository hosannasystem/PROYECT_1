<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import GastoPartida from './GastoPartida.vue'
import ComprasGasto from './ComprasGasto.vue'
import ControlGastosGenerales from './ControlGastosGenerales.vue'
import HorasTym from './HorasTym.vue'
import HorasApu from './HorasApu.vue'
import { opcionesControlGasto, verControlGasto } from '@/api/controlGasto'
import { numeroS10, simboloMoneda, nombreProyecto, GRUPOS_COSTO } from '@/utils/presupuesto'

/**
 * «Control del gasto» (gerente y administrador corporativo): el costo directo de los APUs
 * contra las órdenes de compra, por partida y para los grupos marcados. La mano de
 * obra y los equipos propios se suman por sus horas en toda la obra (otra pestaña). Al tocar una partida se ve cada
 * insumo con sus pedidos y órdenes. En otra pestaña, los gastos generales. Un
 * presupuesto TYM no tiene APUs: su costo directo se ve por monto.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const proyectos = ref([])
const proyectoId = ref(null)
const datos = ref(null)
const cargando = ref(false)
const soloMovidas = ref(false)
const vista = ref('materiales') // materiales | gastos | horas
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
const sumar = (montos) => montos.reduce((s, m) => s + Math.round(Number(m || 0) * 100), 0) / 100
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
/** Lo que cuestan las horas de los grupos marcados: es de toda la obra, no de una partida. */
const HORAS = { mano_obra: { gasto_de: 'Mano de obra', faltan: ['cargo del tareo', 'cargos del tareo'] }, equipo: { gasto_de: 'Equipos propios', faltan: ['equipo de los partes', 'equipos de los partes'] } }
const horas = computed(() => Object.entries(datos.value?.horas || {}).filter(([g]) => marcado(g)).map(([g, h]) => ({ ...h, ...HORAS[g], grupo: g })))
const gastoHoras = computed(() => sumar(horas.value.map((h) => h.gasto)))
/** Los grupos marcados sin órdenes ni horas: su saldo es todo lo presupuestado. */
const sinGasto = computed(() => GRUPOS_COSTO.filter((g) => marcado(g.valor) && presupuestoDe(g.valor) && !Number(datos.value.horas[g.valor]?.gasto) && !datos.value.partidas.some((p) => Number(p.grupos[g.valor]?.gastado) || Number(p.grupos[g.valor]?.en_tramite))).map((g) => g.texto))
const avisosGasto = computed(() => [
  sinGasto.value.length && `${sinGasto.value.join(', ')}: todavía sin gasto registrado. Su saldo es todo lo presupuestado.`,
  ...horas.value.filter((h) => Number(h.gasto)).map((h) => `${h.gasto_de}: ${dinero(h.gasto)} por sus horas en toda la obra. Está en el total, no en cada partida.`),
  ...horas.value.filter((h) => h.sin_enlazar).map((h) => `Falta decir a qué recurso ${h.sin_enlazar === 1 ? 'va' : 'van'} ${h.sin_enlazar} ${h.faltan[h.sin_enlazar === 1 ? 0 : 1]}: sus horas no se suman.`),
].filter(Boolean))
const filas = computed(() => porGrupos.value.filter((p) => !soloMovidas.value || conMovimiento(p)))
const tarjetas = computed(() => {
  const t = Object.fromEntries(MONTOS.map((c) => [c, sumar(porGrupos.value.map((p) => p[c]))]))
  t.gastado = sumar([t.gastado, gastoHoras.value])
  t.saldo = sumar([t.saldo, -gastoHoras.value])
  return [
    { clave: 'presupuestado', texto: 'Presupuestado', valor: t.presupuestado },
    { clave: 'gastado', texto: gastoHoras.value ? 'Gastado (órdenes aprobadas y horas)' : 'Gastado (órdenes aprobadas)', valor: t.gastado },
    { clave: 'en_tramite', texto: 'En trámite (por aprobar o recibido sin orden)', valor: t.en_tramite },
    { clave: 'saldo', texto: 'Saldo', valor: t.saldo, rojo: Number(t.saldo) < 0 },
  ]
})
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
        </el-radio-group>
        <ControlGastosGenerales v-if="vista === 'gastos'" :datos="datos.gastos_generales" :moneda="datos.moneda" />
        <HorasApu v-else-if="vista === 'horas' && !datos.tym" :quien="quien" :proyecto-id="proyectoId" :puede-editar="quien === 'empleado'" @cambio="recargar" />
        <HorasTym v-else-if="vista === 'horas'" :quien="quien" :proyecto-id="proyectoId" :puede-editar="quien === 'empleado'" />
        <ControlGastosGenerales v-else-if="datos.tym" directo :datos="datos.costo_directo" :moneda="datos.moneda" />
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
          <el-alert v-if="porGrupos.some((p) => p.sin_cambio)" class="!mb-3" type="warning" show-icon :closable="false" data-aviso="sin-cambio"
            title="Hay compras en otra moneda que no se sumaron porque falta el tipo de cambio de su fecha. Pide a Contabilidad o Logística que lo registre." />
          <el-checkbox v-model="soloMovidas" class="mb-1" data-solo-movidas>Ver solo las partidas con pedidos o gasto</el-checkbox>
          <el-table :data="filas" border size="small" max-height="62vh" row-class-name="cursor-pointer" :empty-text="grupos.length ? 'No hay partidas para mostrar' : 'Marca al menos un grupo'" data-tabla-gasto @row-click="abrir">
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
            <el-table-column label="Presupuestado" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestado) }}</template></el-table-column>
            <el-table-column label="Gastado" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.gastado) }}</template></el-table-column>
            <el-table-column label="En trámite" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.en_tramite) }}</template></el-table-column>
            <el-table-column label="Saldo" width="120" align="right"><template #default="{ row }"><b :class="{ 'text-red-600': Number(row.saldo) < 0 }">{{ numeroS10(row.saldo) }}</b></template></el-table-column>
            <el-table-column width="80" align="center"><template #default="{ row }"><el-button link type="primary" size="small" :data-ver-gasto="row.item" @click.stop="abrir(row)">Ver</el-button></template></el-table-column>
          </el-table>
        </template>

        <section v-if="vista === 'materiales' && datos.sin_partida.compras.length" class="mt-6" data-sin-partida>
          <h3 class="font-semibold">Otras compras de la obra, sin partida ni gasto general</h3>
          <p class="mb-2 text-sm text-gray-500">De otras áreas, pedidos anteriores o lo que no está en el presupuesto. Gastado {{ dinero(datos.sin_partida.gastado) }}, en trámite {{ dinero(datos.sin_partida.en_tramite) }}. No están en los totales de arriba.<b v-if="datos.sin_partida.sin_cambio" class="text-red-600"> Falta el tipo de cambio de algunas.</b></p>
          <ComprasGasto :compras="datos.sin_partida.compras" :moneda="datos.moneda" />
        </section>
      </template>
      <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige un proyecto' : 'Todavía no hay proyectos con presupuesto'" />
    </div>
    <GastoPartida v-model="viendo" :quien="quien" :proyecto-id="proyectoId" :partida="abierta" :grupos="grupos" />
  </div>
</template>
