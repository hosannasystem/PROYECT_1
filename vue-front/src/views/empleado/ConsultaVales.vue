<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import ConsultaVales from '@/components/vales/ConsultaVales.vue'

// «Consulta de vales» (solo ver): residente, administradores (su obra; el corporativo, todas) logístico (todas) y Control de proyecto (su obra).
</script>

<template>
  <EmpleadoLayout>
    <ConsultaVales quien="empleado" />
  </EmpleadoLayout>
</template>
