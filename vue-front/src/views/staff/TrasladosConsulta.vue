<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaTraslados from '@/components/traslados/TablaTraslados.vue'

// «Movimiento entre almacenes» del gerente: todos los almacenes, solo ver.
</script>

<template>
  <StaffLayout>
    <TablaTraslados quien="staff" />
  </StaffLayout>
</template>
