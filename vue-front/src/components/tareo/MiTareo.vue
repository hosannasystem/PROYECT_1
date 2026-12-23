<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Calendar, ChatDotRound, Lock } from '@element-plus/icons-vue'
import { misMesesTareo, verMiTareo, justificarFalta, escribirJustificacion } from '@/api/miTareo'
import { colorDe, MESES, fechaDe, diaSemana, horasTexto } from '@/utils/tareo'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Mi tareo»: cada uno ve su tareo de cada mes como un calendario
 * (la letra de cada día con su color) y justifica sus faltas dentro del
 * plazo que pone Recursos Humanos. Conversación corta con RRHH hasta que
 * la acepta o la declara improcedente.
 * quien: 'trabajador' | 'empleado' (el staff ve lo mismo, con su cuenta).
 */
const props = defineProps({ quien: { type: String, default: 'trabajador' } })
const cargando = ref(true)
const lista = ref(null)
const tareoId = ref(null)
const d = ref(null)
const cargandoMes = ref(false)
const seleccion = ref(null) // fecha elegida
const texto = ref('')
const enviando = ref(false)

onMounted(async () => {
  try {
    lista.value = await misMesesTareo(props.quien)
    if (lista.value.meses.length) await abrir(lista.value.meses[0].tareo_id)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar tu tareo.'))
  } finally {
    cargando.value = false
  }
})

async function abrir(id) {
  tareoId.value = id
  cargandoMes.value = true
  seleccion.value = null
  try {
    d.value = await verMiTareo(props.quien, id)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar ese mes.'))
  } finally {
    cargandoMes.value = false
  }
}

const etiquetaMes = (m) => `${MESES[m.mes - 1]} ${m.anio} · ${m.proyecto}${lista.value.meses.filter((x) => x.anio === m.anio && x.mes === m.mes).length > 1 ? ` · ${m.regimen_texto}` : ''}`

/** Semanas del mes (lunes a domingo) con los días en su lugar. */
const semanas = computed(() => {
  if (!d.value) return []
  const celdas = []
  const vacias = (diaSemana(d.value.anio, d.value.mes, 1) + 6) % 7 // lunes = 0
  for (let i = 0; i < vacias; i++) celdas.push(null)
  for (let dia = 1; dia <= d.value.dias_mes; dia++) {
    const fecha = fechaDe(d.value.anio, d.value.mes, dia)
    celdas.push({ dia, fecha, ...(d.value.dias[fecha] || {}), futura: fecha > d.value.hoy })
  }
  while (celdas.length % 7) celdas.push(null)
  const r = []
  for (let i = 0; i < celdas.length; i += 7) r.push(celdas.slice(i, i + 7))
  return r
})
const elegido = computed(() => (seleccion.value && d.value ? { fecha: seleccion.value, ...(d.value.dias[seleccion.value] || {}) } : null))
// Quien responde: «Recursos Humanos» o, en la oficina central, «el administrador corporativo».
const enTitulo = (t) => (t || '').charAt(0).toUpperCase() + (t || '').slice(1)
const aQuien = computed(() => `a ${d.value?.responde || ''}`.replace(/^a el /, 'al '))
const fechaLarga = (f) => new Date(`${f}T12:00:00`).toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long' })
const fechaCorta = (f) => f.split('-').reverse().join('/')
const hora = (iso) => new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' })
const TIPO = { abierta: 'warning', aceptada: 'success', improcedente: 'danger' }

function elegir(c) {
  if (!c || !c.abreviatura) return
  seleccion.value = c.fecha
  texto.value = ''
}

async function enviar() {
  if (!texto.value.trim()) return ElMessage.warning('Escribe tu mensaje.')
  enviando.value = true
  try {
    const j = elegido.value.justificacion
    const r = j ? await escribirJustificacion(props.quien, j.id, texto.value) : await justificarFalta(props.quien, tareoId.value, elegido.value.fecha, texto.value)
    d.value = r
    texto.value = ''
    ElMessage.success(r.message)
    lista.value = await misMesesTareo(props.quien)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo enviar.'))
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 sm:p-7" v-loading="cargando">
    <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
      <el-icon :size="20"><Calendar /></el-icon>
      <h1 class="text-lg font-semibold">Mi tareo</h1>
    </div>
    <p class="text-sm text-gray-500 mb-4">Tu asistencia de cada mes. Si tienes una <b>falta</b>, pulsa el día para justificarla: tienes <b>{{ lista?.plazo ?? 3 }} días hábiles</b> (lunes a sábado, sin feriados).</p>

    <template v-if="lista">
      <el-empty v-if="!lista.meses.length" description="Todavía no apareces en ningún tareo." :image-size="70" data-sin-tareo />
      <template v-else>
        <el-alert v-if="lista.por_responder" type="warning" :closable="false" show-icon class="!mb-3" data-aviso-responder
          :title="`Te escribieron en ${lista.por_responder} justificación(es): revisa los días marcados con un globo.`" />
        <el-select :model-value="tareoId" class="w-full mb-4" data-campo="mes" @update:model-value="abrir">
          <el-option v-for="m in lista.meses" :key="m.tareo_id" :value="m.tareo_id" :label="etiquetaMes(m)" />
        </el-select>

        <div v-if="d" v-loading="cargandoMes">
          <div class="flex flex-wrap items-center gap-2 text-sm mb-3">
            <span class="font-semibold" data-titulo-mi-tareo>{{ d.trabajador.codigo }} · {{ d.trabajador.nombre_completo }}</span>
            <el-tag size="small" type="info">{{ d.estado_texto }}</el-tag>
          </div>

          <!-- Calendario -->
          <div class="grid grid-cols-7 gap-1 text-center text-xs max-w-md" data-calendario>
            <div v-for="(s, i) in ['L', 'M', 'M', 'J', 'V', 'S', 'D']" :key="i" class="font-semibold text-gray-500 py-1">{{ s }}</div>
            <template v-for="(semana, i) in semanas" :key="i">
              <button v-for="(c, k) in semana" :key="k" type="button" class="dia-cal"
                :class="{ vacia: !c, futura: c?.futura, elegido: c && c.fecha === seleccion, pulsable: c?.abreviatura }"
                :style="c?.abreviatura ? colorDe(c.abreviatura) : null" :disabled="!c?.abreviatura"
                :data-dia-cal="c?.dia" @click="elegir(c)">
                <template v-if="c">
                  <span class="num">{{ c.dia }}</span>
                  <span class="letra">{{ c.abreviatura || '' }}</span>
                  <el-icon v-if="c.bloqueado" class="marca"><Lock /></el-icon>
                  <el-icon v-else-if="c.justificacion" class="marca"><ChatDotRound /></el-icon>
                  <span v-else-if="c.puede_justificar" class="punto" />
                </template>
              </button>
            </template>
          </div>
          <p class="text-xs text-gray-500 mt-2">El punto rojo: falta que aún puedes justificar. El globo: tiene una justificación.</p>

          <!-- Día elegido -->
          <div v-if="elegido" class="rounded-xl ring-1 ring-gray-200/70 dark:ring-gray-800 p-4 mt-4 space-y-3" data-detalle-dia>
            <div class="flex items-center gap-2">
              <span class="inline-block px-2 py-0.5 rounded font-bold border border-gray-300" :style="colorDe(elegido.abreviatura)">{{ elegido.abreviatura }}</span>
              <span class="font-semibold first-letter:uppercase">{{ fechaLarga(elegido.fecha) }}</span>
            </div>
            <div class="text-sm text-gray-600 dark:text-gray-300">{{ elegido.descripcion }} · {{ horasTexto(elegido.horas) }} h<span v-if="elegido.motivo"> · Motivo: {{ elegido.motivo }}</span></div>

            <template v-if="elegido.justificacion">
              <div class="flex items-center gap-2 text-sm">Justificación: <el-tag :type="TIPO[elegido.justificacion.estado]" size="small" data-estado-justificacion>{{ elegido.justificacion.estado_texto }}</el-tag></div>
              <ul class="space-y-2" data-conversacion>
                <li v-for="(m, i) in elegido.justificacion.mensajes" :key="i" class="rounded-lg p-2 text-sm"
                  :class="m.autor === 'trabajador' ? 'bg-indigo-50 dark:bg-indigo-900/30 ml-6' : 'bg-gray-100 dark:bg-gray-800 mr-6'">
                  <div class="text-xs text-gray-500">{{ m.autor === 'trabajador' ? 'Tú' : `${enTitulo(d.responde)} (${m.autor_nombre || ''})` }} · {{ hora(m.en) }}</div>
                  <div class="whitespace-pre-line">{{ m.texto }}</div>
                </li>
              </ul>
              <p v-if="elegido.justificacion.estado === 'aceptada'" class="text-sm text-green-700">{{ enTitulo(d.responde) }} aceptó tu justificación.</p>
              <p v-else-if="elegido.justificacion.estado === 'improcedente'" class="text-sm text-red-600">{{ enTitulo(d.responde) }} la declaró improcedente: la falta queda.</p>
            </template>
            <p v-else-if="elegido.falta && !elegido.puede_justificar" class="text-sm text-gray-500" data-fuera-plazo>
              El plazo para justificar esta falta venció el {{ fechaCorta(elegido.limite) }}.
            </p>

            <template v-if="elegido.puede_justificar || elegido.justificacion?.puede_escribir">
              <div v-if="elegido.puede_justificar" class="text-sm">Puedes justificarla hasta el <b>{{ fechaCorta(elegido.limite) }}</b>. Cuéntale {{ aQuien }} qué pasó:</div>
              <el-input v-model="texto" type="textarea" :rows="3" maxlength="1000" show-word-limit data-campo="texto-justificacion"
                :placeholder="elegido.justificacion ? `Responde ${aQuien}…` : 'Por ejemplo: estuve en el centro de salud, tengo el certificado.'" />
              <el-button type="primary" class="w-full" :loading="enviando" data-boton="enviar-justificacion" @click="enviar">
                {{ elegido.justificacion ? 'Enviar respuesta' : 'Enviar justificación' }}
              </el-button>
            </template>
          </div>

          <!-- Resumen -->
          <div class="mt-5" data-resumen-mi-tareo>
            <div class="flex flex-wrap gap-2 text-xs">
              <span v-for="c in d.conteo" :key="c.abreviatura" class="flex items-center gap-1 rounded-full ring-1 ring-gray-200 dark:ring-gray-700 px-2 py-1" :data-conteo-mio="c.abreviatura">
                <span class="inline-block px-1 rounded font-bold" :style="colorDe(c.abreviatura)">{{ c.abreviatura }}</span>{{ c.descripcion }}: <b>{{ c.dias }}</b>
              </span>
            </div>
            <div class="text-sm mt-3">Horas del mes: <b data-horas-mias>{{ horasTexto(d.horas_trabajadas) }}</b> de {{ horasTexto(d.horas_proyectadas) }}</div>
          </div>
        </div>
      </template>
    </template>
  </div>
</template>

<style scoped>
.dia-cal { position: relative; aspect-ratio: 1 / 1; border-radius: 8px; border: 1px solid #e5e7eb; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #fff; }
.dia-cal.vacia { border: none; background: transparent; }
.dia-cal.futura { background: #f9fafb; color: #9ca3af; }
.dia-cal.pulsable { cursor: pointer; }
.dia-cal.elegido { outline: 3px solid #4f46e5; outline-offset: 1px; }
.dia-cal .num { position: absolute; top: 2px; left: 4px; font-size: 9px; opacity: 0.75; }
.dia-cal .letra { font-weight: 700; font-size: 13px; }
.dia-cal .marca { position: absolute; bottom: 2px; right: 2px; font-size: 11px; }
.dia-cal .punto { position: absolute; bottom: 4px; right: 4px; width: 7px; height: 7px; border-radius: 9999px; background: #dc2626; box-shadow: 0 0 0 1.5px #fff; }
</style>
