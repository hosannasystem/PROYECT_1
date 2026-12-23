<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import MiTareo from '@/components/tareo/MiTareo.vue'

// «Mi tareo» del empleado: solo su propia fila.
</script>

<template>
  <EmpleadoLayout>
    <MiTareo quien="empleado" />
  </EmpleadoLayout>
</template>
