<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import PlanillaQuincenal from '@/components/planilla/PlanillaQuincenal.vue'

// «Planilla quincenal» del gerente: solo ver.
</script>

<template>
  <StaffLayout>
    <PlanillaQuincenal quien="staff" />
  </StaffLayout>
</template>
