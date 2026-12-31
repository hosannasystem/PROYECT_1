<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { listarPagos, programarPago, quitarProgramacion, guardarGlosa, pdfDePago } from '@/api/programarPagos'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/**
 * «Programar pagos» (Logística): los comprobantes de los proveedores que
 * todavía no se pagan. Se programa el pago de los que aprobó el administrador
 * corporativo; el número sale solo y la fecha se propone según el vencimiento.
 */
const filas = ref([])
const conteo = ref({})
const totales = ref([])
const hoy = ref('')
const aviso = ref(7)
const cargando = ref(true)
const buscar = ref('')
const situacion = ref('')

const vistas = computed(() => (situacion.value ? filas.value.filter((f) => f.situacion === situacion.value) : filas.value))
const TIPO = { por_revisar: 'warning', por_programar: 'success', programado: 'success', rechazada: 'danger' }
const CONDICION = { por_revisar: 'POR REVISAR', por_programar: 'APROBADA', programado: 'APROBADA', rechazada: 'RECHAZADA' }

async function cargar() {
  cargando.value = true
  try {
    const r = await listarPagos({ buscar: buscar.value.trim() || undefined })
    filas.value = r.data
    conteo.value = r.conteo
    totales.value = r.totales
    hoy.value = r.hoy
    aviso.value = r.aviso
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(cargar, 400)

/** Días que faltan para el vencimiento (negativo: ya venció). */
const faltan = (f) => Math.round((Date.parse(f.vencimiento) - Date.parse(hoy.value)) / 86400000)
function vence(f) {
  const d = faltan(f)
  if (d < 0) return { clase: 'text-red-600 font-semibold', texto: `Venció hace ${-d} ${d === -1 ? 'día' : 'días'}` }
  if (d === 0) return { clase: 'text-amber-600 font-semibold', texto: 'Vence hoy' }
  return { clase: d <= aviso.value ? 'text-amber-600 font-semibold' : 'text-gray-500', texto: `Vence en ${d} ${d === 1 ? 'día' : 'días'}` }
}
function claseFila({ row }) {
  if (row.situacion === 'rechazada') return ''
  const d = faltan(row)
  return d < 0 ? 'fila-vencida' : d <= aviso.value ? 'fila-por-vencer' : ''
}

async function pdf(row, cual) {
  const nombre = cual === 'orden' ? `orden-${row.orden.numero}` : row.origen
  try {
    await abrirPdf(() => pdfDePago(row.id, cual), `${nombre}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF.')
  }
}

// ---------- Ventanas al hacer clic ----------
const ventana = ref(null) // { cual: 'registro' | 'tiempo' | 'documentos' | 'rechazo', row }
const TITULOS = { registro: 'Registro del proveedor', tiempo: 'Tiempo de pago', documentos: 'Documentos sustentatorios', rechazo: 'Motivo del rechazo' }
const abierta = computed({ get: () => ventana.value !== null, set: (v) => { if (!v) ventana.value = null } })
const mostrar = (cual, row) => { ventana.value = { cual, row } }
const cuantosDocumentos = (row) => row.guias_proveedor.length + row.guias_empresa.length + (row.informe ? 1 : 0) + (row.valorizacion ? 1 : 0)

// ---------- Glosa ----------
const glosando = ref(null)
const glosa = ref('')
function abrirGlosa(row) {
  glosando.value = row
  glosa.value = row.glosa_completa || ''
}
async function guardarLaGlosa() {
  guardando.value = true
  try {
    ElMessage.success((await guardarGlosa(glosando.value.id, glosa.value)).message)
    glosando.value = null
    cargar()
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar la glosa.')
  } finally {
    guardando.value = false
  }
}

// ---------- Programar ----------
// Con algo ya pagado no se toca; si Tesorería la reprogramó, la fecha es suya.
const conPago = (row) => !!(row.pagos.proveedor || row.pagos.detraccion)
const programando = ref(null)
const fecha = ref('')
const guardando = ref(false)
const pasada = (d) => d.getTime() < Date.parse(`${hoy.value}T00:00:00`)
function abrirProgramar(row) {
  programando.value = row
  // La que ya tiene; si no, el vencimiento (u hoy, si ya venció).
  fecha.value = row.programacion?.fecha || (row.vencimiento < hoy.value ? hoy.value : row.vencimiento)
}
async function guardar() {
  guardando.value = true
  try {
    ElMessage.success((await programarPago(programando.value.id, fecha.value)).message)
    programando.value = null
    cargar()
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo programar.')
  } finally {
    guardando.value = false
  }
}
async function quitar(row) {
  try {
    await ElMessageBox.confirm(`¿Quitar la programación ${row.programacion.numero}? El comprobante vuelve a quedar por programar.`, 'Quitar programación', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  try {
    ElMessage.success((await quitarProgramacion(row.id)).message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo quitar.')
  }
  cargar()
}

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Programar pagos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Comprobantes de proveedores pendientes de pago, primero lo que vence antes. Se programan los que ya aprobó el
        administrador corporativo; cuando Tesorería los paga, salen de esta lista.
      </p>
    </div>

    <div v-for="t in totales" :key="t.moneda" class="mb-3 grid grid-cols-2 lg:grid-cols-4 gap-2" :data-totales="t.moneda">
      <div v-for="[clave, texto, color] in [['por_revisar', 'Por revisar', 'text-gray-700 dark:text-gray-200'], ['por_programar', 'Por programar', 'text-[#0070c0]'], ['programado', 'Programado', 'text-green-600'], ['vencido', 'Vencido', 'text-red-600']]"
        :key="clave" class="rounded-lg bg-white dark:bg-gray-900 ring-1 ring-gray-200/70 dark:ring-gray-800/70 px-3 py-2" :data-total="clave">
        <div class="text-xs text-gray-500">{{ texto }} ({{ t[clave].cantidad }})</div>
        <div class="font-semibold" :class="color">{{ t.moneda }} {{ dinero(t[clave].monto) }}</div>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="situacion" size="small">
        <el-radio-button value="">Todos ({{ filas.length }})</el-radio-button>
        <el-radio-button v-for="(texto, s) in { por_revisar: 'Por revisar', por_programar: 'Por programar', programado: 'Programados', rechazada: 'Rechazados' }" :key="s" :value="s" :data-tab="s">
          {{ texto }} ({{ conteo[s] || 0 }})
        </el-radio-button>
      </el-radio-group>
      <el-input v-model="buscar" :prefix-icon="Search" clearable size="small" class="!w-80" data-buscar
        placeholder="Proveedor, RUC, comprobante, orden, glosa o proyecto" @input="buscarLuego" @clear="cargar" />
      <span class="text-xs text-gray-500"><i class="muestra bg-red-100" /> vencido <i class="muestra bg-amber-100 ml-2" /> vence en {{ aviso }} días o menos</span>
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="vistas" row-key="id" class="tabla-excel" size="small" border :row-class-name="claseFila"
        :empty-text="cargando ? ' ' : 'No hay comprobantes pendientes de pago aquí.'" data-tabla-pagos>
        <el-table-column type="index" label="ÍTEM" width="50" align="center" />
        <el-table-column label="N.º DE REQUERIMIENTO" width="125">
          <template #default="{ row }">
            <el-link v-if="row.requerimiento" type="primary" class="font-mono" title="Ver el requerimiento en PDF" data-pdf-requerimiento @click="pdf(row, 'origen')">{{ row.requerimiento }}</el-link>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="VALORIZACIÓN / ORDEN" width="135">
          <template #default="{ row }">
            <el-link v-if="row.valorizacion" type="primary" title="Ver la valorización en PDF" data-pdf-valorizacion @click="pdf(row, 'origen')">{{ row.valorizacion }}</el-link>
            <el-link type="primary" class="font-mono !whitespace-nowrap" title="Ver la orden en PDF" :data-pdf-orden="row.id" @click="pdf(row, 'orden')">{{ row.orden.tipo }} {{ row.orden.numero }}</el-link>
          </template>
        </el-table-column>
        <el-table-column label="GLOSA" width="175"><template #default="{ row }"><div class="text-xs leading-tight" :title="row.glosa_completa" data-glosa>{{ row.glosa || '—' }}</div><el-link type="primary" class="!text-xs" :data-editar-glosa="row.id" @click="abrirGlosa(row)">Editar</el-link></template></el-table-column>
        <el-table-column label="ÁREA" width="120">
          <template #default="{ row }">
            <div class="text-xs leading-tight">{{ row.area || '—' }}</div>
            <div class="text-xs text-gray-500">{{ row.proyecto || 'CORPORATIVO' }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PROVEEDOR" width="170">
          <template #default="{ row }">
            <div class="font-medium leading-tight">{{ row.proveedor }}</div>
            <div class="text-xs text-gray-500">RUC {{ row.ruc }}</div>
          </template>
        </el-table-column>
        <el-table-column label="N.º DE REGISTRO" width="105">
          <template #default="{ row }"><el-link type="primary" class="font-mono" :data-registro="row.id" @click="mostrar('registro', row)">{{ row.registro }}</el-link></template>
        </el-table-column>
        <el-table-column label="COMPROBANTE" align="center">
          <el-table-column label="TIPO" width="105"><template #default="{ row }"><div class="text-xs leading-tight" data-tipo>{{ row.tipo }}</div></template></el-table-column>
          <el-table-column label="SERIE" width="65" prop="serie" />
          <el-table-column label="N.º" width="75" prop="numero" />
          <el-table-column label="EMISIÓN" width="90"><template #default="{ row }">{{ fechaCorta(row.emision) }}</template></el-table-column>
          <el-table-column label="VENCIMIENTO" width="115">
            <template #default="{ row }">
              <div class="font-semibold" :title="row.vence_proveedor ? 'La escribió el proveedor' : 'Calculada con la condición de pago de la orden'" :data-vencimiento="row.id">{{ fechaCorta(row.vencimiento) }}</div>
              <div v-if="row.situacion !== 'rechazada'" class="text-xs leading-tight" :class="vence(row).clase" data-vence>{{ vence(row).texto }}</div>
              <div v-if="row.vencimiento !== row.vence_orden" class="text-xs leading-tight text-amber-600" title="La fecha del proveedor no coincide con la condición de pago de la orden" :data-vence-orden="row.id">Según la orden: {{ fechaCorta(row.vence_orden) }}</div>
            </template>
          </el-table-column>
        </el-table-column>
        <el-table-column label="CONDICIÓN DE PAGO" width="140">
          <template #default="{ row }">
            <el-link type="primary" class="!text-xs" :data-tiempo="row.id" @click="mostrar('tiempo', row)">{{ row.condicion }}</el-link>
          </template>
        </el-table-column>
        <el-table-column label="MONTO DE COMPROBANTE" width="105" align="right"><template #default="{ row }">{{ row.moneda }} {{ dinero(row.monto) }}</template></el-table-column>
        <el-table-column label="DETRACCIÓN" width="100" align="right">
          <template #default="{ row }">
            <template v-if="row.detraccion !== null">{{ row.moneda }} {{ dinero(row.detraccion) }}<div class="text-xs text-gray-500">{{ row.detraccion_tasa }} %</div></template>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="MONTO A PAGAR" width="105" align="right"><template #default="{ row }"><b>{{ row.moneda }} {{ dinero(row.a_pagar) }}</b></template></el-table-column>
        <el-table-column label="DOCUMENTOS" width="105" align="center">
          <template #default="{ row }"><el-link type="primary" :data-documentos="row.id" @click="mostrar('documentos', row)">Ver ({{ cuantosDocumentos(row) }})</el-link></template>
        </el-table-column>
        <el-table-column label="CONDICIÓN DE COMPROBANTE" width="120" align="center">
          <template #default="{ row }">
            <el-tag size="small" :type="TIPO[row.situacion]" :title="row.revision ? `${row.revision.por}, ${fechaHora(row.revision.cuando).texto}` : 'La revisa el administrador corporativo'" :data-condicion="row.id">{{ CONDICION[row.situacion] }}</el-tag>
            <el-link v-if="row.situacion === 'rechazada'" type="danger" class="!text-xs" :data-motivo="row.id" @click="mostrar('rechazo', row)">Ver motivo</el-link>
          </template>
        </el-table-column>
        <el-table-column label="PROGRAMAR PAGO" width="125" align="center">
          <template #default="{ row }">
            <template v-if="row.programacion">
              <div class="font-mono font-semibold" :title="`Programó: ${row.programacion.por}`" :data-numero="row.id">{{ row.programacion.numero }}</div>
              <el-link v-if="!conPago(row)" type="danger" class="!text-xs" :data-quitar="row.id" @click="quitar(row)">Quitar</el-link>
            </template>
            <el-button v-else-if="row.situacion === 'por_programar'" type="primary" size="small" :data-programar="row.id" @click="abrirProgramar(row)">Programar</el-button>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="FECHA DE PROGRAMACIÓN" width="130" align="center">
          <template #default="{ row }">
            <template v-if="row.programacion">
              <div>{{ fechaCorta(row.programacion.fecha) }}</div>
              <el-link v-if="!conPago(row) && !row.reprogramacion" type="primary" class="!text-xs" :data-cambiar="row.id" @click="abrirProgramar(row)">Cambiar</el-link>
            </template>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <!-- Las llena Tesorería en «Pagar a proveedores». -->
        <el-table-column label="TESORERÍA" align="center" class-name="tesoreria">
          <el-table-column label="FECHA DE REPROGRAMACIÓN" width="135" align="center">
            <template #default="{ row }">
              <span v-if="row.reprogramacion" class="font-semibold text-amber-600" :title="`${row.reprogramacion.por}, ${fechaHora(row.reprogramacion.cuando).texto}`" :data-reprogramada="row.id">{{ fechaCorta(row.reprogramacion.fecha) }}</span>
              <span v-else class="text-gray-400">—</span>
            </template>
          </el-table-column>
          <el-table-column label="COMENTARIO" width="170">
            <template #default="{ row }">
              <div v-if="row.reprogramacion" class="text-xs leading-tight">{{ row.reprogramacion.comentario }}</div>
              <div v-if="row.pagos.proveedor" class="text-xs font-semibold leading-tight text-green-600">Pagado, falta la detracción</div>
              <div v-if="row.pagos.detraccion" class="text-xs font-semibold leading-tight text-green-600">Detracción pagada, falta el proveedor</div>
              <span v-if="!row.reprogramacion && !row.pagos.proveedor && !row.pagos.detraccion" class="text-gray-400">—</span>
            </template>
          </el-table-column>
        </el-table-column>
      </el-table>
    </section>

    <el-dialog v-model="abierta" :title="ventana ? TITULOS[ventana.cual] : ''" width="min(480px, 94vw)" data-ventana>
      <template v-if="ventana">
        <p class="mb-3 text-sm text-gray-500">{{ ventana.row.proveedor }} · {{ ventana.row.tipo }} {{ ventana.row.serie }}-{{ ventana.row.numero }}</p>
        <el-descriptions v-if="ventana.cual === 'registro'" :column="1" border>
          <el-descriptions-item label="Número de registro">{{ ventana.row.registro }}</el-descriptions-item>
          <el-descriptions-item label="Fecha de registro">{{ fechaHora(ventana.row.registrado_en).texto }}</el-descriptions-item>
          <el-descriptions-item label="Enviado">{{ fechaHora(ventana.row.enviado_en).texto }}</el-descriptions-item>
        </el-descriptions>
        <el-descriptions v-else-if="ventana.cual === 'tiempo'" :column="1" border>
          <el-descriptions-item label="Condición de pago">{{ ventana.row.condicion }}</el-descriptions-item>
          <el-descriptions-item label="Unidad de medida">DÍAS</el-descriptions-item>
          <el-descriptions-item label="Cantidad">{{ ventana.row.dias }}</el-descriptions-item>
          <el-descriptions-item label="Fecha de emisión">{{ fechaCorta(ventana.row.emision) }}</el-descriptions-item>
          <el-descriptions-item label="Fecha de vencimiento"><b>{{ fechaCorta(ventana.row.vencimiento) }}</b> <span class="text-xs text-gray-500">{{ ventana.row.vence_proveedor ? '(la escribió el proveedor)' : '(calculada con los días)' }}</span></el-descriptions-item>
        </el-descriptions>
        <template v-else-if="ventana.cual === 'documentos'">
          <div v-for="[titulo, guias, vacio] in [['GUÍA DEL PROVEEDOR', ventana.row.guias_proveedor, 'El proveedor no registró guía.'], ['GUÍA DE LA EMPRESA', ventana.row.guias_empresa, 'Logística no registró guía.']]" :key="titulo" class="mb-4">
            <div class="mb-1 text-xs font-bold text-[#002060] dark:text-blue-300">{{ titulo }}</div>
            <el-table v-if="guias.length" :data="guias" size="small" border>
              <el-table-column label="Serie" prop="serie" /><el-table-column label="Número" prop="numero" />
              <el-table-column label="Fecha"><template #default="{ row }">{{ row.fecha ? fechaCorta(row.fecha) : '—' }}</template></el-table-column>
            </el-table>
            <div v-else class="text-sm text-gray-400">{{ vacio }}</div>
          </div>
          <div v-if="ventana.row.informe" class="mb-4" data-informe>
            <div class="mb-1 text-xs font-bold text-[#002060] dark:text-blue-300">INFORME DEL SERVICIO</div>
            <div class="text-sm">N.º <b>{{ ventana.row.informe.numero }}</b> del {{ fechaCorta(ventana.row.informe.fecha) }}</div>
          </div>
          <div v-if="ventana.row.valorizacion">
            <div class="mb-1 text-xs font-bold text-[#002060] dark:text-blue-300">VALORIZACIÓN</div>
            <el-link type="primary" @click="pdf(ventana.row, 'origen')">{{ ventana.row.valorizacion }}</el-link>
          </div>
        </template>
        <template v-else>
          <p class="font-medium" data-texto-motivo>{{ ventana.row.revision.motivo }}</p>
          <p class="mt-2 text-sm text-gray-500">{{ ventana.row.revision.por }}, {{ fechaHora(ventana.row.revision.cuando).texto }}</p>
        </template>
      </template>
    </el-dialog>

    <el-dialog :model-value="programando !== null" :title="programando?.programacion ? 'Cambiar fecha de pago' : 'Programar pago'" width="min(440px, 94vw)" @update:model-value="programando = null">
      <template v-if="programando">
        <p class="text-sm">{{ programando.proveedor }} · {{ programando.serie }}-{{ programando.numero }}</p>
        <p class="mb-3 text-sm">A pagar: <b>{{ programando.moneda }} {{ dinero(programando.a_pagar) }}</b>. Vence el {{ fechaCorta(programando.vencimiento) }}.</p>
        <label class="mb-1 block text-sm font-medium">Fecha de programación</label>
        <el-date-picker v-model="fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="pasada" :clearable="false" class="!w-full" data-fecha />
        <p v-if="fecha > programando.vencimiento" class="mt-2 text-sm text-amber-600" data-aviso-tarde>Esa fecha es posterior al vencimiento.</p>
      </template>
      <template #footer>
        <el-button @click="programando = null">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" :disabled="!fecha" data-guardar @click="guardar">{{ programando?.programacion ? 'Guardar' : 'Programar' }}</el-button>
      </template>
    </el-dialog>

    <el-dialog :model-value="!!glosando" title="Glosa del pago" width="min(480px, 94vw)" @close="glosando = null">
      <template v-if="glosando">
        <p class="mb-2 text-sm text-gray-500">{{ glosando.proveedor }} · {{ glosando.serie }}-{{ glosando.numero }}. Escríbela como prefieras: también la verán el administrador, el gerente y Tesorería.</p>
        <el-input v-model="glosa" type="textarea" :rows="3" maxlength="200" show-word-limit placeholder="Ejemplo: Servicio de alquiler de tractor" data-texto-glosa />
        <el-link v-if="glosando.glosa_orden && glosa !== glosando.glosa_orden" type="primary" class="mt-2 !text-xs" data-glosa-orden @click="glosa = glosando.glosa_orden">Usar la de la orden: {{ glosando.glosa_orden }}</el-link>
      </template>
      <template #footer>
        <el-button @click="glosando = null">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-guardar-glosa @click="guardarLaGlosa">Guardar</el-button>
      </template>
    </el-dialog>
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
.tabla-excel :deep(.fila-vencida) {
  --el-table-tr-bg-color: #fee2e2;
}
.tabla-excel :deep(.fila-por-vencer) {
  --el-table-tr-bg-color: #fef3c7;
}
:global(.dark) .tabla-excel :deep(.fila-vencida) {
  --el-table-tr-bg-color: #450a0a;
}
:global(.dark) .tabla-excel :deep(.fila-por-vencer) {
  --el-table-tr-bg-color: #451a03;
}
.muestra {
  display: inline-block;
  width: 12px;
  height: 12px;
  border: 1px solid #d1d5db;
  vertical-align: -1px;
}
</style>
