<script setup>
import { ref, computed } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { guardarCuadro } from '@/api/pedidosHospedaje'
import { fechaCorta } from '@/utils/requerimiento'

/** El hotel escribe el número de cada habitación que le pidieron y ubica a las personas. Puede guardar a medias. */
const props = defineProps({ pedido: { type: Object, default: null }, tipos: { type: Array, required: true } })
const emit = defineEmits(['guardado'])
const visible = defineModel({ type: Boolean, required: true })

const filas = ref([]) // una por habitación pedida: { tipo, numero, personas: [clave] }
const inicial = ref('')
const guardando = ref(false)
const error = ref('')
const entran = (tipo) => props.tipos.find((t) => t.tipo === tipo)?.personas || 1
const grupos = computed(() => (props.pedido?.habitaciones || []).map((h) => ({ ...h, filas: filas.value.filter((f) => f.tipo === h.tipo) })))
const limpio = (n) => (n || '').trim().replace(/\s+/g, ' ').toUpperCase()
const repetido = (f) => !!limpio(f.numero) && filas.value.some((x) => x !== f && limpio(x.numero) === limpio(f.numero))
const hayRepetidos = computed(() => filas.value.some(repetido))
const faltan = computed(() => filas.value.filter((f) => !limpio(f.numero)).length)
const escritas = computed(() => filas.value.length - faltan.value)
/** Para una habitación: las personas de su tipo que no están en otra. */
const libres = (h, f) => h.personas.filter((x) => !h.filas.some((o) => o !== f && o.personas.includes(x.clave)))
const sinLugar = (h) => h.personas.filter((x) => !h.filas.some((f) => f.personas.includes(x.clave)))

function abrir() {
  error.value = ''
  const p = props.pedido
  filas.value = p.habitaciones.flatMap((h) => {
    const suyas = p.cuadro.cuartos.filter((c) => c.tipo === h.tipo).map((c) => ({ tipo: h.tipo, numero: c.numero, personas: c.personas.map((x) => x.clave) }))
    while (suyas.length < h.cantidad) suyas.push({ tipo: h.tipo, numero: '', personas: [] })
    // Quien no tiene habitación sale ya puesto en una que falta numerar: el hotel solo escribe el número.
    const sin = h.personas.map((x) => x.clave).filter((k) => !suyas.some((f) => f.personas.includes(k)))
    suyas.filter((f) => !f.numero).forEach((f) => { f.personas = sin.splice(0, entran(h.tipo)) })
    return suyas
  })
  inicial.value = JSON.stringify(filas.value)
}
async function guardar() {
  guardando.value = true
  error.value = ''
  try {
    const r = await guardarCuadro(props.pedido.id, props.pedido.cuadro.huella, filas.value.filter((f) => limpio(f.numero)).map((f) => ({ ...f, numero: limpio(f.numero) })))
    ElMessage.success(r.message)
    visible.value = false
    emit('guardado')
  } catch (e) {
    error.value = Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.'
    ElMessage.error(error.value)
    if (e?.response?.status === 409) { // el pedido cambió
      visible.value = false
      emit('guardado')
    }
  } finally {
    guardando.value = false
  }
}
async function cerrar(listo) {
  if (JSON.stringify(filas.value) !== inicial.value) {
    try {
      await ElMessageBox.confirm('Lo que escribiste no se guardó.', '¿Salir sin guardar?', { confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Seguir escribiendo', type: 'warning' })
    } catch { return }
  }
  listo()
}
</script>

<template>
  <el-dialog v-model="visible" :title="pedido ? `Habitaciones · pedido ${pedido.numero}` : ''" width="min(900px, 96vw)" top="4vh" :close-on-click-modal="false" :before-close="cerrar" @open="abrir">
    <template v-if="pedido">
      <p class="text-sm"><b>{{ pedido.obra }}</b> · {{ fechaCorta(pedido.desde) }} al {{ fechaCorta(pedido.hasta) }} ({{ pedido.noches }} {{ pedido.noches === 1 ? 'noche' : 'noches' }})<template v-if="pedido.hora_salida || pedido.hora_entrada"> · sale {{ pedido.hora_salida || '—' }}, entra {{ pedido.hora_entrada || '—' }}</template></p>
      <p v-if="pedido.condiciones" class="text-sm text-gray-500">Condiciones: {{ pedido.condiciones }}</p>
      <el-alert v-if="pedido.cuadro.repetidas.length" class="!mt-2" type="error" show-icon :closable="false" :title="`Cambia el número: ya están en otro pedido las mismas noches: ${pedido.cuadro.repetidas.join(', ')}.`" data-repetidas />
      <section v-for="h in grupos" :key="h.tipo" class="mt-4" :data-grupo="h.tipo">
        <b class="text-sm text-[#002060] dark:text-blue-300">{{ h.nombre }} — te piden {{ h.cantidad }}</b>
        <div class="mt-1 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          <div v-for="(f, i) in h.filas" :key="i" class="rounded border p-2" :class="repetido(f) ? 'border-red-500' : 'border-slate-300 dark:border-gray-600'" data-habitacion>
            <el-input v-model="f.numero" maxlength="10" placeholder="Ejemplo: 101" :aria-label="`Número de habitación ${i + 1}, ${h.nombre}`" data-nh><template #prepend>N.º</template></el-input>
            <el-select v-if="h.personas.length" v-model="f.personas" multiple filterable :multiple-limit="entran(h.tipo)" class="mt-1 w-full" placeholder="Nadie todavía" :aria-label="`Quién duerme en la habitación ${i + 1}, ${h.nombre}`" data-quien>
              <el-option v-for="x in libres(h, f)" :key="x.clave" :value="x.clave" :label="x.nombre">{{ x.nombre }}<span v-if="x.dni" class="text-gray-400"> · {{ x.dni }}</span></el-option>
            </el-select>
            <div v-if="repetido(f)" class="mt-1 text-xs text-red-500">Número repetido</div>
          </div>
        </div>
        <p v-if="!h.personas.length" class="mt-1 text-xs text-gray-500">La obra todavía no te da los nombres. Ya puedes escribir los números.</p>
        <p v-else-if="sinLugar(h).length" class="mt-1 text-xs text-amber-600" data-sin-lugar>Falta ubicar a: {{ sinLugar(h).map((x) => x.nombre).join(', ') }}</p>
      </section>
      <p v-if="error" class="mt-3 text-sm text-red-500" data-error>{{ error }}</p>
    </template>
    <template #footer>
      <span v-if="faltan" class="mr-3 text-sm text-amber-600" data-faltan>{{ faltan === 1 ? 'Falta 1 número' : `Faltan ${faltan} números` }}</span>
      <el-button @click="cerrar(() => (visible = false))">Cerrar</el-button>
      <el-button type="primary" :loading="guardando" :disabled="hayRepetidos || (!escritas && !pedido?.cuadro.cuartos.length)" data-guardar @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>
