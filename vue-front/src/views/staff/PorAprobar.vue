<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import BandejaAprobacion from '@/components/BandejaAprobacion.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Por aprobar</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Requerimientos que esperan tu aprobación como Gerente general (según el «Flujo de aprobación»). Ábrelos con el ojo para aprobarlos o rechazarlos.
      </p>
    </div>
    <BandejaAprobacion actor="staff" />
  </StaffLayout>
</template>
