<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import DetalleInventarioFinal from '@/components/inventarioFinal/DetalleInventarioFinal.vue'

defineProps({ id: { type: [String, Number], required: true } })
</script>

<template>
  <StaffLayout>
    <DetalleInventarioFinal :id="id" :key="id" actor="staff" ruta-lista="staff-inventario-final" />
  </StaffLayout>
</template>
