<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { misAlmacenesRecepcion, listarRecepciones } from '@/api/recepcionAlmacen'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { ITEM_TIPO, ITEM_TEXTO } from '@/utils/envioAlmacen'

/**
 * «2.1 Agregar requerimiento a almacén» (responsable del almacén), según la
 * hoja «Parte de módulo de almacén»: lo que el logístico mandó a mis
 * almacenes. Status «RUTA» = llegó la guía y falta registrar el ingreso:
 * al hacer clic se abre la tabla de productos.
 */
const router = useRouter()
const route = useRoute()
const almacenes = ref([])
const almacenId = ref(route.query.almacen ? Number(route.query.almacen) : null)
const ver = ref(route.query.ver === 'todos' ? 'todos' : 'por_recibir')
const buscar = ref('')
const filas = ref([])
const total = ref(0)
const porRecibir = ref(0)
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)
const sinAlmacenes = computed(() => !cargando.value && !almacenes.value.length)

async function cargar() {
  cargando.value = true
  try {
    if (!almacenes.value.length) almacenes.value = (await misAlmacenesRecepcion()).data
    if (!almacenes.value.length) return
    const r = await listarRecepciones({ almacen_id: almacenId.value || undefined, ver: ver.value, buscar: buscar.value.trim() || undefined, page: pagina.value, por_pagina: porPagina })
    filas.value = r.data
    total.value = r.total
    porRecibir.value = r.por_recibir
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargar()
}, 400)
watch([ver, almacenId], () => {
  pagina.value = 1
  router.replace({ query: { ...route.query, ver: ver.value, almacen: almacenId.value || undefined } })
  cargar()
})

const abrir = (f) => router.push({ name: 'empleado-recepcion', params: { id: f.id } })
const ambito = (f) => (f.ambito === 'proyecto' ? `PROYECTO ${f.proyecto || ''}`.trim() : 'CORPORATIVO')

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Agregar requerimiento a almacén</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Material que el logístico mandó a tus almacenes. Con status <b>RUTA</b> falta registrar su ingreso: haz clic para ver los productos,
        anotar lo que llegó y agregarlo al almacén.
      </p>
    </div>

    <el-alert v-if="sinAlmacenes" type="info" show-icon :closable="false" data-sin-almacenes
      title="No eres responsable de ningún almacén. El gerente te asigna como responsable en «Almacenes»." />

    <template v-else>
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos mis almacenes" class="!w-72" data-filtro-almacen>
          <el-option v-for="a in almacenes" :key="a.id" :label="`${a.nombre} (${a.codigo})`" :value="a.id">
            <span>{{ a.nombre }}</span>
            <span v-if="a.por_recibir" class="text-xs text-amber-600 ml-2">{{ a.por_recibir }} por recibir</span>
          </el-option>
        </el-select>
        <div v-else-if="almacenes.length === 1" class="text-sm" data-mi-almacen>
          Almacén: <b>{{ almacenes[0].nombre }}</b> <span class="text-gray-500">({{ almacenes[0].tipo_texto }})</span>
        </div>
        <el-radio-group v-model="ver" size="small" data-pestanas>
          <el-radio-button value="por_recibir" data-tab="por_recibir">Por recibir ({{ porRecibir }})</el-radio-button>
          <el-radio-button value="todos" data-tab="todos">Todos</el-radio-button>
        </el-radio-group>
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Guía, requerimiento, área o proveedor" class="!w-72" data-buscar
          @input="buscarLuego" @clear="buscarLuego" />
      </div>

      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table v-loading="cargando" :data="filas" class="tabla-excel" size="small" empty-text=" " data-tabla-recepciones>
          <el-table-column label="ÍTEM" type="index" width="55" align="center" :index="(i) => (pagina - 1) * porPagina + i + 1" />
          <el-table-column label="N.º DE REQ." width="140">
            <template #default="{ row }">
              <div class="font-mono">{{ row.requerimiento_numero }}</div>
              <div class="text-xs text-gray-500">{{ ambito(row) }}</div>
            </template>
          </el-table-column>
          <el-table-column label="ÁREA" width="150" prop="area" />
          <el-table-column label="ORDEN / PROVEEDOR" min-width="180">
            <template #default="{ row }">
              <div v-if="row.orden_numero" class="font-mono">{{ row.orden_numero }}</div>
              <el-tag v-else size="small" type="warning">Orden por generar</el-tag>
              <div class="text-xs text-gray-500">{{ row.proveedor }}</div>
            </template>
          </el-table-column>
          <el-table-column label="N.º DE GUÍA" width="120">
            <template #default="{ row }">
              <div class="font-mono">{{ row.guia }}</div>
              <div class="text-xs text-gray-500">{{ fechaCorta(row.guia_fecha) }}</div>
            </template>
          </el-table-column>
          <el-table-column v-if="almacenes.length > 1" label="ALMACÉN" width="150">
            <template #default="{ row }">{{ row.almacen?.nombre }}</template>
          </el-table-column>
          <el-table-column label="LLEGÓ LA GUÍA" width="120">
            <template #default="{ row }">{{ fechaHora(row.enviado_en).texto }}</template>
          </el-table-column>
          <el-table-column label="STATUS" width="170">
            <template #default="{ row }">
              <el-button v-if="row.en_ruta" type="warning" size="small" :data-ruta="row.guia" @click="abrir(row)">RUTA ({{ row.en_ruta }})</el-button>
              <el-button v-else-if="row.reingresos_en_ruta" type="primary" size="small" :data-reingreso="row.guia" @click="abrir(row)">REINGRESO ({{ row.reingresos_en_ruta }})</el-button>
              <el-link v-else type="primary" :data-abrir="row.guia" @click="abrir(row)">Ver</el-link>
              <div class="mt-0.5">
                <el-tag v-for="(n, estado) in row.estado_almacen" v-show="!['en_ruta', 'reingreso_en_ruta'].includes(estado)" :key="estado" size="small" :type="ITEM_TIPO[estado]" class="mr-1">
                  {{ n }} {{ ITEM_TEXTO[estado]?.toLowerCase() }}
                </el-tag>
              </div>
            </template>
          </el-table-column>
        </el-table>
        <div v-if="!cargando && !filas.length" class="p-8 text-center text-sm text-gray-500" data-vacio>
          {{ buscar ? 'Nada con esa búsqueda.' : ver === 'por_recibir' ? 'No hay material en ruta a tus almacenes.' : 'Todavía no llegó material a tus almacenes.' }}
        </div>
      </section>

      <div v-if="total > porPagina" class="mt-3 flex justify-end">
        <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
      </div>
    </template>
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
