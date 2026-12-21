<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaPresupuesto from '@/components/presupuesto/TablaPresupuesto.vue'

// «Presupuesto base» del gerente: todos los proyectos y adicionales, solo ver y descargar.
</script>

<template>
  <StaffLayout>
    <TablaPresupuesto quien="staff" />
  </StaffLayout>
</template>
