<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaRubrosProveedor from '@/components/TablaRubrosProveedor.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Rubros de proveedores</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        A qué se dedican los proveedores de tu empresa (hospedaje, ferretería, equipos...). Logística elige uno o varios al crear el link para
        el proveedor. No se borran: si uno ya no se usa, pásalo a «Inactivo». Logística también puede administrarlos.
      </p>
    </div>

    <TablaRubrosProveedor actor="staff" />
  </StaffLayout>
</template>
