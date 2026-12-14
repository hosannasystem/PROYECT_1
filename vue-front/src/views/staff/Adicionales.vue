<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaProyectos from '@/components/TablaProyectos.vue'
import { listarProyectos } from '@/api/proyectos'

/**
 * Adicionales de proyecto: se elige el proyecto principal y debajo se
 * cargan sus adicionales con la misma tabla tipo Excel de Proyectos.
 * El proyecto elegido queda en la dirección (?proyecto=ID), así se puede
 * llegar directo desde la columna «Adicionales» de la pantalla Proyectos.
 */
const route = useRoute()
const router = useRouter()

const proyectos = ref([])
const cargando = ref(true)
const proyectoId = ref(null)
const tabla = ref(null)

const proyecto = computed(() => proyectos.value.find((p) => p.id === proyectoId.value) || null)

async function elegirProyecto(id) {
  if (id === proyectoId.value) return
  if (tabla.value?.hayCambios) {
    try {
      await ElMessageBox.confirm(
        'Tienes cambios sin guardar en los adicionales de este proyecto. ¿Cambiar de proyecto de todas formas?',
        'Cambios sin guardar',
        { confirmButtonText: 'Cambiar sin guardar', cancelButtonText: 'Quedarme', type: 'warning' }
      )
    } catch {
      return
    }
  }
  proyectoId.value = id
  router.replace({ query: id ? { proyecto: id } : {} })
}

onMounted(async () => {
  try {
    proyectos.value = (await listarProyectos()).data
  } catch {
    ElMessage.error('No se pudo cargar la lista de proyectos.')
  } finally {
    cargando.value = false
  }
  const desdeUrl = Number(route.query.proyecto)
  if (proyectos.value.some((p) => p.id === desdeUrl)) proyectoId.value = desdeUrl
})
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Adicionales de proyecto</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Elige el proyecto y registra sus adicionales. Cada adicional funciona como un proyecto independiente (su propio personal, presupuesto y almacén).
      </p>
    </div>

    <div v-loading="cargando" class="mb-4">
      <div v-if="!cargando && !proyectos.length" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-6 text-sm text-gray-500">
        Todavía no hay proyectos. Primero regístralos en
        <router-link :to="{ name: 'staff-proyectos' }" class="text-brand-primary font-medium">Proyectos</router-link>.
      </div>

      <div v-else class="flex flex-col md:flex-row md:items-center gap-3">
        <span class="text-sm font-medium shrink-0">Proyecto:</span>
        <el-select
          :model-value="proyectoId"
          filterable
          placeholder="Elige un proyecto"
          class="md:!w-[480px]"
          @update:model-value="elegirProyecto"
        >
          <el-option v-for="p in proyectos" :key="p.id" :label="`${p.codigo} — ${p.nombre}`" :value="p.id">
            <span class="font-medium">{{ p.codigo }}</span>
            <span class="text-gray-500"> — {{ p.nombre }}</span>
          </el-option>
        </el-select>
        <div v-if="proyecto" class="text-xs text-gray-500 dark:text-gray-400">
          <span v-if="proyecto.numero_contrato">Contrato/orden: <b>{{ proyecto.numero_contrato }}</b> · </span>
          Modalidad: <b>{{ proyecto.modalidad_texto }}</b>
        </div>
      </div>
    </div>

    <TablaProyectos v-if="proyectoId" ref="tabla" :padre-id="proyectoId" />
    <p v-else-if="proyectos.length" class="text-sm text-gray-400">Elige un proyecto para ver y registrar sus adicionales.</p>
  </StaffLayout>
</template>
