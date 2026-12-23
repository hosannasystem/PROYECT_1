<script setup>
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import MisHerramientas from '@/components/herramientas/MisHerramientas.vue'

// «Mis herramientas» del trabajador: solo lo suyo.
</script>

<template>
  <TrabajadorLayout>
    <MisHerramientas quien="trabajador" />
  </TrabajadorLayout>
</template>
