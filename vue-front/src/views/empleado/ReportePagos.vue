<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import ReportePagos from '@/components/tesoreria/ReportePagos.vue'

// «Reporte de pagos»: Tesorería, Contabilidad y el administrador corporativo.
</script>

<template>
  <EmpleadoLayout>
    <ReportePagos quien="empleado" />
  </EmpleadoLayout>
</template>
