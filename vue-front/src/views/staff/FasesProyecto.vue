<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaFasesProyecto from '@/components/TablaFasesProyecto.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Fases de proyecto</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Fases por las que pasan los proyectos de tu empresa (estudio, ejecución, liquidación...). La lista se ordena por código.
        Más adelante se usarán en otras pantallas. No se borran: si una ya no se usa, pásala a «Inactivo».
      </p>
    </div>

    <TablaFasesProyecto />
  </StaffLayout>
</template>
