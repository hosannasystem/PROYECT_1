<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, EditPen, Delete, View } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { listarGuardados, borrarGuardado } from '@/api/misRequerimientos'
import { fechaCorta } from '@/utils/requerimiento'

/**
 * Requerimientos GUARDADOS por un DIGITADOR.
 * - «Mis guardados»: lo que guardó el digitador (lo corrige o lo borra
 *   mientras siga por revisar; ve si el jefe lo envió o lo descartó).
 * - «Por revisar»: lo que guardaron los digitadores del área del jefe; él lo
 *   abre, corrige y envía (o lo descarta).
 */
const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const perfil = computed(() => authStore.empleado || {})
const vistas = computed(() => [
  ...(perfil.value.es_digitador ? [{ valor: 'mios', texto: 'Mis guardados' }] : []),
  ...(perfil.value.revisa_digitadores ? [{ valor: 'revisar', texto: 'Por revisar (de mis digitadores)' }] : []),
])
const vista = ref('')
const estado = ref('')
const filas = ref([])
const estados = ref([])
const porRevisar = ref(0)
const cargando = ref(false)

const TIPO_ESTADO = { borrador: 'warning', enviado: 'success', descartado: 'info' }

async function cargar() {
  if (!vista.value) return
  cargando.value = true
  try {
    const r = await listarGuardados(vista.value, estado.value)
    filas.value = r.data
    estados.value = r.estados
    porRevisar.value = r.por_revisar
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}
watch([vista, estado], () => {
  router.replace({ query: { vista: vista.value } })
  cargar()
})

const abrir = (f) => router.push({ name: 'empleado-nuevo-requerimiento', query: { guardado: f.id } })

async function borrar(f) {
  try {
    await ElMessageBox.confirm('¿Borrar este requerimiento guardado? No se podrá recuperar.', 'Borrar', { confirmButtonText: 'Borrar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  try {
    await borrarGuardado(f.id)
    ElMessage.success('Borrado.')
    cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo borrar.')
  }
}

const lugarTexto = (f) => (f.proyecto ? `${f.area} · ${f.proyecto.codigo}` : `${f.area} · Corporativo`)

onMounted(() => {
  const pedida = vistas.value.find((v) => v.valor === route.query.vista)
  vista.value = (pedida || vistas.value[0])?.valor || ''
})
</script>

<template>
  <EmpleadoLayout>
    <div class="flex flex-wrap items-center gap-3 mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Requerimientos guardados</h2>
      <el-radio-group v-if="vistas.length > 1" v-model="vista" size="small">
        <el-radio-button v-for="v in vistas" :key="v.valor" :value="v.valor" :data-vista="v.valor">{{ v.texto }}</el-radio-button>
      </el-radio-group>
      <el-tag v-if="perfil.revisa_digitadores && porRevisar" type="warning" data-por-revisar>{{ porRevisar }} por revisar</el-tag>
      <div class="flex-1" />
      <el-select v-model="estado" clearable placeholder="Todos los estados" style="width: 180px">
        <el-option v-for="e in estados" :key="e.valor" :label="e.texto" :value="e.valor" />
      </el-select>
      <el-button v-if="vista === 'mios'" type="primary" :icon="Plus" @click="router.push({ name: 'empleado-nuevo-requerimiento' })">Nuevo</el-button>
    </div>

    <el-alert v-if="vista === 'mios'" type="info" show-icon :closable="false" class="mb-3"
      title="Eres DIGITADOR: lo que guardas lo revisa y lo envía el jefe de tu área. Mientras esté «Por revisar» puedes corregirlo o borrarlo." />
    <el-alert v-else-if="vista === 'revisar'" type="info" show-icon :closable="false" class="mb-3"
      title="Requerimientos que guardaron los digitadores de tu área. Ábrelos para revisarlos y enviarlos, o descartarlos con un motivo." />

    <el-table v-loading="cargando" :data="filas" border stripe size="small" empty-text="No hay requerimientos guardados." data-tabla="guardados">
      <el-table-column label="Guardado" width="100">
        <template #default="{ row }">{{ fechaCorta(row.actualizado_en) }}</template>
      </el-table-column>
      <el-table-column v-if="vista === 'revisar'" label="Digitado por" prop="empleado_nombre" min-width="160" />
      <el-table-column label="Lugar" min-width="160">
        <template #default="{ row }">{{ lugarTexto(row) }}</template>
      </el-table-column>
      <el-table-column label="Tipo" min-width="130">
        <template #default="{ row }">{{ row.tipo || '—' }}</template>
      </el-table-column>
      <el-table-column label="Ítems" prop="items_count" width="70" align="center" />
      <el-table-column label="Estado" min-width="220">
        <template #default="{ row }">
          <el-tag :type="TIPO_ESTADO[row.estado]" size="small" :data-estado="row.estado">{{ row.estado_texto }}</el-tag>
          <div v-if="row.estado === 'enviado'" class="text-xs text-gray-500 mt-1">
            {{ row.revisado_nombre }} lo envió: <strong>{{ row.requerimiento?.numero }}</strong>
          </div>
          <div v-else-if="row.estado === 'descartado'" class="text-xs text-gray-500 mt-1">
            {{ row.revisado_nombre }}: {{ row.motivo_descarte }}
          </div>
        </template>
      </el-table-column>
      <el-table-column label="" width="190" align="center">
        <template #default="{ row }">
          <template v-if="row.estado === 'borrador'">
            <el-button size="small" type="primary" :icon="EditPen" :data-abrir="row.id" @click="abrir(row)">{{ vista === 'revisar' ? 'Revisar' : 'Corregir' }}</el-button>
            <el-button v-if="vista === 'mios'" size="small" type="danger" plain :icon="Delete" :data-borrar="row.id" @click="borrar(row)" />
          </template>
          <el-button v-else size="small" :icon="View" @click="abrir(row)">Ver</el-button>
        </template>
      </el-table-column>
    </el-table>
  </EmpleadoLayout>
</template>
