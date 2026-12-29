<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import CronogramaObra from '@/components/cronograma/CronogramaObra.vue'
</script>

<template>
  <EmpleadoLayout>
    <CronogramaObra quien="empleado" />
  </EmpleadoLayout>
</template>
