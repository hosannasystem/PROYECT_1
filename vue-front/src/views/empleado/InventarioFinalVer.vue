<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import DetalleInventarioFinal from '@/components/inventarioFinal/DetalleInventarioFinal.vue'

defineProps({ id: { type: [String, Number], required: true } })
</script>

<template>
  <EmpleadoLayout>
    <DetalleInventarioFinal :id="id" :key="id" actor="empleado" ruta-lista="empleado-inventario-final" />
  </EmpleadoLayout>
</template>
