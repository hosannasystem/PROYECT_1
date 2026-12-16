<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaProveedores from '@/components/TablaProveedores.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Relación de proveedores</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Proveedores de tu empresa con sus cuentas bancarias. Se registran con el link de Logística y Logística los aprueba; aquí puedes verlos
        y descargarlos en Excel.
      </p>
    </div>

    <TablaProveedores actor="staff" />
  </StaffLayout>
</template>
