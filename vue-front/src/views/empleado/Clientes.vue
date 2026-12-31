<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import Clientes from '@/components/tesoreria/Clientes.vue'
</script>

<template>
  <EmpleadoLayout>
    <Clientes quien="empleado" />
  </EmpleadoLayout>
</template>
