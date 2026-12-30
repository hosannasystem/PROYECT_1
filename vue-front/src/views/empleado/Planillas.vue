<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import PlanillasObra from '@/components/planilla/PlanillasObra.vue'

// «Planillas»: las sube el administrador corporativo; Recursos Humanos solo ve la quincenal.
</script>

<template>
  <EmpleadoLayout>
    <PlanillasObra quien="empleado" />
  </EmpleadoLayout>
</template>
