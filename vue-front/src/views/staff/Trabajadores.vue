<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaTrabajadores from '@/components/trabajadores/TablaTrabajadores.vue'

// «Trabajadores de obra» del gerente: todos los proyectos, solo ver y descargar.
</script>

<template>
  <StaffLayout>
    <TablaTrabajadores quien="staff" />
  </StaffLayout>
</template>
