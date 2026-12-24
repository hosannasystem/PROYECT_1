<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import FechaHora from '@/components/estado/FechaHora.vue'
import { verMiEstado, anotarParada, terminarParada, marcarVariosDias } from '@/api/miEstado'
import { useAuthStore } from '@/stores/AuthStore'
import { tiempo, diasTexto, fechaHora } from '@/utils/estadoPersonal'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Cambiar mi estado personal» (hoja modelo), para operadores de maquinaria
 * pesada y conductores de equipo liviano. Por defecto figura TRABAJANDO. Si
 * se queda parado elige el estado, ESCRIBE la hora en que empezó (puede
 * anotarlo después: a veces no hay internet) y el motivo; al volver, pone la
 * hora de fin. El sistema calcula los minutos y los días.
 */
const authStore = useAuthStore()
const cargando = ref(true)
const guardando = ref(false)
const d = ref(null)
const errores = ref({})
const err = (k) => errores.value[k]?.[0] || ''

// ── Anotar una parada ──
const vacio = () => ({ estado: null, inicio: `${d.value?.ahora.slice(0, 10) || ''} `, yaTermino: false, fin: `${d.value?.ahora.slice(0, 10) || ''} `, varios: false, motivo: '' })
const form = ref(vacio())
const opciones = computed(() => (d.value?.leyenda || []).filter((l) => !l.trabajando))
const hoy = computed(() => d.value?.ahora.slice(0, 10))
const paradas = computed(() => (d.value?.paradas || []).filter((p) => !p.abierta))

// ── Terminar (la abierta, o una que cerró el sistema) ──
const fin = ref('')
const corrige = ref(null) // id de la que se cerró sola y él corrige
const finReal = ref('')

function aplicar(r) {
  d.value = r
  form.value = vacio()
  fin.value = `${hoy.value} `
  corrige.value = null
  errores.value = {}
}

onMounted(async () => {
  try {
    aplicar(await verMiEstado())
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar tu estado.'))
  } finally {
    cargando.value = false
  }
})

async function enviar(peticion) {
  if (guardando.value) return
  guardando.value = true
  errores.value = {}
  try {
    const r = await peticion()
    aplicar(r)
    ElMessage.success(r.message)
    authStore.fetchUser().catch(() => {}) // el aviso del Inicio
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(e?.response ? errorDe(e, 'No se pudo guardar.') : 'No hay internet: no se guardó. Apunta la hora y vuelve a intentarlo cuando tengas señal.')
  } finally {
    guardando.value = false
  }
}

const guardar = () => enviar(() => anotarParada({
  rrhh_leyenda_estado_id: form.value.estado, inicio: form.value.inicio.trim(), motivo: form.value.motivo,
  // «-» a propósito: si dijo que ya terminó y no puso la hora, el sistema debe avisarle.
  fin: form.value.yaTermino ? form.value.fin.trim() || '-' : null, varios_dias: !form.value.yaTermino && form.value.varios,
}))
const terminar = () => enviar(() => terminarParada(d.value.actual.id, fin.value.trim()))
const corregirFin = (p) => enviar(() => terminarParada(p.id, finReal.value.trim()))
const cambiarVarios = (v) => enviar(() => marcarVariosDias(d.value.actual.id, v))
function abrirCorreccion(p) {
  errores.value = {}
  corrige.value = p.id
  finReal.value = `${p.fin.slice(0, 10)} `
}
const TARJETA = 'bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6'
</script>

<template>
  <TrabajadorLayout>
    <div v-loading="cargando" class="space-y-4 min-h-40" data-mi-estado>
      <template v-if="d">
        <!-- Estado actual -->
        <div class="rounded-2xl p-5 text-white" :class="d.actual ? 'bg-red-600' : 'bg-green-600'" data-actual>
          <div class="text-xs text-white/80">Mi estado ahora</div>
          <div class="flex items-center gap-3 mt-1">
            <span class="text-2xl font-bold rounded-lg bg-white/20 px-3 py-1">{{ d.actual ? d.actual.estado.codigo : d.trabajando?.codigo }}</span>
            <span class="text-xl font-semibold">{{ d.actual ? d.actual.estado.nombre : d.trabajando?.nombre }}</span>
          </div>
          <div v-if="d.actual" class="text-sm mt-2">
            Desde el {{ fechaHora(d.actual.inicio) }} · {{ d.actual.motivo }}
            <div data-lleva>Llevas {{ tiempo(d.actual.minutos) }}<span v-if="d.actual.dias > 1"> · {{ diasTexto(d.actual.dias) }}</span></div>
          </div>
        </div>

        <el-alert v-if="!d.operador && !d.actual" type="info" :closable="false" show-icon data-no-operador>
          Esta opción es para operadores de maquinaria pesada y conductores de equipo liviano. Si eres uno, pide a Recursos Humanos que te marque en su lista.
        </el-alert>

        <!-- Parado: volver a trabajar -->
        <form v-if="d.actual" :class="TARJETA" class="space-y-4" data-form="terminar" @submit.prevent="terminar">
          <h2 class="font-semibold">¿Ya volviste a trabajar?</h2>
          <FechaHora v-model="fin" etiqueta="FIN (cuándo terminó)" :error="err('fin') || err('inicio')" :min="d.actual.inicio.slice(0, 10)" :max="hoy" data-campo="fin" />
          <el-button native-type="submit" type="success" size="large" class="!w-full" :loading="guardando" data-boton="terminar">Ya estoy trabajando</el-button>
          <el-checkbox :model-value="d.actual.varios_dias" :disabled="guardando" class="!h-auto !whitespace-normal" data-campo="varios-actual" @change="cambiarVarios">Voy a estar parado varios días</el-checkbox>
          <p class="text-xs text-gray-500 !mt-1">Si no lo marcas y te olvidas de terminar, se cierra sola a la hora de salida de tu turno.</p>
        </form>

        <!-- Trabajando: anotar una parada -->
        <form v-else-if="d.operador" :class="TARJETA" class="space-y-4" data-form="anotar" @submit.prevent="guardar">
          <div>
            <h2 class="font-semibold">Cambiar mi estado personal</h2>
            <p class="text-xs text-gray-500">Si estás parado, o lo estuviste y no tenías internet, anótalo aquí.</p>
          </div>
          <div>
            <div class="text-sm font-semibold mb-1">¿Qué te pasó?</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <button v-for="l in opciones" :key="l.id" type="button" class="flex items-center gap-3 rounded-lg border-2 px-3 py-2.5 text-left" :aria-pressed="form.estado === l.id"
                :class="form.estado === l.id ? 'border-red-600 bg-red-50 dark:bg-red-950/40' : 'border-gray-200 dark:border-gray-700'" :data-estado="l.codigo" @click="form.estado = l.id">
                <b class="min-w-10 text-center text-red-600">{{ l.codigo }}</b><span class="text-sm">{{ l.nombre }}</span>
              </button>
            </div>
            <div v-if="err('rrhh_leyenda_estado_id')" class="text-xs text-red-500 mt-1" data-error>{{ err('rrhh_leyenda_estado_id') }}</div>
          </div>
          <FechaHora v-model="form.inicio" etiqueta="INICIA (cuándo empezó)" :error="err('inicio')" :min="d.desde" :max="hoy" data-campo="inicio" />
          <div>
            <div class="text-sm font-semibold mb-1">¿Ya terminó?</div>
            <el-radio-group v-model="form.yaTermino" data-campo="ya-termino">
              <el-radio-button :value="false">No, sigo parado</el-radio-button>
              <el-radio-button :value="true">Sí, ya terminó</el-radio-button>
            </el-radio-group>
          </div>
          <FechaHora v-if="form.yaTermino" v-model="form.fin" etiqueta="FIN (cuándo terminó)" :error="err('fin')" :min="d.desde" :max="hoy" data-campo="fin" />
          <div v-else>
            <el-checkbox v-model="form.varios" class="!h-auto !whitespace-normal" data-campo="varios">Voy a estar parado varios días</el-checkbox>
            <p class="text-xs text-gray-500 mt-1">Si no lo marcas y te olvidas de terminar, se cierra sola a la hora de salida de tu turno.</p>
          </div>
          <div>
            <div class="text-sm font-semibold mb-1">Motivo</div>
            <el-input v-model="form.motivo" type="textarea" :rows="2" maxlength="300" placeholder="Ejemplo: no hay carro" data-campo="motivo" />
            <div v-if="err('motivo')" class="text-xs text-red-500 mt-1" data-error>{{ err('motivo') }}</div>
          </div>
          <el-button native-type="submit" type="primary" size="large" class="!w-full" :loading="guardando" data-boton="guardar">Guardar</el-button>
        </form>

        <!-- Leyenda -->
        <div :class="TARJETA" data-leyenda>
          <h2 class="font-semibold mb-2">Leyenda de estado</h2>
          <div v-for="l in d.leyenda" :key="l.id" class="flex gap-3 py-1.5 text-sm border-b last:border-0 border-gray-100 dark:border-gray-800">
            <b class="w-14" :class="l.trabajando ? 'text-green-600' : 'text-red-600'">{{ l.codigo }}</b><span>{{ l.nombre }}</span>
          </div>
        </div>

        <!-- Lo anotado -->
        <div :class="TARJETA" data-paradas>
          <h2 class="font-semibold">Mis paradas</h2>
          <p class="text-xs text-gray-500 mb-2">Los últimos {{ d.dias_atras }} días. Si algo está mal, avisa a Recursos Humanos.</p>
          <p v-if="!paradas.length" class="text-sm text-gray-500">No tienes paradas anotadas.</p>
          <div v-for="p in paradas" :key="p.id" class="py-3 border-t border-gray-100 dark:border-gray-800 text-sm" :class="{ 'text-gray-400': p.anulado_en }" :data-parada="p.id">
            <div class="flex justify-between gap-3">
              <div :class="{ 'line-through': p.anulado_en }"><b>{{ p.estado.codigo }}</b> {{ p.estado.nombre }}</div>
              <div class="text-right font-semibold shrink-0" data-total>{{ tiempo(p.minutos) }}<div class="text-xs font-normal text-gray-500">{{ diasTexto(p.dias) }}</div></div>
            </div>
            <div class="text-gray-500 text-xs">Inicia {{ fechaHora(p.inicio) }}<br />Fin {{ fechaHora(p.fin) }}</div>
            <div class="break-words">{{ p.motivo }}</div>
            <el-tag v-if="p.anulado_en" type="info" size="small">Anulada por Recursos Humanos</el-tag>
            <el-tag v-else-if="p.corregido_nombre" type="info" size="small">Corregida por Recursos Humanos</el-tag>
            <div v-if="p.cerrado_por_sistema && !p.anulado_en" class="mt-2 rounded-lg bg-amber-50 dark:bg-amber-950/40 p-3 space-y-2" data-cerrada-sola>
              <div class="text-amber-700 dark:text-amber-300">Te olvidaste de terminarla: se cerró sola a la salida de tu turno.</div>
              <el-button v-if="corrige !== p.id" size="small" type="warning" data-boton="hora-real" @click="abrirCorreccion(p)">Poner la hora real</el-button>
              <form v-else class="space-y-2" @submit.prevent="corregirFin(p)">
                <FechaHora v-model="finReal" etiqueta="FIN (cuándo terminó)" :error="err('fin') || err('inicio')" :min="p.inicio.slice(0, 10)" :max="hoy" data-campo="fin-real" />
                <el-button native-type="submit" type="success" :loading="guardando" data-boton="guardar-real">Guardar</el-button>
                <el-button :disabled="guardando" @click="corrige = null">Cancelar</el-button>
              </form>
            </div>
          </div>
        </div>
      </template>
    </div>
  </TrabajadorLayout>
</template>
