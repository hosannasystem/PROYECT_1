<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import BandejaOrdenes from '@/components/ordenes/BandejaOrdenes.vue'

/** «Órdenes» del gerente: aprueba las órdenes de compra y servicio (por proyecto y corporativas). */
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Órdenes</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Órdenes de compra y de servicio que elaboró el logístico. Revisa cada una y apruébala con OK, o recházala con el
        motivo para que la corrija.
      </p>
    </div>
    <BandejaOrdenes actor="staff" />
  </StaffLayout>
</template>
