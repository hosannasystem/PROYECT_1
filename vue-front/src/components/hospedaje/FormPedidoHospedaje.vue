<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { opcionesPedido, guardarPedido } from '@/api/pedidosHospedaje'

/** Hacer o modificar un pedido de hospedaje: a qué hotel, qué noches, cuántas habitaciones de cada tipo y quién duerme en ellas. */
const props = defineProps({ pedido: { type: Object, default: null }, tipos: { type: Array, required: true }, limite: { type: String, required: true }, maxNoches: { type: Number, required: true } })
const emit = defineEmits(['guardado'])
const visible = defineModel({ type: Boolean, required: true })

const CONDICIONES = 'SI LA HABITACIÓN NO ESTÁ BIEN LIMPIA, ESA NOCHE NO SE VALORIZA.'
const opciones = ref({ lugares: [], proveedores: [], fases: [], requerimientos: [] })
const cargando = ref(false)
const guardando = ref(false)
const errores = ref({})
const f = ref({})
const cuartos = ref({}) // tipo → { cantidad, personas: [clave] }
// El servidor nombra los errores de una habitación «habitaciones.0.cantidad».
const err = (...k) => k.map((x) => errores.value[x]?.[0]).find(Boolean)
const errCuartos = computed(() => Object.entries(errores.value).find(([k]) => k.startsWith('habitaciones'))?.[1]?.[0])

const noches = computed(() => (f.value.fechas ? Math.round((Date.parse(f.value.fechas[1]) - Date.parse(f.value.fechas[0])) / 86400000) + 1 : 0))
const demasiadas = computed(() => noches.value > props.maxNoches)
const empezo = computed(() => !!props.pedido && props.pedido.desde < props.limite) // sus primeras noches ya no se cambian
const total = computed(() => props.tipos.reduce((s, t) => s + (cuartos.value[t.tipo]?.cantidad || 0), 0))
const personas = computed(() => props.tipos.reduce((s, t) => s + (cuartos.value[t.tipo]?.personas.length || 0), 0))
const entran = (t) => (cuartos.value[t.tipo]?.cantidad || 0) * t.personas
const sobran = computed(() => props.tipos.find((t) => (cuartos.value[t.tipo]?.personas.length || 0) > entran(t)))
const proyectoId = computed(() => (props.pedido ? props.pedido.proyecto_id : f.value.proyecto_id))
const requerimientos = computed(() => {
  const r = opciones.value.requerimientos.filter((x) => x.proyecto_id === proyectoId.value)
  const p = props.pedido
  return p?.requerimiento_id && !r.some((x) => x.id === p.requerimiento_id) ? [{ id: p.requerimiento_id, numero: p.requerimiento }, ...r] : r
})
// Lo que ya tenía el pedido sigue saliendo aunque lo hayan desactivado.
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
const personal = computed(() => {
  const r = opciones.value.lugares.find((l) => l.proyecto_id === proyectoId.value)?.personas || []
  const antes = (props.pedido?.habitaciones || []).flatMap((h) => h.personas).filter((x) => !r.some((y) => y.clave === x.clave))
  return [...antes, ...r]
})
/** Para un tipo: todos menos los que ya duermen en otro. */
const libres = (tipo) => {
  const otros = new Set(Object.entries(cuartos.value).filter(([k]) => k !== tipo).flatMap(([, x]) => x.personas))
  return personal.value.filter((x) => !otros.has(x.clave))
}
const nombrePersona = (x) => [x.nombre, x.cargo, x.dni].filter(Boolean).join(' · ')

function alCambiarObra() {
  f.value.requerimiento_id = null
  Object.values(cuartos.value).forEach((x) => { x.personas = [] })
}
async function abrir() {
  errores.value = {}
  const p = props.pedido
  cuartos.value = Object.fromEntries(props.tipos.map((t) => {
    const h = p?.habitaciones.find((x) => x.tipo === t.tipo)
    return [t.tipo, { cantidad: h?.cantidad, personas: (h?.personas || []).map((x) => x.clave) }]
  }))
  f.value = p
    ? { proveedor_id: p.proveedor_id, fase_proyecto_id: p.fase_proyecto_id, requerimiento_id: p.requerimiento_id, fechas: [p.desde, p.hasta], hora_salida: p.hora_salida, hora_entrada: p.hora_entrada, condiciones: p.condiciones || '' }
    : { proyecto_id: null, proveedor_id: null, fase_proyecto_id: null, requerimiento_id: null, fechas: null, hora_salida: '08:00', hora_entrada: '21:00', condiciones: CONDICIONES }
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
async function guardar() {
  guardando.value = true
  errores.value = {}
  const { fechas: rango, ...resto } = f.value
  try {
    const r = await guardarPedido(props.pedido?.id, {
      ...resto, desde: rango?.[0], hasta: rango?.[1],
      habitaciones: props.tipos.map((t) => ({ tipo: t.tipo, cantidad: cuartos.value[t.tipo].cantidad || 0, personas: cuartos.value[t.tipo].personas })),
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
  <el-dialog v-model="visible" :title="pedido ? `Modificar pedido ${pedido.numero}` : 'Nuevo pedido de hospedaje'" width="min(820px, 96vw)" top="4vh" :close-on-click-modal="false" @open="abrir">
    <el-form v-loading="cargando" label-position="top" @submit.prevent>
      <el-alert v-if="empezo" class="!mb-3" type="info" show-icon :closable="false" title="Las primeras noches ya pasaron: puedes cambiar hasta qué noche y los nombres. Para otras habitaciones, termina este pedido antes y haz uno nuevo." data-empezo />
      <div class="grid gap-x-4 sm:grid-cols-2">
        <el-form-item v-if="pedido" label="Obra"><span class="text-sm">{{ pedido.proyecto }} — {{ pedido.proyecto_nombre }}</span></el-form-item>
        <el-form-item v-else label="Obra" :error="err('proyecto_id')">
          <el-select v-model="f.proyecto_id" class="w-full" placeholder="Elige" data-lugar @change="alCambiarObra"><el-option v-for="l in opciones.lugares" :key="l.proyecto_id" :value="l.proyecto_id" :label="l.proyecto" /></el-select>
        </el-form-item>
        <el-form-item label="Hotel (proveedor)" :error="err('proveedor_id')">
          <el-select v-model="f.proveedor_id" filterable :disabled="empezo" class="w-full" placeholder="Elige el proveedor" no-data-text="Ningún proveedor de hospedaje: Logística lo marca en «Relación de proveedores»." data-proveedor><el-option v-for="p in proveedores" :key="p.id" :value="p.id" :label="`${p.razon_social} · ${p.ruc}`" /></el-select>
        </el-form-item>
        <el-form-item :label="noches ? `Primera y última noche (${noches} ${noches === 1 ? 'noche' : 'noches'})` : 'Primera y última noche'" :error="demasiadas ? `Un pedido va hasta ${maxNoches} noches.` : err('desde', 'hasta')">
          <el-date-picker v-model="f.fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" start-placeholder="Primera" end-placeholder="Última" class="!w-full" data-fechas />
        </el-form-item>
        <el-form-item label="Fase" :error="err('fase_proyecto_id')">
          <el-select v-model="f.fase_proyecto_id" class="w-full" placeholder="Elige" data-fase><el-option v-for="x in fases" :key="x.id" :value="x.id" :label="`${x.codigo} — ${x.nombre}`" /></el-select>
        </el-form-item>
        <el-form-item label="Hora en que el personal sale" :error="err('hora_salida')"><el-time-picker v-model="f.hora_salida" value-format="HH:mm" format="hh:mm A" placeholder="Opcional" class="!w-full" data-salida /></el-form-item>
        <el-form-item label="Hora en que el personal entra" :error="err('hora_entrada')"><el-time-picker v-model="f.hora_entrada" value-format="HH:mm" format="hh:mm A" placeholder="Opcional" class="!w-full" data-entrada /></el-form-item>
        <el-form-item v-if="requerimientos.length" label="Requerimiento (opcional)" :error="err('requerimiento_id')">
          <el-select v-model="f.requerimiento_id" clearable :value-on-clear="null" class="w-full" placeholder="Sin referencia" data-requerimiento><el-option v-for="r in requerimientos" :key="r.id" :value="r.id" :label="r.numero" /></el-select>
        </el-form-item>
      </div>

      <b class="text-sm">¿Cuántas habitaciones y quién duerme en ellas?</b>
      <p class="mb-1 text-xs text-gray-500">Los nombres puedes completarlos después con «Modificar».</p>
      <table class="cuadro w-full text-sm" data-cuadro>
        <thead><tr><th class="w-36 text-left">Tipo</th><th class="w-28">Habitaciones</th><th class="text-left">Personal</th></tr></thead>
        <tbody>
          <tr v-for="t in tipos" :key="t.tipo" :data-tipo="t.tipo">
            <td><b>{{ t.nombre }}</b><div class="text-[11px] leading-tight text-gray-500">{{ t.personas === 1 ? '1 persona' : `hasta ${t.personas} personas` }}</div></td>
            <template v-if="cuartos[t.tipo]">
              <td class="text-center"><el-input-number v-model="cuartos[t.tipo].cantidad" :min="0" :max="999" :precision="0" :controls="false" :disabled="empezo" placeholder="0" class="!w-20" :aria-label="`Habitaciones ${t.nombre}`" :data-habitaciones="t.tipo" /></td>
              <td>
                <el-select v-model="cuartos[t.tipo].personas" multiple filterable :multiple-limit="entran(t)" :disabled="!entran(t) && !cuartos[t.tipo].personas.length" class="w-full" :placeholder="!entran(t) ? 'Escribe primero cuántas habitaciones' : !personal.length ? 'No hay personal en esta obra' : `Elige hasta ${entran(t)}`" :data-personas="t.tipo">
                  <el-option v-for="x in libres(t.tipo)" :key="x.clave" :value="x.clave" :label="x.nombre">{{ nombrePersona(x) }}</el-option>
                </el-select>
              </td>
            </template>
          </tr>
        </tbody>
        <tfoot><tr><td>TOTAL</td><td class="text-center" data-total>{{ total }}</td><td data-total-personas>{{ personas }} {{ personas === 1 ? 'persona' : 'personas' }}<template v-if="total && noches"> · {{ total }} × {{ noches }} = {{ total * noches }} noches de habitación</template></td></tr></tfoot>
      </table>
      <div v-if="sobran || errCuartos" class="mt-1 text-xs text-red-500" data-error-cuartos>{{ sobran ? `En ${sobran.nombre} entran hasta ${entran(sobran)}: quita nombres o pide más habitaciones.` : errCuartos }}</div>
      <el-form-item label="Condiciones" :error="err('condiciones')" class="!mt-3"><el-input v-model="f.condiciones" type="textarea" :rows="2" maxlength="500" placeholder="Opcional" data-condiciones /></el-form-item>
    </el-form>
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" :disabled="cargando || !total || !noches || demasiadas || !!sobran" data-guardar @click="guardar">{{ pedido ? 'Guardar cambios' : 'Hacer pedido' }}</el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
.cuadro { border-collapse: collapse; }
.cuadro th { background: #002060; color: #fff; font-size: 12px; }
.cuadro th, .cuadro td { border: 1px solid #cbd5e1; padding: 3px 8px; }
.cuadro tfoot td { background: #ffff00; color: #111; font-weight: 700; }
</style>
