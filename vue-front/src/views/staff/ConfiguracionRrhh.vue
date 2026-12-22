<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import ConfiguracionRrhh from '@/components/rrhh/ConfiguracionRrhh.vue'

// «Configuración de RRHH» (gerente: solo la ve).
</script>

<template>
  <StaffLayout>
    <ConfiguracionRrhh quien="staff" />
  </StaffLayout>
</template>
