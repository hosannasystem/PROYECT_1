<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaControlGasto from '@/components/presupuesto/TablaControlGasto.vue'

// «Control del gasto» del gerente: lo mismo que ve el administrador corporativo.
</script>

<template>
  <StaffLayout>
    <TablaControlGasto quien="staff" />
  </StaffLayout>
</template>
