<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaTrabajadores from '@/components/trabajadores/TablaTrabajadores.vue'

// «Trabajadores de obra»: Recursos Humanos (de su proyecto, o el corporativo: todos) los registra.
</script>

<template>
  <EmpleadoLayout>
    <TablaTrabajadores quien="empleado" />
  </EmpleadoLayout>
</template>
