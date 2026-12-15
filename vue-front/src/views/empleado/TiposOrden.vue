<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaTiposOrden from '@/components/TablaTiposOrden.vue'

/**
 * Tipos de orden para los empleados cuya área tiene el módulo Logística:
 * la misma tabla que usa el gerente, con los datos de su empresa.
 */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Tipos de orden</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Clases de orden de tu empresa (compra, servicio, mantenimiento...). La abreviatura servirá para numerar las órdenes, por ejemplo OC-0001.
        No se borran: si uno ya no se usa, pásalo a «Inactivo».
      </p>
    </div>

    <TablaTiposOrden actor="empleado" />
  </EmpleadoLayout>
</template>
