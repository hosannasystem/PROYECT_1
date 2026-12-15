<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaTiposOrden from '@/components/TablaTiposOrden.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Tipos de orden</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Clases de orden que usará tu empresa (compra, servicio, mantenimiento...). La abreviatura servirá para numerar las órdenes, por ejemplo OC-0001.
        No se borran: si uno ya no se usa, pásalo a «Inactivo». Los empleados de un área con el módulo Logística también pueden administrarlos.
      </p>
    </div>

    <TablaTiposOrden actor="staff" />
  </StaffLayout>
</template>
