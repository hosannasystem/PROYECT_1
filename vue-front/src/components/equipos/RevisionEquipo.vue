<script setup>
import { ref, watch } from 'vue'

/**
 * Revisión de los accesorios al recibir o entregar un equipo (hoja «Entrega y
 * recepción»): cada uno está (OK) o falta, en qué condición y un comentario.
 * Pensado para el celular. modo: 'recibir' | 'entregar'.
 * accesorios: [{ id, descripcion, cantidad, condicion, recibido? }]
 */
const props = defineProps({
  modo: { type: String, required: true },
  accesorios: { type: Array, default: () => [] },
  motivos: { type: Array, default: () => [] },
  hoy: { type: String, required: true },
  desde: { type: String, required: true },
  errores: { type: Object, default: () => ({}) },
  guardando: { type: Boolean, default: false },
})
const emit = defineEmits(['guardar', 'cancelar'])

const CONDICIONES = ['NUEVO', 'BUENO', 'VIEJO', 'MALOGRADO']
const fecha = ref(props.hoy)
const motivo = ref(null)
const items = ref(props.accesorios.map((a) => ({ ...a, ok: null, condicion: a.condicion || null, comentario: '' })))
const condiciones = (a) => [...new Set([...CONDICIONES, ...(a.condicion && !CONDICIONES.includes(a.condicion) ? [a.condicion] : [])])]
const opcionesDe = props.accesorios.map((a) => condiciones(a))
// El aviso rojo se va apenas corrige esa parte.
const corregidos = ref({})
watch(() => props.errores, () => (corregidos.value = {}))
const listo = (c) => (corregidos.value[c] = true)
const err = (c) => (corregidos.value[c] ? null : props.errores[c]?.[0])
watch(fecha, () => listo('fecha'))
watch(motivo, () => listo('motivo'))

function guardar() {
  const llave = props.modo === 'recibir' ? 'accesorio_id' : 'item_id'
  emit('guardar', {
    fecha: fecha.value,
    ...(props.modo === 'entregar' ? { motivo: motivo.value } : {}),
    items: items.value.map((i) => ({ [llave]: i.id, ok: i.ok, condicion: i.condicion, comentario: i.comentario })),
  })
}
const BOTON = 'rounded-lg border-2 px-3 py-1.5 text-sm font-medium'
const APAGADO = 'border-gray-200 dark:border-gray-700 text-gray-500'
</script>

<template>
  <form class="space-y-4" :data-form="modo" @submit.prevent="guardar">
    <div>
      <label class="block text-sm font-semibold mb-1">{{ modo === 'recibir' ? 'Fecha en que lo recibes' : 'Fecha de entrega' }}</label>
      <input v-model="fecha" type="date" :min="desde" :max="hoy" class="w-full sm:w-52 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2" data-campo="fecha" />
      <div v-if="err('fecha')" class="text-xs text-red-500 mt-1" data-error>{{ err('fecha') }}</div>
    </div>

    <div v-if="modo === 'entregar'">
      <div class="text-sm font-semibold mb-1">¿Por qué se entrega?</div>
      <div class="flex flex-wrap gap-2">
        <button v-for="m in motivos" :key="m.valor" type="button" :class="[BOTON, motivo === m.valor ? 'border-brand-primary text-brand-primary' : APAGADO]" :aria-pressed="motivo === m.valor" :data-motivo="m.valor" @click="motivo = m.valor">{{ m.texto }}</button>
      </div>
      <div v-if="err('motivo')" class="text-xs text-red-500 mt-1" data-error>{{ err('motivo') }}</div>
    </div>

    <p v-if="!items.length" class="text-sm text-gray-500">Este equipo no tiene accesorios registrados.</p>
    <div v-for="(i, n) in items" :key="i.id" class="rounded-xl border p-3 space-y-2" :class="err(`items.${i.id}`) ? 'border-red-400' : 'border-gray-200 dark:border-gray-700'" :data-item="n + 1">
      <div class="flex items-start justify-between gap-2">
        <div class="font-medium">{{ n + 1 }}. {{ i.descripcion }} <span v-if="i.cantidad > 1" class="text-gray-500 font-normal">(son {{ i.cantidad }})</span></div>
        <div class="flex gap-2 shrink-0">
          <button type="button" :class="[BOTON, i.ok === true ? 'border-green-600 bg-green-600 text-white' : APAGADO]" :aria-pressed="i.ok === true" data-ok @click="(i.ok = true), listo(`items.${i.id}`)">OK</button>
          <button type="button" :class="[BOTON, i.ok === false ? 'border-red-600 bg-red-600 text-white' : APAGADO]" :aria-pressed="i.ok === false" data-falta @click="(i.ok = false), listo(`items.${i.id}`)">Falta</button>
        </div>
      </div>
      <div v-if="i.recibido" class="text-xs text-gray-500">Al recibir: {{ i.recibido }}</div>
      <div v-if="i.ok" class="flex flex-wrap gap-1.5">
        <button v-for="c in opcionesDe[n]" :key="c" type="button" class="rounded-full border px-3 py-1 text-xs" :class="i.condicion === c ? 'border-brand-primary bg-brand-primary text-white' : APAGADO" :aria-pressed="i.condicion === c" :data-condicion="c" @click="(i.condicion = c), listo(`items.${i.id}`)">{{ c }}</button>
      </div>
      <el-input v-if="i.ok !== null" v-model="i.comentario" maxlength="200" placeholder="Comentario (opcional)" data-comentario />
      <div v-if="err(`items.${i.id}`)" class="text-xs text-red-500" data-error>{{ err(`items.${i.id}`) }}</div>
    </div>

    <div class="flex flex-wrap gap-2 [&_.el-button]:!ml-0">
      <el-button native-type="submit" type="primary" color="#002060" size="large" class="flex-1 sm:flex-none" :loading="guardando" data-boton="guardar-revision">{{ modo === 'recibir' ? 'Recibir equipo' : 'Entregar equipo' }}</el-button>
      <el-button size="large" :disabled="guardando" data-boton="cancelar-revision" @click="$emit('cancelar')">Cancelar</el-button>
    </div>
  </form>
</template>
