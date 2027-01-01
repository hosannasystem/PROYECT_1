<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { pagosDeIngreso, registrarPagoIngreso, anularPagoIngreso } from '@/api/ingresos'
import { tipoCambioDe } from '@/api/cuentasEmpresa'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/**
 * Los pagos de un cliente: lo corriente y la detracción por separado, en una
 * o varias partes. Cada pago entra como abono a la cuenta elegida. Si la
 * cuenta es de otra moneda, se escribe también cuánto entró.
 */
const props = defineProps({
  quien: { type: String, required: true }, // 'empleado' | 'staff'
  ingresoId: { type: Number, default: null },
  realiza: { type: Boolean, default: false },
  hoy: { type: String, default: '' },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['cambio'])

const d = ref(null)
const cargando = ref(false)
const f = ref({})
const errores = ref({})
const guardando = ref(false)
const sugerido = ref(null)
const err = (k) => errores.value[k]?.[0]
const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro
const i = computed(() => d.value?.ingreso)
const partes = computed(() => (i.value ? [
  { k: 'corriente', t: 'Corriente', total: i.value.corriente, falta: i.value.falta_corriente },
  ...(i.value.detraccion === null ? [] : [{ k: 'detraccion', t: 'Detracción', total: i.value.detraccion, falta: i.value.falta_detraccion }]),
] : []))
const parte = computed(() => partes.value.find((p) => p.k === f.value.parte))
const cuenta = computed(() => d.value?.cuentas.find((c) => c.id === f.value.cuenta_empresa_id))
const cambia = computed(() => !!cuenta.value && cuenta.value.moneda_id !== i.value.moneda_id)
const entra = computed(() => (cambia.value ? f.value.monto_cuenta : f.value.monto) || 0)
const anterior = computed(() => !!cuenta.value && f.value.fecha < cuenta.value.saldo_fecha)
const futura = (x) => x.getTime() > Date.parse(`${props.hoy}T23:59:59`)

async function cargar() {
  cargando.value = true
  try {
    d.value = await pagosDeIngreso(props.quien, props.ingresoId)
    f.value = { fecha: props.hoy, operacion: '', monto_cuenta: null }
    errores.value = {}
    elegirParte(partes.value.find((p) => p.falta > 0)?.k)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudieron cargar los pagos.'))
    visible.value = false
  } finally {
    cargando.value = false
  }
}
watch(visible, (abierta) => {
  if (!abierta) return
  d.value = null
  cargar()
})
/** Propone todo lo que falta y la cuenta que corresponde: la de detracciones para la detracción; para lo corriente, una de la misma moneda. */
function elegirParte(k) {
  const deDetraccion = (c) => (c.tipo === 'DETRACCIÓN') === (k === 'detraccion')
  const misma = (c) => c.moneda_id === i.value.moneda_id
  const buenas = d.value.cuentas.filter((c) => deDetraccion(c) && (k === 'detraccion' || misma(c)))
  // Si hay varias, que la elija: así no entra a la equivocada.
  Object.assign(f.value, { parte: k, monto: partes.value.find((p) => p.k === k)?.falta ?? null, cuenta_empresa_id: buenas.length === 1 ? buenas[0].id : null })
  proponer()
}
let pedido = 0
/** Con otra moneda, propone lo que entra con el tipo de cambio de Contabilidad (soles por dólar). */
async function proponer() {
  const n = ++pedido
  sugerido.value = null
  f.value.monto_cuenta = null
  if (!cambia.value) return
  try {
    const r = await tipoCambioDe(props.quien, f.value.fecha)
    if (n !== pedido) return
    sugerido.value = r.data
    calcular()
  } catch { /* se escribe a mano */ }
}
function calcular() {
  if (!cambia.value || !sugerido.value || !f.value.monto) return
  const v = sugerido.value.valor
  f.value.monto_cuenta = Math.round((cuenta.value.moneda_codigo === 'PEN' ? f.value.monto * v : f.value.monto / v) * 100) / 100
}

async function guardar(otro = false) {
  guardando.value = true
  errores.value = {}
  let parecido = null
  try {
    const r = await registrarPagoIngreso(props.quien, props.ingresoId, { ...f.value, monto_cuenta: cambia.value ? f.value.monto_cuenta : null, otro })
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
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
    await ElMessageBox.confirm(`${parecido.message} Si es este mismo pago, no lo registres dos veces${parecido.parecido === 'suelto' ? ': anula primero ese abono en «Cuentas de la empresa» y vuelve a registrarlo aquí' : ''}.`, '¿Es otro pago?', { type: 'warning', confirmButtonText: 'Sí, es otro pago', cancelButtonText: 'Cancelar' })
  } catch {
    return
  }
  guardar(true)
}
async function anular(p) {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(`${d.value.partes[p.parte]} · ${i.value.moneda} ${dinero(p.monto)} · ${p.cuenta}. Saldrá de la cuenta. ¿Por qué lo anulas?`, 'Anular pago', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => (!v?.trim() ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value
  } catch {
    return
  }
  try {
    ElMessage.success((await anularPagoIngreso(props.quien, props.ingresoId, p.id, motivo)).message)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo anular.'))
  }
  emit('cambio')
  cargar()
}
</script>

<template>
  <el-dialog v-model="visible" title="Pagos del cliente" width="min(720px, 94vw)" top="5vh" :close-on-click-modal="false" data-pagos>
    <div v-loading="cargando" class="min-h-32">
      <template v-if="i">
        <p class="mb-3 text-sm leading-snug"><b>{{ i.cliente }}</b> · {{ i.factura ? `Factura ${i.factura}` : 'Sin factura' }}<br><span class="text-gray-500">{{ i.descripcion }}</span></p>
        <div class="mb-3 grid gap-2 sm:grid-cols-2">
          <div v-for="p in partes" :key="p.k" class="rounded-xl bg-gray-50 p-3 text-sm dark:bg-gray-800" :data-parte="p.k">
            <div class="text-xs text-gray-500">{{ p.t }}: {{ i.moneda }} {{ dinero(p.total) }}</div>
            <b v-if="p.falta > 0" class="text-amber-600">Falta {{ i.moneda }} {{ dinero(p.falta) }}</b><b v-else class="text-green-600">Pagado</b>
          </div>
        </div>

        <el-table v-if="d.pagos.length" :data="d.pagos" size="small" border class="mb-4" data-lista-pagos>
          <el-table-column label="FECHA" width="84"><template #default="{ row }">{{ fechaCorta(row.fecha) }}</template></el-table-column>
          <el-table-column label="QUÉ PAGÓ" width="96"><template #default="{ row }">{{ d.partes[row.parte] }}</template></el-table-column>
          <el-table-column label="MONTO" width="108" align="right"><template #default="{ row }"><b>{{ i.moneda }} {{ dinero(row.monto) }}</b><div v-if="row.entro !== null" class="text-xs leading-tight text-gray-500">entró {{ row.entro_moneda }} {{ dinero(row.entro) }}</div></template></el-table-column>
          <el-table-column label="CUENTA" min-width="120"><template #default="{ row }"><div class="leading-tight">{{ row.cuenta }}</div></template></el-table-column>
          <el-table-column label="N.º DE OPERACIÓN" min-width="100"><template #default="{ row }"><span :title="`Lo registró ${row.por}`">{{ row.operacion }}</span></template></el-table-column>
          <el-table-column v-if="realiza" label="" width="64" align="center"><template #default="{ row }"><el-link type="danger" class="!text-xs" :data-anular-pago="row.id" @click="anular(row)">Anular</el-link></template></el-table-column>
        </el-table>
        <p v-else class="mb-4 text-sm text-gray-500">Todavía no hay pagos.</p>

        <el-form v-if="realiza && i.falta > 0" label-position="top" data-form-pago @submit.prevent>
          <b class="mb-2 block">Registrar pago</b>
          <p v-if="!d.cuentas.length" class="text-sm text-amber-600">Primero crea una cuenta en «Cuentas de la empresa».</p>
          <template v-else>
            <el-form-item v-if="partes.length > 1" label="Qué pagó" :error="err('parte')">
              <el-radio-group :model-value="f.parte" data-que @change="elegirParte"><el-radio-button v-for="p in partes" :key="p.k" :value="p.k" :disabled="p.falta <= 0">{{ p.t }}</el-radio-button></el-radio-group>
            </el-form-item>
            <div class="grid gap-x-4 sm:grid-cols-2">
              <el-form-item label="Entró a la cuenta" :error="err('cuenta_empresa_id')">
                <el-select v-model="f.cuenta_empresa_id" class="w-full" placeholder="Elige la cuenta" data-cuenta-pago @change="proponer"><el-option v-for="c in d.cuentas" :key="c.id" :value="c.id" :label="`${c.banco} ${c.numero} (${c.moneda})`" /></el-select>
              </el-form-item>
              <el-form-item :label="`Monto que pagó (${i.moneda})`" :error="err('monto')"><el-input-number v-model="f.monto" :min="0" :max="parte?.falta" :precision="2" :controls="false" class="!w-full" data-monto-pago @change="calcular" /></el-form-item>
              <el-form-item v-if="cambia" :label="`Entró a la cuenta (${cuenta.moneda})`" :error="err('monto_cuenta')" class="sm:col-span-2">
                <el-input-number v-model="f.monto_cuenta" :min="0" :precision="2" :controls="false" class="!w-full" data-monto-cuenta />
                <span class="text-xs leading-tight text-gray-500">{{ sugerido ? `Calculado con ${sugerido.valor}, el tipo de cambio de Contabilidad del ${fechaCorta(sugerido.fecha)}. Corrígelo con lo que entró de verdad.` : 'La cuenta es de otra moneda: escribe lo que entró de verdad.' }}</span>
              </el-form-item>
              <el-form-item label="Fecha del pago" :error="err('fecha')"><el-date-picker v-model="f.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" @change="proponer" /></el-form-item>
              <el-form-item label="N.º de operación" :error="err('operacion')"><el-input v-model="f.operacion" maxlength="40" data-operacion-pago /></el-form-item>
            </div>
            <p v-if="cuenta && entra" class="mb-3 rounded-xl bg-gray-50 p-3 text-sm dark:bg-gray-800" data-queda>
              <template v-if="anterior">Ese pago es anterior al saldo inicial de la cuenta ({{ fechaCorta(cuenta.saldo_fecha) }}): ya está incluido y el saldo no cambia.</template>
              <template v-else>{{ cuenta.banco }} {{ cuenta.numero }}: {{ cuenta.moneda }} {{ dinero(cuenta.saldo) }} → <b class="text-green-600">{{ cuenta.moneda }} {{ dinero(cuenta.saldo + entra) }}</b></template>
            </p>
            <div class="text-right"><el-button type="primary" :loading="guardando" data-guardar-pago @click="guardar()">Registrar pago</el-button></div>
          </template>
        </el-form>
      </template>
    </div>
  </el-dialog>
</template>
