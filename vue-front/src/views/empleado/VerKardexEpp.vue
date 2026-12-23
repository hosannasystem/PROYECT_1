<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import KardexEpp from '@/components/kardex/KardexEpp.vue'

// «Ver kardex de EPP» (residente, Producción, RRHH y administrador corporativo): solo ver.
</script>

<template>
  <EmpleadoLayout>
    <KardexEpp quien="empleado" />
  </EmpleadoLayout>
</template>
