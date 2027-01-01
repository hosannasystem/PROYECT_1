<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import Prestamos from '@/components/tesoreria/Prestamos.vue'
</script>

<template>
  <EmpleadoLayout>
    <Prestamos quien="empleado" />
  </EmpleadoLayout>
</template>
