<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import ConsultasEquipos from '@/components/equipos/ConsultasEquipos.vue'

// «Consultas de equipos»: estado, combustible, horas, km e historial (solo ver).
</script>

<template>
  <StaffLayout>
    <ConsultasEquipos quien="staff" />
  </StaffLayout>
</template>
