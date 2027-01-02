<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Search, Download } from '@element-plus/icons-vue'
import { listarPrestamos, descargarPrestamos, anularPrestamo } from '@/api/prestamos'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'
import QuienRegistraIngresos from './QuienRegistraIngresos.vue'
import FormPrestamo from './FormPrestamo.vue'
import CuotasPrestamo from './CuotasPrestamo.vue'

/** «Préstamos»: lo que prestaron a la empresa las cajas y otros prestamistas, con el modelo del usuario, y el aviso de las cuotas que vencen. */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'

const COLOR = { al_dia: 'primary', por_vencer: 'warning', vencido: 'danger', pagado: 'success', anulado: 'info' }
const datos = ref(null)
const cargando = ref(true)
const fechas = ref(null)
const sinFiltros = () => ({ buscar: '', estado: null })
const filtro = ref(sinFiltros())
const hayFiltros = computed(() => !!fechas.value || !!filtro.value.buscar || !!filtro.value.estado)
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
    const r = await listarPrestamos(props.quien, { ...params.value, pagina })
    if (n === pedido) datos.value = r
  } catch (e) {
    if (n === pedido) ElMessage.error(primerError(e, 'No se pudieron cargar los préstamos.'))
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
function verSolo(estado) {
  filtro.value = { buscar: '', estado }
  fechas.value = null
  cargar()
}
const aviso = (lista) => `${lista.reduce((s, x) => s + x.cuotas, 0)} ${lista.reduce((s, x) => s + x.cuotas, 0) === 1 ? 'cuota' : 'cuotas'} por ${lista.map((x) => `${x.moneda} ${dinero(x.total)}`).join(' + ')}`

const bajando = ref(false)
async function bajar() {
  bajando.value = true
  try {
    descargarArchivo(await descargarPrestamos(props.quien, params.value), `prestamos-${datos.value.hoy}.xlsx`)
  } catch (e) {
    // El error viene como archivo: hay que leerlo.
    let m = null
    try { m = JSON.parse(await e.response.data.text()) } catch { /* sin detalle */ }
    ElMessage.error(Object.values(m?.errors || {})[0]?.[0] || m?.message || 'No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = false
  }
}

const elegido = ref(null) // id
const formVisible = ref(false)
const cuotasVisible = ref(false)
function abrir(row) {
  elegido.value = row?.id ?? null
  formVisible.value = true
}
function verCuotas(row) {
  elegido.value = row.id
  cuotasVisible.value = true
}
async function anular(row) {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(`${row.descripcion} · ${row.cliente} · ${row.moneda} ${dinero(row.monto)}. Lo recibido saldrá del saldo de la cuenta. ¿Por qué lo anulas?`, 'Anular préstamo', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => (!v?.trim() ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value
  } catch {
    return
  }
  try {
    ElMessage.success((await anularPrestamo(props.quien, row.id, motivo)).message)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo anular.'))
  }
  cargar(datos.value.pagina)
}
const suma = (campo) => (datos.value?.totales || []).map((t) => `${t.moneda} ${dinero(t[campo])}`).join(' + ')

onMounted(() => cargar())
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Préstamos</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Lo que las cajas y otros prestamistas le prestaron a la empresa, con sus cuotas.</p>
      </div>
      <div class="flex gap-2">
        <el-button :icon="Download" :loading="bajando" :disabled="!datos?.total || cargando" data-bajar @click="bajar">Excel</el-button>
        <el-button v-if="realiza" type="primary" :icon="Plus" class="!ml-0" data-nuevo @click="abrir(null)">Nuevo préstamo</el-button>
      </div>
    </div>
    <QuienRegistraIngresos class="mb-3" :quien="quien" :por="datos?.ingresos_por" @cambio="cargar()" />

    <div v-if="datos?.avisos.vencidas.length || datos?.avisos.por_vencer.length" class="mb-3 flex flex-wrap gap-2 text-sm" data-avisos>
      <button v-if="datos.avisos.vencidas.length" type="button" class="rounded-lg bg-red-50 px-3 py-1 text-red-700 dark:bg-red-900/30 dark:text-red-200" data-aviso="vencidas" @click="verSolo('vencido')"><b>Vencidas:</b> {{ aviso(datos.avisos.vencidas) }}</button>
      <button v-if="datos.avisos.por_vencer.length" type="button" class="rounded-lg bg-amber-50 px-3 py-1 text-amber-800 dark:bg-amber-900/30 dark:text-amber-200" data-aviso="por_vencer" @click="verSolo('por_vencer')"><b>Vencen en {{ datos.dias }} días:</b> {{ aviso(datos.avisos.por_vencer) }}</button>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-input v-model="filtro.buscar" clearable :maxlength="100" :prefix-icon="Search" placeholder="Buscar por DNI, RUC, nombre, descripción o fin" class="!w-96 max-w-full" data-buscar @input="buscar" @keyup.enter="cargar()" />
      <el-date-picker v-model="fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" range-separator="a" start-placeholder="Recibido desde" end-placeholder="hasta" class="!w-64 !grow-0" @change="cargar()" />
      <el-select v-model="filtro.estado" clearable placeholder="Todos los estados" class="!w-48" data-filtro="estado" @change="cargar()">
        <el-option v-for="(t, k) in datos?.estados || {}" :key="k" :value="k" :label="t" />
      </el-select>
      <el-button v-if="hayFiltros" link type="primary" data-limpiar @click="limpiar">Limpiar filtros</el-button>
    </div>

    <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="datos?.data || []" row-key="id" class="tabla-excel" size="small" border :empty-text="cargando ? ' ' : hayFiltros ? 'No hay préstamos con estos filtros.' : 'Todavía no hay préstamos.'" data-tabla-prestamos>
        <el-table-column label="ÍTEM" width="48" align="center" prop="item" />
        <el-table-column label="DESCRIPCIÓN" min-width="86"><template #default="{ row }"><div class="leading-tight">{{ row.descripcion }}</div><div class="text-[11px] leading-tight text-gray-500">{{ fechaCorta(row.fecha) }}</div></template></el-table-column>
        <el-table-column label="DNI O RUC" width="95" prop="documento" />
        <el-table-column label="RAZÓN SOCIAL" min-width="92"><template #default="{ row }"><div class="leading-tight">{{ row.cliente }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.quien === 'CAJA' ? 'Caja' : 'Otros prestamistas' }}</div></template></el-table-column>
        <el-table-column label="MONTO" width="92" align="right"><template #default="{ row }"><b>{{ dinero(row.monto) }}</b></template></el-table-column>
        <el-table-column label="DESCRIPCIÓN DE FIN" min-width="88"><template #default="{ row }"><div class="leading-tight">{{ row.fin }}</div></template></el-table-column>
        <el-table-column label="MONEDA" width="67" align="center" prop="moneda_codigo" />
        <el-table-column label="TIEMPO" width="62"><template #default="{ row }"><div class="leading-tight">{{ row.tiempo }}</div></template></el-table-column>
        <el-table-column label="CUOTAS PAGADAS" width="68" align="center"><template #default="{ row }">{{ row.pagadas }} de {{ row.cuotas }}</template></el-table-column>
        <el-table-column label="TOTAL DEUDA" width="94" align="right"><template #default="{ row }"><b>{{ dinero(row.deuda) }}</b><div v-if="row.pagado && row.falta" class="text-[11px] leading-tight text-amber-600">falta {{ dinero(row.falta) }}</div></template></el-table-column>
        <el-table-column label="PRÓXIMA CUOTA" width="84" align="right"><template #default="{ row }"><div v-if="row.vence && row.estado !== 'anulado'" class="leading-tight" :class="row.estado === 'vencido' ? 'text-red-600' : ''">{{ fechaCorta(row.vence) }}<div>{{ dinero(row.proxima_total) }}</div></div><template v-else>—</template></template></el-table-column>
        <el-table-column label="ESTADO" width="108" align="center"><template #default="{ row }"><el-tag size="small" :type="COLOR[row.estado]" :title="row.anulado_motivo ? `${row.anulado_motivo} (${row.anulado_nombre})` : ''">{{ datos.estados[row.estado] }}</el-tag></template></el-table-column>
        <el-table-column label="" width="74" align="center">
          <template #default="{ row }">
            <div v-if="row.estado !== 'anulado'" class="flex flex-col items-center leading-tight">
              <el-link type="success" class="!text-xs !font-semibold" :data-cuotas-de="row.id" @click="verCuotas(row)">{{ realiza && row.falta > 0 ? 'Pagar cuota' : 'Ver cuotas' }}</el-link>
              <el-link v-if="realiza" type="primary" class="!text-xs" :data-modificar="row.id" @click="abrir(row)">Modificar</el-link>
              <el-link v-if="realiza && !row.pagadas" type="danger" class="!text-xs" :data-anular="row.id" @click="anular(row)">Anular</el-link>
            </div>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="datos?.total" class="flex flex-wrap items-center justify-end gap-x-6 gap-y-1 bg-gray-100 px-4 py-2 text-sm dark:bg-gray-800" data-totales>
        <b class="mr-auto">TOTAL ({{ datos.total }} {{ datos.total === 1 ? 'préstamo' : 'préstamos' }})</b>
        <span v-for="[c, t] in [['monto', 'Prestado'], ['interes', 'Interés'], ['deuda', 'TOTAL DEUDA'], ['pagado', 'Pagado'], ['falta', 'Falta pagar']]" :key="c">{{ t }}: <b :data-suma="c">{{ suma(c) }}</b></span>
      </div>
      <div v-if="(datos?.total || 0) > datos?.por_pagina" class="flex justify-end px-4 py-3">
        <el-pagination :current-page="datos.pagina" :page-size="datos.por_pagina" :total="datos.total" layout="total, prev, pager, next, jumper" data-paginas @current-change="cargar" />
      </div>
    </section>

    <FormPrestamo v-model="formVisible" :quien="quien" :prestamo-id="elegido" :hoy="datos?.hoy" @guardado="cargar(elegido ? datos.pagina : 1)" />
    <CuotasPrestamo v-model="cuotasVisible" :quien="quien" :prestamo-id="elegido" :realiza="realiza" :hoy="datos?.hoy" :dias="datos?.dias" @cambio="cargar(datos.pagina)" />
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
