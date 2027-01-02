<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Search, Download } from '@element-plus/icons-vue'
import { listarIngresos, descargarIngresos, clientesParaIngreso, guardarIngreso, anularIngreso } from '@/api/ingresos'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'
import QuienRegistraIngresos from './QuienRegistraIngresos.vue'
import PagosIngreso from './PagosIngreso.vue'

/**
 * «Ingresos»: las ventas de la empresa, con el modelo del usuario. Se escribe
 * el total y la detracción; lo corriente se calcula. Las monedas no se mezclan.
 */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'

const COLOR = { pendiente: 'warning', vencido: 'danger', parcial: 'primary', pagado: 'success', anulado: 'info' }
const datos = ref(null)
const cargando = ref(true)
const fechas = ref(null)
const sinFiltros = () => ({ buscar: '', tipo: '', estado: null })
const filtro = ref(sinFiltros())
const hayFiltros = computed(() => !!fechas.value || !!filtro.value.buscar || !!filtro.value.tipo || !!filtro.value.estado)
const params = computed(() => Object.fromEntries(Object.entries({ desde: fechas.value?.[0], hasta: fechas.value?.[1], ...filtro.value }).filter(([, v]) => v)))
const realiza = computed(() => !!datos.value?.realiza)
const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro

let pedido = 0
let espera = null
async function cargar(pagina = 1) {
  clearTimeout(espera)
  const n = ++pedido
  cargando.value = true
  try {
    const r = await listarIngresos(props.quien, { ...params.value, pagina })
    if (n === pedido) datos.value = r
  } catch (e) {
    if (n === pedido) ElMessage.error(primerError(e, 'No se pudieron cargar los ingresos.'))
  } finally {
    if (n === pedido) cargando.value = false
  }
}
function buscar() {
  clearTimeout(espera)
  espera = setTimeout(() => cargar(), 400)
}
onBeforeUnmount(() => clearTimeout(espera))
function limpiar() {
  filtro.value = sinFiltros()
  fechas.value = null
  cargar()
}
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
function atajo(cual) {
  const [a, m] = datos.value.hoy.split('-').map(Number)
  fechas.value = cual === 'anterior' ? [iso(new Date(a, m - 2, 1)), iso(new Date(a, m - 1, 0))] : [cual === 'año' ? `${a}-01-01` : iso(new Date(a, m - 1, 1)), datos.value.hoy]
  cargar()
}

const bajando = ref(false)
async function bajar() {
  bajando.value = true
  try {
    descargarArchivo(await descargarIngresos(props.quien, params.value), `ingresos-${datos.value.hoy}.xlsx`)
  } catch (e) {
    // El error viene como archivo: hay que leerlo.
    let m = null
    try { m = JSON.parse(await e.response.data.text()) } catch { /* sin detalle */ }
    ElMessage.error(Object.values(m?.errors || {})[0]?.[0] || m?.message || 'No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = false
  }
}

// ---------- Insertar o modificar ----------
const visible = ref(false)
const id = ref(null)
const f = ref({})
const clientes = ref([])
const errores = ref({})
const guardando = ref(false)
const err = (k) => errores.value[k]?.[0]
const futura = (d) => d.getTime() > Date.parse(`${datos.value.hoy}T23:59:59`)
const antes = (d) => !!f.value.fecha_emision && d.getTime() < Date.parse(`${f.value.fecha_emision}T00:00:00`)
const simbolo = computed(() => datos.value?.monedas.find((m) => m.id === f.value.moneda_id)?.simbolo || '')
const corriente = computed(() => Math.max(0, Math.round(((f.value.total || 0) - (f.value.detraccion || 0)) * 100) / 100))
async function abrir(row) {
  id.value = row?.id ?? null
  f.value = row
    ? { tipo: row.tipo, cliente_id: row.cliente_id, descripcion: row.descripcion, serie: row.serie || '', numero: row.numero || '', fecha_emision: row.fecha_emision, fecha_vencimiento: row.fecha_vencimiento, moneda_id: row.moneda_id, total: row.total, detraccion: row.detraccion }
    : { tipo: filtro.value.tipo || 'ALQUILER', cliente_id: null, descripcion: '', serie: '', numero: '', fecha_emision: datos.value.hoy, fecha_vencimiento: null, moneda_id: datos.value.monedas[0]?.id ?? null, total: null, detraccion: null }
  errores.value = {}
  visible.value = true
  try {
    const lista = (await clientesParaIngreso(props.quien)).data
    // El suyo puede estar inactivo o ya no ser cliente: igual se muestra.
    clientes.value = row && !lista.some((c) => c.id === row.cliente_id) ? [{ id: row.cliente_id, documento: row.documento, razon_social: row.cliente }, ...lista] : lista
  } catch {
    ElMessage.error('No se pudieron cargar los clientes.')
  }
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    ElMessage.success((await guardarIngreso(props.quien, id.value, f.value)).message)
    visible.value = false
    cargar(id.value ? datos.value.pagina : 1)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(primerError(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
async function anular(row) {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(`${row.factura || row.descripcion} · ${row.cliente}. ¿Por qué lo anulas?`, 'Anular ingreso', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => (!v?.trim() ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value
  } catch {
    return
  }
  try {
    ElMessage.success((await anularIngreso(props.quien, row.id, motivo)).message)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo anular.'))
  }
  cargar(datos.value.pagina)
}

// ---------- Pagos del cliente ----------
const pagosVisible = ref(false)
const pagosDe = ref(null)
function abrirPagos(row) {
  pagosDe.value = row.id
  pagosVisible.value = true
}

/** Fila TOTAL: una línea por moneda, de todo lo encontrado. */
const suma = (campo) => (datos.value?.totales || []).map((t) => `${t.moneda} ${dinero(t[campo])}`)

onMounted(() => cargar())
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Ingresos</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Lo que la empresa vende y tiene por cobrar: subalquileres, alquileres y bienes.</p>
      </div>
      <div class="flex gap-2">
        <el-button :icon="Download" :loading="bajando" :disabled="!datos?.total || cargando" data-bajar @click="bajar">Excel</el-button>
        <el-button v-if="realiza" type="primary" :icon="Plus" class="!ml-0" data-insertar @click="abrir(null)">Insertar ítem</el-button>
      </div>
    </div>
    <QuienRegistraIngresos class="mb-3" :quien="quien" :por="datos?.ingresos_por" @cambio="cargar()" />

    <el-radio-group v-model="filtro.tipo" class="mb-3" data-tipos @change="cargar()">
      <el-radio-button value="">Todos</el-radio-button>
      <el-radio-button v-for="(t, k, i) in datos?.tipos || {}" :key="k" :value="k">{{ i + 1 }}. {{ t }}</el-radio-button>
    </el-radio-group>
    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-input v-model="filtro.buscar" clearable :maxlength="100" :prefix-icon="Search" placeholder="Buscar por RUC, cliente, descripción o factura" class="!w-96 max-w-full" data-buscar @input="buscar" @keyup.enter="cargar()" />
      <el-date-picker v-model="fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" range-separator="a" start-placeholder="Emitido desde" end-placeholder="hasta" class="!w-64 !grow-0" @change="cargar()" />
      <el-button-group>
        <el-button data-atajo="mes" @click="atajo('mes')">Este mes</el-button>
        <el-button data-atajo="anterior" @click="atajo('anterior')">Mes anterior</el-button>
        <el-button data-atajo="año" @click="atajo('año')">Este año</el-button>
      </el-button-group>
      <el-select v-model="filtro.estado" clearable placeholder="Todos los estados" class="!w-52" data-filtro="estado" @change="cargar()">
        <el-option v-for="(t, k) in datos?.filtros || {}" :key="k" :value="k" :label="t" />
      </el-select>
      <el-button v-if="hayFiltros" link type="primary" data-limpiar @click="limpiar">Limpiar filtros</el-button>
    </div>

    <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="datos?.data || []" row-key="id" class="tabla-excel" size="small" border :empty-text="cargando ? ' ' : hayFiltros ? 'No hay ingresos con estos filtros.' : 'Todavía no hay ingresos.'" data-tabla-ingresos>
        <el-table-column label="ÍTEM" width="48" align="center" prop="item" />
        <el-table-column label="DESCRIPCIÓN" min-width="108">
          <template #default="{ row }"><div class="leading-tight">{{ row.descripcion }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.tipo_texto }}</div></template>
        </el-table-column>
        <el-table-column label="CLIENTE" align="center">
          <el-table-column label="RUC" width="96" prop="documento" />
          <el-table-column label="RAZÓN SOCIAL" min-width="88"><template #default="{ row }"><div class="leading-tight">{{ row.cliente }}</div></template></el-table-column>
        </el-table-column>
        <el-table-column label="FACTURA" width="76"><template #default="{ row }">{{ row.factura || '—' }}</template></el-table-column>
        <el-table-column label="FECHA DE EMISIÓN" width="80"><template #default="{ row }">{{ fechaCorta(row.fecha_emision) }}</template></el-table-column>
        <el-table-column label="FECHA DE VENCIMIENTO" width="96"><template #default="{ row }"><span :class="row.atrasado ? 'text-red-600' : ''">{{ row.fecha_vencimiento ? fechaCorta(row.fecha_vencimiento) : '—' }}</span></template></el-table-column>
        <el-table-column label="MONTO" align="center">
          <el-table-column v-for="[c, t] in [['total', 'TOTAL DE FACTURA'], ['corriente', 'CORRIENTE'], ['detraccion', 'DETRACCIÓN']]" :key="c" :label="t" :width="c === 'total' ? 99 : 92" align="right">
            <template #default="{ row }"><component :is="c === 'total' ? 'b' : 'span'" v-if="row[c] !== null">{{ row.moneda }} {{ dinero(row[c]) }}</component><template v-else>—</template>
              <div v-if="row.pagos && c !== 'total' && row[c]" class="text-[11px] leading-tight" :class="row[`falta_${c}`] > 0 ? 'text-amber-600' : 'text-green-600'">{{ row[`falta_${c}`] > 0 ? `falta ${dinero(row[`falta_${c}`])}` : 'pagado' }}</div></template>
          </el-table-column>
        </el-table-column>
        <el-table-column label="ESTADO Y FECHA DE PAGO" width="113" align="center">
          <template #default="{ row }"><el-tag size="small" :type="COLOR[row.estado]" :title="row.anulado_motivo ? `${row.anulado_motivo} (${row.anulado_nombre})` : ''">{{ datos.estados[row.estado] }}</el-tag><div v-if="row.fecha_pago" class="text-[11px] leading-tight text-gray-500">{{ fechaCorta(row.fecha_pago) }}</div></template>
        </el-table-column>
        <el-table-column label="PAGO" width="90" align="center">
          <template #default="{ row }">
            <div v-if="row.estado !== 'anulado'" class="flex flex-col items-center leading-tight">
              <el-link v-if="row.pagos || realiza" type="success" class="!text-xs !font-semibold" :data-pagar="row.id" @click="abrirPagos(row)">{{ realiza && row.falta > 0 ? 'Registrar pago' : 'Ver pagos' }}</el-link>
              <!-- Con pagos ya no se cambia: primero se anulan sus pagos. -->
              <template v-if="realiza && !row.pagos">
                <el-link type="primary" class="!text-xs" :data-modificar="row.id" @click="abrir(row)">Modificar</el-link>
                <el-link type="danger" class="!text-xs" :data-anular="row.id" @click="anular(row)">Anular</el-link>
              </template>
            </div>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="datos?.total" class="flex flex-wrap items-center justify-end gap-x-6 gap-y-1 bg-gray-100 px-4 py-2 text-sm dark:bg-gray-800" data-totales>
        <b class="mr-auto">TOTAL ({{ datos.total }} {{ datos.total === 1 ? 'ingreso' : 'ingresos' }})</b>
        <span v-for="[c, t] in [['total', 'Total de factura'], ['corriente', 'Corriente'], ['detraccion', 'Detracción'], ['cobrado', 'Cobrado'], ['falta', 'Falta cobrar']]" :key="c">{{ t }}: <b :data-suma="c">{{ suma(c).join(' + ') }}</b></span>
      </div>
      <div v-if="(datos?.total || 0) > datos?.por_pagina" class="flex justify-end px-4 py-3">
        <el-pagination :current-page="datos.pagina" :page-size="datos.por_pagina" :total="datos.total" layout="total, prev, pager, next, jumper" data-paginas @current-change="cargar" />
      </div>
    </section>

    <PagosIngreso v-model="pagosVisible" :quien="quien" :ingreso-id="pagosDe" :realiza="realiza" :hoy="datos?.hoy" @cambio="cargar(datos.pagina)" />

    <el-dialog v-model="visible" :title="id ? 'Modificar ingreso' : 'Insertar ítem'" width="min(680px, 94vw)" top="6vh" :close-on-click-modal="false">
      <el-form label-position="top" @submit.prevent>
        <el-form-item label="Tipo de ingreso" :error="err('tipo')"><el-radio-group v-model="f.tipo" data-tipo><el-radio-button v-for="(t, k) in datos?.tipos || {}" :key="k" :value="k">{{ t }}</el-radio-button></el-radio-group></el-form-item>
        <el-form-item label="Cliente" :error="err('cliente_id')">
          <el-select v-model="f.cliente_id" filterable class="w-full" placeholder="Escribe el RUC o la razón social" no-data-text="No hay clientes. Regístralo primero en «Clientes y prestamistas»." no-match-text="No está. Regístralo primero en «Clientes y prestamistas»." data-cliente>
            <el-option v-for="c in clientes" :key="c.id" :value="c.id" :label="`${c.documento} · ${c.razon_social}`" />
          </el-select>
        </el-form-item>
        <el-form-item label="Descripción" :error="err('descripcion')"><el-input v-model="f.descripcion" type="textarea" :rows="2" maxlength="300" placeholder="Ejemplo: Alquiler de combi M6E383 desde 01/11/2026 al 30/11/2026" data-descripcion /></el-form-item>
        <div class="grid gap-x-4 sm:grid-cols-4">
          <el-form-item label="Serie" :error="err('serie')"><el-input v-model="f.serie" maxlength="10" placeholder="E001" data-serie /></el-form-item>
          <el-form-item label="Número" :error="err('numero')"><el-input v-model="f.numero" maxlength="15" placeholder="125" data-numero /></el-form-item>
          <el-form-item label="Fecha de emisión" :error="err('fecha_emision')"><el-date-picker v-model="f.fecha_emision" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" /></el-form-item>
          <el-form-item label="Vencimiento" :error="err('fecha_vencimiento')"><el-date-picker v-model="f.fecha_vencimiento" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="antes" placeholder="Opcional" class="!w-full" /></el-form-item>
          <el-form-item label="Moneda" :error="err('moneda_id')"><el-select v-model="f.moneda_id" class="w-full"><el-option v-for="m in datos?.monedas || []" :key="m.id" :value="m.id" :label="`${m.codigo} (${m.simbolo})`" /></el-select></el-form-item>
          <el-form-item label="Total de factura" :error="err('total')"><el-input-number v-model="f.total" :min="0" :precision="2" :controls="false" class="!w-full" data-total /></el-form-item>
          <el-form-item label="Detracción" :error="err('detraccion')"><el-input-number v-model="f.detraccion" :min="0" :precision="2" :controls="false" placeholder="Si lleva" class="!w-full" data-detraccion /></el-form-item>
          <el-form-item label="Corriente"><b class="text-green-600" data-corriente>{{ simbolo }} {{ dinero(corriente) }}</b></el-form-item>
        </div>
      </el-form>
      <template #footer>
        <el-button @click="visible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-guardar @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
</style>
