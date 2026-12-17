<script setup>
import { computed } from 'vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaRequerimientos from '@/components/TablaRequerimientos.vue'
import { useAuthStore } from '@/stores/AuthStore'

/** Logística los gestiona (empieza en «Aprobados»); Administración solo ve. */
const authStore = useAuthStore()
const esLogistica = computed(() => (authStore.empleado?.modulos || []).some((m) => m.valor === 'logistica'))
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-2">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Requerimientos</h2>
      <p v-if="esLogistica" class="text-sm text-gray-500 dark:text-gray-400">
        Requerimientos de las áreas corporativas y de proyecto. En «Por enviar a proveedor» están los aprobados: presiona <strong>OK</strong> para elegir el proveedor de cada producto y enviarlo. El seguimiento cambia solo cuando el proveedor responde.
      </p>
      <p v-else class="text-sm text-gray-500 dark:text-gray-400">Todos los requerimientos de la empresa y su estado. Ábrelos con el ojo para ver el detalle y descargar el PDF.</p>
    </div>
    <TablaRequerimientos actor="empleado" :estado-inicial="esLogistica ? 'aprobado' : ''" />
  </EmpleadoLayout>
</template>
