<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import GlosaPago from '@/components/tesoreria/GlosaPago.vue'
import { listarComprobantesRecibidos, pdfOrdenDeComprobante, revisarComprobante } from '@/api/comprobantes'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/**
 * «Comprobantes recibidos» (Bloque E3): lo que los proveedores enviaron
 * desde «Mis comprobantes». El administrador corporativo los aprueba o rechaza antes de que Logística programe el pago. El PDF y el XML llegaron por
 * correo a los «Correos de recepción»; aquí se ve qué se envió, a quién y
 * cuándo. Logística, Contabilidad y el administrador corporativo ven todo;
 * el administrador de obra, solo los de sus proyectos. Logística corrige aquí la glosa, también la de los ya pagados.
 */
const filas = ref([])
const total = ref(0)
const conteo = ref({})
const totales = ref([])
const ve = ref('todo')
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)

const estado = ref('') // enviado | anulado | por_revisar
const revisa = ref(false) // es administrador corporativo: aprueba o rechaza
const editaGlosa = ref(false) // es Logística
const glosando = ref(null)
const ambito = ref('')
const rango = ref(null)
const buscar = ref('')

const ESTADO_TIPO = { enviado: 'success', anulado: 'danger' }
const ESTADO_TEXTO = { enviado: 'Recibido', anulado: 'Anulado' }
const totalTodos = computed(() => Number(conteo.value.enviado || 0) + Number(conteo.value.anulado || 0))
const hayFiltros = computed(() => !!(estado.value || ambito.value || rango.value || buscar.value.trim()))

async function cargar() {
  cargando.value = true
  try {
    const r = await listarComprobantesRecibidos({
      page: pagina.value, por_pagina: porPagina,
      estado: (estado.value !== 'por_revisar' && estado.value) || undefined, revision: estado.value === 'por_revisar' ? 'pendiente' : undefined, ambito: ambito.value || undefined,
      desde: rango.value?.[0] || undefined, hasta: rango.value?.[1] || undefined,
      buscar: buscar.value.trim() || undefined,
    })
    filas.value = r.data
    total.value = r.total
    conteo.value = r.conteo || {}
    totales.value = r.totales || []
    ve.value = r.ve
    revisa.value = r.revisa
    editaGlosa.value = r.edita_glosa
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
function filtrar() {
  pagina.value = 1
  cargar()
}
const buscarLuego = useDebounceFn(filtrar, 400)
function limpiar() {
  estado.value = ''
  ambito.value = ''
  rango.value = null
  buscar.value = ''
  filtrar()
}

async function descargarOrden(row) {
  try {
    await abrirPdf(() => pdfOrdenDeComprobante(row.id), `orden-${row.tipo_orden_abreviatura || ''}-${row.orden_numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo descargar la orden.')
  }
}

async function revisar(row, revision) {
  const nombre = `${row.tipo_comprobante} ${row.serie_numero} de ${row.proveedor}`
  let motivo
  try {
    if (revision === 'aprobada') {
      await ElMessageBox.confirm(`¿Aprobar ${nombre} por ${row.moneda} ${dinero(row.monto)}? Logística podrá programar su pago.`, 'Aprobar comprobante', { confirmButtonText: 'Aprobar', cancelButtonText: 'Cancelar', type: 'success' })
    } else {
      motivo = (await ElMessageBox.prompt(`¿Por qué rechazas ${nombre}?`, 'Rechazar comprobante', { confirmButtonText: 'Rechazar', cancelButtonText: 'Cancelar', inputType: 'textarea', inputValidator: (v) => (!v?.trim() ? 'Escribe por qué lo rechazas.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true) })).value
    }
  } catch {
    return
  }
  try {
    ElMessage.success((await revisarComprobante(row.id, revision, motivo)).message)
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  }
  cargar()
}

const tasaTexto = (t) => (t === null || t === undefined ? '' : `${Number(t)} %`)

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Comprobantes recibidos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Comprobantes y guías que los proveedores enviaron por sus órdenes. El PDF y el XML llegaron por correo a los
        «Correos de recepción»; aquí ves qué se envió, cuándo y a quién.
        <span v-if="ve === 'sus_proyectos'" class="font-medium" data-solo-proyectos>Ves solo los de tus proyectos.</span>
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-3" data-filtros>
      <el-radio-group v-model="estado" size="small" data-estado @change="filtrar">
        <el-radio-button value="" data-tab="todos">Todos ({{ totalTodos }})</el-radio-button>
        <el-radio-button value="enviado" data-tab="enviado">Recibidos ({{ conteo.enviado || 0 }})</el-radio-button>
        <el-radio-button v-if="revisa" value="por_revisar" data-tab="por_revisar">Por revisar ({{ conteo.por_revisar || 0 }})</el-radio-button>
        <el-radio-button value="anulado" data-tab="anulado">Anulados ({{ conteo.anulado || 0 }})</el-radio-button>
      </el-radio-group>
      <el-select v-if="ve === 'todo'" v-model="ambito" size="small" class="!w-40" placeholder="Proyecto y corporativo" clearable data-ambito @change="filtrar">
        <el-option value="proyecto" label="Solo de proyectos" />
        <el-option value="corporativo" label="Solo corporativos" />
      </el-select>
      <el-date-picker v-model="rango" type="daterange" single-panel size="small" value-format="YYYY-MM-DD" format="DD/MM/YYYY" class="!w-64"
        range-separator="a" start-placeholder="Enviado desde" end-placeholder="hasta" data-rango @change="filtrar" />
      <el-input v-model="buscar" :prefix-icon="Search" clearable size="small" class="!w-80" data-buscar
        placeholder="Comprobante, n.º de orden, proveedor, RUC o proyecto" @input="buscarLuego" @clear="filtrar" />
      <el-button v-if="hayFiltros" size="small" text type="primary" data-limpiar @click="limpiar">Quitar filtros</el-button>
    </div>

    <p v-if="revisa" class="mb-3 text-sm text-gray-500 dark:text-gray-400" data-aviso-revisa>
      Revisa cada comprobante: Logística solo puede programar el pago de los que apruebes.
    </p>

    <div v-if="totales.length" class="mb-3 flex flex-wrap gap-2 text-sm" data-totales>
      <span v-for="t in totales" :key="t.moneda" class="rounded-lg bg-emerald-50 dark:bg-emerald-900/30 px-3 py-1 text-emerald-800 dark:text-emerald-200">
        Recibido: <b>{{ t.moneda }} {{ dinero(t.monto) }}</b> en {{ t.cantidad }} {{ t.cantidad === 1 ? 'comprobante' : 'comprobantes' }}
      </span>
      <span class="text-xs text-gray-500 self-center">(sin contar anulados)</span>
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" row-key="id" class="tabla-excel" size="small" empty-text=" " data-tabla-recibidos>
        <el-table-column type="expand" width="32">
          <template #default="{ row }">
            <div class="px-10 py-3 grid gap-4 sm:grid-cols-3 text-sm" :data-detalle="row.serie_numero">
              <div>
                <div class="titulo">ARCHIVOS ENVIADOS</div>
                <div v-for="a in row.archivos" :key="a" class="font-mono text-xs">{{ a }}</div>
                <div v-if="!row.archivos.length" class="text-gray-400">—</div>
              </div>
              <div>
                <div class="titulo">LLEGÓ A</div>
                <div v-for="d in row.correo_destinos" :key="d" class="text-xs">{{ d }}</div>
                <div v-if="row.correo_enviado_en" class="text-xs text-gray-500">{{ fechaHora(row.correo_enviado_en).texto }}</div>
                <div v-if="row.correo_error" class="text-xs text-amber-600 mt-1">No llegó a: {{ row.correo_error }}</div>
              </div>
              <div>
                <div class="titulo">ORDEN</div>
                <div class="text-xs">{{ row.tipo_orden }} {{ row.orden_numero }} — monto {{ row.moneda }} {{ dinero(row.orden_total) }}</div>
                <div class="text-xs text-gray-500">{{ row.proyecto ? `${row.proyecto} · ${row.proyecto_nombre}` : 'CORPORATIVO' }}</div>
                <template v-if="row.estado === 'anulado'">
                  <div class="titulo mt-2">ANULADO</div>
                  <div class="text-xs">{{ fechaHora(row.anulado_en).texto }} — {{ row.motivo_anulacion }}</div>
                </template>
              </div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="N.º / ESTADO" width="95">
          <template #default="{ row }">
            <div class="font-mono">{{ row.numero_registro }}</div>
            <el-tag size="small" :type="ESTADO_TIPO[row.estado]" :data-estado-comprobante="row.serie_numero">{{ ESTADO_TEXTO[row.estado] }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="ENVIADO" width="82">
          <template #default="{ row }">
            <div class="text-xs leading-tight">{{ fechaHora(row.enviado_en).fecha }}<br /><span class="text-gray-500">{{ fechaHora(row.enviado_en).hora }}</span></div>
          </template>
        </el-table-column>
        <el-table-column label="PROVEEDOR" min-width="130">
          <template #default="{ row }">
            <div class="font-medium leading-tight">{{ row.proveedor }}</div>
            <div class="text-xs text-gray-500">RUC {{ row.proveedor_ruc }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PROYECTO" width="95">
          <template #default="{ row }">
            <span v-if="row.proyecto" :title="row.proyecto_nombre">{{ row.proyecto }}</span>
            <span v-else class="text-xs text-gray-500">CORPORATIVO</span>
          </template>
        </el-table-column>
        <el-table-column label="N.º DE ORDEN / REQ." width="135">
          <template #default="{ row }">
            <el-link type="primary" class="font-mono !whitespace-nowrap" title="Descargar la orden en PDF" :data-pdf-orden="row.serie_numero"
              @click="descargarOrden(row)">{{ row.tipo_orden_abreviatura }} {{ row.orden_numero }}</el-link>
            <div class="text-xs text-gray-500 font-mono whitespace-nowrap">{{ row.requerimiento_numero?.startsWith('VAL') ? '' : 'Req. ' }}{{ row.requerimiento_numero }}</div>
          </template>
        </el-table-column>
        <el-table-column label="GLOSA" min-width="130"><template #default="{ row }"><div class="text-xs leading-tight" :title="row.glosa_completa" data-glosa>{{ row.glosa || '—' }}</div><el-link v-if="editaGlosa && row.estado === 'enviado'" type="primary" class="!text-xs" :data-editar-glosa="row.serie_numero" @click="glosando = { ...row, comprobante: row.serie_numero, pagado: !!row.pago }">Editar</el-link></template></el-table-column>
        <el-table-column label="COMPROBANTE" min-width="125">
          <template #default="{ row }">
            <div class="font-medium">{{ row.tipo_comprobante }} {{ row.serie_numero }}</div>
            <div class="text-xs text-gray-500">Emitido {{ fechaCorta(row.fecha_emision) }}</div>
            <div v-if="row.fecha_vencimiento" class="text-xs text-gray-500" data-vencimiento>Vence {{ fechaCorta(row.fecha_vencimiento) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="MONTO" width="90" align="right">
          <template #default="{ row }"><span :class="row.estado === 'anulado' ? 'line-through text-gray-400' : ''">{{ row.moneda }} {{ dinero(row.monto) }}</span></template>
        </el-table-column>
        <el-table-column label="DETRACCIÓN" width="140">
          <template #default="{ row }">
            <div v-if="row.detraccion !== null" class="text-xs leading-tight">
              <div>{{ tasaTexto(row.detraccion_tasa) }} Detr. {{ dinero(row.detraccion) }}</div>
              <div>Corriente {{ dinero(row.corriente) }}</div>
              <div class="text-gray-500">Cta. {{ row.detraccion_cuenta }}</div>
            </div>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="REVISIÓN" width="115">
          <template #default="{ row }">
            <template v-if="row.estado === 'enviado'">
              <el-tag v-if="row.revision" size="small" :type="row.revision.es === 'aprobada' ? 'success' : 'danger'" :title="`${row.revision.por}, ${fechaHora(row.revision.cuando).texto}`" :data-revision="row.serie_numero">{{ row.revision.es === 'aprobada' ? 'APROBADA' : 'RECHAZADA' }}</el-tag>
              <span v-else-if="!row.puede_revisar" class="text-xs text-gray-500">Por revisar</span>
              <div v-if="row.revision?.motivo" class="text-xs leading-tight text-red-500">{{ row.revision.motivo }}</div>
              <div v-if="row.pago" class="text-xs font-semibold leading-tight text-green-600" data-pagado>Pagado el {{ fechaCorta(row.pago.fecha) }}</div>
              <div v-else-if="row.pago_programado" class="text-xs leading-tight text-gray-500">Pago: {{ fechaCorta(row.pago_programado) }}</div>
              <div v-if="row.puede_revisar" class="mt-1 flex flex-col items-start gap-1">
                <el-button v-if="row.revision?.es !== 'aprobada'" size="small" type="success" class="!ml-0" :data-aprobar="row.serie_numero" @click="revisar(row, 'aprobada')">Aprobar</el-button>
                <el-button v-if="row.revision?.es !== 'rechazada'" size="small" type="danger" plain class="!ml-0" :data-rechazar="row.serie_numero" @click="revisar(row, 'rechazada')">Rechazar</el-button>
              </div>
            </template>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="GUÍA / INFORME" width="100">
          <template #default="{ row }">
            <div v-if="row.guia_recibida" class="text-xs leading-tight text-green-600" data-guia-recibida>Recibida: {{ row.guia_recibida }}</div>
            <div v-if="row.guia_serie" class="text-xs leading-tight">
              <div>{{ row.guia_serie }}-{{ row.guia_numero }}</div>
              <div class="text-gray-500">{{ fechaCorta(row.guia_fecha) }}</div>
            </div>
            <div v-if="row.informe_numero" class="text-xs leading-tight" data-informe-fila>
              <div>Inf. {{ row.informe_numero }}</div>
              <div class="text-gray-500">{{ fechaCorta(row.informe_fecha) }}</div>
            </div>
            <span v-if="!row.guia_serie && !row.guia_recibida && !row.informe_numero" class="text-gray-400">—</span>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="!cargando && !filas.length" class="p-8 text-center text-sm text-gray-500" data-vacio>
        <template v-if="hayFiltros">Nada con esos filtros.</template>
        <template v-else>Aún no llegan comprobantes. Cuando un proveedor envíe el comprobante de su orden, aparecerá aquí.</template>
      </div>
    </section>

    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>

    <GlosaPago v-model="glosando" @guardado="cargar" />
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
.titulo {
  font-weight: 700;
  font-size: 11px;
  color: #002060;
  margin-bottom: 2px;
}
:global(.dark) .titulo {
  color: #93c5fd;
}
</style>
