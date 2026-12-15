<script setup>
import { computed, onMounted } from 'vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { OfficeBuilding } from '@element-plus/icons-vue'

const authStore = useAuthStore()
const user = computed(() => authStore.user || {})

// Datos y permisos al día (el Super Admin pudo cambiarlos o hay módulos
// nuevos desde la última vez que entró): así el menú muestra lo correcto.
onMounted(() => authStore.fetchUser().catch(() => {}))
const empresa = computed(() => user.value.empresa || null)
</script>

<template>
  <StaffLayout>
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-6">
      <div class="flex items-center gap-4">
        <div
          v-if="empresa"
          class="w-16 h-16 shrink-0 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center overflow-hidden"
        >
          <img v-if="empresa.logo_url" :src="empresa.logo_url" alt="" class="w-full h-full object-contain" />
          <el-icon v-else :size="28" class="text-gray-400"><OfficeBuilding /></el-icon>
        </div>
        <div>
          <h2 class="text-lg font-semibold">Bienvenido, {{ user.name }}</h2>
          <p v-if="empresa" class="text-sm text-gray-500 dark:text-gray-400">
            {{ empresa.razon_social }} · RUC {{ empresa.ruc }}
          </p>
          <p v-else class="text-sm text-gray-500 dark:text-gray-400">
            Administración general del sistema: desde «Empresas» creas y gestionas las empresas y sus gerentes.
          </p>
        </div>
      </div>
    </div>
  </StaffLayout>
</template>
