<script setup>
import { ref, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Plus, Search, View, EditPen } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesVales, listarVales } from '@/api/valesSalida'
import { fechaCorta } from '@/utils/requerimiento'
import { ESTADO_TIPO } from '@/utils/vale'

/**
 * «Vales de salida» del área: los vales que pidió su área en su proyecto
 * (los ve toda el área). Desde aquí se crea uno nuevo o se abre uno.
 */
const router = useRouter()
const filas = ref([])
const estados = ref([])
const estado = ref('')
const buscar = ref('')
const cargando = ref(false)
const puedePedir = ref(true)

async function cargar() {
  cargando.value = true
  try {
    filas.value = (await listarVales({ estado: estado.value || undefined, buscar: buscar.value.trim() || undefined })).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}
let espera
watch(estado, cargar)
watch(buscar, () => {
  clearTimeout(espera)
  espera = setTimeout(cargar, 350)
})

const abrir = (v) => router.push({ name: 'empleado-vale-salida', params: { id: v.id } })

onMounted(async () => {
  try {
    const op = await opcionesVales()
    estados.value = op.estados
    puedePedir.value = op.lugares.length > 0
  } catch {
    /* la lista igual se muestra */
  }
  cargar()
})
</script>

<template>
  <EmpleadoLayout>
    <div class="flex flex-wrap items-center gap-3 mb-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Vales de salida</h2>
        <p class="text-sm text-gray-500">Pide al almacén de tu obra el material que hay en stock. El almacenero solo verifica y entrega.</p>
      </div>
      <div class="flex-1" />
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar número o nombre" style="width: 220px" />
      <el-select v-model="estado" clearable placeholder="Todos los estados" style="width: 190px" data-filtro-estado>
        <el-option v-for="e in estados" :key="e.valor" :label="e.texto" :value="e.valor" />
      </el-select>
      <el-button v-if="puedePedir" type="primary" :icon="Plus" data-boton="nuevo-vale" @click="router.push({ name: 'empleado-vale-salida-nuevo' })">Nuevo vale</el-button>
    </div>

    <el-table v-loading="cargando" :data="filas" border stripe size="small" empty-text="Tu área todavía no tiene vales." data-tabla="vales">
      <el-table-column label="Número" width="110">
        <template #default="{ row }">
          <strong :data-numero="row.numero || 'borrador'">{{ row.numero || '—' }}</strong>
          <div v-if="row.tipo === 'retornable'"><el-tag size="small" type="warning" effect="plain">Retornable</el-tag></div>
        </template>
      </el-table-column>
      <el-table-column label="Fecha" width="100">
        <template #default="{ row }">{{ fechaCorta(row.solicitado_en || row.actualizado_en) }}</template>
      </el-table-column>
      <el-table-column label="Área · obra" min-width="150">
        <template #default="{ row }">{{ row.area }} · {{ row.proyecto }}</template>
      </el-table-column>
      <el-table-column label="Almacén" prop="almacen" width="100" />
      <el-table-column label="Solicitante" min-width="170">
        <template #default="{ row }">
          {{ row.solicitante_nombre }}
          <div v-if="row.digitado_por_nombre" class="text-xs text-gray-500">Digitado por: {{ row.digitado_por_nombre }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Ítems" prop="items_count" width="70" align="center" />
      <el-table-column label="Estado" width="170">
        <template #default="{ row }"><el-tag :type="ESTADO_TIPO[row.estado]" size="small" :data-estado="row.estado">{{ row.estado_texto }}</el-tag></template>
      </el-table-column>
      <el-table-column label="" width="110" align="center">
        <template #default="{ row }">
          <el-button size="small" :type="row.estado === 'borrador' ? 'primary' : 'default'" :icon="row.estado === 'borrador' ? EditPen : View" :data-abrir="row.id" @click="abrir(row)">
            {{ row.estado === 'borrador' ? 'Abrir' : 'Ver' }}
          </el-button>
        </template>
      </el-table-column>
    </el-table>
  </EmpleadoLayout>
</template>
