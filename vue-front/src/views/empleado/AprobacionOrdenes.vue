<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import BandejaOrdenes from '@/components/ordenes/BandejaOrdenes.vue'

/** «Aprobar órdenes» del administrador (de obra: las de su proyecto; corporativo: las corporativas). */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Aprobar órdenes</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Órdenes de compra y de servicio que te toca aprobar. Revisa cada una y apruébala con OK, o recházala con el
        motivo para que el logístico la corrija. En «Ver órdenes (PDF)» están todas, también las que aprueba el gerente.
      </p>
    </div>
    <BandejaOrdenes actor="empleado" />
  </EmpleadoLayout>
</template>
