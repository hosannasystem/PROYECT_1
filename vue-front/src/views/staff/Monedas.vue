<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaMonedas from '@/components/TablaMonedas.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Monedas</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Monedas que usará tu empresa. El código tiene 3 letras (PEN, USD, EUR) y el símbolo se mostrará junto a los montos (S/ 1,250.00).
        Más adelante se elegirán en Contabilidad y Logística. No se borran: si una ya no se usa, pásala a «Inactivo».
      </p>
    </div>

    <TablaMonedas />
  </StaffLayout>
</template>
