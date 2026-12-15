<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaMateriales from '@/components/TablaMateriales.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Catálogo de materiales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Materiales que compra tu empresa. Lo llena y corrige el área de Logística; aquí puedes buscarlos y descargarlos en Excel.
      </p>
    </div>

    <TablaMateriales actor="staff" />
  </StaffLayout>
</template>
