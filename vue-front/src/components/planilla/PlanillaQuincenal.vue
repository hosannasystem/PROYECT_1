<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Upload, Delete } from '@element-plus/icons-vue'
import SubirPlanilla from './SubirPlanilla.vue'
import PagadoContraHoras from './PagadoContraHoras.vue'
import { opcionesPlanilla, verPlanillas, quitarPlanilla } from '@/api/planillas'
import { numeroS10, sumarMontos } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { mesTexto } from '@/utils/horasObra'
import { nombreQuincena, numeroQuincena, porCategoria, textoCategoria } from '@/utils/planilla'
import { coincideTexto } from '@/utils/texto'

/** «Planilla quincenal»: lo que costó cada trabajador a la empresa, por persona y por cargo. */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const proyectos = ref([])
const proyectoId = ref(null)
const datos = ref(null)
const cargando = ref(false)
const periodo = ref('todo') // «2026-12» | todo
const vista = ref('personas') // personas | cargos | horas | planillas
const buscar = ref('')
const subir = ref(false)

/** Al subir otra vez una quincena, el cuadro de horas se vuelve a pedir. */
const versiones = computed(() => datos.value?.planillas.map((p) => p.id).join())
const proyecto = computed(() => proyectos.value.find((p) => p.id === proyectoId.value))
const meses = computed(() => [...new Set((datos.value?.planillas || []).map((p) => p.desde.slice(0, 7)))])
/** En un mes, sus quincenas; en toda la obra, sus meses. */
const columnas = computed(() => {
  const suyas = datos.value?.planillas || []
  if (periodo.value === 'todo') return meses.value.map((m) => ({ clave: m, titulo: mesTexto(m), ids: suyas.filter((p) => p.desde.startsWith(m)).map((p) => p.id) }))
  return [1, 2].map((n) => ({ clave: String(n), titulo: `${n}.ª quincena`, ids: suyas.filter((p) => p.desde.startsWith(periodo.value) && numeroQuincena(p.desde) === n).map((p) => p.id) }))
})
const idsPeriodo = computed(() => columnas.value.flatMap((c) => c.ids))
const sumaDe = (pagos, ids) => sumarMontos(pagos.filter((x) => ids.includes(x.planilla_id)).map((x) => x.monto))
const conMontos = (fila, pagos) => ({ ...fila, montos: Object.fromEntries(columnas.value.map((c) => [c.clave, c.ids.length && pagos.some((x) => c.ids.includes(x.planilla_id)) ? sumaDe(pagos, c.ids) : null])), total: sumaDe(pagos, idsPeriodo.value) })
const personas = computed(() => (datos.value?.personas || []).filter((p) => p.pagos.some((x) => idsPeriodo.value.includes(x.planilla_id)))
  .map((p) => conMontos({ ...p, categorias: [...new Set(p.pagos.filter((x) => idsPeriodo.value.includes(x.planilla_id)).map((x) => x.categoria))].sort(porCategoria), obra: sumarMontos(p.pagos.map((x) => x.monto)) }, p.pagos)))
const encontradas = computed(() => personas.value.filter((p) => !buscar.value.trim() || coincideTexto(`${p.dni} ${p.nombre} ${p.categorias.map(textoCategoria).join(' ')}`, buscar.value)))
const cargos = computed(() => {
  const pagos = (datos.value?.personas || []).flatMap((p) => p.pagos.filter((x) => idsPeriodo.value.includes(x.planilla_id)).map((x) => ({ ...x, dni: p.dni })))
  return [...new Set(pagos.map((x) => x.categoria))].sort(porCategoria).map((c) => {
    const suyos = pagos.filter((x) => x.categoria === c)
    return conMontos({ categoria: c, personas: new Set(suyos.map((x) => x.dni)).size }, suyos)
  })
})
const totalPeriodo = computed(() => sumaDe((datos.value?.personas || []).flatMap((p) => p.pagos), idsPeriodo.value))
const totalObra = computed(() => sumarMontos((datos.value?.planillas || []).map((p) => p.total)))
const sinRegistrar = computed(() => personas.value.filter((p) => !p.registrado).length)
const tarjetas = computed(() => [
  ...(periodo.value === 'todo' ? [] : columnas.value.map((c) => [`q${c.clave}`, c.titulo, c.ids.length ? sumaDe((datos.value?.personas || []).flatMap((p) => p.pagos), c.ids) : null])),
  ...(periodo.value === 'todo' ? [] : [['mes', `Total de ${mesTexto(periodo.value)}`, totalPeriodo.value]]),
  ['obra', 'Acumulado de la obra', totalObra.value],
])
/** Fila de total: la suma de lo que se ve. */
const pie = (filas) => ({ columns }) => columns.map((c, i) => (i === 0 ? 'Total' : c.columnKey === 'n' ? personas.value.length : c.columnKey === 'total' ? numeroS10(sumarMontos(filas.map((f) => f.total)))
  : c.columnKey === 'obra' ? numeroS10(sumarMontos(filas.map((f) => f.obra))) : c.columnKey?.startsWith('m:') ? numeroS10(sumarMontos(filas.map((f) => f.montos[c.columnKey.slice(2)]))) : ''))

onMounted(async () => {
  cargando.value = true
  try {
    proyectos.value = (await opcionesPlanilla(props.quien)).proyectos
    if (proyectos.value.length === 1) {
      proyectoId.value = proyectos.value[0].id
      await cargar()
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las obras.')
  } finally {
    cargando.value = false
  }
})
async function cargar() {
  const obra = proyectoId.value
  datos.value = null
  buscar.value = ''
  cargando.value = true
  try {
    const r = await verPlanillas(props.quien, obra)
    if (obra === proyectoId.value) poner(r)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la planilla.')
  } finally {
    cargando.value = false
  }
}
/** desde: la quincena recién subida; sin ella, el último mes. */
function poner(r, desde = null) {
  datos.value = r
  periodo.value = desde?.slice(0, 7) || meses.value.at(-1) || 'todo'
}
async function quitar(p) {
  try {
    await ElMessageBox.confirm(`Se quitará la planilla de la ${nombreQuincena(p.desde)} (S/ ${numeroS10(p.total)}). ¿Quitarla?`, 'Quitar planilla', { confirmButtonText: 'Quitar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  cargando.value = true
  try {
    poner(await quitarPlanilla(proyectoId.value, p.id))
    ElMessage.success('Planilla quitada.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo quitar. Vuelve a cargar la página.')
  } finally {
    cargando.value = false
  }
}
</script>

<template>
  <div v-loading="cargando" class="min-h-60">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Planilla quincenal</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Lo que le costó a la empresa cada trabajador de construcción civil. Montos en soles.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <el-select v-model="proyectoId" filterable placeholder="Elige la obra" class="!w-80 max-w-full" data-proyecto @change="cargar">
          <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
        </el-select>
        <el-button v-if="datos?.puede_subir" type="primary" :icon="Upload" data-boton="subir-planilla" @click="subir = true">Subir planilla</el-button>
      </div>
    </div>

    <template v-if="datos?.planillas.length">
      <div class="mb-4 flex flex-wrap items-stretch gap-3">
        <div v-for="[c, t, m] in tarjetas" :key="c" class="min-w-44 rounded-lg border border-gray-200 px-4 py-3 dark:border-gray-700">
          <div class="text-xs text-gray-500">{{ t }}</div>
          <div class="text-base font-semibold" :data-tarjeta="c">{{ m === null ? 'Sin planilla' : `S/ ${numeroS10(m)}` }}</div>
        </div>
      </div>
      <div class="mb-3 flex flex-wrap items-center gap-3">
        <el-select v-model="periodo" class="!w-52" aria-label="Periodo" data-periodo>
          <el-option v-for="m in [...meses].reverse()" :key="m" :value="m" :label="mesTexto(m)" />
          <el-option value="todo" label="Toda la obra" />
        </el-select>
        <el-radio-group v-model="vista" data-vista>
          <el-radio-button value="personas">Por persona ({{ personas.length }})</el-radio-button>
          <el-radio-button value="cargos">Por cargo</el-radio-button>
          <el-radio-button value="horas">Pagado contra horas</el-radio-button>
          <el-radio-button value="planillas">Planillas subidas ({{ datos.planillas.length }})</el-radio-button>
        </el-radio-group>
        <el-input v-if="vista === 'personas'" v-model="buscar" clearable :prefix-icon="Search" placeholder="Buscar DNI, nombre o cargo" class="!w-72" data-buscar />
      </div>
      <el-alert v-if="vista === 'personas' && sinRegistrar" class="!mb-3" type="warning" show-icon :closable="false" :title="`${sinRegistrar === 1 ? '1 persona no está' : `${sinRegistrar} personas no están`} en «Trabajadores de obra». Recursos Humanos debe registrarlas con su DNI para comparar lo pagado con su tareo.`" data-sin-registrar />

      <el-table v-if="vista === 'personas'" :key="`p-${periodo}`" :data="encontradas" row-key="dni" border size="small" max-height="65vh" show-summary :summary-method="pie(encontradas)" empty-text="Nadie coincide" data-personas>
        <el-table-column label="DNI" prop="dni" width="100" fixed />
        <el-table-column label="Apellidos y nombres" min-width="270" fixed><template #default="{ row }">{{ row.nombre }} <el-tag v-if="!row.registrado" size="small" type="warning">Sin registrar</el-tag></template></el-table-column>
        <el-table-column label="Categoría" width="120"><template #default="{ row }">{{ row.categorias.map(textoCategoria).join(', ') }}</template></el-table-column>
        <el-table-column v-for="c in columnas" :key="c.clave" :column-key="`m:${c.clave}`" :label="c.titulo" min-width="125" align="right"><template #default="{ row }">{{ row.montos[c.clave] === null ? '' : numeroS10(row.montos[c.clave]) }}</template></el-table-column>
        <el-table-column :label="periodo === 'todo' ? 'Total de la obra' : 'Total del mes'" column-key="total" min-width="125" align="right"><template #default="{ row }"><b>{{ numeroS10(row.total) }}</b></template></el-table-column>
        <el-table-column v-if="periodo !== 'todo'" label="Acumulado obra" column-key="obra" min-width="125" align="right"><template #default="{ row }">{{ numeroS10(row.obra) }}</template></el-table-column>
      </el-table>

      <el-table v-else-if="vista === 'cargos'" :key="`c-${periodo}`" :data="cargos" row-key="categoria" border size="small" show-summary :summary-method="pie(cargos)" data-cargos>
        <el-table-column label="Cargo" min-width="160"><template #default="{ row }">{{ textoCategoria(row.categoria) }}</template></el-table-column>
        <el-table-column label="Personas" prop="personas" column-key="n" width="100" align="right" />
        <el-table-column v-for="c in columnas" :key="c.clave" :column-key="`m:${c.clave}`" :label="c.titulo" min-width="130" align="right"><template #default="{ row }">{{ row.montos[c.clave] === null ? '' : numeroS10(row.montos[c.clave]) }}</template></el-table-column>
        <el-table-column label="Total" column-key="total" min-width="130" align="right"><template #default="{ row }"><b>{{ numeroS10(row.total) }}</b></template></el-table-column>
        <el-table-column label="% del total" width="110" align="right"><template #default="{ row }">{{ totalPeriodo ? `${numeroS10((row.total * 100) / totalPeriodo)} %` : '' }}</template></el-table-column>
      </el-table>

      <PagadoContraHoras v-else-if="vista === 'horas'" :key="versiones" :quien="quien" :proyecto-id="datos.proyecto.id" :periodo="periodo" />

      <el-table v-else :data="[...datos.planillas].reverse()" row-key="id" border size="small" data-planillas>
        <el-table-column label="Quincena" min-width="230"><template #default="{ row }">{{ nombreQuincena(row.desde) }}<div class="text-xs text-gray-500">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</div></template></el-table-column>
        <el-table-column label="Total" width="130" align="right"><template #default="{ row }"><b>{{ numeroS10(row.total) }}</b></template></el-table-column>
        <el-table-column label="Archivo" prop="archivo" min-width="200" show-overflow-tooltip />
        <el-table-column label="La subió" min-width="180"><template #default="{ row }">{{ row.subido_nombre }}<div class="text-xs text-gray-500">{{ new Date(row.subido_en).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' }) }}</div></template></el-table-column>
        <el-table-column v-if="datos.puede_subir" width="100" align="center"><template #default="{ row }"><el-button link type="danger" :icon="Delete" data-boton="quitar-planilla" @click="quitar(row)">Quitar</el-button></template></el-table-column>
      </el-table>
    </template>
    <el-empty v-else-if="datos" :description="datos.puede_subir ? 'Esta obra todavía no tiene planillas. Sube la primera desde tu Excel.' : 'Esta obra todavía no tiene planillas: las sube el administrador corporativo.'" data-sin-planillas />
    <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige una obra' : 'No tienes obras'" />

    <SubirPlanilla v-model="subir" :proyecto="proyecto" @guardado="poner" />
  </div>
</template>
