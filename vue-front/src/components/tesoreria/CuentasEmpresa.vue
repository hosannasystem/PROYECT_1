<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Download, Upload, Switch } from '@element-plus/icons-vue'
import { listarCuentasEmpresa, movimientosDeCuenta, guardarCuentaEmpresa, registrarMovimiento, anularMovimiento, completarMovimiento, descargarMovimientos, configurarTransferencias } from '@/api/cuentasEmpresa'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'
import { descargarArchivo } from '@/utils/descargarArchivo'
import SubirMovimientos from './SubirMovimientos.vue'
import PasarEntreCuentas from './PasarEntreCuentas.vue'

/**
 * «Cuentas de la empresa»: la tabla de cuentas con su saldo (el que se ingresó,
 * no cambia), lo usado y lo que sobra; al elegir una, sus movimientos con el
 * modelo del usuario, que también se baja y se sube en Excel. Las crean el gerente y el administrador corporativo;
 * Tesorería anota ingresos y egresos. Entre cuentas pasa dinero quien
 * configure el gerente. Los pagos a proveedores
 * entran solos desde «Pagos por realizar» y los de clientes, desde «Ingresos»; los
 * préstamos y sus cuotas, desde «Préstamos».
 */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'

const cuentas = ref([])
const totales = ref([])
const opciones = ref({ monedas: [], tipos: [], bancos: [] })
const edita = ref(false) // registra movimientos (Tesorería)
const administra = ref(false) // crea y corrige cuentas
const transfiere = ref(false) // pasa dinero entre cuentas
const porQuien = ref('tesorero')
const hoy = ref('')
const cargando = ref(true)
const elegida = ref(null) // id
const detalle = ref(null)
const rango = ref(null)
const cargandoMov = ref(false)
const actual = computed(() => cuentas.value.find((c) => c.id === elegida.value))
const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro

async function cargar() {
  cargando.value = true
  try {
    const r = await listarCuentasEmpresa(props.quien)
    cuentas.value = r.data
    totales.value = r.totales
    edita.value = r.edita
    administra.value = r.administra
    transfiere.value = r.transfiere
    porQuien.value = r.transferencias_por
    hoy.value = r.hoy
    opciones.value = { monedas: r.monedas, tipos: r.tipos, bancos: r.bancos }
    if (!actual.value) elegida.value = r.data[0]?.id ?? null
    await cargarMovimientos()
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudieron cargar las cuentas.'))
  } finally {
    cargando.value = false
  }
}
let pedido = 0
async function cargarMovimientos() {
  if (!elegida.value) return
  const n = ++pedido
  cargandoMov.value = true
  try {
    const r = await movimientosDeCuenta(props.quien, elegida.value, { desde: rango.value?.[0], hasta: rango.value?.[1] })
    if (n !== pedido) return
    detalle.value = r
    pagina.value = 1
  } catch (e) {
    if (n === pedido) ElMessage.error(primerError(e, 'No se pudieron cargar los movimientos.'))
  } finally {
    if (n === pedido) cargandoMov.value = false
  }
}
function elegir(id) {
  if (id === elegida.value) return
  elegida.value = id
  detalle.value = null
  cargarMovimientos()
}

// De arriba abajo: saldo inicial, los movimientos por fecha y el saldo final.
const POR_PAGINA = 100
const MESES = ['ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO', 'JULIO', 'AGOSTO', 'SETIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE']
const pagina = ref(1)
const filas = computed(() => {
  const d = detalle.value
  if (!d) return []
  const [a, m, dia] = d.hasta.split('-').map(Number)
  return [
    ...(pagina.value === 1 ? [{ clave: 'inicial', fijo: 'inicial', texto: 'SALDO INICIAL', sale: null, entra: null, saldo: d.saldo_anterior }] : []),
    ...d.data.slice((pagina.value - 1) * POR_PAGINA, pagina.value * POR_PAGINA),
    { clave: 'final', fijo: 'final', texto: `SALDO FINAL AL ${dia} DE ${MESES[m - 1]} DE ${a}`, sale: d.sale, entra: d.entra, saldo: d.saldo_final },
  ]
})
/** El texto del saldo inicial y del final ocupa las seis primeras columnas. */
const unir = ({ row, columnIndex }) => (!row.fijo || columnIndex > 5 ? [1, 1] : columnIndex === 0 ? [1, 6] : [0, 0])

const bajando = ref(false)
const subirVisible = ref(false)
async function bajar() {
  bajando.value = true
  const { desde, hasta } = detalle.value
  try {
    descargarArchivo(await descargarMovimientos(props.quien, elegida.value, { desde, hasta }), `movimientos-${actual.value.codigo || actual.value.numero}-${desde}-a-${hasta}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = false
  }
}

const guardando = ref(false)
const errores = ref({})
const err = (k) => errores.value[k]?.[0]
const futura = (d) => d.getTime() > Date.parse(`${hoy.value}T23:59:59`)

// ---------- Cuenta ----------
const cuentaVisible = ref(false)
const cuentaId = ref(null)
const cuenta = ref({})
function abrirCuenta(c) {
  cuentaId.value = c?.id ?? null
  cuenta.value = c
    ? { banco: c.banco, tipo: c.tipo, numero: c.numero, cci: c.cci || '', codigo: c.codigo || '', cuenta_contable: c.cuenta_contable || '', moneda_id: c.moneda_id, saldo_inicial: c.saldo_inicial, saldo_fecha: c.saldo_fecha, activo: c.activo }
    : { banco: '', tipo: 'CORRIENTE', numero: '', cci: '', codigo: '', cuenta_contable: '', moneda_id: opciones.value.monedas[0]?.id ?? null, saldo_inicial: 0, saldo_fecha: hoy.value, activo: true }
  errores.value = {}
  cuentaVisible.value = true
}
const sugerirBanco = (t, listo) => listo(opciones.value.bancos.filter((b) => b.includes((t || '').toUpperCase())).map((value) => ({ value })))
async function guardarCuenta() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarCuentaEmpresa(props.quien, cuentaId.value, { ...cuenta.value, cci: cuenta.value.cci.replace(/\s/g, '') || null })
    ElMessage.success(r.message)
    cuentaVisible.value = false
    elegida.value = r.id
    await cargar()
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(primerError(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}

// ---------- Movimiento ----------
const TIPOS = { ingreso: 'Ingreso', egreso: 'Egreso' }
const AYUDA = {
  ingreso: 'Dinero que entró: por ejemplo, el cobro de una valorización.',
  egreso: 'Dinero que salió y no es pago a un proveedor: por ejemplo, una comisión del banco.',
}
const movVisible = ref(false)
const mov = ref({})
function abrirMovimiento() {
  mov.value = { tipo: 'ingreso', fecha: hoy.value, monto: null, concepto: '', operacion: '', fecha_valor: null, origen: '', referencia: '' }
  errores.value = {}
  movVisible.value = true
}
async function guardarMovimiento() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await registrarMovimiento(elegida.value, mov.value)
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    movVisible.value = false
    await cargar()
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(primerError(e, 'No se pudo registrar.'))
  } finally {
    guardando.value = false
  }
}
// ---------- Fecha de valor, origen y referencia ----------
const datosVisible = ref(false)
const datosDe = ref(null)
const datos = ref({})
function abrirDatos(row) {
  datosDe.value = row
  datos.value = { fecha_valor: row.fecha_valor, origen: row.origen || '', referencia: row.referencia || '' }
  errores.value = {}
  datosVisible.value = true
}
async function guardarDatos() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await completarMovimiento(datosDe.value.clase === 'pago' ? 'pago' : 'mano', datosDe.value.id, datos.value)
    ElMessage.success(r.message)
    datosVisible.value = false
    const p = pagina.value
    await cargarMovimientos()
    pagina.value = p
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(primerError(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
// ---------- Pasar entre cuentas ----------
const QUIENES = { gerente: 'Solo el gerente', ambos: 'El gerente y el tesorero', tesorero: 'Solo el tesorero' }
const pasarVisible = ref(false)
async function configurar(por) {
  try {
    ElMessage.success((await configurarTransferencias(por)).message)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo guardar.'))
  }
  cargar()
}
const esTransferencia = (row) => ['transferencia', 'recibida'].includes(row.clase)
const seAnula = (row) => row.clase !== 'pago' && !row.comision && !row.desde && (esTransferencia(row) ? transfiere.value : edita.value)
async function anular(row) {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(`${row.detalle}. ${esTransferencia(row) ? 'Se anula en las dos cuentas, con su comisión si la tiene. ' : ''}¿Por qué lo anulas?`, 'Anular movimiento', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => (!v?.trim() ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value
  } catch {
    return
  }
  try {
    ElMessage.success((await anularMovimiento(props.quien, row.id, motivo)).message)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo anular.'))
  }
  cargar()
}

onMounted(cargar)
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Cuentas de la empresa</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          Elige una cuenta para ver sus abonos (lo que entró) y sus cargos (lo que salió). Los pagos a proveedores, los pagos de clientes y los préstamos entran solos.
        </p>
      </div>
      <el-button v-if="administra" type="primary" :icon="Plus" data-nueva-cuenta @click="abrirCuenta(null)">Nueva cuenta</el-button>
    </div>

    <div v-loading="cargando" class="min-h-24">
      <div v-if="totales.length" class="mb-3 flex flex-wrap gap-2 text-sm">
        <span v-for="t in totales" :key="t.moneda" class="rounded-lg px-3 py-1" :class="t.saldo < 0 ? 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-200' : 'bg-emerald-50 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200'" :data-total="t.moneda">
          Saldo sobrante total: <b>{{ t.moneda }} {{ dinero(t.saldo) }}</b> en {{ t.cuentas }} {{ t.cuentas === 1 ? 'cuenta' : 'cuentas' }}
        </span>
      </div>

      <el-table v-if="cuentas.length" :data="cuentas" row-key="id" class="tabla-excel mb-4 cursor-pointer" size="small" border data-tabla-cuentas
        :row-class-name="({ row }) => (row.id === elegida ? 'fila-elegida' : row.activo ? '' : 'opacity-60')" @row-click="(row) => elegir(row.id)">
        <el-table-column label="ÍTEM" type="index" width="43" align="center" />
        <el-table-column label="NOMBRE DEL BANCO" min-width="110">
          <template #default="{ row }"><button type="button" class="text-left font-semibold" :data-cuenta="row.numero" :aria-pressed="row.id === elegida" @click.stop="elegir(row.id)">{{ row.banco }}</button> <el-tag v-if="!row.activo" size="small" type="info">Inactiva</el-tag></template>
        </el-table-column>
        <el-table-column label="TIPO" width="94" prop="tipo" />
        <el-table-column label="NÚMERO DE CUENTA" min-width="93" prop="numero" />
        <el-table-column label="CCI" min-width="150"><template #default="{ row }">{{ row.cci || '—' }}</template></el-table-column>
        <el-table-column label="MONEDA" width="68" align="center" prop="moneda_codigo" />
        <el-table-column label="CÓDIGO DE CUENTA BANCARIA" width="84" align="center"><template #default="{ row }">{{ row.codigo || '—' }}</template></el-table-column>
        <el-table-column label="CUENTA CONTABLE" width="80" align="center"><template #default="{ row }">{{ row.cuenta_contable || '—' }}</template></el-table-column>
        <el-table-column label="SALDO" width="112" align="right">
          <template #default="{ row }">
            <b class="text-[#0070c0]" :title="`Saldo ingresado al ${fechaCorta(row.saldo_fecha)}`" :data-saldo="row.numero">{{ row.moneda }} {{ dinero(row.saldo_inicial) }}</b>
            <div v-if="row.entro > 0" class="text-xs leading-tight text-green-600" title="Ingresos y transferencias recibidas desde esa fecha" :data-entro="row.numero">+ {{ dinero(row.entro) }} ingresos</div>
          </template>
        </el-table-column>
        <el-table-column label="SALDO USADO" width="94" align="right"><template #default="{ row }"><span :class="row.usado > 0 ? 'text-red-600' : 'text-gray-400'" :data-usado="row.numero">{{ row.moneda }} {{ dinero(row.usado) }}</span></template></el-table-column>
        <el-table-column label="SALDO SOBRANTE" width="110" align="right"><template #default="{ row }"><b :class="row.saldo < 0 ? 'text-red-600' : 'text-green-600'" :data-sobrante="row.numero">{{ row.moneda }} {{ dinero(row.saldo) }}</b></template></el-table-column>
        <el-table-column v-if="administra" label="" width="54" align="center"><template #default="{ row }"><el-link type="primary" class="!text-xs" :data-editar-cuenta="row.numero" @click.stop="abrirCuenta(row)">Editar</el-link></template></el-table-column>
      </el-table>
      <div v-else-if="!cargando" class="rounded-2xl bg-white p-8 text-center text-sm text-gray-500 ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70" data-vacio>
        {{ administra ? 'Todavía no hay cuentas. Presiona «Nueva cuenta» y escribe su saldo inicial.' : 'Todavía no hay cuentas. Las crean el gerente o el administrador corporativo.' }}
      </div>

      <div v-if="cuentas.length" class="mb-3 flex flex-wrap items-center gap-2 text-sm" data-quien-pasa>
        <span class="text-gray-600 dark:text-gray-300">Pasar dinero entre cuentas lo realiza:</span>
        <el-select v-if="quien === 'staff'" :model-value="porQuien" size="small" class="!w-52" aria-label="Quién pasa dinero entre cuentas" data-configurar @change="configurar">
          <el-option v-for="(t, k) in QUIENES" :key="k" :value="k" :label="t" />
        </el-select>
        <b v-else>{{ QUIENES[porQuien] }}</b>
      </div>

      <section v-if="actual" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
        <header class="flex flex-wrap items-center gap-2 px-4 py-3">
          <div class="mr-auto">
            <b>MOVIMIENTOS DE CUENTAS</b>
            <div class="text-xs text-gray-500">
              Moneda {{ actual.moneda_codigo }} · saldo inicial {{ actual.moneda }} {{ dinero(actual.saldo_inicial) }} al {{ fechaCorta(actual.saldo_fecha) }}<template v-if="actual.cci"> · CCI {{ actual.cci }}</template>
            </div>
          </div>
          <el-select :model-value="elegida" size="small" class="!w-52" aria-label="Seleccionar cuenta" data-elegir-cuenta @change="elegir">
            <el-option v-for="c in cuentas" :key="c.id" :value="c.id" :label="`${c.banco} ${c.numero}`" />
          </el-select>
          <el-date-picker v-model="rango" type="daterange" single-panel size="small" value-format="YYYY-MM-DD" format="DD/MM/YYYY" class="!w-56 !grow-0" range-separator="a"
            :start-placeholder="detalle ? fechaCorta(detalle.desde) : 'Desde'" :end-placeholder="detalle ? fechaCorta(detalle.hasta) : 'Hasta'" @change="cargarMovimientos" />
          <div class="flex gap-2">
            <el-button size="small" :icon="Download" :loading="bajando" :disabled="!detalle" class="!ml-0" data-bajar-movimientos @click="bajar">Excel</el-button>
            <el-button v-if="transfiere && cuentas.filter((c) => c.activo).length > 1" size="small" type="success" :icon="Switch" class="!ml-0" data-pasar-dinero @click="pasarVisible = true">Pasar entre cuentas</el-button>
            <template v-if="edita && actual.activo">
              <el-button size="small" :icon="Upload" class="!ml-0" data-subir-excel @click="subirVisible = true">Subir Excel</el-button>
              <el-button size="small" type="primary" :icon="Plus" class="!ml-0" data-nuevo-movimiento @click="abrirMovimiento">Registrar movimiento</el-button>
            </template>
          </div>
        </header>
        <el-table v-loading="cargandoMov" :data="filas" row-key="clave" class="tabla-excel" size="small" border empty-text=" " :span-method="unir" :row-class-name="({ row }) => (row.fijo ? `fila-${row.fijo}` : '')" data-tabla-movimientos>
          <el-table-column label="FECHA DE OPERACIÓN" width="88"><template #default="{ row }"><b v-if="row.fijo">{{ row.texto }}</b><template v-else>{{ fechaCorta(row.fecha) }}</template></template></el-table-column>
          <el-table-column label="FECHA DE VALOR" width="86"><template #default="{ row }">{{ row.fijo ? '' : fechaCorta(row.fecha_valor) }}</template></el-table-column>
          <el-table-column label="ORIGEN" min-width="88"><template #default="{ row }"><div class="leading-tight">{{ row.origen }}</div></template></el-table-column>
          <el-table-column label="CONCEPTO" min-width="190">
            <template #default="{ row }"><div class="leading-tight">{{ row.detalle }}</div><div v-if="row.proveedor" class="text-xs text-gray-500">{{ row.proveedor }}</div></template>
          </el-table-column>
          <el-table-column label="NÚMERO DE OPERACIÓN" min-width="100"><template #default="{ row }"><div class="font-mono leading-tight">{{ row.operacion || '—' }}</div></template></el-table-column>
          <el-table-column label="REFERENCIA" min-width="98"><template #default="{ row }"><div class="leading-tight">{{ row.referencia }}</div></template></el-table-column>
          <el-table-column label="CARGO" width="95" align="right"><template #default="{ row }"><component :is="row.fijo ? 'b' : 'span'" v-if="row.sale !== null" class="text-red-600">{{ dinero(row.sale) }}</component></template></el-table-column>
          <el-table-column label="ABONO" width="95" align="right"><template #default="{ row }"><component :is="row.fijo ? 'b' : 'span'" v-if="row.entra !== null" class="text-green-600">{{ dinero(row.entra) }}</component></template></el-table-column>
          <el-table-column label="SALDO" width="105" align="right"><template #default="{ row }"><b :class="row.saldo < 0 ? 'text-red-600' : ''">{{ dinero(row.saldo) }}</b></template></el-table-column>
          <el-table-column v-if="edita || transfiere" label="" width="100" align="center">
            <template #default="{ row }">
              <div v-if="!row.fijo" class="flex justify-center gap-2">
                <el-link v-if="edita" type="primary" class="!text-xs" :data-completar="row.clave" @click="abrirDatos(row)">Editar</el-link>
                <el-link v-if="seAnula(row)" type="danger" class="!text-xs" :data-anular="row.clave" @click="anular(row)">Anular</el-link>
              </div>
            </template>
          </el-table-column>
        </el-table>
        <p v-if="detalle && !detalle.data.length" class="px-4 py-3 text-center text-sm text-gray-500" data-sin-movimientos>Sin movimientos en estas fechas.</p>
        <div v-if="(detalle?.data.length || 0) > POR_PAGINA" class="flex justify-end px-4 py-3">
          <el-pagination v-model:current-page="pagina" :page-size="POR_PAGINA" :total="detalle.data.length" layout="total, prev, pager, next" data-paginas />
        </div>
      </section>
    </div>

    <el-dialog v-model="cuentaVisible" :title="cuentaId ? 'Editar cuenta' : 'Nueva cuenta'" width="min(560px, 94vw)">
      <el-form label-position="top" @submit.prevent>
        <div class="grid gap-x-4 sm:grid-cols-2">
          <el-form-item label="Banco" :error="err('banco')"><el-autocomplete v-model="cuenta.banco" :fetch-suggestions="sugerirBanco" maxlength="100" class="w-full" data-banco /></el-form-item>
          <el-form-item label="Tipo" :error="err('tipo')">
            <el-select v-model="cuenta.tipo" class="w-full"><el-option v-for="t in opciones.tipos" :key="t" :value="t" :label="t" /></el-select>
          </el-form-item>
          <el-form-item label="Número de cuenta" :error="err('numero')"><el-input v-model="cuenta.numero" maxlength="30" data-numero /></el-form-item>
          <el-form-item label="CCI (opcional)" :error="err('cci')"><el-input v-model="cuenta.cci" maxlength="24" placeholder="20 dígitos" data-cci /></el-form-item>
          <el-form-item label="Código de cuenta bancaria" :error="err('codigo')"><el-input v-model="cuenta.codigo" maxlength="15" placeholder="Ej.: BCP1" data-codigo /></el-form-item>
          <el-form-item label="Cuenta contable" :error="err('cuenta_contable')"><el-input v-model="cuenta.cuenta_contable" maxlength="20" placeholder="Ej.: 1012" data-contable /></el-form-item>
          <el-form-item label="Moneda" :error="err('moneda_id')">
            <el-select v-model="cuenta.moneda_id" class="w-full"><el-option v-for="m in opciones.monedas" :key="m.id" :value="m.id" :label="`${m.codigo} (${m.simbolo})`" /></el-select>
          </el-form-item>
          <el-form-item v-if="cuentaId" label="Estado"><el-switch v-model="cuenta.activo" active-text="Activa" inactive-text="Inactiva" /></el-form-item>
          <div class="hidden sm:block" v-else />
          <el-form-item label="Saldo inicial" :error="err('saldo_inicial')"><el-input-number v-model="cuenta.saldo_inicial" :precision="2" :controls="false" class="!w-full" data-saldo-inicial /></el-form-item>
          <el-form-item label="Fecha del saldo" :error="err('saldo_fecha')">
            <el-date-picker v-model="cuenta.saldo_fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" />
          </el-form-item>
        </div>
        <p class="text-xs text-gray-500">Escribe el saldo que tenía la cuenta al empezar ese día. Lo que se mueva desde esa fecha se suma o se resta.</p>
      </el-form>
      <template #footer>
        <el-button @click="cuentaVisible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-guardar-cuenta @click="guardarCuenta">Guardar</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="movVisible" title="Registrar movimiento" width="min(520px, 94vw)">
      <template v-if="actual">
        <p class="mb-3 text-sm">{{ actual.banco }} {{ actual.numero }} · saldo sobrante <b>{{ actual.moneda }} {{ dinero(actual.saldo) }}</b></p>
        <el-radio-group v-model="mov.tipo" class="mb-1" data-tipo-mov>
          <el-radio-button v-for="(t, k) in TIPOS" :key="k" :value="k">{{ t }}</el-radio-button>
        </el-radio-group>
        <p class="mb-3 text-xs text-gray-500">{{ AYUDA[mov.tipo] }}</p>
        <el-form label-position="top" @submit.prevent>
          <div class="grid gap-x-4 sm:grid-cols-2">
            <el-form-item label="Fecha de operación" :error="err('fecha')"><el-date-picker v-model="mov.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" /></el-form-item>
            <el-form-item :label="`Monto (${actual.moneda})`" :error="err('monto')"><el-input-number v-model="mov.monto" :min="0" :precision="2" :controls="false" class="!w-full" data-monto /></el-form-item>
            <el-form-item label="Concepto" :error="err('concepto')" class="sm:col-span-2"><el-input v-model="mov.concepto" maxlength="200" data-concepto /></el-form-item>
            <el-form-item label="N.º de operación (opcional)" :error="err('operacion')"><el-input v-model="mov.operacion" maxlength="40" /></el-form-item>
            <el-form-item label="Fecha de valor (opcional)" :error="err('fecha_valor')"><el-date-picker v-model="mov.fecha_valor" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="La misma" class="!w-full" /></el-form-item>
            <el-form-item label="Origen (opcional)" :error="err('origen')"><el-input v-model="mov.origen" maxlength="60" data-origen /></el-form-item>
            <el-form-item label="Referencia (opcional)" :error="err('referencia')"><el-input v-model="mov.referencia" maxlength="60" data-referencia /></el-form-item>
          </div>
        </el-form>
      </template>
      <template #footer>
        <el-button @click="movVisible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-guardar-movimiento @click="guardarMovimiento">Registrar</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="datosVisible" title="Editar movimiento" width="min(460px, 94vw)">
      <template v-if="datosDe">
        <p class="mb-3 text-sm"><b>{{ datosDe.detalle }}</b> · {{ fechaCorta(datosDe.fecha) }}</p>
        <el-form label-position="top" @submit.prevent>
          <el-form-item label="Fecha de valor" :error="err('fecha_valor')"><el-date-picker v-model="datos.fecha_valor" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="La misma de la operación" class="!w-full" /></el-form-item>
          <el-form-item label="Origen" :error="err('origen')"><el-input v-model="datos.origen" maxlength="60" data-origen-editar /></el-form-item>
          <el-form-item label="Referencia" :error="err('referencia')"><el-input v-model="datos.referencia" maxlength="60" data-referencia-editar /></el-form-item>
        </el-form>
        <p class="text-xs text-gray-500">El monto, la fecha y el número de operación no se cambian aquí: si están mal, se anula {{ datosDe.clase === 'pago' ? 'el pago en «Pagos por realizar»' : 'el movimiento' }} y se registra otra vez.</p>
      </template>
      <template #footer>
        <el-button @click="datosVisible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-guardar-datos @click="guardarDatos">Guardar</el-button>
      </template>
    </el-dialog>

    <PasarEntreCuentas v-if="transfiere" v-model="pasarVisible" :quien="quien" :cuentas="cuentas" :desde="elegida" :hoy="hoy" @guardado="cargar" />
    <SubirMovimientos v-if="edita" v-model="subirVisible" :cuenta="actual" @guardado="cargar" />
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
.tabla-excel :deep(.fila-inicial td.el-table__cell),
.tabla-excel :deep(.fila-final td.el-table__cell) {
  background-color: color-mix(in srgb, var(--el-text-color-primary) 9%, var(--el-bg-color)) !important;
}
.tabla-excel :deep(.fila-elegida td.el-table__cell) {
  background-color: color-mix(in srgb, var(--el-color-primary) 12%, transparent) !important;
}
</style>
