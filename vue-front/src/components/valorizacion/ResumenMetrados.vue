<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Calendar, Delete, Search } from '@element-plus/icons-vue'
import FechasValorizacion from './FechasValorizacion.vue'
import { opcionesPresupuesto } from '@/api/presupuestos'
import { verMetrados, quitarValorizacion } from '@/api/valorizaciones'
import { nombreProyecto, numeroS10, claseNivel } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { textoCorte } from '@/utils/valorizacion'
import { coincideTexto } from '@/utils/texto'

/**
 * «Resumen de metrados»: una columna por valorización con lo ejecutado de cada
 * partida, su acumulado y su saldo. Se llena solo con los reportes diarios
 * aprobados; Control de proyecto abre cada valorización con sus fechas.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const proyectos = ref([])
const proyectoId = ref(null)
const datos = ref(null)
const cargando = ref(false)
const ocupado = ref(false)
const fechas = ref(false)
const editando = ref(null)
const mostrar = ref('avance') // avance | todas
const buscar = ref('')

const vals = computed(() => datos.value?.valorizaciones || [])
const ultima = computed(() => vals.value.at(-1))
const partidas = computed(() => (datos.value?.filas || []).filter((f) => !f.es_titulo))
const conAvance = computed(() => partidas.value.filter((f) => Number(f.acumulado) > 0))
const conExceso = computed(() => partidas.value.filter((f) => Number(f.exceso) > 0))
/** Las partidas que se piden, con los títulos que las contienen. */
const filas = computed(() => {
  const suyas = (mostrar.value === 'avance' ? conAvance.value : partidas.value).filter((f) => !buscar.value.trim() || coincideTexto(`${f.item} ${f.descripcion}`, buscar.value))
  const van = new Set()
  for (const f of suyas) {
    const partes = f.item.split('.')
    partes.forEach((_, i) => van.add(partes.slice(0, i + 1).join('.')))
  }
  const ids = new Set(suyas.map((f) => f.id))
  return (datos.value?.filas || []).filter((f) => (f.es_titulo ? van.has(f.item) : ids.has(f.id)))
})
const rango = (dias) => (dias.length === 1 ? `del ${fechaCorta(dias[0])}` : `entre el ${fechaCorta(dias[0])} y el ${fechaCorta(dias.at(-1))}`)
const reportes = (dias) => `${dias.length} ${dias.length === 1 ? 'reporte diario aprobado' : 'reportes diarios aprobados'}`
const avisos = computed(() => [
  datos.value.antes.length && `Hay ${reportes(datos.value.antes)} ${rango(datos.value.antes)}, antes de la valorización 1: no ${datos.value.antes.length === 1 ? 'entra' : 'entran'} en ninguna.`,
  vals.value.length && datos.value.despues.length && `Hay ${reportes(datos.value.despues)} ${rango(datos.value.despues)}, después del último cierre: ${datos.value.despues.length === 1 ? 'entrará' : 'entrarán'} al abrir la valorización ${vals.value.length + 1}.`,
  ...vals.value.filter((v) => v.pendientes).map((v) => `Valorización ${v.numero}: ${v.pendientes === 1 ? 'falta aprobar 1 reporte diario' : `faltan aprobar ${v.pendientes} reportes diarios`} de esas fechas. Mientras tanto no se ${v.pendientes === 1 ? 'suma' : 'suman'}.`),
].filter(Boolean))

onMounted(async () => {
  cargando.value = true
  try {
    proyectos.value = (await opcionesPresupuesto(props.quien)).proyectos
    const conPresupuesto = proyectos.value.filter((p) => p.conforme)
    if (proyectos.value.length === 1 || conPresupuesto.length === 1) {
      proyectoId.value = (conPresupuesto[0] || proyectos.value[0]).id
      await cargar()
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las obras.')
  } finally {
    cargando.value = false
  }
})
async function cargar() {
  const id = proyectoId.value
  cargando.value = true
  datos.value = null
  buscar.value = ''
  try {
    const r = await verMetrados(props.quien, id)
    if (id === proyectoId.value) datos.value = r
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el resumen de metrados.')
  } finally {
    cargando.value = false
  }
}
function abrir(v = null) {
  editando.value = v
  fechas.value = true
}
async function quitar() {
  const v = ultima.value
  try {
    await ElMessageBox.confirm(`Se quita la columna de la valorización ${v.numero}. Los reportes diarios no se borran. ¿Continuar?`, `Quitar valorización ${v.numero}`, { confirmButtonText: 'Quitar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  ocupado.value = true
  try {
    datos.value = await quitarValorizacion(proyectoId.value, v.id)
    ElMessage.success(`Valorización ${v.numero} quitada.`)
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo quitar.')
  } finally {
    ocupado.value = false
  }
}
</script>

<template>
  <div v-loading="cargando" class="min-h-60">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Resumen de metrados</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Lo ejecutado de cada partida en cada valorización, según los reportes diarios aprobados.</p>
      </div>
      <el-select v-model="proyectoId" filterable placeholder="Elige la obra" class="!w-96 max-w-full" data-proyecto @change="cargar">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="nombreProyecto(p)" />
      </el-select>
    </div>

    <template v-if="datos">
      <el-alert v-if="!datos.presupuesto_conforme" class="!mb-3" type="warning" show-icon :closable="false" title="El presupuesto de esta obra no está conforme: las valorizaciones se abren después." data-sin-presupuesto />
      <div v-if="datos.puede_editar" class="mb-3 flex flex-wrap items-center gap-2">
        <el-button type="primary" :icon="Plus" data-boton="abrir-valorizacion" @click="abrir()">Abrir valorización {{ vals.length + 1 }}</el-button>
        <el-button v-if="ultima" :icon="Calendar" data-boton="cambiar-fechas" @click="abrir(ultima)">Cambiar fechas de la {{ ultima.numero }}</el-button>
        <el-button v-if="ultima" type="danger" plain :icon="Delete" :loading="ocupado" data-boton="quitar-valorizacion" @click="quitar">Quitar la {{ ultima.numero }}</el-button>
      </div>
      <template v-if="vals.length">
        <el-alert v-if="avisos.length" class="!mb-3" type="warning" show-icon :closable="false" data-avisos-metrados>
          <template #title><div v-for="a in avisos" :key="a">{{ a }}</div></template>
        </el-alert>
        <p v-if="conExceso.length" class="mb-3 text-sm text-amber-600 dark:text-amber-400" data-aviso-exceso>Se valoriza hasta el metrado base. Pasaron: {{ conExceso.map((f) => f.item).join(', ') }}. Lo que pasa está en la columna «Exceso», para cobrarlo como adicional.</p>
        <div class="mb-2 flex flex-wrap items-center gap-3">
          <el-radio-group v-model="mostrar" data-mostrar>
            <el-radio-button value="avance">Con avance ({{ conAvance.length }})</el-radio-button>
            <el-radio-button value="todas">Todas ({{ partidas.length }})</el-radio-button>
          </el-radio-group>
          <el-input v-model="buscar" clearable :prefix-icon="Search" placeholder="Buscar ítem o partida" class="!w-72" data-buscar-metrado />
        </div>
        <el-table :data="filas" row-key="id" border size="small" max-height="68vh" :empty-text="buscar.trim() ? 'Ninguna partida coincide' : 'Todavía no hay metrados aprobados en estas fechas'" data-cuadro-metrados>
          <el-table-column label="Ítem" width="100" fixed><template #default="{ row }"><span :class="claseNivel(row.es_titulo ? row.nivel : 9)">{{ row.item }}</span></template></el-table-column>
          <el-table-column label="Descripción" min-width="260" fixed show-overflow-tooltip><template #default="{ row }"><span :class="[claseNivel(row.es_titulo ? row.nivel : 9), row.es_titulo ? 'font-semibold' : '']">{{ row.descripcion }}</span></template></el-table-column>
          <el-table-column label="Und." prop="unidad" width="60" />
          <el-table-column label="Metrado base" width="100" align="right"><template #default="{ row }">{{ row.es_titulo ? '' : numeroS10(row.metrado, 4) }}</template></el-table-column>
          <el-table-column v-for="v in vals" :key="v.id" width="185" align="right">
            <template #header>
              <div class="text-center leading-tight" :data-columna-val="v.numero">
                <div>Valorización {{ v.numero }}</div>
                <div class="font-normal">{{ fechaCorta(v.desde) }} al {{ fechaCorta(v.hasta) }}</div>
                <div class="font-normal text-gray-400">{{ textoCorte(v) }} · {{ v.aprobados }} {{ v.aprobados === 1 ? 'reporte' : 'reportes' }}</div>
              </div>
            </template>
            <template #default="{ row }">{{ row.ejecutado?.[v.numero] ? numeroS10(row.ejecutado[v.numero], 4) : '' }}</template>
          </el-table-column>
          <el-table-column label="Acumulado" width="105" align="right"><template #default="{ row }"><b v-if="!row.es_titulo">{{ numeroS10(row.acumulado, 4) }}</b></template></el-table-column>
          <el-table-column label="Saldo" width="105" align="right"><template #default="{ row }">{{ row.es_titulo ? '' : numeroS10(row.saldo, 4) }}</template></el-table-column>
          <el-table-column v-if="conExceso.length" label="Exceso" width="100" align="right"><template #default="{ row }"><b v-if="Number(row.exceso) > 0" class="text-amber-600 dark:text-amber-400" :data-exceso="row.item">{{ numeroS10(row.exceso, 4) }}</b></template></el-table-column>
        </el-table>
      </template>
      <el-empty v-else-if="datos.presupuesto_conforme" :description="datos.puede_editar ? 'Abre la valorización 1 y elige sus fechas: el cuadro se llena solo.' : 'Control de proyecto todavía no abre ninguna valorización.'">
        <p v-if="datos.despues.length" class="text-sm text-gray-500" data-reportes-listos>Ya hay {{ reportes(datos.despues) }} {{ rango(datos.despues) }}.</p>
      </el-empty>
      <FechasValorizacion v-model="fechas" :datos="datos" :editar="editando" @guardado="(r) => (datos = r)" />
    </template>
    <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige una obra' : 'No tienes obras con presupuesto'" />
  </div>
</template>
