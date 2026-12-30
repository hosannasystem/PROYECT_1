<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import PlanillaQuincenal from '@/components/planilla/PlanillaQuincenal.vue'

// «Planilla quincenal»: la sube el administrador corporativo; Recursos Humanos solo la ve.
</script>

<template>
  <EmpleadoLayout>
    <PlanillaQuincenal quien="empleado" />
  </EmpleadoLayout>
</template>
