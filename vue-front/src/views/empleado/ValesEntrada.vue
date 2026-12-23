<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Plus, Search, View, EditPen } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesEntrada, listarEntradas } from '@/api/valesEntrada'
import { fechaCorta } from '@/utils/requerimiento'
import { ESTADO_ENTRADA_TIPO } from '@/utils/vale'

/**
 * «Vales de entrada» del área: devoluciones al almacén de lo que salió con
 * un vale de salida RETORNABLE (los ve toda el área). Desde aquí se crea
 * uno nuevo o se abre uno.
 */
const router = useRouter()
const filas = ref([])
const estados = ref([])
const lugares = ref([])
const estado = ref('')
const buscar = ref('')
const cargando = ref(false)
const hayPorDevolver = computed(() => lugares.value.some((l) => l.salidas.length))

async function cargar() {
  cargando.value = true
  try {
    filas.value = (await listarEntradas({ estado: estado.value || undefined, buscar: buscar.value.trim() || undefined })).data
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

const abrir = (v) => router.push({ name: 'empleado-vale-entrada', params: { id: v.id } })

onMounted(async () => {
  try {
    const op = await opcionesEntrada()
    estados.value = op.estados
    lugares.value = op.lugares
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
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Vales de entrada</h2>
        <p class="text-sm text-gray-500">Devuelve al almacén las herramientas que salieron con un vale de salida retornable, todo o una parte, por responsable.</p>
      </div>
      <div class="flex-1" />
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="N.° del vale de entrada o de salida" style="width: 240px" />
      <el-select v-model="estado" clearable placeholder="Todos los estados" style="width: 190px" data-filtro-estado>
        <el-option v-for="e in estados" :key="e.valor" :label="e.texto" :value="e.valor" />
      </el-select>
      <el-tooltip :disabled="hayPorDevolver" content="Tu área no tiene herramientas por devolver (vales de salida retornables ya entregados)." placement="bottom">
        <span>
          <el-button type="primary" :icon="Plus" :disabled="!hayPorDevolver" data-boton="nuevo-vale-entrada" @click="router.push({ name: 'empleado-vale-entrada-nuevo' })">Nuevo vale de entrada</el-button>
        </span>
      </el-tooltip>
    </div>

    <el-table v-loading="cargando" :data="filas" border stripe size="small" empty-text="Tu área todavía no tiene vales de entrada." data-tabla="vales-entrada">
      <el-table-column label="Número" width="115">
        <template #default="{ row }">
          <strong :data-numero="row.numero || 'borrador'">{{ row.numero || '—' }}</strong>
          <div v-if="row.tipo_texto"><el-tag size="small" :type="row.tipo === 'total' ? 'success' : 'warning'" effect="plain">{{ row.tipo_texto }}</el-tag></div>
        </template>
      </el-table-column>
      <el-table-column label="Fecha" width="100">
        <template #default="{ row }">{{ fechaCorta(row.solicitado_en || row.actualizado_en) }}</template>
      </el-table-column>
      <el-table-column label="Vale de salida" width="120" prop="vale_salida" />
      <el-table-column label="Área · obra" min-width="150">
        <template #default="{ row }">{{ row.area }} · {{ row.proyecto }}</template>
      </el-table-column>
      <el-table-column label="Almacén" prop="almacen" width="90" />
      <el-table-column label="Solicitante" min-width="170">
        <template #default="{ row }">
          {{ row.solicitante_nombre }}
          <div v-if="row.digitado_por_nombre" class="text-xs text-gray-500">Digitado por: {{ row.digitado_por_nombre }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Filas" prop="items_count" width="60" align="center" />
      <el-table-column label="Estado" width="150">
        <template #default="{ row }">
          <el-tag :type="ESTADO_ENTRADA_TIPO[row.estado]" size="small" :data-estado="row.estado">{{ row.estado_texto }}</el-tag>
          <div v-if="row.recibido_nombre" class="text-xs text-gray-500">Recibió: {{ row.recibido_nombre }}</div>
        </template>
      </el-table-column>
      <el-table-column label="" width="100" align="center">
        <template #default="{ row }">
          <el-button size="small" :type="row.estado === 'borrador' ? 'primary' : 'default'" :icon="row.estado === 'borrador' ? EditPen : View" :data-abrir="row.id" @click="abrir(row)">
            {{ row.estado === 'borrador' ? 'Abrir' : 'Ver' }}
          </el-button>
        </template>
      </el-table-column>
    </el-table>
  </EmpleadoLayout>
</template>
