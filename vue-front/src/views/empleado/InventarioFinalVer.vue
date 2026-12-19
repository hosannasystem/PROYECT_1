<script setup>
import { computed } from 'vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import DetalleInventarioFinal from '@/components/inventarioFinal/DetalleInventarioFinal.vue'
import { useAuthStore } from '@/stores/AuthStore'

defineProps({ id: { type: [String, Number], required: true } })

// Vuelve a la lista que tiene en su menú: la del almacenero o la de consulta.
const authStore = useAuthStore()
const rutaLista = computed(() =>
  (authStore.empleado?.modulos || []).some((m) => m.valor === 'almacen') ? 'empleado-inventario-final' : 'empleado-inventarios-finales',
)
</script>

<template>
  <EmpleadoLayout>
    <DetalleInventarioFinal :id="id" :key="id" actor="empleado" :ruta-lista="rutaLista" />
  </EmpleadoLayout>
</template>
