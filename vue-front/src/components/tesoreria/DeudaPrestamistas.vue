<script setup>
import { ref, computed, h, watch, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Document, Download, Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import { listarCuotas, descargarCuotas } from '@/api/prestamos'
import { abrirPdf } from '@/utils/abrirPdf'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'
import CuotasPrestamo from './CuotasPrestamo.vue'

/**
 * «Deuda a prestamistas», en «Pagos por realizar»: las cuotas de todos los
 * préstamos, primero la que vence antes. Se pagan en la misma ventana que en
 * «Préstamos», así el pago se ve en los dos lados.
 */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'
const emit = defineEmits(['deuda']) // [{ moneda, cuotas, total }]: lo que se lee en la pestaña

const FILTROS = { '': 'Todas', vencidas: 'Vencidas', hoy: 'Para hoy', semana: 'Próximos 7 días' }
const COLUMNAS = 9
const vista = ref('pendientes')
const filtro = ref('')
const buscar = ref('')
const pagina = ref(1)
const datos = ref(null)
const cargando = ref(true)
const pendientes = computed(() => vista.value === 'pendientes')
const realiza = computed(() => !!datos.value?.realiza)
const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro
const params = () => ({ vista: vista.value, filtro: (pendientes.value && filtro.value) || undefined, buscar: buscar.value.trim() || undefined })

let pedido = 0
async function cargar() {
  const n = ++pedido
  cargando.value = true
  try {
    const r = await listarCuotas(props.quien, { ...params(), pagina: pagina.value })
    if (n !== pedido) return // ya se pidió otra cosa
    datos.value = r
    pagina.value = r.pagina
    emit('deuda', r.deuda)
  } catch (e) {
    if (n === pedido) ElMessage.error(primerError(e, 'No se pudo cargar.'))
  } finally {
    if (n === pedido) cargando.value = false
  }
}
function desdeElInicio() {
  pagina.value = 1
  cargar()
}
const buscarLuego = useDebounceFn(desdeElInicio, 400)
watch([vista, filtro], desdeElInicio)
onMounted(cargar)

// ---------- Totales ----------
const cuantas = (k) => (datos.value?.resumen[k] || []).reduce((s, x) => s + x.cuotas, 0)
const de = (k, moneda) => datos.value.resumen[k].find((x) => x.moneda === moneda) || { cuotas: 0, total: 0 }
/** Una línea de tarjetas por moneda. */
const tarjetas = computed(() => (datos.value?.resumen[''] || []).map(({ moneda, cuotas, total }) => {
  const [v, y, s] = ['vencidas', 'hoy', 'semana'].map((k) => de(k, moneda))
  return { moneda, lista: [['hoy', 'Para hoy y vencidas', 'text-red-600', v.cuotas + y.cuotas, v.total + y.total], ['semana', 'Próximos 7 días', 'text-amber-600', s.cuotas, s.total], ['total', 'Total de la deuda', 'text-[#0070c0]', cuotas, total]] }
}))
function filaTotal() {
  const t = datos.value?.totales?.length ? datos.value.totales : [{ moneda: 'S/', monto: 0, interes: 0, total: 0 }]
  const linea = (campo) => h('div', { 'data-suma': campo }, t.map((x) => h('div', `${x.moneda} ${dinero(x[campo])}`)))
  const celdas = Array(COLUMNAS).fill('')
  celdas[0] = 'TOTAL'
  celdas[4] = linea('monto')
  celdas[5] = linea('interes')
  celdas[6] = linea('total')
  return celdas
}

const plural = (n) => `${n} ${n === 1 ? 'día' : 'días'}`
function situacion(k) {
  if (k.pago) return ['success', 'PAGADA']
  if (k.dias < 0) return ['danger', 'VENCIDA', `Hace ${plural(-k.dias)}`]
  if (k.dias === 0) return ['warning', 'PARA HOY']
  return k.dias <= datos.value.dias ? ['warning', 'POR VENCER', `En ${plural(k.dias)}`] : ['info', 'AL DÍA', `En ${plural(k.dias)}`]
}
const claseFila = ({ row }) => (row.pago ? '' : row.dias < 0 ? 'fila-vencida' : row.dias === 0 ? 'fila-por-vencer' : '')

// ---------- Pagar: la ventana de «Préstamos», con la cuota ya elegida ----------
const visible = ref(false)
const elegida = ref(null)
function abrir(row) {
  elegida.value = row
  visible.value = true
}

const bajando = ref('')
async function bajar(formato) {
  bajando.value = formato
  const nombre = `${pendientes.value ? 'deuda-a-prestamistas' : 'cuotas-pagadas'}-${datos.value.hoy}`
  try {
    if (formato === 'pdf') await abrirPdf(() => descargarCuotas(props.quien, 'pdf', params()), `${nombre}.pdf`)
    else descargarArchivo(await descargarCuotas(props.quien, 'excel', params()), `${nombre}.xlsx`)
  } catch (e) {
    // El error viene como archivo: hay que leerlo.
    let m = null
    try { m = JSON.parse(await e.response.data.text()) } catch { /* sin detalle */ }
    ElMessage.error(Object.values(m?.errors || {})[0]?.[0] || m?.message || 'No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = ''
  }
}
</script>

<template>
  <div data-deuda-prestamistas>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
      <p class="min-w-64 flex-1 text-sm text-gray-500 dark:text-gray-400">
        Las cuotas de los préstamos, primero la que vence antes. Los préstamos se registran en «Préstamos»; la cuota pagada se ve en los dos lados.
        <span v-if="datos && !realiza" class="block text-amber-600" data-solo-ver>Solo puedes verlas: el gerente configura quién paga las cuotas.</span>
      </p>
      <div class="flex gap-2">
        <el-button v-for="[formato, texto, icono] in [['excel', 'Excel', Download], ['pdf', 'PDF', Document]].slice(0, pendientes ? 2 : 1)" :key="formato" :icon="icono" :loading="bajando === formato" :disabled="!datos?.total || cargando || !!bajando" class="!ml-0" :data-bajar-cuotas="formato" @click="bajar(formato)">{{ texto }}</el-button>
      </div>
    </div>

    <template v-if="pendientes">
      <div v-for="t in tarjetas" :key="t.moneda" class="mb-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
        <div v-for="[clave, texto, color, cuotas, monto] in t.lista" :key="clave" class="rounded-lg bg-white px-3 py-2 ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70" :data-total-deuda="clave">
          <div class="text-xs text-gray-500">{{ texto }} ({{ cuotas }})</div>
          <div class="font-semibold" :class="color">{{ t.moneda }} {{ dinero(monto) }}</div>
        </div>
      </div>
    </template>

    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-radio-group v-model="vista" size="small">
        <el-radio-button value="pendientes" data-vista-cuotas="pendientes">Por pagar</el-radio-button>
        <el-radio-button value="pagadas" data-vista-cuotas="pagadas">Pagadas</el-radio-button>
      </el-radio-group>
      <el-radio-group v-if="pendientes" v-model="filtro" size="small">
        <el-radio-button v-for="(texto, k) in FILTROS" :key="k" :value="k" :data-filtro-cuotas="k || 'todas'">{{ texto }} ({{ cuantas(k) }})</el-radio-button>
      </el-radio-group>
      <el-input v-model="buscar" :prefix-icon="Search" clearable size="small" :maxlength="100" class="!w-80" placeholder="Prestamista, DNI, RUC, préstamo u operación" data-buscar-cuotas @input="buscarLuego" @clear="desdeElInicio" />
    </div>

    <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table v-loading="cargando" :data="datos?.data || []" row-key="id" show-summary :summary-method="filaTotal" max-height="max(340px, calc(100vh - 130px))" class="tabla-excel" size="small" border :row-class-name="claseFila"
        :empty-text="cargando ? ' ' : buscar || (pendientes && filtro) ? 'Nada con ese filtro.' : pendientes ? 'No hay cuotas por pagar.' : 'Todavía no hay cuotas pagadas.'" data-tabla-cuotas>
        <el-table-column label="VENCE" width="88"><template #default="{ row }">{{ fechaCorta(row.vencimiento) }}</template></el-table-column>
        <el-table-column label="PRESTAMISTA" min-width="140">
          <template #default="{ row }">
            <div class="font-medium leading-tight">{{ row.prestamista }}</div>
            <div class="text-xs text-gray-500">{{ row.documento.length === 8 ? 'DNI' : 'RUC' }} {{ row.documento }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PRÉSTAMO" min-width="150">
          <template #default="{ row }">
            <div class="leading-tight">{{ row.descripcion }}</div>
            <div class="text-xs leading-tight text-gray-500">{{ row.fin }}</div>
          </template>
        </el-table-column>
        <el-table-column label="CUOTA" width="72" align="center"><template #default="{ row }">{{ row.numero }} de {{ row.cuotas }}</template></el-table-column>
        <el-table-column label="MONTO" width="108" align="right"><template #default="{ row }">{{ row.moneda }} {{ dinero(row.monto) }}</template></el-table-column>
        <el-table-column label="INTERÉS" width="100" align="right"><template #default="{ row }">{{ row.moneda }} {{ dinero(row.interes) }}</template></el-table-column>
        <el-table-column :label="pendientes ? 'TOTAL A PAGAR' : 'TOTAL DE LA CUOTA'" width="112" align="right"><template #default="{ row }"><b>{{ row.moneda }} {{ dinero(row.total) }}</b></template></el-table-column>
        <el-table-column :label="pendientes ? 'ESTADO' : 'PAGO'" :width="pendientes ? 108 : 190" :align="pendientes ? 'center' : 'left'">
          <template #default="{ row }">
            <div v-if="row.pago" class="text-xs leading-tight" :title="`Lo registró ${row.pago.por}`">
              <div class="font-semibold text-green-600">{{ fechaCorta(row.pago.fecha) }} · {{ row.pago.moneda }} {{ dinero(row.pago.monto) }}</div>
              <div class="text-gray-500">{{ row.pago.cuenta }} · op. {{ row.pago.operacion }}</div>
            </div>
            <template v-else>
              <el-tag size="small" :type="situacion(row)[0]">{{ situacion(row)[1] }}</el-tag>
              <div v-if="situacion(row)[2]" class="text-xs leading-tight text-gray-500">{{ situacion(row)[2] }}</div>
            </template>
          </template>
        </el-table-column>
        <el-table-column label="" width="92" align="center">
          <template #default="{ row }">
            <el-button v-if="realiza && !row.pago" type="primary" size="small" :data-pagar-deuda="row.id" @click="abrir(row)">Pagar</el-button>
            <el-link v-else type="primary" class="!text-xs" :data-ver-deuda="row.id" @click="abrir(row)">Ver cuotas</el-link>
          </template>
        </el-table-column>
      </el-table>
    </section>
    <div v-if="(datos?.total || 0) > datos?.por_pagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="datos.por_pagina" :total="datos.total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>

    <CuotasPrestamo v-model="visible" :quien="quien" :prestamo-id="elegida?.prestamo_id" :pagar-numero="elegida && !elegida.pago ? elegida.numero : null" :realiza="realiza" :hoy="datos?.hoy" :dias="datos?.dias" @cambio="cargar" />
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
/* La tabla esconde el pie cuando no hay filas: aquí el total sale también en cero. */
.tabla-excel :deep(.el-table__footer-wrapper) {
  display: block !important;
}
.tabla-excel :deep(.el-table__footer td.el-table__cell) {
  background-color: #ffff00 !important;
  color: #000;
  font-weight: 700;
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
</style>
