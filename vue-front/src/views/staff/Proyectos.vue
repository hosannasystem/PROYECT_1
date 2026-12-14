<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaProyectos from '@/components/TablaProyectos.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Proyectos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Proyectos de tu empresa. Usa «Agregar ítem» para sumar filas, «Guardar» para registrarlas y «Editar» para corregir las ya guardadas.
      </p>
    </div>

    <TablaProyectos />
  </StaffLayout>
</template>
