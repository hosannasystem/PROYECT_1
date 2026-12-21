<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaFlujoVales from '@/components/vales/TablaFlujoVales.vue'

// «Flujo de vales» del gerente: solo ver (lo configura el administrador corporativo).
</script>

<template>
  <StaffLayout>
    <TablaFlujoVales quien="staff" />
  </StaffLayout>
</template>
