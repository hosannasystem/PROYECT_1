<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import CuentasEmpresa from '@/components/tesoreria/CuentasEmpresa.vue'

// «Cuentas de la empresa»: Tesorería las lleva; el administrador corporativo solo ve.
</script>

<template>
  <EmpleadoLayout>
    <CuentasEmpresa quien="empleado" />
  </EmpleadoLayout>
</template>
