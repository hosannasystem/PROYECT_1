<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaStock from '@/components/stock/TablaStock.vue'

/** «Stock de materiales» del gerente: todos los almacenes, solo para ver. */
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Stock de materiales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Lo que hay en todos los almacenes, por material, área que lo pidió y ubicación. Solo para ver: la ubicación la cambia el almacenero.
        Con el reloj ves el historial de cambios de ubicación.
      </p>
    </div>
    <TablaStock actor="staff" vista="consulta" sin-almacenes="Todavía no hay almacenes. Créalos en «Almacén de proyecto» o «Almacén sede central»." />
  </StaffLayout>
</template>
