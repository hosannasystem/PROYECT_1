<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Plus } from '@element-plus/icons-vue'
import { listarCorporativos } from '@/api/presupuestosCorporativos'
import { useAuthStore } from '@/stores/AuthStore'
import { useRolesPendientes } from '@/composables/useRolesPendientes'
import { fechaHora } from '@/utils/requerimiento'
import { soles, TIPO_ESTADO } from '@/utils/presupuestoCorporativo'
import EditorCorporativo from './EditorCorporativo.vue'

/** «Presupuestos corporativos»: los pequeños de la oficina central, como adecuar una oficina. */
const datos = ref(null)
const cargando = ref(true)
const visible = ref(false)
const elegido = ref(null) // id, o null = nuevo

const authStore = useAuthStore()
const { refrescarCorporativos } = useRolesPendientes()

async function cargar() {
  cargando.value = true
  try {
    datos.value = await listarCorporativos()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los presupuestos.')
  } finally {
    cargando.value = false
  }
}
function numeroDelMenu() {
  if (authStore.actor === 'staff') refrescarCorporativos()
  else authStore.fetchUser().catch(() => {})
}
function abrir(id) {
  elegido.value = id
  visible.value = true
}
function trasCambio() {
  cargar()
  numeroDelMenu()
}
onMounted(() => {
  cargar()
  numeroDelMenu()
})
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Presupuestos corporativos</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Presupuestos pequeños de la oficina central, como adecuar una oficina. Los precios llevan IGV.</p>
      </div>
      <el-button v-if="datos?.crea" type="primary" :icon="Plus" data-nuevo @click="abrir(null)">Crear presupuesto</el-button>
    </div>

    <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="datos?.data || []" row-key="id" size="small" border class="tabla-excel" :empty-text="cargando ? ' ' : 'Todavía no hay presupuestos corporativos.'">
        <el-table-column label="CÓDIGO" prop="codigo" width="90"><template #default="{ row }"><b>{{ row.codigo }}</b></template></el-table-column>
        <el-table-column label="NOMBRE DE GASTOS" min-width="170"><template #default="{ row }">{{ row.nombre }}<div v-if="row.estado === 'borrador' && row.observacion" class="text-[11px] leading-tight text-red-600">Por corregir: {{ row.observacion }}</div></template></el-table-column>
        <el-table-column label="PRESUPUESTADO" width="120" align="right"><template #default="{ row }">{{ soles(row.total) }}</template></el-table-column>
        <el-table-column label="GASTADO" width="115" align="right"><template #default="{ row }"><span :data-gastado-de="row.codigo">{{ soles(row.control.gastado) }}</span></template></el-table-column>
        <el-table-column label="EN TRÁMITE" width="115" align="right"><template #default="{ row }">{{ soles(row.control.en_tramite) }}</template></el-table-column>
        <el-table-column label="SALDO" width="120" align="right"><template #default="{ row }"><b :class="{ 'text-red-600': row.control.saldo < 0 }" :data-saldo-de="row.codigo">{{ soles(row.control.saldo) }}</b></template></el-table-column>
        <el-table-column label="ELABORADO POR" min-width="140"><template #default="{ row }"><div class="leading-tight">{{ row.creado_nombre }}</div><div class="text-[11px] text-gray-500">{{ row.creado_cargo }} · {{ fechaHora(row.created_at).fecha }}</div></template></el-table-column>
        <el-table-column label="ESTADO" width="130" align="center"><template #default="{ row }"><el-tag size="small" :type="TIPO_ESTADO[row.estado]" :data-estado-de="row.codigo">{{ row.estado_texto }}</el-tag><div v-if="row.aprobado_en" class="mt-0.5 text-[11px] leading-tight text-gray-500">{{ row.aprobado_nombre }} · {{ fechaHora(row.aprobado_en).fecha }}</div></template></el-table-column>
        <el-table-column label="" width="70" fixed="right" align="center"><template #default="{ row }"><el-link type="primary" class="!text-xs" :data-abrir="row.codigo" @click="abrir(row.id)">Abrir</el-link></template></el-table-column>
      </el-table>
    </section>

    <EditorCorporativo v-if="datos" v-model="visible" :id="elegido" :unidades="datos.unidades" @cambio="trasCambio" />
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) { background-color: #002060 !important; color: #fff; font-weight: 600; font-size: 11px; line-height: 1.2; }
</style>
