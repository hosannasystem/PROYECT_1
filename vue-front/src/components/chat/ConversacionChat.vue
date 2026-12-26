<script setup>
import { ref, computed, nextTick, onMounted, onUnmounted } from 'vue'
import { ElMessage } from 'element-plus'
import { ArrowLeft, Promotion } from '@element-plus/icons-vue'
import { conversacionChat, escribirChat, leidoChat } from '@/api/chat'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * Una conversación: lo de mi área en verde, a la derecha; lo de la otra parte
 * en naranja, a la izquierda. Pide lo nuevo cada pocos segundos mientras está
 * a la vista. (Se monta una por conversación: con :key.)
 */
const props = defineProps({
  actor: { type: String, required: true },
  desde: { type: String, required: true },
  contacto: { type: Object, required: true },
  unica: { type: Boolean, default: false }, // sin lista a la cual volver (el proveedor)
})
const emit = defineEmits(['volver', 'leido']) // volver(último mensaje), leido(sin leer que quedan)

const CADA = 4000
const MAX = 2000
const mensajes = ref([])
const puedeEscribir = ref(props.contacto.puede_escribir)
const hayAnteriores = ref(false)
const cargando = ref(true)
const cargandoAntes = ref(false)
const fallo = ref(false)
const texto = ref('')
const enviando = ref(false)
const caja = ref(null)
const campo = ref(null)
let vivo = true
let reloj = null
let pidiendo = null // un pedido de nuevos a la vez

const alFinal = () => !caja.value || caja.value.scrollHeight - caja.value.scrollTop - caja.value.clientHeight < 80
async function bajar() {
  await nextTick()
  if (caja.value) caja.value.scrollTop = caja.value.scrollHeight
}

async function marcarLeido() {
  const ajeno = mensajes.value.findLast((m) => !m.mio)
  if (!ajeno || ajeno.id <= leidoHasta) return
  leidoHasta = ajeno.id
  try {
    emit('leido', await leidoChat(props.actor, props.desde, props.contacto.clave, ajeno.id))
  } catch {
    leidoHasta = 0 // lo intenta otra vez con el siguiente pedido
  }
}
let leidoHasta = 0

async function pedirNuevos() {
  const ultimo = mensajes.value.at(-1)?.id
  const r = await conversacionChat(props.actor, props.desde, props.contacto.clave, ultimo ? { despues: ultimo } : {})
  if (!vivo) return
  const abajo = alFinal()
  if (!ultimo) hayAnteriores.value = r.hay_mas
  puedeEscribir.value = r.puede_escribir
  fallo.value = false
  if (r.mensajes.length) {
    mensajes.value.push(...r.mensajes)
    if (abajo || !ultimo || r.mensajes.some((m) => m.yo)) await bajar()
  }
  if (ultimo && r.hay_mas) await pedirNuevos()
  else marcarLeido()
}
const nuevos = () => (pidiendo ??= pedirNuevos().finally(() => (pidiendo = null)))

async function ciclo() {
  if (!document.hidden) {
    try {
      await nuevos()
    } catch {
      if (!mensajes.value.length) fallo.value = true // si ya hay mensajes, insiste en silencio
    }
  }
  cargando.value = false
  if (vivo) reloj = setTimeout(ciclo, CADA)
}
onMounted(async () => {
  await ciclo()
  if (vivo && window.matchMedia('(min-width: 768px)').matches) campo.value?.focus()
})
onUnmounted(() => {
  vivo = false
  clearTimeout(reloj)
})

async function verAnteriores() {
  cargandoAntes.value = true
  try {
    const r = await conversacionChat(props.actor, props.desde, props.contacto.clave, { antes: mensajes.value[0].id })
    if (!vivo) return
    const alto = caja.value.scrollHeight - caja.value.scrollTop
    mensajes.value.unshift(...r.mensajes)
    hayAnteriores.value = r.hay_mas
    await nextTick()
    caja.value.scrollTop = caja.value.scrollHeight - alto // sigue viendo lo mismo
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los mensajes anteriores.'))
  } finally {
    cargandoAntes.value = false
  }
}

async function enviar() {
  const t = texto.value.trim()
  if (!t || enviando.value) return
  enviando.value = true
  try {
    await escribirChat(props.actor, props.desde, props.contacto.clave, t)
    texto.value = ''
    // Un pedido que ya iba en camino puede no traerlo: después, otro.
    await pidiendo?.catch(() => {})
    await nuevos().catch(() => {})
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo enviar. Revisa tu conexión y vuelve a intentar.'))
  } finally {
    enviando.value = false
    await nextTick()
    campo.value?.focus()
  }
}
function tecla(e) {
  // Enter envía; Mayús + Enter baja de línea.
  if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
    e.preventDefault()
    enviar()
  }
}

const dia = (en) => new Date(en).toLocaleDateString('es-PE', { day: '2-digit', month: '2-digit', year: 'numeric' })
const hora = (en) => new Date(en).toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' })
const nombreDia = (d) => (d === dia(Date.now()) ? 'Hoy' : d === dia(Date.now() - 864e5) ? 'Ayer' : d)
// El día va antes de su primer mensaje; el nombre, cuando cambia quién escribe.
const filas = computed(() =>
  mensajes.value.map((m, i) => {
    const antes = mensajes.value[i - 1]
    const nuevoDia = !antes || dia(antes.en) !== dia(m.en)
    return { ...m, dia: nuevoDia ? nombreDia(dia(m.en)) : null, conNombre: !m.yo && (nuevoDia || antes.autor !== m.autor || antes.mio !== m.mio) }
  })
)
</script>

<template>
  <div class="flex flex-col h-full min-h-0" data-chat="conversacion">
    <div class="flex items-center gap-2 px-3 py-2 border-b border-gray-200 dark:border-gray-800">
      <button v-if="!unica" type="button" class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800" title="Volver a la lista" aria-label="Volver a la lista" data-boton="chat-volver" @click="emit('volver', mensajes.at(-1))"><el-icon><ArrowLeft /></el-icon></button>
      <div class="min-w-0">
        <div class="font-semibold truncate" data-chat-con>{{ contacto.nombre }}</div>
        <div class="text-xs text-gray-500 truncate">{{ contacto.lugar }}</div>
      </div>
    </div>

    <div ref="caja" v-loading="cargando" class="flex-1 min-h-0 overflow-y-auto px-3 py-3 space-y-1.5 bg-gray-50 dark:bg-gray-950" aria-live="polite" data-chat-mensajes>
      <div v-if="hayAnteriores" class="text-center"><el-button size="small" round :loading="cargandoAntes" data-boton="chat-anteriores" @click="verAnteriores">Ver mensajes anteriores</el-button></div>
      <p v-if="fallo" class="text-center text-sm text-red-500 py-8" data-chat-fallo>No se pudo cargar la conversación. Reintentando…</p>
      <p v-else-if="!cargando && !mensajes.length" class="text-center text-sm text-gray-400 py-8">Todavía no hay mensajes. Escribe el primero.</p>
      <template v-for="m in filas" :key="m.id">
        <div v-if="m.dia" class="text-center py-1"><span class="text-xs text-gray-500 bg-gray-200/70 dark:bg-gray-800 rounded-full px-3 py-0.5">{{ m.dia }}</span></div>
        <div class="flex" :class="m.mio ? 'justify-end' : 'justify-start'">
          <div class="max-w-[82%] rounded-2xl px-3 py-1.5 text-sm text-gray-900" :class="m.mio ? 'bg-[#86e08e] rounded-br-sm' : 'bg-[#f4b183] rounded-bl-sm'" :data-mensaje="m.mio ? 'mio' : 'otro'">
            <div v-if="m.conNombre" class="text-xs font-semibold opacity-80" data-autor>{{ m.autor }}</div>
            <div class="whitespace-pre-wrap [overflow-wrap:anywhere]">{{ m.texto }}</div>
            <div class="text-[10px] text-right opacity-70">{{ hora(m.en) }}</div>
          </div>
        </div>
      </template>
    </div>

    <form v-if="puedeEscribir" class="border-t border-gray-200 dark:border-gray-800 p-2 flex items-end gap-2" @submit.prevent="enviar">
      <textarea ref="campo" v-model="texto" rows="2" :maxlength="MAX" placeholder="Escribe un mensaje" aria-label="Escribe un mensaje" class="flex-1 resize-none rounded-xl border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-base md:text-sm outline-none focus:border-[#0070c0]" data-campo="chat-texto" @keydown="tecla" />
      <el-button type="success" circle size="large" native-type="submit" :icon="Promotion" :loading="enviando" :disabled="!texto.trim()" title="Enviar" aria-label="Enviar" data-boton="chat-enviar" />
    </form>
    <p v-else-if="!cargando" class="border-t border-gray-200 dark:border-gray-800 p-3 text-center text-sm text-gray-500" data-chat-cerrado>Está inactivo: solo puedes leer lo conversado.</p>
    <p v-if="texto.length > MAX - 200" class="px-3 pb-2 text-xs text-gray-500 text-right">{{ texto.length }} de {{ MAX }}</p>
  </div>
</template>
