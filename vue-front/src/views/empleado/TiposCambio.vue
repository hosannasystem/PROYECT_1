<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaTiposCambio from '@/components/TablaTiposCambio.vue'

/**
 * Tipo de cambio para los empleados cuya área tiene Logística o
 * Contabilidad: la misma tabla que usa el gerente, con los datos de su empresa.
 */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Tipo de cambio</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Cuántos soles vale 1 dólar cada día. Los reportes lo usarán para pasar dólares a soles; si un día no tiene (fin de semana, feriado), se usará el último registrado antes.
        No se borran: si una fecha o un valor está mal, corrígelo con «Editar».
      </p>
    </div>

    <TablaTiposCambio actor="empleado" />
  </EmpleadoLayout>
</template>
