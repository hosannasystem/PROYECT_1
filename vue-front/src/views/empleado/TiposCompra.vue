<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaTiposCompra from '@/components/TablaTiposCompra.vue'

/**
 * Tipos de compra para los empleados cuya área tiene Administración: la
 * misma tabla que usa el gerente, con los datos de su empresa.
 */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Tipos de compra</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Clases de compra de tu empresa (activos fijos, mercaderías, bienes inmuebles...). La lista se ordena por código.
        Más adelante se usarán en otras pantallas. No se borran: si uno ya no se usa, pásalo a «Inactivo».
      </p>
    </div>

    <TablaTiposCompra actor="empleado" />
  </EmpleadoLayout>
</template>
