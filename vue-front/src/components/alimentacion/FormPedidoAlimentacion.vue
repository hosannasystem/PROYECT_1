<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { opcionesPedido, guardarPedido } from '@/api/pedidosAlimentacion'
import { fechaCorta } from '@/utils/requerimiento'

/** Hacer o modificar un pedido de alimentación: a quién, qué días y cuántos platos por día. */
const props = defineProps({ pedido: { type: Object, default: null }, hoy: { type: String, required: true }, limite: { type: String, required: true }, maxDias: { type: Number, required: true } })
const emit = defineEmits(['guardado'])
const visible = defineModel({ type: Boolean, required: true })

const COMIDAS = { desayuno: 'Desayuno', almuerzo: 'Almuerzo', cena: 'Cena' }
const NOMBRE_DIA = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
const opciones = ref({ lugares: [], proveedores: [], fases: [], requerimientos: [] })
const cargando = ref(false)
const guardando = ref(false)
const errores = ref({})
const f = ref({})
const platos = ref({}) // fecha → { desayuno, almuerzo, cena }
const err = (...k) => k.map((x) => errores.value[x]?.[0]).find(Boolean)

const mas = (fecha, n) => new Date(Date.parse(`${fecha}T00:00:00Z`) + n * 86400000).toISOString().slice(0, 10)
const todos = computed(() => {
  const [d, h] = f.value.fechas || []
  const x = []
  for (let i = d; i && i <= h && x.length <= props.maxDias; i = mas(i, 1)) x.push(i)
  return x
})
const demasiados = computed(() => todos.value.length > props.maxDias)
const fechas = computed(() => (demasiados.value ? [] : todos.value))
const nombreDia = (fecha) => NOMBRE_DIA[new Date(`${fecha}T00:00:00Z`).getUTCDay()]
const fijo = (fecha) => fecha < props.limite // ya no se cambia
// Con conformidad tampoco se cambia.
const conforme = (fecha, c) => !!props.pedido?.conformidad.filas.some((x) => x.fecha === fecha && x.comida === c && x.conforme !== null)
const celda = (fecha) => (platos.value[fecha] ??= { desayuno: undefined, almuerzo: undefined, cena: undefined })
const total = (c) => fechas.value.reduce((s, x) => s + (platos.value[x]?.[c] || 0), 0)
const totalTodo = computed(() => Object.keys(COMIDAS).reduce((s, c) => s + total(c), 0))
const proyectoId = computed(() => (props.pedido ? props.pedido.proyecto_id : f.value.proyecto_id))
const requerimientos = computed(() => {
  const r = opciones.value.requerimientos.filter((x) => x.proyecto_id === proyectoId.value)
  const p = props.pedido
  return p?.requerimiento_id && !r.some((x) => x.id === p.requerimiento_id) ? [{ id: p.requerimiento_id, numero: p.requerimiento }, ...r] : r
})
// El que ya tenía el pedido sigue saliendo aunque lo hayan desactivado.
const proveedores = computed(() => {
  const p = props.pedido
  const r = opciones.value.proveedores
  return p && !r.some((x) => x.id === p.proveedor_id) ? [{ id: p.proveedor_id, razon_social: p.proveedor, ruc: p.ruc }, ...r] : r
})
const fases = computed(() => {
  const p = props.pedido
  const r = opciones.value.fases
  return p && !r.some((x) => x.id === p.fase_proyecto_id) ? [{ id: p.fase_proyecto_id, codigo: p.fase, nombre: p.fase_nombre }, ...r] : r
})

async function abrir() {
  errores.value = {}
  const p = props.pedido
  platos.value = Object.fromEntries((p?.dias || []).map((d) => [d.fecha, { desayuno: d.desayuno || undefined, almuerzo: d.almuerzo || undefined, cena: d.cena || undefined }]))
  f.value = p
    ? { proveedor_id: p.proveedor_id, fase_proyecto_id: p.fase_proyecto_id, requerimiento_id: p.requerimiento_id, fechas: [p.desde, p.hasta], obs_desayuno: p.observaciones.desayuno || '', obs_almuerzo: p.observaciones.almuerzo || '', obs_cena: p.observaciones.cena || '' }
    : { proyecto_id: null, proveedor_id: null, fase_proyecto_id: null, requerimiento_id: null, fechas: null, obs_desayuno: '', obs_almuerzo: '', obs_cena: '' }
  cargando.value = true
  try {
    const o = await opcionesPedido()
    opciones.value = o
    if (!p) {
      if (o.lugares.length === 1) f.value.proyecto_id = o.lugares[0].proyecto_id
      if (o.proveedores.length === 1) f.value.proveedor_id = o.proveedores[0].id
      // Casi siempre se pide en plena ejecución de la obra.
      f.value.fase_proyecto_id = o.fases.find((x) => /EJECUCI/i.test(x.nombre))?.id ?? null
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el pedido.')
    visible.value = false
  } finally {
    cargando.value = false
  }
}
/** Pone en los demás días los platos del primer día que se puede cambiar. */
function copiar() {
  const libres = fechas.value.filter((x) => !fijo(x))
  libres.slice(1).forEach((x) => Object.keys(COMIDAS).forEach((c) => { if (!conforme(x, c)) celda(x)[c] = celda(libres[0])[c] }))
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  const { fechas: rango, ...resto } = f.value
  try {
    const r = await guardarPedido(props.pedido?.id, {
      ...resto, desde: rango?.[0], hasta: rango?.[1],
      dias: fechas.value.map((x) => ({ fecha: x, desayuno: celda(x).desayuno || 0, almuerzo: celda(x).almuerzo || 0, cena: celda(x).cena || 0 })),
    })
    ElMessage.success(r.message)
    visible.value = false
    emit('guardado')
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(Object.values(errores.value)[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" :title="pedido ? `Modificar pedido ${pedido.numero}` : 'Nuevo pedido de alimentación'" width="min(760px, 96vw)" top="4vh" :close-on-click-modal="false" @open="abrir">
    <el-form v-loading="cargando" label-position="top" @submit.prevent>
      <div class="grid gap-x-4 sm:grid-cols-2">
        <el-form-item v-if="pedido" label="Obra"><span class="text-sm">{{ pedido.proyecto }} — {{ pedido.proyecto_nombre }}</span></el-form-item>
        <el-form-item v-else label="Obra (para todo su personal)" :error="err('proyecto_id')">
          <el-select v-model="f.proyecto_id" class="w-full" placeholder="Elige" data-lugar @change="f.requerimiento_id = null"><el-option v-for="l in opciones.lugares" :key="l.proyecto_id" :value="l.proyecto_id" :label="l.proyecto" /></el-select>
        </el-form-item>
        <el-form-item label="Proveedor" :error="err('proveedor_id')">
          <el-select v-model="f.proveedor_id" filterable class="w-full" placeholder="Elige el proveedor" no-data-text="Ningún proveedor de alimentación: Logística lo marca en «Relación de proveedores»." data-proveedor><el-option v-for="p in proveedores" :key="p.id" :value="p.id" :label="`${p.razon_social} · ${p.ruc}`" /></el-select>
        </el-form-item>
        <el-form-item label="Desde qué día hasta qué día" :error="demasiados ? `Un pedido va hasta ${maxDias} días.` : err('desde', 'hasta')">
          <el-date-picker v-model="f.fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" start-placeholder="Desde" end-placeholder="Hasta" class="!w-full" data-fechas />
        </el-form-item>
        <el-form-item label="Fase" :error="err('fase_proyecto_id')">
          <el-select v-model="f.fase_proyecto_id" class="w-full" placeholder="Elige" data-fase><el-option v-for="x in fases" :key="x.id" :value="x.id" :label="`${x.codigo} — ${x.nombre}`" /></el-select>
        </el-form-item>
        <el-form-item v-if="requerimientos.length" label="Requerimiento (opcional)" :error="err('requerimiento_id')">
          <el-select v-model="f.requerimiento_id" clearable :value-on-clear="null" class="w-full" placeholder="Sin referencia" data-requerimiento><el-option v-for="r in requerimientos" :key="r.id" :value="r.id" :label="r.numero" /></el-select>
        </el-form-item>
      </div>

      <div v-if="fechas.length" data-cuadro>
        <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
          <b class="text-sm">¿Cuántos platos por día?</b>
          <el-button v-if="fechas.filter((x) => !fijo(x)).length > 1" size="small" data-copiar @click="copiar">Poner lo del primer día en todos</el-button>
        </div>
        <div class="max-h-72 overflow-auto">
          <table class="cuadro w-full text-sm">
            <thead><tr><th class="text-left">Día</th><th v-for="(t, c) in COMIDAS" :key="c">{{ t }}</th></tr></thead>
            <tbody>
              <tr v-for="x in fechas" :key="x" :data-dia="x">
                <td>{{ nombreDia(x) }} {{ fechaCorta(x) }}</td>
                <td v-for="(t, c) in COMIDAS" :key="c" class="text-center">
                  <el-input-number v-model="celda(x)[c]" :min="0" :max="999" :precision="0" :controls="false" :disabled="fijo(x) || conforme(x, c)" :title="conforme(x, c) ? 'Ya tiene conformidad' : undefined" placeholder="0" class="!w-20" :aria-label="`${t} ${fechaCorta(x)}`" :data-platos="`${x}-${c}`" />
                </td>
              </tr>
            </tbody>
            <tfoot><tr><td>TOTAL: {{ totalTodo }} platos</td><td v-for="(t, c) in COMIDAS" :key="c" class="text-center" :data-total="c">{{ total(c) }}</td></tr></tfoot>
          </table>
        </div>
        <div v-if="err('dias')" class="mt-1 text-xs text-red-500">{{ err('dias') }}</div>
        <div class="mt-3 grid gap-x-4 sm:grid-cols-3">
          <el-form-item v-for="(t, c) in COMIDAS" :key="c" :label="`Observación de ${t.toLowerCase()}`" :error="err(`obs_${c}`)"><el-input v-model="f[`obs_${c}`]" maxlength="300" placeholder="Opcional" :data-obs="c" /></el-form-item>
        </div>
      </div>
      <p v-else class="text-sm text-gray-500">Elige los días para escribir cuántos platos pides en cada uno.</p>
    </el-form>
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" :disabled="cargando || !totalTodo" data-guardar @click="guardar">{{ pedido ? 'Guardar cambios' : 'Hacer pedido' }}</el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
.cuadro { border-collapse: collapse; }
.cuadro th { background: #002060; color: #fff; font-size: 12px; position: sticky; top: 0; z-index: 1; }
.cuadro th, .cuadro td { border: 1px solid #cbd5e1; padding: 3px 8px; }
.cuadro tfoot td { background: #ffff00; color: #111; font-weight: 700; position: sticky; bottom: 0; }
</style>
