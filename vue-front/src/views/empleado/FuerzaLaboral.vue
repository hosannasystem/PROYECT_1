<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import FuerzaLaboral from '@/components/fuerza/FuerzaLaboral.vue'

// «Ver fuerza laboral» (administrador corporativo, RRHH, residente, Producción, Control de proyecto): solo ver.
</script>

<template>
  <EmpleadoLayout>
    <FuerzaLaboral quien="empleado" />
  </EmpleadoLayout>
</template>
