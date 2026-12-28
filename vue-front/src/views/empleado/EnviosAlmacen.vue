<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { listarOrdenesEnvio, listarSinOrdenEnvio } from '@/api/enviosAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { ENVIO_TIPO, ITEM_TIPO, ITEM_TEXTO } from '@/utils/envioAlmacen'

/**
 * «Envío a almacén» (Logística), según la hoja «Parte de módulo de
 * logístico»: órdenes enviadas al proveedor. Por cada una, «Verificar el
 * material» abre los 3 pasos (marcar productos y almacén, registrar la
 * guía, enviar el PDF de la guía al almacén). A la derecha, lo que el
 * almacén va registrando: estado de material, comentario y estado.
 * «Sin orden»: requerimientos con la orden «después de recibir», una fila
 * por proveedor; el material va al almacén antes de hacer la orden.
 */
const router = useRouter()
const route = useRoute()
const ver = ref(route.query.ver === 'todas' ? 'todas' : 'pendientes')
const tipo = ref(route.query.tipo === 'sin-orden' ? 'sin-orden' : 'con-orden')
const sinOrden = computed(() => tipo.value === 'sin-orden')
const buscar = ref('')
const filas = ref([])
const total = ref(0)
const pendientes = ref(0)
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)

let pedido = 0 // si llega tarde la otra pestaña, no tapa a esta
async function cargar() {
  const n = ++pedido
  cargando.value = true
  try {
    const r = await (sinOrden.value ? listarSinOrdenEnvio : listarOrdenesEnvio)({ ver: ver.value, buscar: buscar.value.trim() || undefined, page: pagina.value, por_pagina: porPagina })
    if (n !== pedido) return
    filas.value = r.data
    total.value = r.total
    pendientes.value = r.pendientes
  } catch (e) {
    if (n === pedido) ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    if (n === pedido) cargando.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargar()
}, 400)
watch([ver, tipo], ([v, t]) => {
  pagina.value = 1
  router.replace({ query: { ...route.query, ver: v, tipo: t } })
  cargar()
})

const verificar = (fila) => router.push(fila.sin_orden
  ? { name: 'empleado-envio-almacen-sin-orden', params: { reqEnvio: fila.id } }
  : { name: 'empleado-envio-almacen-nuevo', params: { orden: fila.id } })
const abrir = (envio) => router.push({ name: 'empleado-envio-almacen', params: { id: envio.id } })
const ambito = (f) => (f.ambito === 'proyecto' ? `PROYECTO ${f.proyecto || ''}`.trim() : 'CORPORATIVO')
const vigentes = (f) => f.envios.filter((e) => e.estado !== 'anulado')
const comentarios = (f) => [...new Set(vigentes(f).flatMap((e) => e.comentarios))]
const vacio = computed(() => !cargando.value && !filas.value.length)

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Envío a almacén</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Cuando el proveedor despacha el material de una orden: verifica qué productos manda, elige el almacén, registra la guía y
        envía su PDF al correo de guías del almacén. El almacén confirma lo que llegó.
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="tipo" size="small" data-tipo-envio>
        <el-radio-button value="con-orden" data-tipo="con-orden">Con orden</el-radio-button>
        <el-radio-button value="sin-orden" data-tipo="sin-orden">Sin orden (se hace después)</el-radio-button>
      </el-radio-group>
      <el-radio-group v-model="ver" size="small" data-pestanas>
        <el-radio-button value="pendientes" data-tab="pendientes">Por enviar ({{ pendientes }})</el-radio-button>
        <el-radio-button value="todas" data-tab="todas">Todas</el-radio-button>
      </el-radio-group>
      <el-input
        v-model="buscar"
        :prefix-icon="Search"
        clearable
        placeholder="N.º de orden o requerimiento, proveedor, RUC o área"
        class="!w-80"
        data-buscar
        @input="buscarLuego"
        @clear="buscarLuego"
      />
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" class="tabla-excel" size="small" empty-text=" " data-tabla-envios>
        <el-table-column label="ÍTEM" type="index" width="50" align="center" :index="(i) => (pagina - 1) * porPagina + i + 1" />
        <el-table-column label="N.º DE REQUERIMIENTO" width="135">
          <template #default="{ row }">
            <div class="font-mono">{{ row.requerimiento_numero }}</div>
            <div class="text-xs text-gray-500">{{ ambito(row) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ÁREA" width="140">
          <template #default="{ row }">{{ row.area }}</template>
        </el-table-column>
        <el-table-column label="N.º DE ORDEN" width="150">
          <template #default="{ row }">
            <el-tag v-if="row.sin_orden" size="small" type="warning">Orden después</el-tag>
            <div v-else class="font-mono whitespace-nowrap">{{ row.tipo_orden_abreviatura }} {{ row.numero }}</div>
            <div class="text-xs text-gray-500 leading-tight">{{ row.proveedor?.razon_social }}</div>
          </template>
        </el-table-column>
        <el-table-column label="GUÍA DE PROVEEDOR" width="115">
          <template #default="{ row }">
            <div v-for="g in row.guias_proveedor" :key="g" class="font-mono text-xs">{{ g }}</div>
            <span v-if="!row.guias_proveedor.length" class="text-xs text-gray-400" title="Sale de «Mis comprobantes» del proveedor">—</span>
          </template>
        </el-table-column>
        <el-table-column label="VERIFICAR EL MATERIAL" width="130" align="center">
          <template #default="{ row }">
            <el-button v-if="row.por_mandar > 0" type="primary" size="small" :data-verificar="row.numero || row.requerimiento_numero" @click="verificar(row)">Verificar</el-button>
            <span v-else class="font-semibold text-green-600">OK</span>
            <div v-if="row.por_mandar > 0" class="text-xs text-gray-500 mt-0.5">{{ row.por_mandar }} de {{ row.productos }} por mandar</div>
          </template>
        </el-table-column>
        <el-table-column label="GUÍAS ENVIADAS A ALMACÉN" min-width="200">
          <template #default="{ row }">
            <div v-for="e in row.envios" :key="e.id" class="flex items-center gap-1.5 py-0.5">
              <el-link type="primary" class="font-mono !text-xs !whitespace-nowrap" :data-abrir-envio="e.id" @click="abrir(e)">{{ e.guia || 'Sin guía' }}</el-link>
              <el-tag size="small" :type="ENVIO_TIPO[e.estado]">{{ e.estado_texto }}</el-tag>
              <span class="text-xs text-gray-500 truncate">{{ e.almacen }}</span>
              <span v-for="o in e.ordenes" :key="o.id" class="text-xs font-mono whitespace-nowrap" data-orden-generada>{{ o.numero }}</span>
            </div>
            <span v-if="!row.envios.length" class="text-xs text-gray-400">Aún no se envía</span>
          </template>
        </el-table-column>
        <el-table-column label="COMENTARIO DE ALMACÉN" width="150">
          <template #default="{ row }">
            <div v-for="c in comentarios(row)" :key="c" class="text-xs bg-yellow-100 dark:bg-yellow-900/40 rounded px-1 mb-0.5">{{ c }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ESTADO DE ALMACÉN" width="150">
          <template #default="{ row }">
            <div v-for="(n, estado) in row.estado_almacen" :key="estado" class="py-0.5" :data-estado-almacen="`${row.numero || row.requerimiento_numero}:${estado}`">
              <el-tag size="small" :type="ITEM_TIPO[estado]">{{ n }} {{ ITEM_TEXTO[estado]?.toLowerCase() }}</el-tag>
            </div>
            <span v-if="!Object.keys(row.estado_almacen).length" class="text-xs text-gray-400">—</span>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="vacio" class="p-8 text-center text-sm text-gray-500" data-vacio>
        <template v-if="buscar">Nada con esa búsqueda.</template>
        <template v-else-if="sinOrden">No hay material {{ ver === 'pendientes' ? 'por enviar' : '' }} sin orden. Aquí aparecen los requerimientos marcados «Generar orden: después de recibir en almacén» cuando el proveedor da su OK.</template>
        <template v-else-if="ver === 'pendientes'">No hay material por enviar al almacén. Cuando envíes una orden al proveedor, aparecerá aquí.</template>
        <template v-else>No hay órdenes enviadas al proveedor todavía.</template>
      </div>
    </section>

    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>
  </EmpleadoLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
</style>
