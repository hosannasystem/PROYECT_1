<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaEmpleados from '@/components/TablaEmpleados.vue'
import { listarLugaresDeTrabajo } from '@/api/empleados'

/**
 * Personal de un proyecto o de un adicional: cada uno tiene el suyo,
 * independiente. Se elige el lugar arriba (queda en ?proyecto=ID) y
 * debajo va la misma tabla tipo Excel de empleados.
 */
const route = useRoute()
const router = useRouter()

const proyectos = ref([]) // [{ id, codigo, nombre, empleados_count, adicionales: [...] }]
const cargando = ref(true)
const lugarId = ref(null)
const tabla = ref(null)

/** Proyectos y adicionales en una sola lista, para buscar el elegido. */
const todos = computed(() =>
  proyectos.value.flatMap((p) => [
    { ...p, esAdicional: false },
    ...p.adicionales.map((a) => ({ ...a, esAdicional: true, padre: p })),
  ])
)
// Solo se avisa lo que no es «En ejecución».
const AVISO_ESTADO = { paralizado: 'Paralizado', terminado: 'Terminado' }
const activos = (n) => (n === 1 ? '1 activo' : `${n} activos`)
const lugar = computed(() => todos.value.find((l) => l.id === lugarId.value) || null)

async function elegirLugar(id) {
  if (id === lugarId.value) return
  if (tabla.value?.hayCambios) {
    try {
      await ElMessageBox.confirm(
        'Tienes cambios sin guardar en el personal de este lugar. ¿Cambiar de todas formas?',
        'Cambios sin guardar',
        { confirmButtonText: 'Cambiar sin guardar', cancelButtonText: 'Quedarme', type: 'warning' }
      )
    } catch {
      return
    }
  }
  lugarId.value = id
  router.replace({ query: id ? { proyecto: id } : {} })
}

onMounted(async () => {
  try {
    proyectos.value = (await listarLugaresDeTrabajo()).data
  } catch {
    ElMessage.error('No se pudo cargar la lista de proyectos.')
  } finally {
    cargando.value = false
  }
  const desdeUrl = Number(route.query.proyecto)
  if (todos.value.some((l) => l.id === desdeUrl)) lugarId.value = desdeUrl
})
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Empleados por proyecto</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Elige un proyecto o un adicional y registra su personal. Cada adicional tiene su propio personal, independiente de su proyecto.
      </p>
    </div>

    <div v-loading="cargando" class="mb-4">
      <div v-if="!cargando && !proyectos.length" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-6 text-sm text-gray-500">
        Todavía no hay proyectos. Primero regístralos en
        <router-link :to="{ name: 'staff-proyectos' }" class="text-brand-primary font-medium">Proyectos</router-link>.
      </div>

      <div v-else class="flex flex-col md:flex-row md:items-center gap-3">
        <span class="text-sm font-medium shrink-0">Proyecto o adicional:</span>
        <el-select
          :model-value="lugarId"
          filterable
          placeholder="Elige dónde cargar el personal"
          class="md:!w-[520px]"
          @update:model-value="elegirLugar"
        >
          <el-option-group v-for="p in proyectos" :key="p.id" :label="`Proyecto ${p.codigo}`">
            <el-option :label="`${p.codigo} — ${p.nombre}`" :value="p.id">
              <span class="font-medium">{{ p.codigo }}</span>
              <span class="text-gray-500"> — {{ p.nombre }}</span>
              <span v-if="AVISO_ESTADO[p.estado]" class="ml-1 text-xs text-amber-600">({{ AVISO_ESTADO[p.estado] }})</span>
              <span class="float-right text-xs text-gray-400">{{ activos(p.empleados_count) }}</span>
            </el-option>
            <el-option v-for="a in p.adicionales" :key="a.id" :label="`${a.codigo} — ${a.nombre} (adicional de ${p.codigo})`" :value="a.id">
              <span class="pl-4 text-gray-400">↳ </span>
              <span class="font-medium">{{ a.codigo }}</span>
              <span class="text-gray-500"> — {{ a.nombre }}</span>
              <span v-if="AVISO_ESTADO[a.estado]" class="ml-1 text-xs text-amber-600">({{ AVISO_ESTADO[a.estado] }})</span>
              <span class="float-right text-xs text-gray-400">{{ activos(a.empleados_count) }}</span>
            </el-option>
          </el-option-group>
        </el-select>
        <el-tag v-if="lugar" :type="lugar.esAdicional ? 'warning' : 'primary'" size="small">
          {{ lugar.esAdicional ? `Adicional de ${lugar.padre.codigo}` : 'Proyecto' }}
        </el-tag>
        <el-tag v-if="lugar && AVISO_ESTADO[lugar.estado]" :type="lugar.estado === 'paralizado' ? 'warning' : 'info'" size="small">
          {{ AVISO_ESTADO[lugar.estado] }}
        </el-tag>
      </div>
    </div>

    <TablaEmpleados v-if="lugarId" ref="tabla" :proyecto-id="lugarId" />
    <p v-else-if="proyectos.length" class="text-sm text-gray-400">Elige un proyecto o un adicional para ver y registrar su personal.</p>
  </StaffLayout>
</template>
