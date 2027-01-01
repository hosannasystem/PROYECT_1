<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Delete } from '@element-plus/icons-vue'
import { opcionesPrestamo, verPrestamo, guardarPrestamo } from '@/api/prestamos'
import { dinero } from '@/utils/orden'

/**
 * Un préstamo: quién presta, a qué cuenta entró y sus cuotas. Las cuotas se
 * generan solas (una por mes, montos iguales) y se corrigen con el cronograma
 * de la caja. El interés se escribe como monto. Las ya pagadas no se cambian.
 */
const props = defineProps({
  quien: { type: String, required: true }, // 'empleado' | 'staff'
  prestamoId: { type: Number, default: null }, // null = nuevo
  hoy: { type: String, default: '' },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const op = ref({ clientes: [], monedas: [], cuentas: [], max_cuotas: 120 })
const f = ref({ cuotas: [] })
const g = ref({}) // para generar: { n, primera, interes }
const cargando = ref(false)
const guardando = ref(false)
const errores = ref({})
const err = (k) => errores.value[k]?.[0]
const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro
const c2 = (n) => Math.round((n || 0) * 100)
const sumar = (k) => f.value.cuotas.reduce((s, x) => s + c2(x[k]), 0) / 100
const simbolo = computed(() => op.value.monedas.find((m) => m.id === f.value.moneda_id)?.simbolo || '')
const cuenta = computed(() => op.value.cuentas.find((c) => c.id === f.value.cuenta_empresa_id))
const cambia = computed(() => !!cuenta.value && cuenta.value.moneda_id !== f.value.moneda_id)
const pagadas = computed(() => f.value.cuotas.filter((x) => x.pagada).length)
const diferencia = computed(() => (c2(f.value.monto) - c2(sumar('monto'))) / 100)
const futura = (d) => d.getTime() > Date.parse(`${props.hoy}T23:59:59`)

watch(visible, async (abierta) => {
  if (!abierta) return
  errores.value = {}
  f.value = { cuotas: [] }
  cargando.value = true
  try {
    const [o, p] = await Promise.all([opcionesPrestamo(props.quien), props.prestamoId ? verPrestamo(props.quien, props.prestamoId) : null])
    op.value = o
    if (p) {
      const x = p.prestamo
      // Su caja o su cuenta pueden estar inactivas: igual se muestran.
      if (!o.clientes.some((c) => c.id === x.cliente_id)) o.clientes.unshift({ id: x.cliente_id, tipo: x.quien, documento: x.documento, razon_social: x.cliente })
      f.value = { cliente_id: x.cliente_id, descripcion: x.descripcion, fin: x.fin, tiempo: x.tiempo, moneda_id: x.moneda_id, monto: x.monto, fecha: x.fecha, cuenta_empresa_id: p.recibido?.cuenta_empresa_id ?? null, monto_cuenta: p.recibido?.monto_cuenta ?? null, operacion: p.recibido?.operacion || '',
        cuotas: p.cuotas.map((k) => ({ vencimiento: k.vencimiento, monto: k.monto, interes: k.interes, pagada: k.pagada })) }
      if (f.value.cuenta_empresa_id && !cuenta.value) o.cuentas.push({ id: f.value.cuenta_empresa_id, banco: p.recibido.cuenta, numero: '', moneda: '(inactiva)', moneda_id: x.moneda_id })
    } else {
      f.value = { cliente_id: null, descripcion: '', fin: '', tiempo: '', moneda_id: o.monedas[0]?.id ?? null, monto: null, fecha: props.hoy, cuenta_empresa_id: null, monto_cuenta: null, operacion: '', cuotas: [] }
    }
    g.value = { n: 1, primera: masMeses(f.value.fecha, 1), interes: 0 }
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo cargar.'))
    visible.value = false
  } finally {
    cargando.value = false
  }
})

/** El mismo día, n meses después; si ese mes no lo tiene, su último día. */
function masMeses(fecha, n) {
  const [a, m, d] = fecha.split('-').map(Number)
  const ultimo = new Date(a, m + n, 0).getDate()
  const x = new Date(a, m - 1 + n, Math.min(d, ultimo))
  return `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`
}
async function generar() {
  const { n, primera, interes } = g.value
  if (!f.value.monto || !n || !primera) return ElMessage.warning('Escribe antes el monto del préstamo, cuántas cuotas son y cuándo vence la primera.')
  if (f.value.cuotas.length) {
    try {
      await ElMessageBox.confirm('Se reemplazan las cuotas que ya están en la tabla.', 'Generar cuotas', { type: 'warning', confirmButtonText: 'Reemplazar', cancelButtonText: 'Cancelar' })
    } catch {
      return
    }
  }
  const total = c2(f.value.monto)
  const una = Math.floor(total / n)
  // Los céntimos que sobran van en la última.
  f.value.cuotas = Array.from({ length: n }, (_, i) => ({ vencimiento: masMeses(primera, i), monto: (i === n - 1 ? total - una * (n - 1) : una) / 100, interes: interes || 0 }))
}
function agregar() {
  const ultima = f.value.cuotas.at(-1)
  f.value.cuotas.push({ vencimiento: ultima?.vencimiento ? masMeses(ultima.vencimiento, 1) : masMeses(f.value.fecha || props.hoy, 1), monto: Math.max(0, diferencia.value), interes: ultima?.interes || 0 })
}
/** Lo que entró sale igual al monto mientras no se escriba otro. */
const entro = computed({
  get: () => f.value.monto_cuenta ?? (cambia.value ? null : f.value.monto),
  set: (v) => { f.value.monto_cuenta = v },
})
function alCambiarMonto(nuevo, antes) {
  if (f.value.monto_cuenta === antes) f.value.monto_cuenta = null
}

async function guardar(otro = false) {
  guardando.value = true
  errores.value = {}
  let parecido = null
  try {
    const r = await guardarPrestamo(props.quien, props.prestamoId, { ...f.value, monto_cuenta: entro.value, cuotas: f.value.cuotas.map(({ vencimiento, monto, interes }) => ({ vencimiento, monto: monto ?? 0, interes: interes ?? 0 })), otro })
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    visible.value = false
    emit('guardado')
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    if (e?.response?.data?.parecido) parecido = e.response.data
    else ElMessage.error(primerError(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
  if (!parecido) return
  try {
    await ElMessageBox.confirm(`${parecido.message} Si es este mismo dinero, no lo registres dos veces${parecido.parecido === 'suelto' ? ': anula primero ese abono en «Cuentas de la empresa» y vuelve a guardar' : ''}.`, '¿Es otro abono?', { type: 'warning', confirmButtonText: 'Sí, es otro', cancelButtonText: 'Cancelar' })
  } catch {
    return
  }
  guardar(true)
}
/** Al corregir las cuotas se quita su error. */
watch(() => f.value.cuotas, () => {
  errores.value = Object.fromEntries(Object.entries(errores.value).filter(([k]) => !k.startsWith('cuotas')))
}, { deep: true })
const errorCuotas = computed(() => Object.entries(errores.value).find(([k]) => k.startsWith('cuotas'))?.[1]?.[0])
</script>

<template>
  <el-dialog v-model="visible" :title="prestamoId ? 'Modificar préstamo' : 'Nuevo préstamo'" width="min(820px, 96vw)" top="4vh" :close-on-click-modal="false" data-form-prestamo>
    <el-form v-loading="cargando" label-position="top" @submit.prevent>
      <div class="grid gap-x-4 sm:grid-cols-6">
        <el-form-item label="Quién presta (caja u otro prestamista)" :error="err('cliente_id')" class="sm:col-span-6">
          <el-select v-model="f.cliente_id" filterable class="w-full" placeholder="Escribe el DNI, el RUC o el nombre" no-data-text="No hay prestamistas. Regístralos primero en «Clientes y prestamistas»." no-match-text="No está. Regístralo primero en «Clientes y prestamistas», como PRESTAMISTA – CAJA u OTROS PRESTAMISTAS." data-presta>
            <el-option v-for="c in op.clientes" :key="c.id" :value="c.id" :label="`${c.documento} · ${c.razon_social} (${c.tipo === 'CAJA' ? 'Caja' : 'Otros prestamistas'})`" />
          </el-select>
        </el-form-item>
        <el-form-item label="Descripción" :error="err('descripcion')" class="sm:col-span-3"><el-input v-model="f.descripcion" maxlength="300" placeholder="Ejemplo: Préstamo de Caja Huancayo" data-descripcion /></el-form-item>
        <el-form-item label="Descripción de fin (para qué es)" :error="err('fin')" class="sm:col-span-3"><el-input v-model="f.fin" maxlength="300" placeholder="Ejemplo: Para pagar planilla" data-fin /></el-form-item>
        <el-form-item label="Moneda" :error="err('moneda_id')" class="sm:col-span-2"><el-select v-model="f.moneda_id" class="w-full" :disabled="pagadas > 0"><el-option v-for="m in op.monedas" :key="m.id" :value="m.id" :label="`${m.codigo} (${m.simbolo})`" /></el-select></el-form-item>
        <el-form-item label="Monto del préstamo" :error="err('monto')" class="sm:col-span-2"><el-input-number v-model="f.monto" :min="0" :precision="2" :controls="false" class="!w-full" data-monto @change="alCambiarMonto" /></el-form-item>
        <el-form-item label="Tiempo" :error="err('tiempo')" class="sm:col-span-2"><el-input v-model="f.tiempo" maxlength="60" placeholder="Ejemplo: 1 año" data-tiempo /></el-form-item>
      </div>

      <b class="mb-2 block text-sm">El dinero que recibiste</b>
      <p v-if="!cargando && !op.cuentas.length" class="mb-2 text-sm text-amber-600">Primero crea una cuenta en «Cuentas de la empresa».</p>
      <div class="grid gap-x-4 sm:grid-cols-4">
        <el-form-item label="Entró a la cuenta" :error="err('cuenta_empresa_id')"><el-select v-model="f.cuenta_empresa_id" class="w-full" placeholder="Elige" data-cuenta><el-option v-for="c in op.cuentas" :key="c.id" :value="c.id" :label="`${c.banco} ${c.numero} (${c.moneda})`" /></el-select></el-form-item>
        <el-form-item label="Fecha en que entró" :error="err('fecha')"><el-date-picker v-model="f.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :disabled-date="futura" :clearable="false" class="!w-full" /></el-form-item>
        <el-form-item :label="`Cuánto entró (${cuenta?.moneda || simbolo})`" :error="err('monto_cuenta')"><el-input-number v-model="entro" :min="0" :precision="2" :controls="false" class="!w-full" title="Si la caja descontó gastos, escribe lo que entró de verdad" data-entro /></el-form-item>
        <el-form-item label="N.º de operación" :error="err('operacion')"><el-input v-model="f.operacion" maxlength="40" data-operacion /></el-form-item>
      </div>

      <b class="mb-2 block text-sm">Cuotas</b>
      <div v-if="!pagadas" class="mb-3 flex flex-wrap items-end gap-3 rounded-xl bg-gray-50 p-3 text-xs text-gray-600 dark:bg-gray-800 dark:text-gray-300">
        <label>Cuántas cuotas<el-input-number v-model="g.n" :min="1" :max="op.max_cuotas" :precision="0" size="small" class="mt-1 !block !w-28" data-n /></label>
        <label>Vence la primera<el-date-picker v-model="g.primera" type="date" size="small" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" class="mt-1 !flex !w-36" /></label>
        <label>Interés de cada cuota ({{ simbolo }})<el-input-number v-model="g.interes" :min="0" :precision="2" :controls="false" size="small" class="mt-1 !block !w-36" data-g-interes /></label>
        <el-button size="small" type="success" data-generar @click="generar">Generar cuotas</el-button>
        <span class="basis-full">Salen una por mes, con montos iguales. Después corrige lo que haga falta según el cronograma.</span>
      </div>
      <p v-else class="mb-2 text-xs text-gray-500">Las cuotas ya pagadas no se cambian: para corregirlas, anula antes su pago.</p>
      <div class="max-h-72 overflow-auto rounded-lg ring-1 ring-gray-200 dark:ring-gray-700">
        <table class="w-full text-sm" data-cuotas>
          <thead class="sticky top-0 z-10 bg-[#002060] text-[11px] text-white"><tr><th class="px-2 py-1.5">N.º</th><th class="px-2 text-left">VENCIMIENTO</th><th class="px-2 text-right">MONTO</th><th class="px-2 text-right">INTERÉS</th><th class="px-2 text-right">MONTO TOTAL</th><th class="w-10" /></tr></thead>
          <tbody>
            <tr v-for="(x, i) in f.cuotas" :key="i" class="border-t border-gray-100 dark:border-gray-800">
              <td class="px-2 py-1 text-center">{{ i + 1 }}</td>
              <td class="px-2"><el-date-picker v-model="x.vencimiento" type="date" size="small" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" :disabled="x.pagada" class="!w-36" :aria-label="`Vencimiento de la cuota ${i + 1}`" /></td>
              <td class="px-2 text-right"><el-input-number v-model="x.monto" :min="0" :precision="2" :controls="false" size="small" :disabled="x.pagada" class="!w-32" :aria-label="`Monto de la cuota ${i + 1}`" :data-c-monto="i + 1" /></td>
              <td class="px-2 text-right"><el-input-number v-model="x.interes" :min="0" :precision="2" :controls="false" size="small" :disabled="x.pagada" class="!w-28" :aria-label="`Interés de la cuota ${i + 1}`" :data-c-interes="i + 1" /></td>
              <td class="px-2 text-right font-semibold">{{ dinero((c2(x.monto) + c2(x.interes)) / 100) }}</td>
              <td class="text-center"><el-tag v-if="x.pagada" size="small" type="success">Pagada</el-tag><el-button v-else link type="danger" :icon="Delete" :aria-label="`Quitar la cuota ${i + 1}`" @click="f.cuotas.splice(i, 1)" /></td>
            </tr>
            <tr v-if="!f.cuotas.length"><td colspan="6" class="px-2 py-4 text-center text-gray-500">Presiona «Generar cuotas» o agrégalas una por una.</td></tr>
          </tbody>
          <tfoot v-if="f.cuotas.length" class="sticky bottom-0 bg-gray-100 font-bold dark:bg-gray-800"><tr><td colspan="2" class="px-2 py-1.5">TOTAL DEUDA</td><td class="px-2 text-right">{{ dinero(sumar('monto')) }}</td><td class="px-2 text-right">{{ dinero(sumar('interes')) }}</td><td class="px-2 text-right" data-total-deuda>{{ simbolo }} {{ dinero(sumar('monto') + sumar('interes')) }}</td><td /></tr></tfoot>
        </table>
      </div>
      <div class="mt-2 flex flex-wrap items-center gap-3 text-xs">
        <el-button size="small" :icon="Plus" :disabled="f.cuotas.length >= op.max_cuotas" data-agregar @click="agregar">Agregar cuota</el-button>
        <span v-if="errorCuotas" class="text-red-600">{{ errorCuotas }}</span>
        <span v-else-if="f.cuotas.length && diferencia !== 0" class="text-amber-600" data-diferencia>{{ diferencia > 0 ? `A las cuotas les falta ${dinero(diferencia)}` : `A las cuotas les sobra ${dinero(-diferencia)}` }} para sumar el préstamo (sin contar el interés).</span>
      </div>
    </el-form>
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" :disabled="cargando" data-guardar @click="guardar()">Guardar</el-button>
    </template>
  </el-dialog>
</template>
