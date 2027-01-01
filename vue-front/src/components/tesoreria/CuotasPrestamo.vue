<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { verPrestamo, opcionesPrestamo, pagarCuota, anularPagoCuota } from '@/api/prestamos'
import { tipoCambioDe } from '@/api/cuentasEmpresa'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/** Las cuotas de un préstamo: cuáles están pagadas, cuáles faltan, y pagarlas desde una cuenta de la empresa. */
const props = defineProps({
  quien: { type: String, required: true }, // 'empleado' | 'staff'
  prestamoId: { type: Number, default: null },
  pagarNumero: { type: Number, default: null }, // se abre ya pagando esta cuota
  realiza: { type: Boolean, default: false },
  hoy: { type: String, default: '' },
  dias: { type: Number, default: 7 }, // «por vencer»
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['cambio'])

const d = ref(null)
const cuentas = ref([])
const cargando = ref(false)
const p = computed(() => d.value?.prestamo)
const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro
const estado = (k) => (k.pagada ? ['success', 'PAGADA'] : k.dias < 0 ? ['danger', 'VENCIDA'] : k.dias <= props.dias ? ['warning', k.dias === 0 ? 'VENCE HOY' : `EN ${k.dias} ${k.dias === 1 ? 'DÍA' : 'DÍAS'}`] : ['info', 'PENDIENTE'])

async function cargar() {
  cargando.value = true
  try {
    const [a, o] = await Promise.all([verPrestamo(props.quien, props.prestamoId), opcionesPrestamo(props.quien)])
    d.value = a
    cuentas.value = o.cuentas
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudieron cargar las cuotas.'))
    visible.value = false
  } finally {
    cargando.value = false
  }
}
watch(visible, async (abierta) => {
  if (!abierta) return
  d.value = null
  cuota.value = null
  await cargar()
  const k = props.realiza && d.value?.cuotas.find((x) => x.numero === props.pagarNumero)
  if (visible.value && k && !k.pagada) abrirPago(k)
})

// ---------- Pagar ----------
const cuota = ref(null) // la que se está pagando
const f = ref({})
const errores = ref({})
const err = (k) => errores.value[k]?.[0]
const guardando = ref(false)
const sugerido = ref(null)
const cuenta = computed(() => cuentas.value.find((c) => c.id === f.value.cuenta_empresa_id))
const cambia = computed(() => !!cuenta.value && cuenta.value.moneda_id !== p.value.moneda_id)
const mora = computed(() => (cuenta.value && !cambia.value && f.value.monto_cuenta > cuota.value.total ? Math.round((f.value.monto_cuenta - cuota.value.total) * 100) / 100 : 0))
const queda = computed(() => cuenta.value.saldo - (f.value.monto_cuenta || 0))
const futura = (x) => x.getTime() > Date.parse(`${props.hoy}T23:59:59`)
function abrirPago(k) {
  const misma = cuentas.value.filter((c) => c.moneda_id === p.value.moneda_id && c.tipo !== 'DETRACCIÓN')
  cuota.value = k
  errores.value = {}
  f.value = { fecha: props.hoy, operacion: '', cuenta_empresa_id: misma.length === 1 ? misma[0].id : null, monto_cuenta: k.total }
}
let pedido = 0
/** En la misma moneda sale la cuota; en otra, se propone con el tipo de cambio de Contabilidad (soles por dólar). */
async function proponer() {
  const n = ++pedido
  sugerido.value = null
  f.value.monto_cuenta = cambia.value ? null : cuota.value.total
  if (!cambia.value) return
  try {
    const r = await tipoCambioDe(props.quien, f.value.fecha)
    if (n !== pedido || !r.data) return
    sugerido.value = r.data
    f.value.monto_cuenta = Math.round((cuenta.value.moneda_codigo === 'PEN' ? cuota.value.total * r.data.valor : cuota.value.total / r.data.valor) * 100) / 100
  } catch { /* se escribe a mano */ }
}
async function pagar(otro = false) {
  guardando.value = true
  errores.value = {}
  let parecido = null
  try {
    const r = await pagarCuota(props.quien, props.prestamoId, cuota.value.numero, { ...f.value, otro })
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    cuota.value = null
    emit('cambio')
    await cargar()
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    if (e?.response?.data?.parecido) parecido = e.response.data
    else ElMessage.error(primerError(e, 'No se pudo registrar.'))
  } finally {
    guardando.value = false
  }
  if (!parecido) return
  try {
    await ElMessageBox.confirm(`${parecido.message} Si es este mismo pago, no lo registres dos veces${parecido.parecido === 'suelto' ? ': anula primero ese cargo en «Cuentas de la empresa» y vuelve a registrarlo aquí' : ''}.`, '¿Es otro pago?', { type: 'warning', confirmButtonText: 'Sí, es otro pago', cancelButtonText: 'Cancelar' })
  } catch {
    return
  }
  pagar(true)
}
async function anular(k) {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(`Pago de la cuota ${k.numero} · ${k.pago.moneda} ${dinero(k.pago.monto)} · ${k.pago.cuenta}. El dinero vuelve a la cuenta. ¿Por qué lo anulas?`, 'Anular pago', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => (!v?.trim() ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value
  } catch {
    return
  }
  try {
    ElMessage.success((await anularPagoCuota(props.quien, props.prestamoId, k.numero, motivo)).message)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo anular.'))
  }
  cuota.value = null
  emit('cambio')
  cargar()
}
</script>

<template>
  <el-dialog v-model="visible" title="Cuotas del préstamo" width="min(860px, 96vw)" top="4vh" :close-on-click-modal="false" data-ver-cuotas>
    <div v-loading="cargando" class="min-h-32">
      <template v-if="p">
        <p class="mb-3 text-sm leading-snug">
          <b>{{ p.cliente }}</b> · {{ p.descripcion }}<br>
          <span class="text-gray-500">{{ p.fin }} · {{ p.tiempo }} · recibido el {{ fechaCorta(p.fecha) }}<template v-if="d.recibido"> en {{ d.recibido.cuenta }}</template></span>
        </p>
        <div class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
          <div v-for="[t, v, color] in [['Préstamo', p.monto, ''], ['TOTAL DEUDA', p.deuda, ''], ['Pagado', p.pagado, 'text-green-600'], ['Falta pagar', p.falta, p.falta > 0 ? 'text-red-600' : 'text-green-600']]" :key="t" class="rounded-xl bg-gray-50 p-3 dark:bg-gray-800">
            <div class="text-xs text-gray-500">{{ t }}</div><b :class="color">{{ p.moneda }} {{ dinero(v) }}</b>
          </div>
        </div>

        <el-table :data="d.cuotas" size="small" border max-height="360" :row-class-name="({ row }) => (row.numero === cuota?.numero ? '!bg-indigo-50 dark:!bg-gray-800' : '')" data-lista-cuotas>
          <el-table-column label="N.º" width="46" align="center" prop="numero" />
          <el-table-column label="VENCIMIENTO" width="98"><template #default="{ row }"><span :class="!row.pagada && row.dias < 0 ? 'text-red-600' : ''">{{ fechaCorta(row.vencimiento) }}</span></template></el-table-column>
          <el-table-column label="MONTO" min-width="92" align="right"><template #default="{ row }">{{ dinero(row.monto) }}</template></el-table-column>
          <el-table-column label="INTERÉS" min-width="82" align="right"><template #default="{ row }">{{ dinero(row.interes) }}</template></el-table-column>
          <el-table-column label="MONTO TOTAL" min-width="100" align="right"><template #default="{ row }"><b>{{ dinero(row.total) }}</b></template></el-table-column>
          <el-table-column label="ESTADO" width="104" align="center"><template #default="{ row }"><el-tag size="small" :type="estado(row)[0]">{{ estado(row)[1] }}</el-tag></template></el-table-column>
          <el-table-column label="PAGO" min-width="170">
            <template #default="{ row }">
              <div v-if="row.pago" class="text-xs leading-tight" :title="`Lo registró ${row.pago.por}`">{{ fechaCorta(row.pago.fecha) }} · {{ row.pago.moneda }} {{ dinero(row.pago.monto) }}<div class="text-gray-500">{{ row.pago.cuenta }} · op. {{ row.pago.operacion }}</div></div>
            </template>
          </el-table-column>
          <el-table-column v-if="realiza" label="" width="70" align="center">
            <template #default="{ row }">
              <el-link v-if="row.pagada" type="danger" class="!text-xs" :data-anular-cuota="row.numero" @click="anular(row)">Anular</el-link>
              <el-link v-else type="success" class="!text-xs !font-semibold" :data-pagar-cuota="row.numero" @click="abrirPago(row)">Pagar</el-link>
            </template>
          </el-table-column>
        </el-table>

        <el-form v-if="cuota" label-position="top" class="mt-4" data-form-cuota @submit.prevent>
          <b class="mb-2 block">Pagar la cuota {{ cuota.numero }}: {{ p.moneda }} {{ dinero(cuota.total) }}</b>
          <p v-if="p.transferir" class="mb-3 rounded-lg bg-indigo-50 px-3 py-2 text-sm dark:bg-gray-800" data-transferir>
            Transferir a <b>{{ p.cliente }}</b>: {{ p.transferir.banco }} · {{ p.transferir.tipo === 'CORRIENTE' ? 'cuenta corriente' : 'cuenta de ahorros' }}<template v-if="p.transferir.numero"> n.º <b class="font-mono">{{ p.transferir.numero }}</b></template><template v-if="p.transferir.cci"> · CCI <b class="font-mono">{{ p.transferir.cci }}</b></template>
          </p>
          <p v-else class="mb-3 text-xs text-amber-600" data-sin-cuenta-prestamista>Este prestamista no tiene una cuenta registrada. Puedes agregarla en «Clientes y prestamistas».</p>
          <p v-if="!cuentas.length" class="text-sm text-amber-600">Primero crea una cuenta en «Cuentas de la empresa».</p>
          <template v-else>
            <div class="grid gap-x-4 sm:grid-cols-4">
              <el-form-item label="Sale de la cuenta" :error="err('cuenta_empresa_id')"><el-select v-model="f.cuenta_empresa_id" class="w-full" placeholder="Elige" data-cuenta-cuota @change="proponer"><el-option v-for="c in cuentas" :key="c.id" :value="c.id" :label="`${c.banco} ${c.numero} (${c.moneda})`" /></el-select></el-form-item>
              <el-form-item label="Fecha del pago" :error="err('fecha')"><el-date-picker v-model="f.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" @change="cambia && proponer()" /></el-form-item>
              <el-form-item :label="`Cuánto salió (${cuenta?.moneda || p.moneda})`" :error="err('monto_cuenta')"><el-input-number v-model="f.monto_cuenta" :min="0" :precision="2" :controls="false" class="!w-full" data-salio /></el-form-item>
              <el-form-item label="N.º de operación" :error="err('operacion')"><el-input v-model="f.operacion" maxlength="40" data-operacion-cuota /></el-form-item>
            </div>
            <p class="-mt-1 mb-2 text-xs text-gray-500">
              <template v-if="cambia">{{ sugerido ? `Calculado con ${sugerido.valor}, el tipo de cambio de Contabilidad del ${fechaCorta(sugerido.fecha)}. Corrígelo con lo que salió de verdad.` : 'La cuenta es de otra moneda: escribe lo que salió de verdad.' }}</template>
              <template v-else-if="mora">Son {{ p.moneda }} {{ dinero(mora) }} más que la cuota (mora u otros gastos).</template>
              <template v-else>Si cobraron mora, escribe todo lo que salió de la cuenta.</template>
            </p>
            <div class="flex flex-wrap items-center justify-between gap-3">
              <span v-if="cuenta && f.monto_cuenta" class="text-sm" data-queda>
                <template v-if="f.fecha < cuenta.saldo_fecha">Ese pago es anterior al saldo inicial de la cuenta ({{ fechaCorta(cuenta.saldo_fecha) }}): ya está incluido y el saldo no cambia.</template>
                <template v-else>{{ cuenta.banco }} {{ cuenta.numero }}: {{ cuenta.moneda }} {{ dinero(cuenta.saldo) }} → <b :class="queda < 0 ? 'text-red-600' : 'text-green-600'">{{ cuenta.moneda }} {{ dinero(queda) }}</b></template>
              </span>
              <div class="ml-auto"><el-button @click="cuota = null">Cancelar</el-button><el-button type="primary" :loading="guardando" data-guardar-cuota @click="pagar()">Registrar pago</el-button></div>
            </div>
          </template>
        </el-form>
      </template>
    </div>
  </el-dialog>
</template>
