<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaFlujoVales from '@/components/vales/TablaFlujoVales.vue'

// «Flujo de vales»: el administrador corporativo elige por proyecto si cada
// tipo de vale necesita autorización y de qué área.
</script>

<template>
  <EmpleadoLayout>
    <TablaFlujoVales quien="empleado" />
  </EmpleadoLayout>
</template>
