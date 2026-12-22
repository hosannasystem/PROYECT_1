<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import IngresoTrabajadores from '@/components/trabajadores/IngresoTrabajadores.vue'

// «Ingreso de trabajadores» del gerente: solo ver.
</script>

<template>
  <StaffLayout>
    <IngresoTrabajadores quien="staff" />
  </StaffLayout>
</template>
