<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaControlGasto from '@/components/presupuesto/TablaControlGasto.vue'

// «Control del gasto» del administrador corporativo.
</script>

<template>
  <EmpleadoLayout>
    <TablaControlGasto quien="empleado" />
  </EmpleadoLayout>
</template>
