<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaTraslados from '@/components/traslados/TablaTraslados.vue'

// «Movimiento entre almacenes» solo para ver: residente y administrador de
// obra (los almacenes de su proyecto) y administrador corporativo (todos).
</script>

<template>
  <EmpleadoLayout>
    <TablaTraslados quien="empleado" />
  </EmpleadoLayout>
</template>
