<script setup>
import { computed } from 'vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaProveedores from '@/components/TablaProveedores.vue'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * Relación de proveedores para los empleados. Si su área tiene Logística,
 * aprueba o pasa a inactivo; si solo tiene Administración, ve y descarga.
 */
const authStore = useAuthStore()
const esLogistica = computed(() => (authStore.empleado?.modulos || []).some((m) => m.valor === 'logistica'))
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Relación de proveedores</h2>
      <p v-if="esLogistica" class="text-sm text-gray-500 dark:text-gray-400">
        Proveedores que se registraron con tus links. Cada uno llena sus datos y sus cuentas bancarias; tú los apruebas. Abre una fila (flecha
        de la izquierda) para ver todos sus datos y sus cuentas.
      </p>
      <p v-else class="text-sm text-gray-500 dark:text-gray-400">
        Proveedores de tu empresa con sus cuentas bancarias. Los aprueba el área de Logística; aquí puedes verlos y descargarlos en Excel.
      </p>
    </div>

    <TablaProveedores actor="empleado" :editable="esLogistica" />
  </EmpleadoLayout>
</template>
