<script setup>
import { ref, computed, watch } from 'vue'
import { Plus, Delete } from '@element-plus/icons-vue'
import CampoParte from '@/components/equipos/CampoParte.vue'
import MotivosParada from '@/components/equipos/MotivosParada.vue'
import { duracion, minutosEntre, paraCasilla } from '@/utils/paradasEquipos'

/**
 * Llenado de la «Hoja de parada de equipo», para el celular: inicio y fin,
 * motivo, ítems (cómo sale y cómo vuelve), comentario y accesorios que salen.
 * Emite guardar(datos) con terminar = true cuando pulsa «Realizar».
 */
const props = defineProps({
  parada: { type: Object, required: true },
  errores: { type: Object, default: () => ({}) },
  guardando: { type: Boolean, default: false },
  textoTerminar: { type: String, default: 'Realizar' },
})
const emit = defineEmits(['guardar', 'cambio'])

const itemVacio = () => ({ id: null, descripcion: '', salida: '', entrada: '', solucion: null })
const leer = (p) => ({
  inicio: paraCasilla(p.inicio),
  fin: paraCasilla(p.fin),
  motivos: [...p.motivos_lista],
  motivo_detalle: p.motivo_detalle || '',
  comentario: p.comentario || '',
  items: p.items.length ? p.items.map((i) => ({ id: i.id, descripcion: i.descripcion, salida: i.salida || '', entrada: i.entrada || '', solucion: i.solucion })) : [itemVacio()],
  accesorios: p.accesorios.map((a) => ({ ...a })),
})
const f = ref(leer(props.parada))
let base = JSON.stringify(f.value)
watch(() => props.parada, (p) => { f.value = leer(p); base = JSON.stringify(f.value); emit('cambio', false) })
watch(f, () => emit('cambio', JSON.stringify(f.value) !== base), { deep: true })

const abierta = computed(() => ['sin_terminar', 'observado'].includes(props.parada.situacion))
const err = (c) => props.errores[c]?.[0] || ''
const total = computed(() => (f.value.fin ? minutosEntre(f.value.inicio, f.value.fin) : null))
function guardar(terminar) {
  emit('guardar', {
    ...f.value,
    items: f.value.items.map(({ id, descripcion, salida, entrada }) => ({ id, descripcion, salida, entrada })),
    accesorios: f.value.accesorios.map(({ id, sale }) => ({ id, sale })),
    terminar,
  })
}
const TARJETA = 'bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 space-y-3'
const TITULO = 'font-semibold text-[#0070c0] dark:text-sky-400'
</script>

<template>
  <form class="space-y-4" data-form="parada" @submit.prevent="guardar(false)">
    <section :class="TARJETA">
      <h2 :class="TITULO">Inicio y fin de parada</h2>
      <div class="grid sm:grid-cols-2 gap-3">
        <CampoParte v-model="f.inicio" etiqueta="INICIO DE PARADA" tipo="datetime-local" campo="inicio" :error="err('inicio')" />
        <CampoParte v-model="f.fin" etiqueta="FIN DE PARADA" tipo="datetime-local" campo="fin" :error="err('fin')" />
      </div>
      <p v-if="!f.fin" class="text-xs text-amber-600" data-aviso="sigue-parado">Deja el fin vacío mientras el equipo siga parado. Ponlo cuando vuelva a trabajar.</p>
      <div v-else class="flex justify-between rounded-lg bg-gray-100 dark:bg-gray-800 px-3 py-2 text-sm"><span>TOTAL</span><b data-total>{{ total ? duracion(total) : '—' }}</b></div>
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Motivo de parada</h2>
      <MotivosParada v-model="f.motivos" v-model:detalle="f.motivo_detalle" :errores="errores" />
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Qué tiene el equipo</h2>
      <p class="text-xs text-gray-500">En SALIDA escribe cómo sale (OK…). En ENTRADA, cuando te lo devuelvan, si lo arreglaron (OK, FALTA…).</p>
      <div v-if="err('items')" class="text-xs text-red-500" data-error>{{ err('items') }}</div>
      <div v-for="(x, i) in f.items" :key="i" class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2" :data-item="i + 1">
        <div class="flex items-center justify-between">
          <span class="text-sm font-semibold">Ítem {{ i + 1 }}</span>
          <el-button v-if="!x.solucion" size="small" type="danger" plain :icon="Delete" title="Eliminar" data-boton="quitar-item" @click="f.items.splice(i, 1)" />
        </div>
        <CampoParte v-model="x.descripcion" etiqueta="DESCRIPCIÓN" ejemplo="LLANTA ROMPIDA" campo="descripcion" :error="err(`items.${i}.descripcion`)" />
        <div class="grid grid-cols-2 gap-3">
          <CampoParte v-model="x.salida" etiqueta="SALIDA" :largo="120" ejemplo="OK" campo="salida" :error="err(`items.${i}.salida`)" />
          <CampoParte v-model="x.entrada" etiqueta="ENTRADA" :largo="120" ejemplo="OK / FALTA" campo="entrada" :error="err(`items.${i}.entrada`)" />
        </div>
        <p v-if="x.solucion" class="text-xs text-green-700 dark:text-green-400 break-words">Solución del área de equipos: {{ x.solucion }}</p>
      </div>
      <el-button type="success" :icon="Plus" data-boton="agregar-item" :disabled="f.items.length >= 60" @click="f.items.push(itemVacio())">Insertar ítem</el-button>
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Comentario</h2>
      <el-input v-model="f.comentario" type="textarea" :rows="3" maxlength="1000" placeholder="SE CAYÓ UNA ROCA Y ROMPIÓ EL ESPEJO" data-campo="comentario" />
      <div v-if="err('comentario')" class="text-xs text-red-500" data-error>{{ err('comentario') }}</div>
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Accesorios del equipo</h2>
      <p class="text-xs text-gray-500">{{ f.accesorios.length ? 'Marca los que salen con el equipo.' : 'Este equipo no tiene accesorios en el máster.' }}</p>
      <div v-if="err('accesorios')" class="text-xs text-red-500" data-error>{{ err('accesorios') }}</div>
      <label v-for="a in f.accesorios" :key="a.id" class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-700 px-3 py-2.5 text-sm" :data-accesorio="a.descripcion">
        <span>{{ a.descripcion }} <span class="text-gray-400">({{ a.cantidad }})</span></span>
        <span class="flex items-center gap-2 text-xs text-gray-500">SALE <input v-model="a.sale" type="checkbox" class="h-5 w-5" /></span>
      </label>
    </section>

    <div class="flex flex-col sm:flex-row gap-2 [&_.el-button]:!ml-0">
      <el-button v-if="abierta" native-type="submit" size="large" :loading="guardando" data-boton="guardar">Guardar y seguir después</el-button>
      <el-button type="primary" color="#002060" size="large" :loading="guardando" data-boton="terminar" @click="guardar(true)">{{ abierta ? textoTerminar : 'Guardar cambios' }}</el-button>
      <slot name="botones" />
    </div>
  </form>
</template>
