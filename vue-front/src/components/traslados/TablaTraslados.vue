<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Download, Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import { opcionesListaTraslados, listarTrasladosDe, excelTraslados, anularItemTraslado } from '@/api/trasladosAlmacen'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { TRASLADO_TEXTO, TRASLADO_TIPO, nombreAlmacen, errorDe } from '@/utils/trasladoAlmacen'
import TablaDevoluciones from '@/components/traslados/TablaDevoluciones.vue'
import TablaRobos from '@/components/traslados/TablaRobos.vue'

/**
 * Lista del «Movimiento entre almacenes» (hoja «Parte de logístico»): una
 * fila por material, con el estado que puso el responsable del almacén de
 * origen, la guía de envío, el tiempo de uso, la fecha de salida y, cuando
 * llega, la recepción. Al desplegar una fila: quién la pidió y revisó, de
 * qué filas del stock salió y cómo se recibió. La columna DEVOLUCIÓN dice
 * si el préstamo ya volvió (DEVUELTO / DEVUELTO PARCIAL); la pestaña
 * «Devoluciones» muestra cada devolución. Filtros por estado, almacén
 * (sale de él o llega a él) y texto; descarga en Excel con esos filtros.
 *
 * quien: 'logistica' (el logístico: además anula lo que no salió),
 * 'empleado' (residente y administradores, solo ver) o 'staff' (gerente).
 */
const props = defineProps({
  quien: { type: String, required: true },
})

const seccion = ref('movimientos') // movimientos | devoluciones (lo prestado que volvió) | robos (salidas por robo o extravío)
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
const puedeAnular = computed(() => props.quien === 'logistica')

const filtros = () => ({ estado: estado.value || undefined, almacen_id: almacenId.value || undefined, buscar: buscar.value.trim() || undefined })

async function cargar() {
  cargando.value = true
  try {
    const r = await listarTrasladosDe(props.quien, { ...filtros(), page: pagina.value, por_pagina: porPagina })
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
  { valor: '', texto: 'Todos', n: Object.values(porEstado.value).reduce((s, n) => s + n, 0) },
  ...Object.entries(TRASLADO_TEXTO).map(([valor, texto]) => ({ valor, texto, n: porEstado.value[valor] || 0 })),
])

async function descargar() {
  descargando.value = true
  try {
    descargarArchivo(await excelTraslados(props.quien, filtros()), 'movimiento-entre-almacenes.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    descargando.value = false
  }
}

async function anular(f) {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`Anular el ítem ${f.item} (${f.descripcion}) de la solicitud ${f.numero}. Escribe el motivo:`, 'Anular', {
      confirmButtonText: 'Anular',
      cancelButtonText: 'Volver',
      inputValidator: (v) => (v && v.trim() ? true : 'Escribe el motivo.'),
    }))
  } catch {
    return
  }
  try {
    const r = await anularItemTraslado(f.id, motivo)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo anular.'))
  }
  cargar()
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
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Movimiento entre almacenes</h2>
      <el-tag v-if="!puedeAnular" type="info" size="small">Solo ver</el-tag>
      <div class="flex-1" />
      <template v-if="seccion === 'movimientos'">
      <el-select v-model="almacenId" clearable filterable placeholder="Todos los almacenes" class="!w-64" data-filtro-almacen>
        <el-option v-for="a in almacenes" :key="a.id" :label="nombreAlmacen(a)" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, N.º de solicitud o guía" class="!w-72" data-buscar />
      <el-button :icon="Download" :loading="descargando" data-excel @click="descargar">Excel</el-button>
      </template>
      <slot name="acciones" />
    </div>

    <el-tabs v-model="seccion">
      <el-tab-pane name="movimientos"><template #label><span data-seccion="movimientos">Movimientos (préstamos)</span></template></el-tab-pane>
      <el-tab-pane name="devoluciones"><template #label><span data-seccion="devoluciones">Devoluciones</span></template></el-tab-pane>
      <el-tab-pane name="robos"><template #label><span data-seccion="robos">Robos o extravíos</span></template></el-tab-pane>
    </el-tabs>

    <TablaDevoluciones v-if="seccion === 'devoluciones'" :quien="quien" />
    <TablaRobos v-else-if="seccion === 'robos'" :quien="quien" />
    <template v-else>

    <el-radio-group v-model="estado" size="small" class="mb-3 flex-wrap">
      <el-radio-button v-for="p in pestanas" :key="p.valor" :value="p.valor" :data-pestana="p.valor || 'todos'">{{ p.texto }} ({{ p.n }})</el-radio-button>
    </el-radio-group>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargando">
      <el-table :data="filas" border size="small" class="tabla-excel" row-key="id" :empty-text="puedeAnular ? 'Todavía no hay solicitudes. Presiona «Nueva solicitud».' : 'No hay movimientos entre almacenes.'">
        <el-table-column type="expand" width="34">
          <template #default="{ row }">
            <div class="px-4 py-2 text-sm space-y-1" :data-detalle="`${row.numero}-${row.item}`">
              <div><b>Pidió:</b> {{ row.logistico }} — {{ fechaHora(row.fecha) }}</div>
              <div><b>De:</b> {{ nombreAlmacen(row.origen) }} <b class="ml-2">a:</b> {{ nombreAlmacen(row.destino) }}</div>
              <div v-if="row.revisado_nombre"><b>{{ row.estado === 'rechazado' ? 'Rechazó' : 'Aprobó' }}:</b> {{ row.revisado_nombre }}</div>
              <template v-if="row.salidas?.length">
                <div class="font-semibold mt-2">Salió de</div>
                <el-table :data="row.salidas" size="small" border class="!w-auto max-w-3xl">
                  <el-table-column label="Área" prop="area" min-width="120" />
                  <el-table-column label="Ubicación" width="90"><template #default="{ row: s }">{{ s.ubicacion || '—' }}</template></el-table-column>
                  <el-table-column label="Cód. inventario" width="110"><template #default="{ row: s }">{{ s.codigo_inventario || '—' }}</template></el-table-column>
                  <el-table-column label="Cantidad" width="80" align="right"><template #default="{ row: s }">{{ cantidad(s.cantidad) }}</template></el-table-column>
                  <el-table-column label="Estado" width="110" prop="estado_material_texto" />
                  <el-table-column label="Condición" width="100" prop="condicion_texto" />
                  <el-table-column label="Guías de la compra" min-width="130"><template #default="{ row: s }">{{ s.guias || '—' }}</template></el-table-column>
                  <el-table-column label="Llegó" width="70" align="right"><template #default="{ row: s }">{{ s.cantidad_recibida === null ? '' : cantidad(s.cantidad_recibida) }}</template></el-table-column>
                </el-table>
              </template>
              <template v-if="row.fecha_recepcion">
                <div class="font-semibold mt-2">Recepción ({{ fechaCorta(row.fecha_recepcion) }})</div>
                <div>
                  Llegó {{ cantidad(row.cantidad_recibida) }} {{ row.unidad }} · ubicación {{ row.ubicacion || '—' }}
                  <span v-if="row.ubicacion_ingresante"> · ubicación de material ingresante: {{ row.ubicacion_ingresante }}</span>
                  <span v-if="row.estado === 'observado'"> · {{ row.agregar_almacen ? 'se agregó al almacén' : 'no se agregó al almacén' }}</span>
                </div>
                <div v-if="row.comentario" class="text-red-600">{{ row.comentario }}</div>
              </template>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="SOLICITUD" width="92">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span><div class="text-xs text-gray-400">ítem {{ row.item }}</div></template>
        </el-table-column>
        <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="140" />
        <el-table-column label="CÓDIGO" width="75"><template #default="{ row }">{{ row.codigo || '—' }}</template></el-table-column>
        <el-table-column label="CANT." width="70" align="right">
          <template #default="{ row }">{{ cantidad(row.cantidad) }}<div class="text-xs text-gray-400">{{ row.unidad }}</div></template>
        </el-table-column>
        <el-table-column label="ORIGEN" width="70"><template #default="{ row }">{{ row.origen?.codigo }}</template></el-table-column>
        <el-table-column label="REQ. DE REFERENCIA" width="118" class-name="col-amarilla">
          <template #default="{ row }"><span class="font-mono text-xs">{{ row.requerimiento }}</span><div class="text-xs text-gray-500">ítem {{ row.requerimiento_item }}</div></template>
        </el-table-column>
        <el-table-column label="ÁREA" prop="area" width="115" class-name="col-amarilla" />
        <el-table-column label="DESTINO" width="120" class-name="col-amarilla"><template #default="{ row }">{{ row.destino?.codigo }}<div class="text-xs">{{ row.destino?.nombre }}</div></template></el-table-column>
        <el-table-column label="ESTADO" width="105" class-name="col-azul">
          <template #default="{ row }">
            <el-tag :type="TRASLADO_TIPO[row.estado]" size="small" :data-estado="`${row.numero}-${row.item}`">{{ TRASLADO_TEXTO[row.estado] }}</el-tag>
            <div v-if="row.motivo_rechazo" class="text-xs mt-0.5" data-motivo-rechazo>{{ row.motivo_rechazo }}</div>
            <div v-if="row.motivo_anulacion" class="text-xs mt-0.5 opacity-80">{{ row.motivo_anulacion }}</div>
          </template>
        </el-table-column>
        <el-table-column label="DEVOLUCIÓN" width="115">
          <template #default="{ row }">
            <el-tag v-if="row.estado_devolucion" :type="row.estado_devolucion === 'devuelto' ? 'success' : 'warning'" size="small" :data-devolucion="`${row.numero}-${row.item}`">{{ row.estado_devolucion_texto }}</el-tag>
            <div v-if="row.estado_devolucion" class="text-xs">{{ cantidad(row.devuelto) }} de {{ cantidad(row.prestado) }}</div>
            <div v-if="row.devolucion_en_ruta" class="text-xs text-amber-600">{{ cantidad(row.devolucion_en_ruta) }} en ruta de vuelta</div>
            <template v-if="row.robo_texto">
              <el-tag type="danger" size="small" class="mt-0.5" :data-robo="`${row.numero}-${row.item}`">{{ row.robo_texto }}</el-tag>
              <div class="text-xs">{{ cantidad(row.robado + row.extraviado) }} de {{ cantidad(row.prestado) }}</div>
            </template>
            <template v-if="row.usado_vale">
              <el-tag type="info" size="small" class="mt-0.5" :data-usado-vale="`${row.numero}-${row.item}`">USADO CON VALE</el-tag>
              <div class="text-xs">{{ cantidad(row.usado_vale) }} de {{ cantidad(row.prestado) }}</div>
            </template>
          </template>
        </el-table-column>
        <el-table-column label="N.º GUÍA DE ENVÍO" width="85" class-name="col-azul"><template #default="{ row }">{{ row.guia }}</template></el-table-column>
        <el-table-column label="TIEMPO DE USO SEGÚN CHAT DE ALMACENERO" min-width="130"><template #default="{ row }">{{ row.tiempo_uso }}</template></el-table-column>
        <el-table-column label="FECHA SALIDA" width="88" class-name="col-amarilla-clara"><template #default="{ row }">{{ fechaCorta(row.fecha_salida) }}</template></el-table-column>
        <el-table-column label="RECEPCIÓN" width="105">
          <template #default="{ row }">
            <template v-if="row.fecha_recepcion">
              {{ fechaCorta(row.fecha_recepcion) }}
              <div class="text-xs">Llegó {{ cantidad(row.cantidad_recibida) }}<span v-if="row.comentario" class="text-red-600"> · {{ row.comentario }}</span></div>
            </template>
          </template>
        </el-table-column>
        <el-table-column v-if="puedeAnular" width="70" align="center">
          <template #default="{ row }">
            <el-button v-if="['solicitado', 'aprobado'].includes(row.estado)" size="small" link type="danger" :data-anular="`${row.numero}-${row.item}`" @click="anular(row)">Anular</el-button>
          </template>
        </el-table-column>
      </el-table>
    </div>
    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next" @current-change="cargar" />
    </div>
    </template>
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
