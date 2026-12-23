<script setup>
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import MiTareo from '@/components/tareo/MiTareo.vue'

// «Mi tareo» del trabajador (entra con su DNI).
</script>

<template>
  <TrabajadorLayout>
    <MiTareo quien="trabajador" />
  </TrabajadorLayout>
</template>
