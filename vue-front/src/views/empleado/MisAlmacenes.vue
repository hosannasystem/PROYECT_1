<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Box, Location, Folder, FolderAdd } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { listarMisAlmacenes } from '@/api/misAlmacenes'

/**
 * Almacenes de los que el empleado es responsable (el gerente lo designa
 * en las pantallas de almacén). Por ahora solo se ven sus datos; los
 * ingresos, salidas y stock llegan con el módulo de almacén.
 */
const almacenes = ref([])
const cargando = ref(true)

const TIPO_ETIQUETA_ESTADO = { activo: 'success', suspendido: 'warning', cerrado: 'info' }

async function cargar() {
  cargando.value = true
  try {
    almacenes.value = (await listarMisAlmacenes()).data
  } catch (e) {
    almacenes.value = []
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar tus almacenes.')
  } finally {
    cargando.value = false
  }
}

function ubicacion(a) {
  const partes = [a.direccion, a.distrito, a.provincia, a.departamento].filter(Boolean)
  return partes.join(', ')
}

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Mis almacenes</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Almacenes que tienes a tu cargo. Pronto podrás registrar aquí sus ingresos, salidas y stock.
      </p>
    </div>

    <div v-loading="cargando" class="min-h-32">
      <div
        v-if="!cargando && !almacenes.length"
        class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-8 text-center"
      >
        <el-icon :size="36" class="text-gray-300"><Box /></el-icon>
        <p class="mt-2 font-medium">Todavía no tienes almacenes a tu cargo.</p>
        <p class="text-sm text-gray-500">Cuando el gerente te designe como responsable de un almacén, aparecerá aquí.</p>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-4">
        <article
          v-for="a in almacenes"
          :key="a.id"
          class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden flex flex-col"
        >
          <header class="px-4 py-3 bg-[#002060] text-white flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="text-xs text-white/70">{{ a.tipo_texto }}</div>
              <h3 class="font-semibold leading-tight">{{ a.nombre }}</h3>
            </div>
            <span class="shrink-0 font-mono text-sm bg-white/15 rounded-md px-2 py-0.5">{{ a.codigo }}</span>
          </header>

          <div class="p-4 space-y-3 text-sm flex-1">
            <div class="flex items-center gap-2">
              <el-tag :type="TIPO_ETIQUETA_ESTADO[a.estado] || 'info'" size="small">{{ a.estado_texto }}</el-tag>
              <span v-if="a.estado === 'suspendido'" class="text-xs text-amber-600">Almacén suspendido por el momento.</span>
            </div>

            <div v-if="a.proyecto" class="flex items-start gap-2">
              <el-icon class="mt-0.5 text-gray-400">
                <FolderAdd v-if="a.proyecto.es_adicional" />
                <Folder v-else />
              </el-icon>
              <div>
                <div><span class="font-medium">{{ a.proyecto.codigo }}</span> — {{ a.proyecto.nombre }}</div>
                <div class="text-xs text-gray-500">
                  <span v-if="a.proyecto.es_adicional">Adicional de {{ a.proyecto.padre_codigo }} · </span>
                  Proyecto {{ a.proyecto.estado_texto?.toLowerCase() }}
                </div>
              </div>
            </div>

            <div v-if="ubicacion(a)" class="flex items-start gap-2">
              <el-icon class="mt-0.5 text-gray-400"><Location /></el-icon>
              <div>
                <div>{{ ubicacion(a) }}</div>
                <div v-if="a.referencia" class="text-xs text-gray-500">Referencia: {{ a.referencia }}</div>
              </div>
            </div>

            <dl v-if="a.codigo_establecimiento || a.tipo_establecimiento || a.actividad_economica" class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
              <template v-if="a.codigo_establecimiento">
                <dt class="text-gray-500">Código SUNAT</dt>
                <dd>{{ a.codigo_establecimiento }}</dd>
              </template>
              <template v-if="a.tipo_establecimiento">
                <dt class="text-gray-500">Establecimiento</dt>
                <dd>{{ a.tipo_establecimiento }}</dd>
              </template>
              <template v-if="a.actividad_economica">
                <dt class="text-gray-500">Actividad</dt>
                <dd>{{ a.actividad_economica }}</dd>
              </template>
            </dl>
          </div>

          <footer class="px-4 py-2 border-t border-gray-100 dark:border-gray-800 text-xs text-gray-500">
            A tu cargo como {{ a.como }}
          </footer>
        </article>
      </div>
    </div>
  </EmpleadoLayout>
</template>
