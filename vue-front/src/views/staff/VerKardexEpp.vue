<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import KardexEpp from '@/components/kardex/KardexEpp.vue'

// «Ver kardex de EPP» (gerente): solo ver.
</script>

<template>
  <StaffLayout>
    <KardexEpp quien="staff" />
  </StaffLayout>
</template>
