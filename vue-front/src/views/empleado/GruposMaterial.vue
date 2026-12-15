<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaGruposMaterial from '@/components/TablaGruposMaterial.vue'

/** Grupos de material: solo para los empleados cuya área tiene Logística. */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Grupos de material</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Grupos para ordenar el catálogo de materiales (construcción, útiles de oficina...). La lista se ordena por nombre. No se borran: si uno ya no se usa, pásalo a «Inactivo».
      </p>
    </div>

    <TablaGruposMaterial />
  </EmpleadoLayout>
</template>
