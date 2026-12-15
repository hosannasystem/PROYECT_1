<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaAlmacenes from '@/components/TablaAlmacenes.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Almacén de tránsito</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Almacenes de paso, donde los materiales esperan antes de llegar a su destino. No corresponden a ningún proyecto.
        Usa «Agregar ítem» para sumar filas, «Guardar» para registrarlas y «Editar» para corregir las ya guardadas.
      </p>
    </div>

    <TablaAlmacenes tipo="transito" />
  </StaffLayout>
</template>
