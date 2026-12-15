<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaTiposCambio from '@/components/TablaTiposCambio.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Tipo de cambio</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Cuántos soles vale 1 dólar cada día. Los reportes lo usarán para pasar dólares a soles; si un día no tiene (fin de semana, feriado), se usará el último registrado antes.
        No se borran: si una fecha o un valor está mal, corrígelo con «Editar». Los empleados con Logística o Contabilidad también pueden registrarlo.
      </p>
    </div>

    <TablaTiposCambio actor="staff" />
  </StaffLayout>
</template>
