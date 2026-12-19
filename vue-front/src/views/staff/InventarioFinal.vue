<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import ListaInventariosFinales from '@/components/inventarioFinal/ListaInventariosFinales.vue'

/** «Inventario final» del gerente: todos los inventarios; los revisa solo si el proyecto no tiene residente de obra. */
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Inventario final</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Inventarios FINAL y de TRANSFERENCIA de los almacenes de obra. Los revisa el residente de obra (tú, si el proyecto no tiene
        residente) y los recibe el administrador corporativo. Puedes descargarlos en Excel o PDF.
      </p>
    </div>
    <ListaInventariosFinales actor="staff" ruta-detalle="staff-inventario-final-ver" />
  </StaffLayout>
</template>
