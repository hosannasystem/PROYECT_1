<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import TablaRequerimientos from '@/components/TablaRequerimientos.vue'
</script>

<template>
  <StaffLayout>
    <div class="mb-2">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Ver estado de requerimientos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Todos los requerimientos de la empresa, corporativos y de proyecto, con su seguimiento. Ábrelos con el ojo para ver el detalle y el PDF;
        con <strong>Comentar</strong> le dejas una indicación a Logística (ej.: «CAMBIAR DE PROVEEDOR POR LA DEMORA»).
      </p>
    </div>
    <TablaRequerimientos actor="staff" />
  </StaffLayout>
</template>
