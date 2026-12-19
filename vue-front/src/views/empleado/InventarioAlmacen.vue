<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import InventarioInicial from '@/components/stock/InventarioInicial.vue'

/** «Inventario inicial» del responsable del almacén: importar desde Excel y ver lo subido. */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Inventario inicial</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Sube desde Excel los materiales que ya tienes en tu almacén. Entran al stock con su código de inventario y su ubicación;
        en «Stock de materiales» salen como <strong>INVENTARIO INICIAL</strong>.
      </p>
    </div>
    <InventarioInicial actor="empleado" vista="almacen"
      sin-almacenes="No eres responsable de ningún almacén. El gerente te asigna como responsable en «Almacenes»." />
  </EmpleadoLayout>
</template>
