<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import BandejaAprobacion from '@/components/BandejaAprobacion.vue'
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Por aprobar</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Requerimientos que esperan tu aprobación: por tu área (en tu proyecto) o porque reemplazas a alguien. Ábrelos con el ojo para aprobarlos o rechazarlos.
      </p>
    </div>
    <BandejaAprobacion actor="empleado" />
  </EmpleadoLayout>
</template>
