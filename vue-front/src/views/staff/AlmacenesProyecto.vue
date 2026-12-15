<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaAlmacenes from '@/components/TablaAlmacenes.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Almacén de proyecto</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Almacenes de obra. Cada uno pertenece a un proyecto o a un adicional: elígelo por su código en «Asignar proyecto».
        Usa «Agregar ítem» para sumar filas, «Guardar» para registrarlas y «Editar» para corregir las ya guardadas.
      </p>
    </div>

    <TablaAlmacenes tipo="proyecto" />
  </StaffLayout>
</template>
