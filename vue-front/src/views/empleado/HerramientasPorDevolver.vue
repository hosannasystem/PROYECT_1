<script setup>
import { ref, computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import HerramientasPorDevolver from '@/components/vales/HerramientasPorDevolver.vue'
import { opcionesDespacho } from '@/api/valesDespacho'

/**
 * «Herramientas por devolver», por trabajador.
 * - Área (meta.quien = 'area'): lo que salió con los vales retornables de su área.
 * - Almacenero (meta.quien = 'almacen'): lo que salió de sus almacenes.
 */
const route = useRoute()
const quien = computed(() => route.meta.quien || 'area')
const almacenes = ref([])
const listo = ref(false)

// La misma pantalla sirve a dos menús: al pasar de uno a otro se vuelve a armar.
watch(quien, async (q) => {
  listo.value = false
  almacenes.value = []
  if (q === 'almacen') {
    try {
      almacenes.value = (await opcionesDespacho()).almacenes
    } catch {
      /* sin filtro de almacén */
    }
  }
  listo.value = true
}, { immediate: true })
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-3">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">{{ quien === 'almacen' ? 'Herramientas por devolver al almacén' : 'Herramientas por devolver' }}</h2>
      <p class="text-sm text-gray-500">
        Lo que cada persona (trabajador o staff) tiene en su poder de los vales de salida retornables
        {{ quien === 'almacen' ? 'de tus almacenes' : 'de tu área' }}, con lo que ya devolvió y los días de atraso.
        <span v-if="quien === 'area'">Desde aquí puedes hacer el vale de entrada.</span>
      </p>
    </div>
    <HerramientasPorDevolver v-if="listo" :key="quien" :quien="quien" :almacenes="almacenes" />
  </EmpleadoLayout>
</template>
