<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Download, Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import { opcionesListaTraslados, listarRobosDe, excelRobos } from '@/api/trasladosAlmacen'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { nombreAlmacen, errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Ver salida de materiales por pérdida o robo» (hojas de gerencia y del
 * administrador), solo ver: una fila por material robado o extraviado, con
 * las columnas de la hoja. Filtros por estado (OK / anulado), motivo,
 * almacén y texto; Excel con esos filtros. quien: 'logistica' | 'empleado' | 'staff'.
 */
const props = defineProps({
  quien: { type: String, required: true },
})

const estado = ref('')
const motivo = ref('')
const almacenId = ref(null)
const buscar = ref('')
const almacenes = ref([])
const filas = ref([])
const total = ref(0)
const porEstado = ref({})
const porMotivo = ref({})
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)
const descargando = ref(false)

const filtros = () => ({
  estado: estado.value || undefined,
  motivo: motivo.value || undefined,
  almacen_id: almacenId.value || undefined,
  buscar: buscar.value.trim() || undefined,
})

async function cargar() {
  cargando.value = true
  try {
    const r = await listarRobosDe(props.quien, { ...filtros(), page: pagina.value, por_pagina: porPagina })
    filas.value = r.data
    total.value = r.total
    porEstado.value = r.por_estado || {}
    porMotivo.value = r.por_motivo || {}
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
watch([estado, motivo, almacenId], desdeLaPrimera)
const todas = computed(() => Object.values(porEstado.value).reduce((s, n) => s + n, 0))

async function descargar() {
  descargando.value = true
  try {
    descargarArchivo(await excelRobos(props.quien, filtros()), 'salidas-por-robo-o-extravio.xlsx')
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
      <span class="titulo-hoja">VER SALIDA DE MATERIALES POR PÉRDIDA O ROBO</span>
      <el-tag type="info" size="small">Solo ver</el-tag>
      <div class="flex-1" />
      <el-select v-model="almacenId" clearable filterable placeholder="Todos los almacenes" class="!w-64" data-robo-filtro-almacen>
        <el-option v-for="a in almacenes" :key="a.id" :label="nombreAlmacen(a)" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, código, N.º, guía o documento" class="!w-72" data-robo-buscar />
      <el-button :icon="Download" :loading="descargando" data-robo-excel @click="descargar">Excel</el-button>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-radio-group v-model="estado" size="small">
        <el-radio-button value="" data-robo-pestana="todas">Todas ({{ todas }})</el-radio-button>
        <el-radio-button value="registrado" data-robo-pestana="registrado">Salida OK ({{ porEstado.registrado || 0 }})</el-radio-button>
        <el-radio-button value="anulado" data-robo-pestana="anulado">Anuladas ({{ porEstado.anulado || 0 }})</el-radio-button>
      </el-radio-group>
      <el-radio-group v-model="motivo" size="small">
        <el-radio-button value="" data-robo-motivo="todos">Robo y extravío</el-radio-button>
        <el-radio-button value="robo" data-robo-motivo="robo">Robo ({{ porMotivo.robo || 0 }})</el-radio-button>
        <el-radio-button value="extravio" data-robo-motivo="extravio">Extravío ({{ porMotivo.extravio || 0 }})</el-radio-button>
      </el-radio-group>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargando">
      <el-table :data="filas" border size="small" class="tabla-excel" row-key="id" empty-text="No hay salidas por robo o extravío.">
        <el-table-column label="ITEM" width="92" fixed="left">
          <template #default="{ row }"><span class="font-mono" :data-robo-numero="row.id">{{ row.numero }}</span><div class="text-xs text-gray-400">{{ row.almacen?.codigo }}</div></template>
        </el-table-column>
        <el-table-column label="DESCRIPCIÓN" width="150" fixed="left">
          <template #default="{ row }">
            {{ row.descripcion }}
            <div v-for="p in row.prestamos" :key="p.prestamo + '-' + p.item" class="text-xs text-orange-600">Prestado por {{ p.presto }} ({{ p.prestamo }}): {{ cantidad(p.cantidad) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="CANTIDAD" width="80" align="right"><template #default="{ row }">{{ cantidad(row.cantidad) }}</template></el-table-column>
        <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="85" />
        <el-table-column label="ESTADO DE MATERIAL" width="95"><template #default="{ row }">{{ row.estado_material_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CONDICIÓN DE MATERIAL" width="105"><template #default="{ row }">{{ row.condicion_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CÓDIGO DE INVENTARIO" width="95"><template #default="{ row }">{{ row.codigo_inventario }}</template></el-table-column>
        <el-table-column label="REFERENCIA DE REQUERIMIENTO" width="120" class-name="col-naranja"><template #default="{ row }">{{ row.requerimientos }}</template></el-table-column>
        <el-table-column label="ÁREA SOLICITADA" width="120"><template #default="{ row }">{{ row.area }}<div v-if="row.ubicacion" class="text-xs text-gray-500">{{ row.ubicacion }}</div></template></el-table-column>
        <el-table-column label="N.º DE GUÍA DE LA COMPRA" width="105"><template #default="{ row }"><span :data-robo-guia="row.id">{{ row.guias_compra }}</span></template></el-table-column>
        <el-table-column label="MOTIVO" width="90"><template #default="{ row }">{{ row.motivo_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="FECHA DE ROBO" width="95" class-name="col-amarilla"><template #default="{ row }">{{ fechaCorta(row.fecha_robo) }}</template></el-table-column>
        <el-table-column label="COMENTARIO" width="150" class-name="col-celeste-fuerte"><template #default="{ row }">{{ row.comentario }}</template></el-table-column>
        <el-table-column label="DOC. SUSTENTARIO" width="140" class-name="col-azul-oscuro"><template #default="{ row }">{{ row.documento_sustento }}</template></el-table-column>
        <el-table-column label="FECHA DE SALIDA DE MATERIAL" width="100" class-name="col-amarilla"><template #default="{ row }">{{ fechaCorta(row.fecha_salida) }}</template></el-table-column>
        <el-table-column label="SALIDA" width="110" fixed="right" class-name="col-celeste-fuerte">
          <template #default="{ row }">
            <span v-if="row.estado === 'registrado'" class="font-bold" :data-robo-estado="row.id">OK</span>
            <template v-else>
              <el-tag type="info" size="small" :data-robo-estado="row.id">ANULADO</el-tag>
              <div class="text-xs">{{ row.motivo_anulacion }}</div>
            </template>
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
.titulo-hoja {
  background-color: #c55a11;
  color: #fff;
  font-weight: 600;
  font-size: 0.85rem;
  padding: 0.35rem 0.8rem;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #5bc0eb !important;
  color: #000;
  font-weight: 600;
}
.tabla-excel :deep(th.col-naranja.el-table__cell),
.tabla-excel :deep(td.col-naranja) {
  background-color: #ffc000 !important;
  color: #000;
}
.tabla-excel :deep(th.col-amarilla.el-table__cell),
.tabla-excel :deep(td.col-amarilla) {
  background-color: #ffff00 !important;
  color: #000;
}
.tabla-excel :deep(th.col-celeste-fuerte.el-table__cell) {
  background-color: #00b0f0 !important;
  color: #000;
}
.tabla-excel :deep(th.col-azul-oscuro.el-table__cell) {
  background-color: #0070c0 !important;
  color: #fff;
}
</style>
