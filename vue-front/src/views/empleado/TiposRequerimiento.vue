<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaTiposRequerimiento from '@/components/TablaTiposRequerimiento.vue'

/**
 * Tipos de requerimiento para los empleados cuya área tiene Logística o
 * Administración: la misma tabla que usa el gerente, con los datos de su empresa.
 */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Tipos de requerimiento</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Tipos de requerimiento de tu empresa (servicios, materiales...) y el tipo de orden que genera cada uno. La lista se ordena por código.
        Se usarán al hacer requerimientos. No se borran: si uno ya no se usa, pásalo a «Inactivo».
      </p>
    </div>

    <TablaTiposRequerimiento actor="empleado" />
  </EmpleadoLayout>
</template>
