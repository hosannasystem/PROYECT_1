<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage } from 'element-plus'
import { Document, Download, Search } from '@element-plus/icons-vue'
import { verReportePagos, descargarReportePagos } from '@/api/reportePagos'
import { abrirPdf } from '@/utils/abrirPdf'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/**
 * «Reporte de pagos»: lo que se pagó a los proveedores entre dos fechas, con
 * totales por proveedor y por proyecto y las detracciones aparte. Las monedas
 * no se mezclan. Se baja en Excel y PDF.
 */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'

const datos = ref(null)
const cargando = ref(false)
const vista = ref('pagos')
const pagina = ref(1)
const fechas = ref(null)
const sinFiltros = () => ({ buscar: '', proveedor_id: null, proyecto_id: null, cuenta_id: null, tipo: null, pago: null })
const filtro = ref(sinFiltros())
const hayFiltros = computed(() => Object.values(filtro.value).some((v) => v !== null && v !== undefined && v !== ''))
const params = computed(() => Object.fromEntries(Object.entries({ desde: fechas.value?.[0], hasta: fechas.value?.[1], ...filtro.value }).filter(([, v]) => v !== null && v !== undefined && v !== '')))
const grupo = computed(() => (vista.value === 'proveedores' ? datos.value?.proveedores : datos.value?.proyectos) || [])
const hayPagos = computed(() => !!datos.value?.total)

let pedido = 0
let espera = null
async function cargar(pag = 1) {
  clearTimeout(espera)
  const n = ++pedido
  cargando.value = true
  try {
    const r = await verReportePagos(props.quien, { ...params.value, pagina: pag })
    if (n !== pedido) return
    datos.value = r
    fechas.value = [r.desde, r.hasta]
    pagina.value = r.pagina
  } catch (e) {
    if (n === pedido) ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo cargar el reporte.')
  } finally {
    if (n === pedido) cargando.value = false
  }
}

// Busca solo, un momento después de dejar de escribir.
function buscar() {
  clearTimeout(espera)
  espera = setTimeout(() => cargar(), 400)
}
onBeforeUnmount(() => clearTimeout(espera))

function limpiar() {
  filtro.value = sinFiltros()
  cargar()
}

const bajando = ref('')
async function bajar(formato) {
  bajando.value = formato
  const p = { ...params.value }
  const nombre = `reporte-pagos-${p.desde}-a-${p.hasta}`
  try {
    if (formato === 'pdf') await abrirPdf(() => descargarReportePagos(props.quien, 'pdf', p), `${nombre}.pdf`)
    else descargarArchivo(await descargarReportePagos(props.quien, 'excel', p), `${nombre}.xlsx`)
  } catch (e) {
    // El error viene como archivo: hay que leerlo.
    let m = null
    try { m = JSON.parse(await e.response.data.text()) } catch { /* sin detalle */ }
    ElMessage.error(Object.values(m?.errors || {})[0]?.[0] || m?.message || 'No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = ''
  }
}

const dia = (d) => new Date(`${d}T00:00:00`)
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
function atajo(meses) {
  const hoy = dia(datos.value.hoy)
  fechas.value = [iso(new Date(hoy.getFullYear(), meses === 'año' ? 0 : hoy.getMonth() - meses, 1)), meses === 1 ? iso(new Date(hoy.getFullYear(), hoy.getMonth(), 0)) : datos.value.hoy]
  cargar()
}

onMounted(() => cargar())
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Reporte de pagos</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Lo que Tesorería pagó a los proveedores. Los pagos anulados no se cuentan.</p>
      </div>
      <div class="flex gap-2">
        <el-button :icon="Download" :loading="bajando === 'excel'" :disabled="!hayPagos || cargando || !!bajando" data-bajar="excel" @click="bajar('excel')">Excel</el-button>
        <el-button :icon="Document" :loading="bajando === 'pdf'" :disabled="!hayPagos || cargando || !!bajando" data-bajar="pdf" @click="bajar('pdf')">PDF</el-button>
      </div>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-input v-model="filtro.buscar" clearable :maxlength="100" :prefix-icon="Search" placeholder="Buscar por RUC, proveedor, comprobante u operación" class="!w-[26rem] max-w-full" data-buscar @input="buscar" @keyup.enter="cargar()" />
      <el-date-picker v-model="fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" range-separator="a" start-placeholder="Desde" end-placeholder="Hasta" :clearable="false" class="!w-64 !grow-0" @change="cargar()" />
      <el-button-group>
        <el-button data-atajo="mes" @click="atajo(0)">Este mes</el-button>
        <el-button data-atajo="anterior" @click="atajo(1)">Mes anterior</el-button>
        <el-button data-atajo="año" @click="atajo('año')">Este año</el-button>
      </el-button-group>
      <el-select v-model="filtro.proveedor_id" clearable filterable placeholder="Todos los proveedores" class="!w-48" data-filtro="proveedor" @change="cargar()">
        <el-option v-for="o in datos?.opciones.proveedores || []" :key="o.id" :value="o.id" :label="o.texto" />
      </el-select>
      <el-select v-model="filtro.tipo" clearable placeholder="Todos los comprobantes" class="!w-52" data-filtro="tipo" @change="cargar()">
        <el-option v-for="t in datos?.opciones.tipos || []" :key="t" :value="t" :label="t" />
      </el-select>
      <el-select v-model="filtro.pago" clearable placeholder="Proveedor y detracción" class="!w-48" data-filtro="pago" @change="cargar()">
        <el-option value="proveedor" label="Solo al proveedor" />
        <el-option value="detraccion" label="Solo detracciones" />
      </el-select>
      <el-select v-model="filtro.proyecto_id" clearable filterable placeholder="Todos los proyectos" class="!w-48" data-filtro="proyecto" @change="cargar()">
        <el-option v-for="o in datos?.opciones.proyectos || []" :key="o.id" :value="o.id" :label="o.texto" />
        <el-option :value="0" label="Sin proyecto" />
      </el-select>
      <el-select v-model="filtro.cuenta_id" clearable filterable placeholder="Todas las cuentas" class="!w-48" data-filtro="cuenta" @change="cargar()">
        <el-option v-for="o in datos?.opciones.cuentas || []" :key="o.id" :value="o.id" :label="o.texto" />
        <el-option :value="0" label="Sin cuenta registrada" />
      </el-select>
      <el-button v-if="hayFiltros" link type="primary" data-limpiar @click="limpiar">Limpiar filtros</el-button>
    </div>

    <div v-loading="cargando" class="min-h-24">
      <div v-for="t in datos?.totales || []" :key="t.moneda" class="mb-3 grid gap-3 sm:grid-cols-3" :data-total="t.moneda">
        <div v-for="[nombre, monto, color] in [['Al proveedor', t.al_proveedor, 'text-[#0070c0]'], ['Detracciones', t.detraccion, 'text-amber-600'], [`Total pagado (${t.pagos} ${t.pagos === 1 ? 'pago' : 'pagos'})`, t.total, 'text-green-600']]" :key="nombre"
          class="rounded-xl bg-white p-3 ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-700">
          <div class="text-xs text-gray-500">{{ nombre }}</div>
          <div class="font-semibold" :class="color">{{ t.moneda }} {{ dinero(monto) }}</div>
        </div>
      </div>

      <el-radio-group v-model="vista" class="mb-3" data-vista>
        <el-radio-button value="pagos">Pagos</el-radio-button>
        <el-radio-button value="proveedores">Por proveedor</el-radio-button>
        <el-radio-button value="proyectos">Por proyecto</el-radio-button>
      </el-radio-group>

      <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
        <el-table v-if="vista === 'pagos'" :data="datos?.data || []" row-key="id" class="tabla-excel" size="small" border :empty-text="cargando ? ' ' : 'No hay pagos con estos filtros.'" data-tabla-pagos>
          <el-table-column label="FECHA" width="85"><template #default="{ row }">{{ fechaCorta(row.fecha) }}</template></el-table-column>
          <el-table-column label="PROVEEDOR" min-width="130"><template #default="{ row }"><div class="leading-tight">{{ row.proveedor }}</div><div class="text-xs text-gray-500">RUC {{ row.ruc }}</div></template></el-table-column>
          <el-table-column label="COMPROBANTE" width="102"><template #default="{ row }"><div class="text-[11px] leading-tight text-gray-500">{{ row.tipo_comprobante }}</div><div class="leading-tight">{{ row.serie_numero }}</div></template></el-table-column>
          <el-table-column label="ORDEN" width="114" prop="orden" />
          <el-table-column label="GLOSA" min-width="130"><template #default="{ row }"><div class="text-xs leading-tight" :title="row.glosa_completa" data-glosa>{{ row.glosa || '—' }}</div></template></el-table-column>
          <el-table-column label="PROYECTO" width="90" prop="proyecto" />
          <el-table-column label="PAGO" width="105"><template #default="{ row }"><span :class="row.tipo === 'detraccion' ? 'text-amber-600' : ''">{{ row.pago }}</span></template></el-table-column>
          <el-table-column label="N.º DE OPERACIÓN" width="110"><template #default="{ row }"><span class="font-mono">{{ row.operacion }}</span></template></el-table-column>
          <el-table-column label="SALE DE LA CUENTA" min-width="105"><template #default="{ row }"><div class="leading-tight">{{ row.sale_de || '—' }}</div><div v-if="row.salio" class="text-xs text-gray-500">Salió {{ row.salio }}</div></template></el-table-column>
          <el-table-column label="MONTO" width="105" align="right"><template #default="{ row }"><b>{{ row.moneda }} {{ dinero(row.monto) }}</b></template></el-table-column>
        </el-table>
        <el-table v-else :key="vista" :data="grupo" class="tabla-excel" size="small" border :empty-text="cargando ? ' ' : 'No hay pagos con estos filtros.'" data-tabla-grupo>
          <el-table-column :label="vista === 'proveedores' ? 'PROVEEDOR' : 'PROYECTO'" min-width="260">
            <template #default="{ row }"><div class="leading-tight">{{ row.proveedor || row.proyecto }}</div><div class="text-xs text-gray-500">{{ row.ruc ? `RUC ${row.ruc}` : row.proyecto_nombre }}</div></template>
          </el-table-column>
          <el-table-column label="PAGOS" width="80" align="center" prop="pagos" />
          <el-table-column v-for="[c, t] in [['al_proveedor', 'AL PROVEEDOR'], ['detraccion', 'DETRACCIÓN'], ['total', 'TOTAL PAGADO']]" :key="c" :label="t" width="150" align="right">
            <template #default="{ row }"><component :is="c === 'total' ? 'b' : 'span'">{{ row.moneda }} {{ dinero(row[c]) }}</component></template>
          </el-table-column>
        </el-table>
        <div v-if="vista === 'pagos' && (datos?.total || 0) > datos?.por_pagina" class="flex justify-end px-4 py-3">
          <el-pagination :current-page="pagina" :page-size="datos.por_pagina" :total="datos.total" layout="total, prev, pager, next, jumper" data-paginas @current-change="cargar" />
        </div>
      </section>
    </div>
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
