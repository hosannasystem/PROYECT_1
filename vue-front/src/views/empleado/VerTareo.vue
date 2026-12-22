<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import VerTareo from '@/components/tareo/VerTareo.vue'

// «Ver tareo» (residente, administradores, contador, planillero pagador, RRHH): solo ver.
</script>

<template>
  <EmpleadoLayout>
    <VerTareo quien="empleado" />
  </EmpleadoLayout>
</template>
