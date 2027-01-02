<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus } from '@element-plus/icons-vue'
import { opcionesPersonal, listarPersonal, verPersonal, aprobarPersonal, rechazarPersonal, anularPersonal, pdfPersonal } from '@/api/requerimientosPersonal'
import { fechaCorta, ESTADO_TIPO } from '@/utils/requerimiento'
import { abrirPdf } from '@/utils/abrirPdf'
import { useAuthStore } from '@/stores/AuthStore'
import { useRolesPendientes } from '@/composables/useRolesPendientes'
import FormRequerimientoPersonal from './FormRequerimientoPersonal.vue'
import VerRequerimientoPersonal from './VerRequerimientoPersonal.vue'

/** «Requerimientos de personal»: pedir, ver, y (el gerente) aprobar o rechazar. */
const opciones = ref(null)
const lista = ref(null)
const estado = ref(null)
const cargando = ref(true)
const formVisible = ref(false)
const verVisible = ref(false)
const abierto = ref(null)
const trabajando = ref(false)

const authStore = useAuthStore()
const { refrescarPersonal } = useRolesPendientes()
const numeroDelMenu = () => (authStore.actor === 'staff' ? refrescarPersonal() : authStore.fetchUser().catch(() => {}))
const errorDe = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro
const pide = computed(() => !!opciones.value?.lugares.length)
const personas = (r) => r.items.reduce((s, i) => s + i.cantidad, 0)
const inicio = (r) => r.items.map((i) => i.fecha_inicio).sort()[0]

let pedido = 0
async function cargar(pagina = 1) {
  const n = ++pedido
  cargando.value = true
  try {
    const r = await listarPersonal({ estado: estado.value || undefined, page: pagina })
    if (n === pedido) lista.value = r
  } catch (e) {
    if (n === pedido) ElMessage.error(errorDe(e, 'No se pudieron cargar los requerimientos.'))
  } finally {
    if (n === pedido) cargando.value = false
  }
}
function trasCambio(data) {
  abierto.value = data
  cargar(lista.value?.current_page || 1)
  numeroDelMenu()
}
async function ver(row) {
  try {
    abierto.value = (await verPersonal(row.id)).data
    verVisible.value = true
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir.'))
  }
}
async function hacer(accion, mensaje) {
  trabajando.value = true
  try {
    trasCambio((await accion()).data)
    ElMessage.success(mensaje)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
    if (e?.response?.status === 409) ver(abierto.value)
  } finally {
    trabajando.value = false
  }
}
async function pedirMotivo(titulo, texto, boton) {
  try {
    return (await ElMessageBox.prompt(texto, titulo, {
      confirmButtonText: boton, cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => (!(v || '').trim() ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value.trim()
  } catch { return null }
}
async function aprobar() {
  const r = abierto.value
  try {
    await ElMessageBox.confirm(`${r.numero}: ${personas(r)} ${personas(r) === 1 ? 'persona' : 'personas'} para ${r.proyecto?.codigo || 'la oficina central'}.`, '¿Aprobar este requerimiento?', { confirmButtonText: 'Aprobar', cancelButtonText: 'Cancelar', type: 'info' })
  } catch { return }
  hacer(() => aprobarPersonal(r.id), `Requerimiento ${r.numero} aprobado.`)
}
async function rechazar() {
  const r = abierto.value
  const motivo = await pedirMotivo('Rechazar requerimiento', `¿Por qué rechazas el ${r.numero}?`, 'Rechazar')
  if (motivo) hacer(() => rechazarPersonal(r.id, motivo), `Requerimiento ${r.numero} rechazado.`)
}
async function anular() {
  const r = abierto.value
  const motivo = await pedirMotivo('Anular requerimiento', `¿Por qué anulas el ${r.numero}?`, 'Anular')
  if (motivo) hacer(() => anularPersonal(r.id, motivo), `Requerimiento ${r.numero} anulado.`)
}
async function verPdf(r) {
  try {
    await abrirPdf(() => pdfPersonal(r.id), `requerimiento-personal-${r.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF. Inténtalo otra vez.')
  }
}

onMounted(async () => {
  cargar()
  numeroDelMenu()
  try {
    opciones.value = await opcionesPersonal()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar las opciones.'))
  }
})
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Requerimientos de personal</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">El personal que necesita cada obra o la oficina central. Los aprueba el gerente general.</p>
      </div>
      <el-button v-if="pide" type="primary" :icon="Plus" data-nuevo @click="formVisible = true">Nuevo requerimiento</el-button>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-select v-model="estado" clearable placeholder="Todos los estados" class="!w-60" data-filtro-estado @change="cargar()">
        <el-option v-for="e in opciones?.estados || []" :key="e.valor" :value="e.valor" :label="e.texto" />
      </el-select>
      <span v-if="lista" class="text-sm text-gray-500" data-cuantos>{{ lista.total }} {{ lista.total === 1 ? 'requerimiento' : 'requerimientos' }}</span>
    </div>

    <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="lista?.data || []" row-key="id" size="small" border class="tabla-excel" :empty-text="cargando ? ' ' : estado ? 'Ninguno en ese estado.' : 'Todavía no hay requerimientos de personal.'" data-tabla>
        <el-table-column label="NÚMERO" width="122"><template #default="{ row }"><b>{{ row.numero }}</b><div class="text-[11px] text-gray-500">{{ fechaCorta(row.fecha) }}</div></template></el-table-column>
        <el-table-column label="PARA" min-width="120"><template #default="{ row }"><span :title="row.proyecto?.nombre">{{ row.proyecto?.codigo || 'CORPORATIVO' }}</span></template></el-table-column>
        <el-table-column label="SOLICITADO POR" min-width="160"><template #default="{ row }"><div class="leading-tight">{{ row.solicitante_nombre }}</div><div class="text-[11px] text-gray-500">{{ row.area_nombre }}</div></template></el-table-column>
        <el-table-column label="PERSONAL PEDIDO" min-width="200"><template #default="{ row }"><div v-for="i in row.items" :key="i.id" class="leading-tight"><b>{{ i.cantidad }}</b> {{ i.cargo }}</div></template></el-table-column>
        <el-table-column label="TOTAL" width="66" align="center"><template #default="{ row }">{{ personas(row) }}</template></el-table-column>
        <el-table-column label="INICIA DESDE" width="100" align="center"><template #default="{ row }">{{ fechaCorta(inicio(row)) }}</template></el-table-column>
        <el-table-column label="ESTADO" width="178" align="center"><template #default="{ row }"><el-tag size="small" :type="ESTADO_TIPO[row.estado]" :data-estado-de="row.numero">{{ row.estado_texto }}</el-tag></template></el-table-column>
        <el-table-column label="" width="92" align="center"><template #default="{ row }"><el-link type="primary" class="!text-xs" :data-ver="row.numero" @click="ver(row)">Ver</el-link><el-link type="primary" class="!ml-3 !text-xs" :data-pdf="row.numero" @click="verPdf(row)">PDF</el-link></template></el-table-column>
      </el-table>
      <div v-if="(lista?.total || 0) > (lista?.per_page || 20)" class="flex justify-end px-4 py-3"><el-pagination :current-page="lista.current_page" :page-size="lista.per_page" :total="lista.total" layout="total, prev, pager, next" @current-change="cargar" /></div>
    </section>

    <FormRequerimientoPersonal v-if="opciones" v-model="formVisible" :opciones="opciones" @guardado="cargar(), numeroDelMenu()" />

    <el-dialog v-model="verVisible" width="1000px" class="max-w-[96vw]" top="4vh" data-ver-personal>
      <VerRequerimientoPersonal v-if="abierto" :req="abierto" />
      <template v-if="abierto" #footer>
        <el-button v-if="abierto.puedo_anular" type="danger" plain :disabled="trabajando" data-anular @click="anular">Anular</el-button>
        <el-button data-ver-pdf @click="verPdf(abierto)">Ver PDF</el-button>
        <template v-if="abierto.puedo_decidir">
          <el-button type="danger" :disabled="trabajando" data-rechazar @click="rechazar">Rechazar</el-button>
          <el-button type="success" :disabled="trabajando" data-aprobar @click="aprobar">Aprobar</el-button>
        </template>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) { background-color: #002060 !important; color: #fff; font-weight: 600; font-size: 11px; line-height: 1.2; }
</style>
