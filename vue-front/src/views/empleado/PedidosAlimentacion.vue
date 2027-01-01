<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import PedidosAlimentacion from '@/components/alimentacion/PedidosAlimentacion.vue'
</script>

<template>
  <EmpleadoLayout>
    <PedidosAlimentacion quien="empleado" />
  </EmpleadoLayout>
</template>
