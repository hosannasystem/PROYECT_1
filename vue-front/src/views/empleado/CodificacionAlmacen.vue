<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import CodificacionInventario from '@/components/stock/CodificacionInventario.vue'

/** «Codificación de inventario» del responsable del almacén. */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Codificación de inventario</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Pon un código a cada unidad que llegó con un requerimiento (por ejemplo, cada palana con el suyo). En «Stock de materiales» cada código
        queda como su propia fila.
      </p>
    </div>
    <CodificacionInventario actor="empleado" vista="almacen"
      sin-almacenes="No eres responsable de ningún almacén. El gerente te asigna como responsable en «Almacenes»." />
  </EmpleadoLayout>
</template>
