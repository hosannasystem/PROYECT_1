<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import PlanillasObra from '@/components/planilla/PlanillasObra.vue'

// «Planillas» del gerente: solo ver.
</script>

<template>
  <StaffLayout>
    <PlanillasObra quien="staff" />
  </StaffLayout>
</template>
