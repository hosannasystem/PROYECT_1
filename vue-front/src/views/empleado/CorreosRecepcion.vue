<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaCorreosRecepcion from '@/components/TablaCorreosRecepcion.vue'

/**
 * Correos de recepción para los empleados cuya área tiene el módulo
 * Logística: la misma tabla que usa el gerente, con los datos de su empresa.
 */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Correos de recepción de facturas y guías</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Correos de tu empresa que recibirán las facturas y guías de los proveedores (el sistema les enviará el XML y el PDF que suba cada proveedor).
        No se borran: si uno ya no se usa, pásalo a «Inactivo».
      </p>
    </div>

    <TablaCorreosRecepcion actor="empleado" />
  </EmpleadoLayout>
</template>
