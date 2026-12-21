<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaPresupuesto from '@/components/presupuesto/TablaPresupuesto.vue'

// «Presupuesto base»: el residente de obra (su proyecto y sus adicionales) y el
// administrador corporativo (todos) lo importan desde Excel y lo modifican.
</script>

<template>
  <EmpleadoLayout>
    <TablaPresupuesto quien="empleado" />
  </EmpleadoLayout>
</template>
