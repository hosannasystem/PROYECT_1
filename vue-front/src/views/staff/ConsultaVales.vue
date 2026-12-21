<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import ConsultaVales from '@/components/vales/ConsultaVales.vue'

// «Consulta de vales» del gerente: todos los almacenes de obra, solo ver.
</script>

<template>
  <StaffLayout>
    <ConsultaVales quien="staff" />
  </StaffLayout>
</template>
