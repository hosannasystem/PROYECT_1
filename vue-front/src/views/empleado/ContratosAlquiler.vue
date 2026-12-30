<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import ContratosAlquiler from '@/components/equipos/ContratosAlquiler.vue'

// «Contratos de alquiler» de equipos: los digita el administrador corporativo.
</script>

<template>
  <EmpleadoLayout>
    <ContratosAlquiler quien="empleado" />
  </EmpleadoLayout>
</template>
