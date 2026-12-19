<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import ListaInventariosFinales from '@/components/inventarioFinal/ListaInventariosFinales.vue'

/** «Inventario final» del residente (revisa), del administrador corporativo (recibe) y del administrador de obra (ve). */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Inventario final</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Inventarios que elaboran los almaceneros al terminar la obra o al entregar el almacén. El residente de obra los revisa y el
        administrador corporativo los recibe; cualquiera de ellos puede devolverlos con una observación.
      </p>
    </div>
    <ListaInventariosFinales actor="empleado" ruta-detalle="empleado-inventario-final-ver" vacio="Todavía no hay inventarios finales de tus obras." />
  </EmpleadoLayout>
</template>
