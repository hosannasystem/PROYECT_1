<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import HojaActa from '@/components/equipos/HojaActa.vue'

// Un acta de inspección (gerente: solo ver).
</script>

<template>
  <StaffLayout>
    <HojaActa quien="staff" />
  </StaffLayout>
</template>
