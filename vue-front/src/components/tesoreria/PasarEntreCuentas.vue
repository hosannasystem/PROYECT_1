<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Switch } from '@element-plus/icons-vue'
import { pasarEntreCuentas, tipoCambioDe } from '@/api/cuentasEmpresa'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/**
 * «Pasar entre cuentas»: de una cuenta de la empresa a otra. Con monedas
 * distintas se escribe el tipo de cambio (se propone el de Contabilidad) y lo
 * que entra se calcula solo; si el banco dio otro monto, se corrige y el tipo
 * de cambio se ajusta.
 */
const props = defineProps({
  quien: { type: String, required: true }, // 'empleado' | 'staff'
  cuentas: { type: Array, required: true },
  desde: { type: Number, default: null }, // la cuenta elegida en la pantalla
  hoy: { type: String, default: '' },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const f = ref({})
const errores = ref({})
const guardando = ref(false)
const sugerido = ref(null) // { valor, fecha } de Contabilidad
const err = (k) => errores.value[k]?.[0]
const activas = computed(() => props.cuentas.filter((c) => c.activo))
const de = computed(() => activas.value.find((c) => c.id === f.value.origen_id))
const a = computed(() => activas.value.find((c) => c.id === f.value.destino_id))
const cambia = computed(() => !!de.value && !!a.value && de.value.moneda_id !== a.value.moneda_id)
const entra = computed(() => (cambia.value ? f.value.monto_destino : f.value.monto) || 0)
const quedaDe = computed(() => (de.value?.saldo || 0) - (f.value.monto || 0) - (f.value.comision || 0))
const quedaA = computed(() => (a.value?.saldo || 0) + entra.value)
/** El tipo de cambio de Contabilidad es de soles por dólar. */
const conSugerido = computed(() => cambia.value && [de.value.moneda_codigo, a.value.moneda_codigo].sort().join() === 'PEN,USD')
const raro = computed(() => conSugerido.value && sugerido.value && f.value.tipo_cambio && Math.abs(f.value.tipo_cambio / sugerido.value.valor - 1) > 0.1)
const futura = (d) => d.getTime() > Date.parse(`${props.hoy}T23:59:59`)
const redondo = (n, d) => Number(n.toFixed(d))

watch(visible, (abierta) => {
  if (!abierta) return
  const origen = activas.value.find((c) => c.id === props.desde) || activas.value[0]
  f.value = { origen_id: origen?.id ?? null, destino_id: null, fecha: props.hoy, monto: null, tipo_cambio: null, monto_destino: null, comision: null, concepto: '', operacion: '', fecha_valor: null, origen: '', referencia: '' }
  errores.value = {}
  sugerido.value = null
})
/** Si escribe el monto o el tipo de cambio, se calcula lo que entra; de soles a dólares se divide. */
function calcularEntra() {
  const { monto, tipo_cambio: tc } = f.value
  if (cambia.value && monto && tc) f.value.monto_destino = redondo(de.value.moneda_codigo === 'PEN' ? monto / tc : monto * tc, 2)
}
/** Si corrige lo que entra, se ajusta el tipo de cambio. */
function calcularCambio() {
  const { monto, monto_destino: llega } = f.value
  if (monto && llega) f.value.tipo_cambio = redondo(de.value.moneda_codigo === 'PEN' ? monto / llega : llega / monto, 6)
}
let pedido = 0
async function proponer() {
  const n = ++pedido
  sugerido.value = null
  f.value.tipo_cambio = f.value.monto_destino = null
  if (!conSugerido.value) return
  try {
    const r = await tipoCambioDe(props.quien, f.value.fecha)
    if (n !== pedido) return
    sugerido.value = r.data
    f.value.tipo_cambio ??= r.data?.valor ?? null
    calcularEntra()
  } catch { /* se escribe a mano */ }
}
function alReves() {
  const { origen_id, destino_id } = f.value
  Object.assign(f.value, { origen_id: destino_id, destino_id: origen_id })
  proponer()
}
function alElegirOrigen() {
  if (f.value.destino_id === f.value.origen_id) f.value.destino_id = null
  proponer()
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  const d = { ...f.value }
  if (!cambia.value) d.tipo_cambio = d.monto_destino = null
  try {
    const r = await pasarEntreCuentas(props.quien, d)
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    visible.value = false
    emit('guardado')
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(Object.values(errores.value)[0]?.[0] || e?.response?.data?.message || 'No se pudo registrar.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" title="Pasar entre cuentas" width="min(640px, 94vw)" top="5vh" :close-on-click-modal="false" data-pasar>
    <p class="mb-3 text-xs text-gray-500">Registra aquí lo que ya pasaste en el banco: baja en una cuenta y sube en la otra.</p>
    <el-form label-position="top" @submit.prevent>
      <div class="flex items-start gap-2">
        <el-form-item label="Sale de" :error="err('origen_id')" class="min-w-0 flex-1">
          <el-select v-model="f.origen_id" class="w-full" data-sale @change="alElegirOrigen"><el-option v-for="c in activas" :key="c.id" :value="c.id" :label="`${c.banco} ${c.numero} (${c.moneda})`" /></el-select>
        </el-form-item>
        <el-button :icon="Switch" circle size="small" class="mt-8" title="Al revés" aria-label="Al revés" :disabled="!f.destino_id" data-al-reves @click="alReves" />
        <el-form-item label="Entra a" :error="err('destino_id')" class="min-w-0 flex-1">
          <el-select v-model="f.destino_id" class="w-full" placeholder="Elige la otra cuenta" data-entra @change="proponer">
            <el-option v-for="c in activas.filter((x) => x.id !== f.origen_id)" :key="c.id" :value="c.id" :label="`${c.banco} ${c.numero} (${c.moneda})`" />
          </el-select>
        </el-form-item>
      </div>
      <div class="grid gap-x-4" :class="cambia ? 'sm:grid-cols-3' : 'sm:grid-cols-2'">
        <el-form-item :label="`Monto que sale (${de?.moneda || ''})`" :error="err('monto')"><el-input-number v-model="f.monto" :min="0" :precision="2" :controls="false" class="!w-full" data-monto-sale @change="calcularEntra" /></el-form-item>
        <template v-if="cambia">
          <el-form-item label="Tipo de cambio" :error="err('tipo_cambio')"><el-input-number v-model="f.tipo_cambio" :min="0" :controls="false" class="!w-full" data-tc @change="calcularEntra" /></el-form-item>
          <el-form-item :label="`Monto que entra (${a.moneda})`" :error="err('monto_destino')"><el-input-number v-model="f.monto_destino" :min="0" :precision="2" :controls="false" class="!w-full" data-monto-entra @change="calcularCambio" /></el-form-item>
        </template>
        <el-form-item v-else label="Fecha" :error="err('fecha')"><el-date-picker v-model="f.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" /></el-form-item>
      </div>
      <p v-if="conSugerido" class="-mt-2 mb-3 text-xs" :class="raro || (sugerido && sugerido.fecha !== f.fecha) ? 'text-amber-600' : 'text-gray-500'" data-aviso-tc>
        <template v-if="!sugerido">Contabilidad no registró un tipo de cambio para esa fecha: escribe el del banco.</template>
        <template v-else>
          Contabilidad registró {{ sugerido.valor }} el {{ fechaCorta(sugerido.fecha) }}{{ sugerido.fecha === f.fecha ? '' : ' (el último; no hay de esta fecha)' }}. Escribe el que te dio el banco.
          <b v-if="raro">El que escribiste es muy distinto: revísalo.</b>
        </template>
      </p>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <el-form-item v-if="cambia" label="Fecha" :error="err('fecha')"><el-date-picker v-model="f.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" @change="proponer" /></el-form-item>
        <el-form-item :label="`Comisión del banco (${de?.moneda || ''}, opcional)`" :error="err('comision')"><el-input-number v-model="f.comision" :min="0" :precision="2" :controls="false" class="!w-full" data-comision /></el-form-item>
        <el-form-item label="N.º de operación (opcional)" :error="err('operacion')"><el-input v-model="f.operacion" maxlength="40" data-operacion /></el-form-item>
        <el-form-item label="Fecha de valor (opcional)" :error="err('fecha_valor')"><el-date-picker v-model="f.fecha_valor" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="La misma" class="!w-full" /></el-form-item>
        <el-form-item label="Origen (opcional)" :error="err('origen')"><el-input v-model="f.origen" maxlength="60" /></el-form-item>
        <el-form-item label="Referencia (opcional)" :error="err('referencia')"><el-input v-model="f.referencia" maxlength="60" /></el-form-item>
        <el-form-item label="Concepto (opcional)" :error="err('concepto')" class="sm:col-span-2"><el-input v-model="f.concepto" maxlength="200" :placeholder="cambia ? 'Sale solo: cambio de moneda con su T.C.' : 'Sale solo: transferencia entre cuentas'" /></el-form-item>
      </div>
    </el-form>
    <div v-if="de && a && f.monto" class="grid gap-2 rounded-xl bg-gray-50 p-3 text-sm sm:grid-cols-2 dark:bg-gray-800" data-como-queda>
      <div v-for="[c, queda] in [[de, quedaDe], [a, quedaA]]" :key="c.id">
        <div class="text-xs text-gray-500">{{ c.banco }} {{ c.numero }}</div>
        {{ c.moneda }} {{ dinero(c.saldo) }} → <b :class="queda < 0 ? 'text-red-600' : 'text-green-600'">{{ c.moneda }} {{ dinero(queda) }}</b>
        <div v-if="queda < 0" class="text-xs text-red-600">Queda en negativo: revisa si falta registrar un ingreso.</div>
      </div>
    </div>
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" data-guardar-pasar @click="guardar">Registrar</el-button>
    </template>
  </el-dialog>
</template>
