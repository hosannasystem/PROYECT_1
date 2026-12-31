<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import Clientes from '@/components/tesoreria/Clientes.vue'
</script>

<template>
  <StaffLayout>
    <Clientes quien="staff" />
  </StaffLayout>
</template>
