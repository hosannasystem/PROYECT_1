<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { Tools } from '@element-plus/icons-vue'

/**
 * Pantalla provisional para los módulos que ya están en el menú pero
 * todavía no se programaron. El título sale de `meta.titulo` de la ruta.
 */
const route = useRoute()
const titulo = computed(() => route.meta.titulo || 'Módulo')
</script>

<template>
  <StaffLayout>
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-10 text-center">
      <el-icon :size="40" class="text-gray-300 dark:text-gray-600 mb-3"><Tools /></el-icon>
      <h2 class="text-lg font-semibold mb-1">{{ titulo }}</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Esta pantalla está en construcción. Muy pronto estará disponible.</p>
    </div>
  </StaffLayout>
</template>
