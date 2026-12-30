<script setup>
import { ref, computed, watch } from 'vue'
import { Check, Plus, Delete } from '@element-plus/icons-vue'
import { porGrupo, encendido } from '@/utils/partesEquipos'

/**
 * Lista del parte diario para marcar con el dedo: actividades de
 * control o tiempos no productivos. Al marcar una, pide sus horas y minutos.
 * Con «horometro», también el horómetro inicial y final de cada tramo con el
 * motor encendido; las horas y minutos quedan para el motor apagado.
 * v-model: { [id]: { horas, minutos, tramos?: [{ inicial, final }] } }
 */
const props = defineProps({
  opciones: { type: Array, default: () => [] },
  nombre: { type: String, required: true }, // actividades | tiempos
  obligatorio: { type: Boolean, default: false },
  horometro: { type: Boolean, default: false },
  color: { type: String, default: '#00803c' },
  errores: { type: Object, default: () => ({}) },
})
const marcados = defineModel({ type: Object, default: () => ({}) })
const grupos = computed(() => porGrupo(props.opciones))
// El aviso rojo se va apenas corrige las horas.
const corregidos = ref({})
watch(() => props.errores, () => (corregidos.value = {}))
const err = (id) => (corregidos.value[id] ? null : props.errores[`${props.nombre}.${id}`]?.[0])
const tramoVacio = () => ({ inicial: '', final: '' })
const tramosDe = (id) => (marcados.value[id].tramos?.length ? marcados.value[id].tramos : [tramoVacio()])
const ponerTramo = (id, i, campo, v) => poner(id, 'tramos', tramosDe(id).map((t, n) => (n === i ? { ...t, [campo]: v } : t)))
function alternar(id) {
  const { [id]: ya, ...resto } = marcados.value
  marcados.value = ya ? resto : { ...marcados.value, [id]: { horas: '', minutos: '', ...(props.horometro ? { tramos: [tramoVacio()] } : {}) } }
}
function poner(id, campo, v) {
  corregidos.value[id] = true
  marcados.value = { ...marcados.value, [id]: { ...marcados.value[id], [campo]: v } }
}
const ESTILO = 'rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-2 py-1.5 text-center text-sm'
const CAJA = `w-14 ${ESTILO}`
const CAJA_H = `w-[4.6rem] ${ESTILO}`
</script>

<template>
  <div class="rounded-xl overflow-hidden border border-gray-200 dark:border-gray-700" :data-marcar="nombre">
    <template v-for="([g, filas], n) in grupos" :key="g">
      <div class="text-white text-sm font-semibold px-3 py-1.5" :style="{ background: color }">{{ n + 1 }}. {{ g }}</div>
      <div v-for="o in filas" :key="o.id" class="border-b last:border-b-0 border-gray-100 dark:border-gray-800 px-3 py-2" :class="marcados[o.id] ? 'bg-sky-50 dark:bg-sky-950/40' : ''" :data-opcion="o.codigo">
        <button type="button" class="w-full flex items-center gap-3 text-left py-1" :aria-pressed="!!marcados[o.id]" @click="alternar(o.id)">
          <span class="h-6 w-6 shrink-0 rounded-md border-2 flex items-center justify-center" :class="marcados[o.id] ? 'bg-[#0070c0] border-[#0070c0] text-white' : 'border-gray-300 dark:border-gray-600'"><el-icon v-if="marcados[o.id]"><Check /></el-icon></span>
          <b class="min-w-12 max-w-28 break-all shrink-0 text-xs">{{ o.codigo }}</b>
          <span class="text-sm">{{ o.nombre }}</span>
        </button>
        <div v-if="marcados[o.id] && horometro" class="pl-9 pt-1 space-y-2 text-sm" data-tramos>
          <div class="text-xs font-medium text-gray-600 dark:text-gray-300">Con el motor encendido: horómetro</div>
          <div v-for="(t, i) in tramosDe(o.id)" :key="i" class="flex flex-wrap items-center gap-2" :data-tramo="i + 1">
            <input :value="t.inicial" inputmode="decimal" maxlength="10" placeholder="Inicial" :class="CAJA_H" aria-label="Horómetro inicial" data-campo="h-inicial" @input="ponerTramo(o.id, i, 'inicial', $event.target.value)" />
            a
            <input :value="t.final" inputmode="decimal" maxlength="10" placeholder="Final" :class="CAJA_H" aria-label="Horómetro final" data-campo="h-final" @input="ponerTramo(o.id, i, 'final', $event.target.value)" />
            <b v-if="encendido([t])" data-tramo-horas>= {{ encendido([t]) }} h</b>
            <el-button v-if="tramosDe(o.id).length > 1" size="small" type="danger" plain :icon="Delete" title="Quitar tramo" data-boton="quitar-tramo" @click="poner(o.id, 'tramos', tramosDe(o.id).filter((_, n) => n !== i))" />
          </div>
          <el-button size="small" plain :icon="Plus" data-boton="agregar-tramo" :disabled="tramosDe(o.id).length >= 20" @click="poner(o.id, 'tramos', [...tramosDe(o.id), tramoVacio()])">Otro tramo</el-button>
          <div class="text-xs font-medium text-gray-600 dark:text-gray-300 pt-1">Con el motor apagado: cuánto tiempo</div>
        </div>
        <div v-if="marcados[o.id]" class="flex items-center gap-2 pl-9 pt-1 text-sm">
          <input :value="marcados[o.id].horas" inputmode="numeric" maxlength="2" placeholder="0" :class="CAJA" aria-label="Horas" data-campo="horas" @input="poner(o.id, 'horas', $event.target.value)" /> h
          <input :value="marcados[o.id].minutos" inputmode="numeric" maxlength="2" placeholder="00" :class="CAJA" aria-label="Minutos" data-campo="minutos" @input="poner(o.id, 'minutos', $event.target.value)" /> min
          <span v-if="!obligatorio" class="text-xs text-gray-400">(opcional)</span>
        </div>
        <div v-if="marcados[o.id] && err(o.id)" class="pl-9 pt-1 text-xs text-red-500" data-error>{{ err(o.id) }}</div>
      </div>
    </template>
  </div>
</template>
