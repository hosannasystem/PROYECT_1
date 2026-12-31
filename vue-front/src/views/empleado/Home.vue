<script setup>
import { computed, onMounted } from 'vue'
import { OfficeBuilding, Folder, FolderAdd } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * Inicio del empleado: su nombre, sus lugares de trabajo (oficina central
 * o proyectos/adicionales, con su área) y los módulos que puede usar.
 */
const authStore = useAuthStore()
const empleado = computed(() => authStore.empleado || {})
const lugares = computed(() => empleado.value.lugares || [])
const modulos = computed(() => empleado.value.modulos || [])
// Pantalla de cada módulo.
const RUTA_MODULO = {
  almacen: '/empleado/almacenes',
  logistica: '/empleado/tipos-orden',
  contabilidad: '/empleado/tipos-cambio',
  tesoreria: '/empleado/pagar-proveedores',
  administracion: '/empleado/tipos-requerimiento',
  equipos: '/empleado/equipos',
  equipos_asistente: '/empleado/equipos',
  equipos_control: '/empleado/equipos',
  control_proyecto: '/empleado/actividades-control',
}

// Datos al día (pudo cambiar su área o sus lugares desde la última vez).
onMounted(() => authStore.fetchUser().catch(() => {}))

function tituloLugar(l) {
  if (l.corporativo) return 'Oficina central'
  return `${l.proyecto.codigo} — ${l.proyecto.nombre}`
}
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Hola, {{ empleado.nombre_completo }}</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">{{ empleado.empresa?.razon_social }}</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <header class="px-4 py-3 bg-[#002060] text-white">
          <h3 class="font-semibold">Dónde trabajas</h3>
        </header>
        <ul class="divide-y divide-gray-100 dark:divide-gray-800">
          <li v-for="l in lugares" :key="l.empleado_id" class="px-4 py-3 flex items-start gap-3">
            <el-icon class="mt-0.5 text-gray-400" :size="18">
              <OfficeBuilding v-if="l.corporativo" />
              <FolderAdd v-else-if="l.proyecto.es_adicional" />
              <Folder v-else />
            </el-icon>
            <div class="min-w-0">
              <div class="font-medium">{{ tituloLugar(l) }}</div>
              <div class="text-xs text-gray-500">
                <span v-if="l.proyecto?.es_adicional">Adicional de {{ l.proyecto.padre_codigo }} · </span>
                Área: {{ l.area }}
              </div>
            </div>
          </li>
        </ul>
      </section>

      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <header class="px-4 py-3 bg-[#002060] text-white">
          <h3 class="font-semibold">Tus módulos</h3>
        </header>
        <div class="p-4">
          <div v-if="modulos.length" class="flex flex-wrap gap-2">
            <router-link v-for="m in modulos" :key="m.valor" :to="RUTA_MODULO[m.valor] || '/empleado'">
              <el-tag size="large" class="cursor-pointer hover:opacity-80">{{ m.texto }} →</el-tag>
            </router-link>
          </div>
          <p v-else class="text-sm text-gray-500">
            Tu área todavía no tiene módulos asignados. Cuando el gerente los habilite, aparecerán aquí y en el menú.
          </p>
        </div>
      </section>
    </div>
  </EmpleadoLayout>
</template>
