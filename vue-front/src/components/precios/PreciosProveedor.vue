<script setup>
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { resumenPrecios } from '@/api/preciosProveedor'
import AprobarPrecios from './AprobarPrecios.vue'
import CuadroComparativo from './CuadroComparativo.vue'
import HistorialPrecios from './HistorialPrecios.vue'

/**
 * «Precios de proveedor»: por proveedor (con APROBAR), cuadro comparativo e
 * historial de precios modificados. La pestaña y la lista van en la
 * dirección (?tab=comparativo&lista=5) para poder llegar directo.
 */
const props = defineProps({ actor: { type: String, required: true } })
const route = useRoute()
const router = useRouter()
const TABS = ['proveedor', 'comparativo', 'historial']
const tab = ref(TABS.includes(route.query.tab) ? route.query.tab : 'proveedor')
const lista = Number(route.query.lista) || null
const proveedor = Number(route.query.proveedor) || null
const resumen = ref(null)
const historial = ref(null)
const comparativo = ref(null)

async function cargarResumen() {
  try {
    resumen.value = await resumenPrecios(props.actor)
  } catch {
    resumen.value = null
  }
}
function cambiarTab(t) {
  router.replace({ query: { ...route.query, tab: t } })
  if (t === 'historial') historial.value?.recargar()
  if (t === 'comparativo') comparativo.value?.recargar()
}
function cambiarLista(id) {
  if (tab.value === 'comparativo') router.replace({ query: { ...route.query, lista: id || undefined } })
}
onMounted(cargarResumen)
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Precios de proveedor</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          Precios que enviaron los proveedores a las listas de Logística.
          <template v-if="resumen">Aprueba: <strong>{{ resumen.modo_texto.toLowerCase() }}</strong>.</template>
        </p>
      </div>
      <el-tag v-if="resumen?.quien" :type="resumen.pendientes ? 'warning' : 'success'" size="large" data-pendientes>
        {{ resumen.pendientes ? `${resumen.pendientes} precio(s) por aprobar` : 'No tienes precios por aprobar' }}
      </el-tag>
    </div>
    <el-tabs v-model="tab" @tab-change="cambiarTab">
      <el-tab-pane label="Por proveedor" name="proveedor">
        <AprobarPrecios :actor="actor" :proveedor-inicial="proveedor" :lista-inicial="tab === 'proveedor' ? lista : null" @decidido="cargarResumen" />
      </el-tab-pane>
      <el-tab-pane label="Cuadro comparativo" name="comparativo" lazy>
        <CuadroComparativo ref="comparativo" :actor="actor" :lista-inicial="lista" @lista="cambiarLista" />
      </el-tab-pane>
      <el-tab-pane label="Historial de precios modificados" name="historial" lazy>
        <HistorialPrecios ref="historial" :actor="actor" />
      </el-tab-pane>
    </el-tabs>
  </div>
</template>
