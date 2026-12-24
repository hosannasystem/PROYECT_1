<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import EstadoPersonal from '@/components/estado/EstadoPersonal.vue'

// «Ver estado de personal» (gerente: solo ver).
</script>

<template>
  <StaffLayout>
    <EstadoPersonal quien="staff" />
  </StaffLayout>
</template>
