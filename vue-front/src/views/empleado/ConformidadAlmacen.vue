<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaConformidadAlmacen from '@/components/TablaConformidadAlmacen.vue'

/** Conformidad de almacén (solo ver): empleados con el módulo Administración. */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Conformidad de almacén</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Cómo llegó al almacén cada producto que envió Logística: <b>CONFORME</b> u <b>OBSERVADO</b>, el detalle del faltante y cómo va el reingreso
        del proveedor. Esta pantalla es solo para ver.
      </p>
    </div>

    <TablaConformidadAlmacen actor="empleado" />
  </EmpleadoLayout>
</template>
