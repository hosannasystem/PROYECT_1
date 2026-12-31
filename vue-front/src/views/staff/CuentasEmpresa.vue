<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import CuentasEmpresa from '@/components/tesoreria/CuentasEmpresa.vue'

// «Cuentas de la empresa» del gerente: solo ve.
</script>

<template>
  <StaffLayout>
    <CuentasEmpresa quien="staff" />
  </StaffLayout>
</template>
