<script setup>
import { ref, computed, h, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowDown, ArrowRight, Document, Download, Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import DeudaPrestamistas from '@/components/tesoreria/DeudaPrestamistas.vue'
import { listarPagosTesoreria, descargarPorPagar, descargarPagados, cuentasDePago, reprogramarPago, registrarPago, anularPago } from '@/api/tesoreria'
import { pdfDePago } from '@/api/programarPagos'
import { abrirPdf } from '@/utils/abrirPdf'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/**
 * «Pagos por realizar» (Tesorería). Dos pestañas: «Proveedores» y «Deuda a
 * prestamistas» (DeudaPrestamistas). Proveedores: los pagos que programó Logística. El
 * tesorero digita el número de operación al pagar; la detracción se paga
 * aparte, con su constancia. Si no puede pagar ese día, lo reprograma con un
 * comentario que ve Logística. Lo pendiente llega completo: aquí se filtra por
 * fecha, se junta por proveedor y se parte en páginas.
 */
const ruta = useRoute()
const router = useRouter()
const seccion = computed({
  get: () => (ruta.query.ver === 'prestamistas' ? 'prestamistas' : 'proveedores'),
  set: (v) => router.replace({ query: v === 'prestamistas' ? { ver: v } : {} }),
})
// Cuánto falta pagar en cada pestaña, sin la búsqueda: [{ moneda, total }].
const deuda = ref({ proveedores: null, prestamistas: null })
const debe = (k) => (deuda.value[k]?.length ? deuda.value[k].map((x) => `${x.moneda} ${dinero(x.total)}`).join(' + ') : deuda.value[k] ? 'nada por pagar' : '')
const deProveedores = (r) => { deuda.value.proveedores = r.totales.map((t) => ({ moneda: t.moneda, total: t.total.monto + t.detraccion.monto })).filter((t) => t.total > 0) }
/** Después de pagar o anular con una búsqueda puesta, o en «Pagados». */
async function contarProveedores() {
  if (vista.value === 'pendientes' && !buscar.value.trim() && !tipo.value) return // ya lo trae cargar()
  try { deProveedores(await listarPagosTesoreria({ vista: 'pendientes' })) } catch { /* queda el anterior */ }
}

const vista = ref('pendientes')
const filas = ref([])
const totales = ref([])
const total = ref(0)
const porPagina = ref(30)
const pagina = ref(1)
const hoy = ref('')
const buscar = ref('')
const tipo = ref('') // de comprobante; vale para lo pendiente y lo pagado
const tipos = ref([])
const cargando = ref(true)
const fechas = ref(null) // solo en «Pagados»: [desde, hasta] del pago al proveedor
const sumasPagado = ref([])
// Solo lo que sirve en cada vista; vacío no viaja.
const filtrosPagados = () => ({ buscar: buscar.value.trim() || undefined, tipo: tipo.value || undefined, desde: fechas.value?.[0], hasta: fechas.value?.[1] })
const ATAJOS = [['Este mes', 0, 0], ['Mes anterior', -1, -1], ['Últimos 3 meses', -2, 0], ['Este año', null, 0]].map(([text, a, b]) => ({ text, value: () => {
  const d = new Date()
  return [new Date(d.getFullYear(), a === null ? 0 : d.getMonth() + a, 1), new Date(d.getFullYear(), d.getMonth() + b + 1, 0)]
} }))

let pedido = 0
async function cargar() {
  const n = ++pedido
  cargando.value = true
  try {
    const r = await listarPagosTesoreria(vista.value === 'pagados' ? { vista: 'pagados', ...filtrosPagados(), page: pagina.value } : { vista: vista.value, buscar: buscar.value.trim() || undefined, tipo: tipo.value || undefined })
    if (n !== pedido) return // ya se pidió otra cosa
    filas.value = r.data
    tipos.value = r.tipos
    if (vista.value === 'pagados') {
      total.value = r.total
      porPagina.value = r.por_pagina
      sumasPagado.value = r.totales
    } else {
      totales.value = r.totales
      if (!buscar.value.trim() && !tipo.value) deProveedores(r)
      hoy.value = r.hoy
    }
  } catch (e) {
    if (n === pedido) ElMessage.error(primerError(e, 'No se pudo cargar.'))
  } finally {
    if (n === pedido) cargando.value = false
  }
}
const desdeElInicio = () => {
  pagina.value = 1
  cargar()
}
// ---------- Filtros, grupos y páginas de lo pendiente ----------
const FILTROS = {
  '': ['Todos', () => true],
  atrasados: ['Atrasados', (f) => f.por_pagar > 0 && dias(f.fecha_pago) < 0],
  hoy: ['Para hoy', (f) => f.por_pagar > 0 && dias(f.fecha_pago) === 0],
  semana: ['Próximos 7 días', (f) => f.por_pagar > 0 && dias(f.fecha_pago) >= 1 && dias(f.fecha_pago) <= 7],
  detraccion: ['Detracciones', (f) => f.detraccion_por_pagar > 0],
}
const filtro = ref('')
const agrupar = ref(false)
const abiertos = ref(new Set()) // RUC de los proveedores desplegados
const pendientes = computed(() => vista.value === 'pendientes')
const cuantos = computed(() => Object.fromEntries(Object.entries(FILTROS).map(([k, [, va]]) => [k, pendientes.value ? filas.value.filter(va).length : 0])))
const filtradas = computed(() => (pendientes.value ? filas.value.filter(FILTROS[filtro.value][1]) : filas.value))
/** Un grupo por proveedor, en el orden de su pago más antiguo; las monedas no se mezclan. */
const grupos = computed(() => {
  const g = new Map()
  for (const f of filtradas.value) {
    if (!g.has(f.ruc)) g.set(f.ruc, { id: `g${f.ruc}`, grupo: true, ruc: f.ruc, proveedor: f.proveedor, filas: [], monedas: {} })
    const x = g.get(f.ruc)
    x.filas.push(f)
    const m = (x.monedas[f.moneda] ||= { pago: 0, detraccion: 0 })
    m.pago += f.por_pagar
    m.detraccion += f.detraccion_por_pagar
  }
  return [...g.values()].map((x) => ({ ...x, atrasados: x.filas.filter(FILTROS.atrasados[1]).length, hoy: x.filas.filter(FILTROS.hoy[1]).length }))
})
const agrupado = computed(() => pendientes.value && agrupar.value)
const cantidad = computed(() => (pendientes.value ? (agrupado.value ? grupos : filtradas).value.length : total.value))
const visibles = computed(() => {
  if (!pendientes.value) return filas.value
  const parte = (x) => x.slice((pagina.value - 1) * porPagina.value, pagina.value * porPagina.value)
  return agrupado.value ? parte(grupos.value).flatMap((g) => (abiertos.value.has(g.ruc) ? [g, ...g.filas] : [g])) : parte(filtradas.value)
})
const COLUMNAS = 11
const unir = ({ row, columnIndex }) => (row.grupo ? (columnIndex === 0 ? [1, COLUMNAS] : [0, 0]) : [1, 1])
function abrirGrupo(ruc) {
  const s = new Set(abiertos.value)
  if (!s.delete(ruc)) s.add(ruc)
  abiertos.value = s
}
// Fila TOTAL: suma todo lo filtrado (no solo la página), una línea por moneda.
const sumas = computed(() => {
  // De lo pagado las sumas las manda el servidor: aquí solo está una página.
  if (!pendientes.value) return sumasPagado.value.length ? Object.fromEntries(sumasPagado.value.map((x) => [x.moneda, x])) : { 'S/': { monto: 0, pago: 0, detraccion: 0 } }
  const s = {}
  for (const f of filtradas.value) {
    const m = (s[f.moneda] ||= { monto: 0, pago: 0, detraccion: 0 })
    m.monto += f.monto
    m.pago += f.por_pagar
    m.detraccion += f.detraccion_por_pagar
  }
  return Object.keys(s).length ? s : { 'S/': { monto: 0, pago: 0, detraccion: 0 } }
})
function filaTotal() {
  const linea = (campo) => h('div', { 'data-suma': campo }, Object.entries(sumas.value).map(([moneda, m]) => h('div', `${moneda} ${dinero(campo === 'saldo' ? m.pago + m.detraccion : m[campo])}`)))
  const celdas = Array(COLUMNAS).fill('')
  celdas[0] = 'TOTAL'
  celdas[7] = linea('monto')
  celdas[8] = linea('pago')
  celdas[9] = linea('detraccion')
  celdas[10] = h('div', [h('div', { class: 'text-[11px]' }, 'SALDO A PAGAR'), linea('saldo')])
  return celdas
}

const bajando = ref('')
async function bajar(formato) {
  bajando.value = formato
  const p = { buscar: buscar.value.trim() || undefined, tipo: tipo.value || undefined, filtro: filtro.value || undefined }
  const nombre = `pagos-por-pagar-${hoy.value}`
  try {
    if (!pendientes.value) {
      const [d, a] = fechas.value || []
      descargarArchivo(await descargarPagados(filtrosPagados()), d ? `pagados-${d}-a-${a}.xlsx` : 'pagados.xlsx')
    } else if (formato === 'pdf') await abrirPdf(() => descargarPorPagar('pdf', p), `${nombre}.pdf`)
    else descargarArchivo(await descargarPorPagar('excel', p), `${nombre}.xlsx`)
  } catch (e) {
    // El error viene como archivo: hay que leerlo.
    let m = null
    try { m = JSON.parse(await e.response.data.text()) } catch { /* sin detalle */ }
    ElMessage.error(Object.values(m?.errors || {})[0]?.[0] || m?.message || 'No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = ''
  }
}
watch([filtro, agrupar], () => { pagina.value = 1 })
// Al pagar lo último de una página se vuelve a la anterior.
watch(cantidad, (n) => {
  if (pendientes.value) pagina.value = Math.min(pagina.value, Math.max(1, Math.ceil(n / porPagina.value)))
})

const buscarLuego = useDebounceFn(desdeElInicio, 400)
watch(vista, () => {
  filas.value = []
  desdeElInicio()
})

const dias = (f) => Math.round((Date.parse(f) - Date.parse(hoy.value)) / 86400000)
function cuando(f) {
  const d = dias(f)
  if (d < 0) return { clase: 'text-red-600 font-semibold', texto: `Atrasado ${-d} ${d === -1 ? 'día' : 'días'}` }
  if (d === 0) return { clase: 'text-amber-600 font-semibold', texto: 'Para hoy' }
  return { clase: 'text-gray-500', texto: `En ${d} ${d === 1 ? 'día' : 'días'}` }
}
const claseFila = ({ row }) => (row.grupo ? 'fila-grupo' : vista.value === 'pendientes' && row.por_pagar > 0 ? (dias(row.fecha_pago) < 0 ? 'fila-vencida' : dias(row.fecha_pago) === 0 ? 'fila-por-vencer' : '') : '')

async function pdfOrden(row) {
  try {
    await abrirPdf(() => pdfDePago(row.id, 'orden'), `orden-${row.orden.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF.')
  }
}

const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro

// ---------- Pagar ----------
const pagando = ref(null) // { row, tipo }
const cuentas = ref([])
const propias = ref([]) // las cuentas de la empresa, con su saldo
const cuentaElegida = ref(null) // id de la cuenta u 'otra'
const form = ref({ fecha: '', banco: '', cuenta: '', operacion: '', cuenta_empresa_id: null, monto_cuenta: null })
const errores = ref({})
const guardando = ref(false)
const esDetraccion = computed(() => pagando.value?.tipo === 'detraccion')
const montoPago = computed(() => (pagando.value ? (esDetraccion.value ? pagando.value.row.detraccion : pagando.value.row.a_pagar) : 0))
const futura = (d) => d.getTime() > Date.parse(`${hoy.value}T23:59:59`)
const propia = computed(() => propias.value.find((c) => c.id === form.value.cuenta_empresa_id))
const sale = computed(() => (propia.value?.misma_moneda ? montoPago.value : Number(form.value.monto_cuenta || 0)))
// Antes de la fecha del saldo inicial, el pago ya está incluido en él.
const yaIncluido = computed(() => !!propia.value && form.value.fecha < propia.value.saldo_fecha)
const quedaria = computed(() => (propia.value ? Math.round((propia.value.saldo - (yaIncluido.value ? 0 : sale.value)) * 100) / 100 : 0))
const faltaCuenta = computed(() => propias.value.length > 0 && (!propia.value || (!propia.value.misma_moneda && !sale.value)))
const textoCuenta = (c) => `${c.banco} · ${c.tipo} · ${c.cuenta}`

async function abrirPago(row, tipo) {
  try {
    const r = await cuentasDePago(row.id)
    cuentas.value = r[tipo]
    propias.value = r.empresa
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudieron cargar las cuentas del proveedor.'))
    return
  }
  errores.value = {}
  // Si solo hay una cuenta en esa moneda, ya sale elegida.
  const iguales = propias.value.filter((c) => c.misma_moneda)
  form.value = { fecha: hoy.value, banco: '', cuenta: '', operacion: '', cuenta_empresa_id: iguales.length === 1 ? iguales[0].id : null, monto_cuenta: null }
  cuentaElegida.value = cuentas.value[0]?.id ?? 'otra'
  ponerCuenta()
  pagando.value = { row, tipo }
}
function ponerCuenta() {
  const c = cuentas.value.find((x) => x.id === cuentaElegida.value)
  form.value.banco = c?.banco || ''
  form.value.cuenta = c?.cuenta || ''
}
async function guardarPago() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await registrarPago(pagando.value.row.id, { tipo: pagando.value.tipo, ...form.value, monto_cuenta: propia.value && !propia.value.misma_moneda ? form.value.monto_cuenta : null })
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    pagando.value = null
    cargar()
    contarProveedores()
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(primerError(e, 'No se pudo registrar el pago.'))
  } finally {
    guardando.value = false
  }
}
async function anular(row, tipo) {
  const p = row.pagos[tipo]
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(`Se anula el registro de la operación ${p.operacion} y vuelve a quedar por pagar. El dinero que ya salió no se mueve. ¿Por qué lo anulas?`, tipo === 'detraccion' ? 'Anular pago de la detracción' : 'Anular pago al proveedor', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => (!v?.trim() ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value
  } catch {
    return
  }
  try {
    ElMessage.success((await anularPago(row.id, tipo, motivo)).message)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo anular.'))
  }
  cargar()
  contarProveedores()
}

// ---------- Reprogramar ----------
const reprogramando = ref(null)
const nueva = ref({ fecha: '', comentario: '' })
const pasada = (d) => d.getTime() < Date.parse(`${hoy.value}T00:00:00`)
function abrirReprogramar(row) {
  nueva.value = { fecha: row.fecha_pago < hoy.value ? hoy.value : row.fecha_pago, comentario: row.reprogramacion?.comentario || '' }
  reprogramando.value = row
}
async function guardarReprogramacion() {
  guardando.value = true
  try {
    ElMessage.success((await reprogramarPago(reprogramando.value.id, nueva.value.fecha, nueva.value.comentario)).message)
    reprogramando.value = null
    cargar()
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo reprogramar.'))
  } finally {
    guardando.value = false
  }
}

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <h2 class="mb-2 text-lg font-semibold text-brand-primary dark:text-white">Pagos por realizar</h2>
    <el-radio-group v-model="seccion" class="mb-3" data-secciones>
      <el-radio-button v-for="[k, texto] in [['proveedores', 'Proveedores'], ['prestamistas', 'Deuda a prestamistas']]" :key="k" :value="k" :data-seccion="k"><b>{{ texto }}</b><span v-if="debe(k)" class="ml-2 text-xs">{{ debe(k) }}</span></el-radio-button>
    </el-radio-group>
    <DeudaPrestamistas v-show="seccion === 'prestamistas'" quien="empleado" @deuda="deuda.prestamistas = $event" />

    <div v-show="seccion === 'proveedores'">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-64 flex-1">
        <p class="text-sm text-gray-500 dark:text-gray-400">
          Los pagos que programó Logística, primero los más antiguos. La detracción se paga aparte. Cuando ya no falta nada, el
          comprobante pasa a «Pagados».
        </p>
      </div>
      <div class="flex gap-2">
        <el-button v-for="[formato, texto, icono] in [['excel', 'Excel', Download], ['pdf', 'PDF', Document]].slice(0, pendientes ? 2 : 1)" :key="formato" :icon="icono" :loading="bajando === formato"
          :disabled="!filtradas.length || cargando || !!bajando" class="!ml-0" :title="pendientes ? 'Descarga lo que falta pagar, con el filtro y la búsqueda elegidos' : 'Descarga todo lo pagado, no solo esta página, con las fechas y los filtros elegidos'" :data-bajar="formato" @click="bajar(formato)">{{ texto }}</el-button>
      </div>
    </div>

    <template v-if="vista === 'pendientes'">
      <div v-for="t in totales" :key="t.moneda" class="mb-3 grid grid-cols-1 sm:grid-cols-3 gap-2">
        <div v-for="[clave, texto, color] in [['hoy', 'Para hoy y atrasados', 'text-red-600'], ['total', 'Total por pagar', 'text-[#0070c0]'], ['detraccion', 'Detracciones por pagar', 'text-amber-600']]"
          :key="clave" class="rounded-lg bg-white dark:bg-gray-900 ring-1 ring-gray-200/70 dark:ring-gray-800/70 px-3 py-2" :data-total="clave">
          <div class="text-xs text-gray-500">{{ texto }} ({{ t[clave].cantidad }})</div>
          <div class="font-semibold" :class="color">{{ t.moneda }} {{ dinero(t[clave].monto) }}</div>
        </div>
      </div>
    </template>

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="vista" size="small">
        <el-radio-button value="pendientes" data-tab="pendientes">Por pagar</el-radio-button>
        <el-radio-button value="pagados" data-tab="pagados">Pagados</el-radio-button>
      </el-radio-group>
      <el-radio-group v-if="pendientes" v-model="filtro" size="small">
        <el-radio-button v-for="([texto], k) in FILTROS" :key="k" :value="k" :data-filtro="k || 'todos'">{{ texto }} ({{ cuantos[k] }})</el-radio-button>
      </el-radio-group>
      <el-checkbox v-if="pendientes" v-model="agrupar" size="small" border data-agrupar>Agrupar por proveedor</el-checkbox>
      <el-date-picker v-else v-model="fechas" type="daterange" single-panel size="small" value-format="YYYY-MM-DD" format="DD/MM/YYYY" range-separator="a" start-placeholder="Pagado desde" end-placeholder="hasta" :shortcuts="ATAJOS" unlink-panels class="!w-64 !grow-0" @change="desdeElInicio" />
      <el-select v-model="tipo" clearable size="small" placeholder="Todos los comprobantes" class="!w-52" :value-on-clear="''" data-tipo-comprobante @change="desdeElInicio">
        <el-option value="" label="Todos los comprobantes" />
        <el-option v-for="t in tipos" :key="t" :value="t" :label="t" />
      </el-select>
      <el-input v-model="buscar" :prefix-icon="Search" clearable size="small" class="!w-96" placeholder="Proveedor, RUC, comprobante, orden, glosa o n.º de operación" @input="buscarLuego" @clear="desdeElInicio" />
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="visibles" row-key="id" :span-method="unir" show-summary :summary-method="filaTotal" max-height="max(340px, calc(100vh - 130px))" class="tabla-excel" size="small" border :row-class-name="claseFila"
        :empty-text="cargando ? ' ' : vista === 'pagados' && !tipo && !fechas && !buscar ? 'Todavía no hay comprobantes pagados.' : filtro || tipo || !pendientes ? 'Nada con ese filtro.' : 'No hay pagos programados pendientes.'" data-tabla-tesoreria>
        <el-table-column label="N.º DE PROGRAMACIÓN" width="106">
          <template #default="{ row }">
            <button v-if="row.grupo" type="button" class="flex w-full cursor-pointer flex-wrap items-center gap-x-3 gap-y-1 py-1 text-left" :aria-expanded="abiertos.has(row.ruc)" :data-grupo="row.ruc" @click="abrirGrupo(row.ruc)">
              <el-icon><ArrowDown v-if="abiertos.has(row.ruc)" /><ArrowRight v-else /></el-icon>
              <b class="text-sm">{{ row.proveedor }}</b>
              <span class="text-xs text-gray-500">RUC {{ row.ruc }}</span>
              <span>{{ row.filas.length }} {{ row.filas.length === 1 ? 'comprobante' : 'comprobantes' }}</span>
              <span v-if="row.atrasados" class="font-semibold text-red-600">{{ row.atrasados }} {{ row.atrasados === 1 ? 'atrasado' : 'atrasados' }}</span>
              <span v-if="row.hoy" class="font-semibold text-amber-600">{{ row.hoy }} para hoy</span>
              <span class="ml-auto flex flex-wrap gap-x-4">
                <span v-for="(m, moneda) in row.monedas" :key="moneda">
                  Al proveedor <b class="text-[#0070c0]">{{ moneda }} {{ dinero(m.pago) }}</b><template v-if="m.detraccion"> · Detracción <b class="text-amber-600">{{ moneda }} {{ dinero(m.detraccion) }}</b></template>
                </span>
              </span>
            </button>
            <span v-else class="font-mono font-semibold" :title="`Programó: ${row.programacion.por}`">{{ row.programacion.numero }}</span>
          </template>
        </el-table-column>
        <el-table-column label="FECHA DE PAGO" width="85">
          <template #default="{ row }">
            <div :class="row.reprogramacion ? 'text-xs text-gray-500 line-through' : ''">{{ fechaCorta(row.programacion.fecha) }}</div>
            <div v-if="row.reprogramacion" :title="`${row.reprogramacion.por}, ${fechaHora(row.reprogramacion.cuando).texto}`" :data-nueva-fecha="row.id">{{ fechaCorta(row.reprogramacion.fecha) }}</div>
            <div v-if="vista === 'pendientes' && row.por_pagar > 0" class="text-xs leading-tight" :class="cuando(row.fecha_pago).clase">{{ cuando(row.fecha_pago).texto }}</div>
            <div v-if="row.reprogramacion" class="text-xs leading-tight text-gray-500">{{ row.reprogramacion.comentario }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PROVEEDOR" min-width="117">
          <template #default="{ row }">
            <div class="font-medium leading-tight">{{ row.proveedor }}</div>
            <div class="text-xs text-gray-500">RUC {{ row.ruc }}</div>
          </template>
        </el-table-column>
        <el-table-column label="TIPO" min-width="94"><template #default="{ row }"><div class="text-[11px] font-semibold leading-tight" title="Tipo de comprobante" data-tipo>{{ row.tipo }}</div></template></el-table-column>
        <el-table-column label="COMPROBANTE / ORDEN" min-width="103">
          <template #default="{ row }">
            <div class="font-medium leading-tight">{{ row.serie }}-{{ row.numero }}</div>
            <el-link type="primary" class="font-mono !text-xs" title="Ver la orden en PDF" @click="pdfOrden(row)">{{ row.orden.tipo }} {{ row.orden.numero }}</el-link>
            <div class="text-xs text-gray-500">{{ row.proyecto || 'CORPORATIVO' }}</div>
          </template>
        </el-table-column>
        <el-table-column label="GLOSA" min-width="83"><template #default="{ row }"><div class="text-xs leading-tight" :title="row.glosa_completa" data-glosa>{{ row.glosa || '—' }}</div></template></el-table-column>
        <el-table-column label="VENCE" width="82"><template #default="{ row }">{{ fechaCorta(row.vencimiento) }}</template></el-table-column>
        <el-table-column label="MONTO DE COMPROBANTE" width="98" align="right"><template #default="{ row }">{{ row.moneda }} {{ dinero(row.monto) }}</template></el-table-column>
        <el-table-column v-for="[tipo, titulo, numero] in [['proveedor', 'PAGO AL PROVEEDOR', 'Operación'], ['detraccion', 'DETRACCIÓN', 'Constancia']]" :key="tipo" :label="titulo" width="104">
          <template #default="{ row }">
            <span v-if="tipo === 'detraccion' && row.detraccion === null" class="text-gray-400">No lleva</span>
            <template v-else>
              <b>{{ row.moneda }} {{ dinero(tipo === 'detraccion' ? row.detraccion : row.a_pagar) }}</b>
              <div v-if="row.pagos[tipo]" class="text-xs leading-tight" :title="`Registró: ${row.pagos[tipo].por}`" :data-pago="`${tipo}-${row.id}`">
                <div class="font-semibold text-green-600">Pagado el {{ fechaCorta(row.pagos[tipo].fecha) }}</div>
                <div>{{ [row.pagos[tipo].banco, row.pagos[tipo].cuenta].filter(Boolean).join(' · ') }}</div>
                <div v-if="row.pagos[tipo].sale_de" class="text-gray-500">Salió de {{ row.pagos[tipo].sale_de }}</div>
                <div>{{ numero }} <b class="font-mono">{{ row.pagos[tipo].operacion }}</b></div>
                <el-link type="danger" class="!text-xs" :data-anular="`${tipo}-${row.id}`" @click="anular(row, tipo)">Anular</el-link>
              </div>
              <div v-else class="mt-1"><el-button type="primary" size="small" :data-pagar="`${tipo}-${row.id}`" @click="abrirPago(row, tipo)">Pagar</el-button></div>
            </template>
          </template>
        </el-table-column>
        <el-table-column v-if="vista === 'pendientes'" label="REPROGRAMAR" width="115" align="center">
          <template #default="{ row }">
            <el-button v-if="row.por_pagar > 0" size="small" :data-reprogramar="row.id" @click="abrirReprogramar(row)">Reprogramar</el-button>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
      </el-table>
    </section>
    <div v-if="cantidad > porPagina" class="mt-3 flex justify-end" data-paginas>
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="cantidad" layout="prev, pager, next, total" @current-change="pendientes || cargar()" />
    </div>
    </div>

    <el-dialog :model-value="pagando !== null" :title="esDetraccion ? 'Pagar detracción' : 'Pagar al proveedor'" width="min(480px, 94vw)" data-dialogo-pago @update:model-value="pagando = null">
      <template v-if="pagando">
        <p class="text-sm">{{ pagando.row.proveedor }} · {{ pagando.row.serie }}-{{ pagando.row.numero }}</p>
        <p class="mb-3 text-lg font-semibold text-[#0070c0]">{{ pagando.row.moneda }} {{ dinero(montoPago) }}</p>
        <el-form label-position="top" @submit.prevent>
          <el-form-item v-if="propias.length" label="Sale de la cuenta" :error="errores.cuenta_empresa_id?.[0]">
            <el-select v-model="form.cuenta_empresa_id" class="w-full" placeholder="Elige la cuenta de la empresa" data-sale-de>
              <el-option v-for="c in propias" :key="c.id" :value="c.id" :label="`${c.codigo ? `${c.codigo} · ` : ''}${c.banco} · ${c.tipo} · ${c.numero} · ${c.moneda} ${dinero(c.saldo)}`" />
            </el-select>
            <div v-if="propia" class="text-xs" :class="quedaria < 0 ? 'font-semibold text-red-600' : 'text-gray-500'" data-quedaria>
              <template v-if="yaIncluido">El saldo inicial es del {{ fechaCorta(propia.saldo_fecha) }}: este pago es anterior y no lo cambia.</template>
              <template v-else>{{ quedaria < 0 ? 'El saldo no alcanza: quedaría en' : 'Quedaría en' }} {{ propia.moneda }} {{ dinero(quedaria) }}</template>
            </div>
          </el-form-item>
          <p v-else class="mb-3 text-xs text-amber-600" data-sin-cuentas>Para llevar el saldo, pide al gerente o al administrador corporativo que cree las cuentas de la empresa.</p>
          <el-form-item v-if="propia && !propia.misma_moneda" :label="`Cuánto salió de la cuenta (${propia.moneda})`" :error="errores.monto_cuenta?.[0]">
            <el-input-number v-model="form.monto_cuenta" :min="0" :precision="2" :controls="false" class="!w-full" data-monto-cuenta />
          </el-form-item>
          <el-form-item label="Cuenta del proveedor">
            <el-select v-model="cuentaElegida" class="w-full" data-cuenta @change="ponerCuenta">
              <el-option v-for="c in cuentas" :key="c.id" :value="c.id" :label="textoCuenta(c)" />
              <el-option value="otra" label="Otra (la escribo)" />
            </el-select>
            <div v-if="cuentas.find((c) => c.id === cuentaElegida)?.cci" class="text-xs text-gray-500">CCI {{ cuentas.find((c) => c.id === cuentaElegida).cci }}</div>
            <div v-if="!cuentas.length" class="text-xs text-amber-600">El proveedor no registró una cuenta para este pago.</div>
          </el-form-item>
          <div v-if="cuentaElegida === 'otra'" class="grid grid-cols-2 gap-3">
            <el-form-item label="Banco" :error="errores.banco?.[0]"><el-input v-model="form.banco" maxlength="100" data-banco /></el-form-item>
            <el-form-item label="Número de cuenta" :error="errores.cuenta?.[0]"><el-input v-model="form.cuenta" maxlength="30" /></el-form-item>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <el-form-item label="Fecha de pago" :error="errores.fecha?.[0]">
              <el-date-picker v-model="form.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" />
            </el-form-item>
            <el-form-item :label="esDetraccion ? 'N.º de constancia' : 'N.º de operación'" :error="errores.operacion?.[0]"><el-input v-model="form.operacion" maxlength="40" data-operacion /></el-form-item>
          </div>
        </el-form>
      </template>
      <template #footer>
        <el-button @click="pagando = null">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" :disabled="faltaCuenta || !form.fecha || !form.banco.trim() || !form.operacion.trim()" data-guardar-pago @click="guardarPago">Registrar pago</el-button>
      </template>
    </el-dialog>

    <el-dialog :model-value="reprogramando !== null" title="Reprogramar pago" width="min(440px, 94vw)" @update:model-value="reprogramando = null">
      <template v-if="reprogramando">
        <p class="mb-3 text-sm">{{ reprogramando.programacion.numero }} · {{ reprogramando.proveedor }} · <b>{{ reprogramando.moneda }} {{ dinero(reprogramando.a_pagar) }}</b></p>
        <label class="mb-1 block text-sm font-medium">Nueva fecha</label>
        <el-date-picker v-model="nueva.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="pasada" :clearable="false" class="!w-full" data-nueva />
        <label class="mb-1 mt-3 block text-sm font-medium">Comentario (lo ve Logística)</label>
        <el-input v-model="nueva.comentario" type="textarea" :rows="3" maxlength="300" show-word-limit data-comentario />
      </template>
      <template #footer>
        <el-button @click="reprogramando = null">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" :disabled="!nueva.fecha || !nueva.comentario.trim()" data-guardar-reprogramacion @click="guardarReprogramacion">Reprogramar</el-button>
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
/* La tabla esconde el pie cuando no hay filas: aquí el total sale también en cero. */
.tabla-excel :deep(.el-table__footer-wrapper) {
  display: block !important;
}
.tabla-excel :deep(.el-table__footer td.el-table__cell) {
  background-color: #ffff00 !important;
  color: #000;
  font-weight: 700;
}
.tabla-excel :deep(.el-table__footer .cell) {
  padding: 0 7px;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
.tabla-excel :deep(.fila-grupo) {
  --el-table-tr-bg-color: #eef2ff;
}
:global(.dark) .tabla-excel :deep(.fila-grupo) {
  --el-table-tr-bg-color: #1e1b4b;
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
