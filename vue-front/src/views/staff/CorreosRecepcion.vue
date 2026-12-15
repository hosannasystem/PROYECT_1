<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaCorreosRecepcion from '@/components/TablaCorreosRecepcion.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Correos de recepción de facturas y guías</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Correos de tu empresa que recibirán las facturas y guías de los proveedores. Más adelante, cuando un proveedor suba su XML y PDF en Logística, el sistema los enviará a estos correos.
        No se borran: si uno ya no se usa, pásalo a «Inactivo». Los empleados de un área con el módulo Logística también pueden administrarlos.
      </p>
    </div>

    <TablaCorreosRecepcion actor="staff" />
  </StaffLayout>
</template>
