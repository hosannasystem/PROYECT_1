<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { listarTraslados, anularItemTraslado } from '@/api/trasladosAlmacen'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { TRASLADO_TEXTO, TRASLADO_TIPO, errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Movimiento entre almacenes» del logístico (hoja «Parte de logístico»):
 * lo pedido, una fila por material, con el estado que puso el responsable
 * del almacén de origen (APROBADO / RECHAZADO), la guía de envío, el
 * tiempo de uso y la fecha de salida; y cuando llega, la recepción.
 * Se anula mientras no salió del almacén.
 */
const router = useRouter()
const estado = ref('')
const buscar = ref('')
const filas = ref([])
const total = ref(0)
const porEstado = ref({})
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarTraslados({ estado: estado.value || undefined, buscar: buscar.value.trim() || undefined, page: pagina.value, por_pagina: porPagina })
    filas.value = r.data
    total.value = r.total
    porEstado.value = r.por_estado || {}
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargar()
}, 400)
watch(buscar, buscarLuego)
watch(estado, () => {
  pagina.value = 1
  cargar()
})
const pestanas = computed(() => [
  { valor: '', texto: 'Todos', n: Object.values(porEstado.value).reduce((s, n) => s + n, 0) },
  ...Object.entries(TRASLADO_TEXTO).map(([valor, texto]) => ({ valor, texto, n: porEstado.value[valor] || 0 })),
])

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
    cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo anular.'))
    cargar()
  }
}

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Movimiento entre almacenes</h2>
      <div class="flex-1" />
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, N.º de solicitud o guía" class="!w-72" />
      <el-button type="primary" :icon="Plus" data-nueva-solicitud @click="router.push({ name: 'empleado-traslado-nuevo' })">Nueva solicitud</el-button>
    </div>

    <el-radio-group v-model="estado" size="small" class="mb-3 flex-wrap">
      <el-radio-button v-for="p in pestanas" :key="p.valor" :value="p.valor" :data-pestana="p.valor || 'todos'">{{ p.texto }} ({{ p.n }})</el-radio-button>
    </el-radio-group>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargando">
      <el-table :data="filas" border size="small" class="tabla-excel" empty-text="Todavía no hay solicitudes. Presiona «Nueva solicitud».">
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
            <div v-if="row.motivo_rechazo" class="text-xs text-red-600 mt-0.5">{{ row.motivo_rechazo }}</div>
            <div v-if="row.motivo_anulacion" class="text-xs text-gray-500 mt-0.5">{{ row.motivo_anulacion }}</div>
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
        <el-table-column width="70" align="center">
          <template #default="{ row }">
            <el-button v-if="['solicitado', 'aprobado'].includes(row.estado)" size="small" link type="danger" :data-anular="`${row.numero}-${row.item}`" @click="anular(row)">Anular</el-button>
          </template>
        </el-table-column>
      </el-table>
    </div>
    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next" @current-change="cargar" />
    </div>
  </EmpleadoLayout>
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
