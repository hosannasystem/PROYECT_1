<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Upload, Delete } from '@element-plus/icons-vue'
import SubirPlanilla from './SubirPlanilla.vue'
import BotonModelo from './BotonModelo.vue'
import PersonalGasto from './PersonalGasto.vue'
import { verPlanillasMensuales, quitarPlanilla } from '@/api/planillas'
import { numeroS10, sumarMontos } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { mesTexto } from '@/utils/horasObra'
import { coincideTexto } from '@/utils/texto'

/** Planilla mensual del régimen general: lo que costó a la empresa cada persona del staff de la obra. */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyecto: { type: Object, required: true } })
const datos = ref(null)
const cargando = ref(false)
const periodo = ref('todo') // «2026-12» | todo
const vista = ref('personas') // personas | gastos | planillas
const buscar = ref('')
const subir = ref(false)

const enTodo = computed(() => periodo.value === 'todo')
/** Las planillas del periodo: la del mes o las de toda la obra. */
const suyas = computed(() => (datos.value?.planillas || []).filter((p) => enTodo.value || p.mes === periodo.value))
const personas = computed(() => (datos.value?.personas || []).map((p) => {
  const pagos = p.pagos.filter((x) => suyas.value.some((s) => s.id === x.planilla_id))
  return { ...p, cargos: [...new Set(pagos.map((x) => x.cargo).filter(Boolean))].join(', '), montos: Object.fromEntries(pagos.map((x) => [x.planilla_id, x.monto])), total: sumarMontos(pagos.map((x) => x.monto)), obra: sumarMontos(p.pagos.map((x) => x.monto)), esta: pagos.length > 0 }
}).filter((p) => p.esta))
const encontradas = computed(() => personas.value.filter((p) => !buscar.value.trim() || coincideTexto(`${p.dni} ${p.nombre} ${p.cargos}`, buscar.value)))
const porElegir = computed(() => (datos.value?.personas || []).filter((p) => !p.gasto.elegido).length)
const sinCargo = computed(() => personas.value.filter((p) => !p.cargos).length)
const tarjetas = computed(() => [
  ...(enTodo.value ? [] : [['mes', `Total de ${mesTexto(periodo.value)}`, sumarMontos(suyas.value.map((p) => p.total))]]),
  ['obra', 'Acumulado de la obra', sumarMontos((datos.value?.planillas || []).map((p) => p.total))],
])
const pie = ({ columns }) => columns.map((c, i) => (i === 0 ? 'Total' : c.columnKey?.startsWith('m:') ? numeroS10(sumarMontos(encontradas.value.map((f) => f.montos[c.columnKey.slice(2)]))) : ['total', 'obra'].includes(c.columnKey) ? numeroS10(sumarMontos(encontradas.value.map((f) => f[c.columnKey]))) : ''))

watch(() => props.proyecto.id, cargar, { immediate: true })
async function cargar() {
  const obra = props.proyecto.id
  datos.value = null
  buscar.value = ''
  cargando.value = true
  try {
    const r = await verPlanillasMensuales(props.quien, obra)
    if (obra === props.proyecto.id) poner(r)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la planilla.')
  } finally {
    cargando.value = false
  }
}
/** desde: el mes recién subido; sin él, el último. */
function poner(r, desde = null) {
  datos.value = r
  periodo.value = desde?.slice(0, 7) || r.planillas.at(-1)?.mes || 'todo'
}
async function quitar(p) {
  try {
    await ElMessageBox.confirm(`Se quitará la planilla de ${mesTexto(p.mes)} (S/ ${numeroS10(p.total)}). ¿Quitarla?`, 'Quitar planilla', { confirmButtonText: 'Quitar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  cargando.value = true
  try {
    poner(await quitarPlanilla(props.proyecto.id, p.id, true))
    ElMessage.success('Planilla quitada.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo quitar. Vuelve a cargar la página.')
  } finally {
    cargando.value = false
  }
}
</script>

<template>
  <div v-loading="cargando" class="min-h-60" data-planilla-mensual>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-gray-500 dark:text-gray-400">Lo que le costó a la empresa cada persona del régimen general, por mes. Montos en soles. Solo lo ven el administrador corporativo y el gerente.</p>
      <div v-if="datos?.puede_subir" class="flex flex-wrap gap-2">
        <BotonModelo mensual :proyecto="proyecto" />
        <el-button class="!ml-0" type="primary" :icon="Upload" data-boton="subir-mensual" @click="subir = true">Subir planilla mensual</el-button>
      </div>
    </div>
    <template v-if="datos?.planillas.length">
      <div class="mb-4 flex flex-wrap items-stretch gap-3">
        <div v-for="[c, t, m] in tarjetas" :key="c" class="min-w-44 rounded-lg border border-gray-200 px-4 py-3 dark:border-gray-700">
          <div class="text-xs text-gray-500">{{ t }}</div>
          <div class="text-base font-semibold" :data-tarjeta-mensual="c">S/ {{ numeroS10(m) }}</div>
        </div>
      </div>
      <div class="mb-3 flex flex-wrap items-center gap-3">
        <el-select v-if="vista !== 'gastos'" v-model="periodo" class="!w-52" aria-label="Periodo" data-periodo-mensual>
          <el-option v-for="p in [...datos.planillas].reverse()" :key="p.mes" :value="p.mes" :label="mesTexto(p.mes)" />
          <el-option value="todo" label="Toda la obra" />
        </el-select>
        <el-radio-group v-model="vista" data-vista-mensual>
          <el-radio-button value="personas">Por persona ({{ personas.length }})</el-radio-button>
          <el-radio-button value="gastos">A qué gasto general va{{ porElegir ? ` (${porElegir} por elegir)` : '' }}</el-radio-button>
          <el-radio-button value="planillas">Planillas subidas ({{ datos.planillas.length }})</el-radio-button>
        </el-radio-group>
        <el-input v-if="vista === 'personas'" v-model="buscar" clearable :prefix-icon="Search" placeholder="Buscar DNI, nombre o cargo" class="!w-72" />
      </div>
      <el-alert v-if="vista === 'personas' && sinCargo" class="!mb-3" type="warning" show-icon :closable="false" :title="`${sinCargo === 1 ? '1 persona no tiene' : `${sinCargo} personas no tienen`} cargo. Escríbelo en tu Excel y vuelve a subirlo: así el sistema propone a qué gasto general va.`" data-sin-cargo />

      <el-table v-if="vista === 'personas'" :key="periodo" :data="encontradas" row-key="dni" border size="small" max-height="65vh" show-summary :summary-method="pie" empty-text="Nadie coincide" data-personas-mensual>
        <el-table-column label="DNI" prop="dni" width="100" fixed />
        <el-table-column label="Apellidos y nombres" prop="nombre" min-width="260" fixed />
        <el-table-column label="Cargo" min-width="180"><template #default="{ row }">{{ row.cargos }}<span v-if="!row.cargos" class="text-amber-600 dark:text-amber-400">Sin cargo</span></template></el-table-column>
        <el-table-column label="Ingreso" width="100"><template #default="{ row }">{{ row.ingreso ? fechaCorta(row.ingreso) : '' }}</template></el-table-column>
        <template v-if="enTodo"><el-table-column v-for="p in datos.planillas" :key="p.id" :column-key="`m:${p.id}`" :label="mesTexto(p.mes)" min-width="125" align="right"><template #default="{ row }">{{ p.id in row.montos ? numeroS10(row.montos[p.id]) : '' }}</template></el-table-column></template>
        <el-table-column :label="enTodo ? 'Total de la obra' : 'Costo del mes'" column-key="total" min-width="125" align="right"><template #default="{ row }"><b>{{ numeroS10(row.total) }}</b></template></el-table-column>
        <el-table-column v-if="!enTodo" label="Acumulado obra" column-key="obra" min-width="125" align="right"><template #default="{ row }">{{ numeroS10(row.obra) }}</template></el-table-column>
      </el-table>

      <PersonalGasto v-else-if="vista === 'gastos'" :datos="datos" @guardado="(r) => (datos = r)" />

      <el-table v-else :data="[...datos.planillas].reverse()" row-key="id" border size="small" data-planillas-mensuales>
        <el-table-column label="Mes" min-width="160"><template #default="{ row }">{{ mesTexto(row.mes) }}</template></el-table-column>
        <el-table-column label="Total" width="130" align="right"><template #default="{ row }"><b>{{ numeroS10(row.total) }}</b></template></el-table-column>
        <el-table-column label="Archivo" prop="archivo" min-width="200" show-overflow-tooltip />
        <el-table-column label="La subió" min-width="180"><template #default="{ row }">{{ row.subido_nombre }}<div class="text-xs text-gray-500">{{ new Date(row.subido_en).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' }) }}</div></template></el-table-column>
        <el-table-column v-if="datos.puede_subir" width="100" align="center"><template #default="{ row }"><el-button link type="danger" :icon="Delete" data-boton="quitar-mensual" @click="quitar(row)">Quitar</el-button></template></el-table-column>
      </el-table>
    </template>
    <el-empty v-else-if="datos" :description="datos.puede_subir ? 'Esta obra todavía no tiene planillas del régimen general. Sube la primera desde tu Excel o descarga el modelo para llenarlo.' : 'Esta obra todavía no tiene planillas del régimen general: las sube el administrador corporativo.'" data-sin-mensuales />
    <SubirPlanilla v-model="subir" mensual :proyecto="proyecto" @guardado="poner" />
  </div>
</template>
