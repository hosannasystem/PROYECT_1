<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Download, Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import { opcionesListaTraslados, listarDevolucionesDe, excelDevoluciones } from '@/api/trasladosAlmacen'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { DEVOLUCION_TEXTO, DEVOLUCION_TIPO, nombreAlmacen, errorDe } from '@/utils/trasladoAlmacen'

/**
 * Devoluciones de lo prestado («Salida / Entrada de material entre
 * almacenes»), solo ver: una fila por material, con lo que llenó el almacén
 * de obra (guía de salida, estado, condición) y lo que llenó el almacén que
 * recibe (guía de entrada, ubicación en almacén de sede, conforme). Filtros
 * por estado, almacén (sale de él o llega a él) y texto; Excel con esos
 * filtros. quien: 'logistica' | 'empleado' | 'staff'.
 */
const props = defineProps({
  quien: { type: String, required: true },
})

const estado = ref('')
const almacenId = ref(null)
const buscar = ref('')
const almacenes = ref([])
const filas = ref([])
const total = ref(0)
const porEstado = ref({})
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)
const descargando = ref(false)

const filtros = () => ({ estado: estado.value || undefined, almacen_id: almacenId.value || undefined, buscar: buscar.value.trim() || undefined })

async function cargar() {
  cargando.value = true
  try {
    const r = await listarDevolucionesDe(props.quien, { ...filtros(), page: pagina.value, por_pagina: porPagina })
    filas.value = r.data
    total.value = r.total
    porEstado.value = r.por_estado || {}
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
}
const desdeLaPrimera = () => {
  pagina.value = 1
  cargar()
}
watch(buscar, useDebounceFn(desdeLaPrimera, 400))
watch([estado, almacenId], desdeLaPrimera)
const pestanas = computed(() => [
  { valor: '', texto: 'Todas', n: Object.values(porEstado.value).reduce((s, n) => s + n, 0) },
  ...Object.entries(DEVOLUCION_TEXTO).map(([valor, texto]) => ({ valor, texto, n: porEstado.value[valor] || 0 })),
])

async function descargar() {
  descargando.value = true
  try {
    descargarArchivo(await excelDevoluciones(props.quien, filtros()), 'devoluciones-entre-almacenes.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    descargando.value = false
  }
}

onMounted(async () => {
  cargar()
  try {
    almacenes.value = (await opcionesListaTraslados(props.quien)).almacenes
  } catch {
    // Sin la lista de almacenes solo falta ese filtro.
  }
})
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <span class="text-sm text-gray-600 dark:text-gray-300">Lo prestado que el almacén de obra devolvió al almacén que lo prestó.</span>
      <el-tag type="info" size="small">Solo ver</el-tag>
      <div class="flex-1" />
      <el-select v-model="almacenId" clearable filterable placeholder="Todos los almacenes" class="!w-64" data-dev-filtro-almacen>
        <el-option v-for="a in almacenes" :key="a.id" :label="nombreAlmacen(a)" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, código, N.º o guía" class="!w-72" data-dev-buscar />
      <el-button :icon="Download" :loading="descargando" data-dev-excel @click="descargar">Excel</el-button>
    </div>

    <el-radio-group v-model="estado" size="small" class="mb-3 flex-wrap">
      <el-radio-button v-for="p in pestanas" :key="p.valor" :value="p.valor" :data-dev-pestana="p.valor || 'todas'">{{ p.texto }} ({{ p.n }})</el-radio-button>
    </el-radio-group>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargando">
      <el-table :data="filas" border size="small" class="tabla-excel" row-key="id" empty-text="No hay devoluciones entre almacenes.">
        <el-table-column label="N.º" width="92" fixed="left">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span><div class="text-xs text-gray-400">ítem {{ row.item }}</div></template>
        </el-table-column>
        <el-table-column label="DESCRIPCIÓN" prop="descripcion" width="145" fixed="left" />
        <el-table-column label="CANT." width="70" align="right">
          <template #default="{ row }">{{ cantidad(row.cantidad) }}<div class="text-xs text-gray-400">{{ row.unidad }}</div></template>
        </el-table-column>
        <el-table-column label="ESTADO DE MATERIAL" width="90"><template #default="{ row }">{{ row.estado_material_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CONDICIÓN" width="95"><template #default="{ row }">{{ row.condicion_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CÓDIGO DE INVENTARIO" width="92"><template #default="{ row }">{{ row.codigo_inventario }}</template></el-table-column>
        <el-table-column label="N.º GUÍA DE LA COMPRA" width="95"><template #default="{ row }">{{ row.guias_compra }}</template></el-table-column>
        <el-table-column label="ALMACÉN DE SALIDA" width="105" class-name="col-amarilla"><template #default="{ row }">{{ row.origen?.codigo }}<div class="text-xs">{{ row.origen?.nombre }}</div></template></el-table-column>
        <el-table-column label="ALMACÉN DESTINO FINAL" width="105" class-name="col-amarilla"><template #default="{ row }">{{ row.destino?.codigo }}<div class="text-xs">{{ row.destino?.nombre }}</div></template></el-table-column>
        <el-table-column label="PRÉSTAMO" width="85"><template #default="{ row }"><span class="font-mono text-xs">{{ row.prestamo }}</span><div class="text-xs text-gray-400">ítem {{ row.prestamo_item }}</div></template></el-table-column>
        <el-table-column label="N.º GUÍA DE SALIDA" width="95"><template #default="{ row }"><span :data-dev-guia-salida="row.id">{{ row.guia_salida }}</span></template></el-table-column>
        <el-table-column label="FECHA SALIDA" width="88" class-name="col-amarilla-clara"><template #default="{ row }">{{ fechaCorta(row.fecha_salida) }}</template></el-table-column>
        <el-table-column label="N.º GUÍA DE ENTRADA" width="95"><template #default="{ row }">{{ row.guia_entrada }}</template></el-table-column>
        <el-table-column label="UBICACIÓN EN ALMACÉN DE SEDE" width="100"><template #default="{ row }">{{ row.ubicacion_sede }}</template></el-table-column>
        <el-table-column label="FECHA DE RECEPCIÓN" width="90" class-name="col-amarilla-clara"><template #default="{ row }">{{ fechaCorta(row.fecha_recepcion) }}</template></el-table-column>
        <el-table-column label="CONFORME" width="130" fixed="right" class-name="col-azul">
          <template #default="{ row }">
            <span v-if="row.estado === 'conforme'" class="font-bold" :data-dev-estado="row.id">OK</span>
            <span v-else-if="row.estado === 'observado'" class="font-bold" :data-dev-estado="row.id">OBSERVADO</span>
            <el-tag v-else :type="DEVOLUCION_TIPO[row.estado]" size="small" :data-dev-estado="row.id">{{ DEVOLUCION_TEXTO[row.estado] }}</el-tag>
            <div v-if="row.faltante" class="text-xs">FALTANTE: {{ cantidad(row.faltante) }}</div>
            <div v-if="row.comentario" class="text-xs">{{ row.comentario }}</div>
            <div v-if="row.motivo_anulacion" class="text-xs opacity-80">{{ row.motivo_anulacion }}</div>
          </template>
        </el-table-column>
      </el-table>
    </div>
    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next" @current-change="cargar" />
    </div>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #0070c0 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-excel :deep(th.col-amarilla.el-table__cell),
.tabla-excel :deep(td.col-amarilla) {
  background-color: #ffc000 !important;
  color: #000;
}
.tabla-excel :deep(th.col-azul.el-table__cell),
.tabla-excel :deep(td.col-azul) {
  background-color: #0070c0 !important;
  color: #fff;
}
.tabla-excel :deep(th.col-amarilla-clara.el-table__cell),
.tabla-excel :deep(td.col-amarilla-clara) {
  background-color: #ffff00 !important;
  color: #000;
}
</style>
