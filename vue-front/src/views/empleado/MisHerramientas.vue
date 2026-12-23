<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import MisHerramientas from '@/components/herramientas/MisHerramientas.vue'

// «Mis herramientas» del staff: solo lo suyo.
</script>

<template>
  <EmpleadoLayout>
    <MisHerramientas quien="empleado" />
  </EmpleadoLayout>
</template>
