<script setup>
import { computed } from 'vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaMateriales from '@/components/TablaMateriales.vue'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * Catálogo de materiales para los empleados. Si su área tiene Logística,
 * lo edita; si tiene Administración o Almacén, lo ve y lo descarga en Excel.
 */
const authStore = useAuthStore()
const esLogistica = computed(() => (authStore.empleado?.modulos || []).some((m) => m.valor === 'logistica'))
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Catálogo de materiales</h2>
      <p v-if="esLogistica" class="text-sm text-gray-500 dark:text-gray-400">
        Materiales que compra tu empresa. Código y subcódigo no se repiten. Un material se puede eliminar mientras no se haya usado;
        después, pásalo a «Inactivo». La unidad y el grupo salen de «Unidades de medida» y «Grupos de material».
      </p>
      <p v-else class="text-sm text-gray-500 dark:text-gray-400">
        Materiales que compra tu empresa. Lo llena y corrige el área de Logística; aquí puedes buscarlos y descargarlos en Excel.
      </p>
    </div>

    <TablaMateriales actor="empleado" :editable="esLogistica" />
  </EmpleadoLayout>
</template>
