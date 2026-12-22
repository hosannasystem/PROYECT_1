<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import IngresoTrabajadores from '@/components/trabajadores/IngresoTrabajadores.vue'

// «Ingreso de trabajadores»: Recursos Humanos crea links y aprueba; los administradores solo ven.
</script>

<template>
  <EmpleadoLayout>
    <IngresoTrabajadores quien="empleado" />
  </EmpleadoLayout>
</template>
