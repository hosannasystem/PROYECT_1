<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaUnidadesMedida from '@/components/TablaUnidadesMedida.vue'

/** Unidades de medida: solo para los empleados cuya área tiene Logística. */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Unidades de medida</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Unidades en que se compran los materiales (unidad, bolsa, millar, kilogramo...). Se usarán en el catálogo de materiales. No se borran: si una ya no se usa, pásala a «Inactivo».
      </p>
    </div>

    <TablaUnidadesMedida />
  </EmpleadoLayout>
</template>
