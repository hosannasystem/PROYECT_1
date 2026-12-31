<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Download, View } from '@element-plus/icons-vue'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import MiValorizacion from '@/components/equipos/MiValorizacion.vue'
import { listarMisValorizaciones, verMiValorizacion, pdfMiValorizacion } from '@/api/misValorizaciones'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/** «Mis valorizaciones» del proveedor: las de sus equipos que le envió el logístico. Las ve, las descarga y las aprueba u observa. */
const vista = ref('todas')
const filas = ref([])
const resumen = ref({ por_responder: 0, todas: 0 })
const total = ref(0)
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarMisValorizaciones({ vista: vista.value, page: pagina.value, por_pagina: porPagina })
    filas.value = r.data
    total.value = r.total
    resumen.value = r.resumen
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
watch(vista, () => {
  pagina.value = 1
  cargar()
})

const viendo = ref(false)
const abierta = ref(null)
async function abrir(fila) {
  viendo.value = true
  abierta.value = null
  try {
    abierta.value = await verMiValorizacion(fila.id)
  } catch (e) {
    viendo.value = false
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir la valorización.')
  }
}
function respondida(r) {
  // La observada queda en corrección: ya no se abre hasta que la envíen de nuevo.
  if (r.situacion === 'aprobada') abierta.value = { ...abierta.value, ...r }
  else viendo.value = false
  cargar()
}
const numero = (n) => String(n).padStart(2, '0')
async function descargar(v) {
  try {
    await abrirPdf(() => pdfMiValorizacion(v.id), `valorizacion-${numero(v.numero)}.pdf`)
  } catch {
    ElMessage.error('No se pudo descargar la valorización.')
  }
}

const SITUACION = { por_responder: ['Por responder', 'warning'], aprobada: ['Aprobada', 'success'], observada: ['Observada', 'danger'], en_correccion: ['Observada: la están corrigiendo', 'warning'], anulada: ['Anulada', 'info'] }
const vacio = computed(() => !cargando.value && !filas.value.length)
onMounted(cargar)
</script>

<template>
  <ProveedorLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Mis valorizaciones</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Las valorizaciones de tus equipos alquilados. Ábrelas para revisarlas y responde si las apruebas o las observas.</p>
    </div>

    <el-radio-group v-model="vista" size="small" class="mb-3" data-vista>
      <el-radio-button value="todas" data-tab="todas">Todas ({{ resumen.todas }})</el-radio-button>
      <el-radio-button value="por_responder" data-tab="por_responder">Por responder ({{ resumen.por_responder }})</el-radio-button>
    </el-radio-group>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" class="tabla-excel" size="small" empty-text=" " data-tabla-mis-valorizaciones>
        <el-table-column label="N.º" width="60" align="center"><template #default="{ row }">{{ numero(row.numero) }}</template></el-table-column>
        <el-table-column label="PROYECTO" prop="proyecto" min-width="160" />
        <el-table-column label="CONTRATO" prop="contrato" min-width="150" />
        <el-table-column label="PERIODO" width="165"><template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</template></el-table-column>
        <el-table-column label="TOTAL (INC. IGV)" width="130" align="right"><template #default="{ row }">{{ row.pagar === null ? '—' : `${row.simbolo} ${dinero(row.pagar)}` }}</template></el-table-column>
        <el-table-column label="RECIBIDA" width="100">
          <template #default="{ row }"><template v-if="row.enviada_en"><div>{{ fechaHora(row.enviada_en).fecha }}</div><div class="text-xs text-gray-500">{{ fechaHora(row.enviada_en).hora }}</div></template><span v-else>—</span></template>
        </el-table-column>
        <el-table-column label="TU RESPUESTA" min-width="170">
          <template #default="{ row }">
            <el-tag size="small" :type="SITUACION[row.situacion][1]" :data-situacion="row.id">{{ SITUACION[row.situacion][0] }}</el-tag>
            <div v-if="row.orden" class="text-xs text-gray-500" data-orden-proveedor>Orden {{ row.orden }}: ya puedes facturar</div>
            <div v-if="row.comentario" class="text-xs text-gray-500 mt-0.5 leading-tight">{{ row.comentario }}</div>
          </template>
        </el-table-column>
        <el-table-column label="VALORIZACIÓN" width="190" align="center">
          <template #default="{ row }">
            <span v-if="!row.enviada_en" class="text-xs text-gray-500">Te llegará corregida</span>
            <template v-else>
            <el-button size="small" type="primary" :plain="row.situacion !== 'por_responder'" :icon="View" :data-ver="row.id" @click="abrir(row)">{{ row.situacion === 'por_responder' ? 'Responder' : 'Ver' }}</el-button>
            <el-button size="small" :icon="Download" :data-pdf="row.id" @click="descargar(row)">PDF</el-button>
            </template>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="vacio" class="p-8 text-center text-sm text-gray-500" data-vacio>{{ vista === 'por_responder' ? 'No tienes valorizaciones por responder.' : 'Aún no tienes valorizaciones.' }}</div>
    </section>

    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>

    <el-dialog v-model="viendo" width="min(1080px, 96vw)" top="4vh" :title="abierta ? `Valorización n.º ${numero(abierta.numero)} · ${abierta.periodo}` : 'Valorización'" data-dialogo-valorizacion>
      <div v-loading="!abierta" class="min-h-40"><MiValorizacion v-if="abierta" :v="abierta" @respondida="respondida" /></div>
      <template #footer>
        <el-button @click="viendo = false">Cerrar</el-button>
        <el-button v-if="abierta" :icon="Download" data-pdf-dialogo @click="descargar(abierta)">Descargar PDF</el-button>
      </template>
    </el-dialog>
  </ProveedorLayout>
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
