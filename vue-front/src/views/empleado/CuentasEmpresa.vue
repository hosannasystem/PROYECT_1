<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import CuentasEmpresa from '@/components/tesoreria/CuentasEmpresa.vue'

// «Cuentas de la empresa»: el administrador corporativo las crea; Tesorería registra sus movimientos.
</script>

<template>
  <EmpleadoLayout>
    <CuentasEmpresa quien="empleado" />
  </EmpleadoLayout>
</template>
