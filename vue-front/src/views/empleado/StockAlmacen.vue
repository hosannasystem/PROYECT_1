<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaStock from '@/components/stock/TablaStock.vue'

/**
 * «2.3 Ver stock de materiales» del responsable del almacén: material +
 * área que lo pidió + ubicación, con sus guías. Con «Actualizar ubicación
 * de material» cambia la ubicación (toda la cantidad o una parte); cada
 * cambio queda en el historial.
 */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Stock de materiales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Lo que hay en tu almacén, por material, área que lo pidió y ubicación. Con <strong>Actualizar ubicación de material</strong> lo pasas a otra ubicación
        (todo o una parte); con el reloj ves el historial de cambios.
      </p>
    </div>
    <TablaStock actor="empleado" vista="almacen"
      sin-almacenes="No eres responsable de ningún almacén. El gerente te asigna como responsable en «Almacenes»." />
  </EmpleadoLayout>
</template>
