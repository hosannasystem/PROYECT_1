<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaStock from '@/components/stock/TablaStock.vue'

/**
 * «Stock de mi área»: solo lo que pidió su área y está guardado en los
 * almacenes (área de obra: los almacenes de su obra; área corporativa: todos).
 */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Stock de mi área</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Los materiales que pidió tu área y están guardados en el almacén: cuánto queda y dónde está. Para sacarlos, coordina con el almacenero.
      </p>
    </div>
    <TablaStock actor="empleado" vista="area" sin-almacenes="Todavía no hay almacenes con materiales de tu área."
      vacio="Tu área no tiene materiales guardados en el almacén." />
  </EmpleadoLayout>
</template>
