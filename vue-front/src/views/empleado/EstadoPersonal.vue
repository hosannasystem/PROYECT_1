<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import EstadoPersonal from '@/components/estado/EstadoPersonal.vue'

// «Ver estado de personal» (administrador corporativo, residente, Producción y Control de proyecto: solo ver; RRHH corrige).
</script>

<template>
  <EmpleadoLayout>
    <EstadoPersonal quien="empleado" />
  </EmpleadoLayout>
</template>
