<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaEnlacesProveedor from '@/components/TablaEnlacesProveedor.vue'
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Links para proveedores</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Elige qué tipo de proveedor será, crea el link, cópialo y mándalo al proveedor (WhatsApp o correo). Con él llena sus datos generales y sus cuentas bancarias, y crea
        su clave para entrar con su RUC. Un link sirve para varios proveedores y no vence: desactívalo o elimínalo cuando quieras. Los
        proveedores que se registren quedan «Pendientes» hasta que los apruebes en «Relación de proveedores».
      </p>
    </div>

    <TablaEnlacesProveedor />
  </EmpleadoLayout>
</template>
