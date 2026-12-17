<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import PreciosProveedor from '@/components/precios/PreciosProveedor.vue'
</script>

<template>
  <EmpleadoLayout>
    <PreciosProveedor actor="empleado" />
  </EmpleadoLayout>
</template>
