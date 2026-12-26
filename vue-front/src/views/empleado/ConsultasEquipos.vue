<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import ConsultasEquipos from '@/components/equipos/ConsultasEquipos.vue'

// «Consultas de equipos»: estado, combustible, horas, km e historial (solo ver).
</script>

<template>
  <EmpleadoLayout>
    <ConsultasEquipos quien="empleado" />
  </EmpleadoLayout>
</template>
