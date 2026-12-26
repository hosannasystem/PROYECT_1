<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import ListaActas from '@/components/equipos/ListaActas.vue'

// «Actas de inspección» (gerente: solo ver).
</script>

<template>
  <StaffLayout>
    <ListaActas quien="staff" />
  </StaffLayout>
</template>
