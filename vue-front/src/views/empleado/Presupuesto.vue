<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaPresupuesto from '@/components/presupuesto/TablaPresupuesto.vue'

// «Presupuesto base»: Control de proyecto (su proyecto y sus adicionales) y el
// administrador y Control de proyecto corporativos (todos) lo importan desde Excel
// y lo modifican. El residente de obra solo lo ve.
</script>

<template>
  <EmpleadoLayout>
    <TablaPresupuesto quien="empleado" />
  </EmpleadoLayout>
</template>
