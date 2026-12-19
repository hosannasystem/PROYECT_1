<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaStock from '@/components/stock/TablaStock.vue'

/**
 * «Stock de materiales» solo para ver: el residente y el administrador de
 * obra ven los almacenes de su obra; el administrador corporativo, todos.
 */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Stock de materiales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Lo que hay en los almacenes, por material, área que lo pidió y ubicación. Solo para ver: la ubicación la cambia el almacenero.
        Con el reloj ves el historial de cambios de ubicación.
      </p>
    </div>
    <TablaStock actor="empleado" vista="consulta" sin-almacenes="Tu obra todavía no tiene almacén." />
  </EmpleadoLayout>
</template>
