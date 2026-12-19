<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import ListaInventariosFinales from '@/components/inventarioFinal/ListaInventariosFinales.vue'

/** «Inventario final» del almacenero: sus almacenes de obra y los inventarios que ve. */
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Inventario final</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Al terminar la obra (FINAL) o al entregar el almacén a otro almacenero (TRANSFERENCIA), elabora el inventario con el stock actual,
        escribe el estado y la condición de cada material y envíalo. Lo revisa el residente de obra y lo recibe el administrador corporativo.
      </p>
    </div>
    <ListaInventariosFinales actor="empleado" ruta-detalle="empleado-inventario-final-ver" elaborar />
  </EmpleadoLayout>
</template>
