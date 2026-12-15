<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaTiposComprobante from '@/components/TablaTiposComprobante.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Tipos de comprobante</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Comprobantes que usará tu empresa (factura, boleta, recibo por honorarios...). Más adelante se elegirán en Contabilidad y Logística.
        No se borran: si uno ya no se usa, pásalo a «Inactivo».
      </p>
    </div>

    <TablaTiposComprobante />
  </StaffLayout>
</template>
