<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaEmpleados from '@/components/TablaEmpleados.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Empleados corporativos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Personal de la oficina central. Si alguien deja la empresa, márcalo «Inactivo» (con su fecha de salida si la tienes);
        si vuelve, agrégalo como un ítem nuevo con su nueva fecha de ingreso.
      </p>
    </div>

    <TablaEmpleados />
  </StaffLayout>
</template>
