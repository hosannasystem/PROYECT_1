<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { ChatDotRound, Close, Search } from '@element-plus/icons-vue'
import ConversacionChat from '@/components/chat/ConversacionChat.vue'
import { opcionesChat, contactosChat, sinLeerChat } from '@/api/chat'

/**
 * Chat de todos los módulos: botón flotante abajo a la derecha y panel lateral
 * con las áreas (App.vue lo muestra, así no se cierra al cambiar de pantalla).
 * El logístico tiene dos pestañas: «Áreas» y «Proveedores». El proveedor habla
 * solo con Logística: entra directo a esa conversación.
 */
const props = defineProps({ actor: { type: String, required: true } })

const CADA = 12000
const CADA_CONTADOR = 20000
const LOGISTICA = 'logistica' // el punto desde el que se habla con los proveedores
const abierto = ref(false)
const puntos = ref([])
const desde = ref(null)
const contactos = ref([])
const contacto = ref(null)
const buscar = ref('')
const cargando = ref(false)
const fallo = ref(false)
let reloj = null

let vivo = true
async function empezar() {
  try {
    puntos.value = (await opcionesChat(props.actor)).puntos
    if (!vivo) return
    desde.value = puntos.value[0]?.clave ?? null
    if (desde.value) contar()
  } catch (e) {
    // Sin acceso no hay botón; si fue la conexión, prueba otra vez.
    if (vivo && !e?.response) setTimeout(() => vivo && empezar(), CADA)
  }
}
onMounted(empezar)
watch(desde, (d) => document.body.classList.toggle('con-chat', !!d))

// ── Contador rojo ──
const sinLeer = ref({ total: 0, por_punto: {} })
let relojContador = null
async function contar() {
  clearTimeout(relojContador)
  if (!document.hidden) {
    try {
      sinLeer.value = await sinLeerChat(props.actor)
    } catch {
      // Sin conexión: queda el último número y prueba otra vez.
    }
  }
  clearTimeout(relojContador)
  if (vivo) relojContador = setTimeout(contar, CADA_CONTADOR)
}
const alVolver = () => !document.hidden && desde.value && contar()
const tope = (n) => (n > 99 ? '99+' : n)

// ── Áreas o proveedores ──
const areas = computed(() => puntos.value.filter((p) => p.clave !== LOGISTICA))
const conProveedores = computed(() => puntos.value.some((p) => p.clave === LOGISTICA))
const enProveedores = computed(() => desde.value === LOGISTICA)
const sinLeerAreas = computed(() => areas.value.reduce((n, p) => n + (sinLeer.value.por_punto[p.clave] || 0), 0))
let ultimaArea = null
function pestana(proveedores) {
  if (proveedores === enProveedores.value) return
  if (proveedores) ultimaArea = desde.value
  desde.value = proveedores ? LOGISTICA : ultimaArea ?? areas.value[0].clave
}

async function cargar() {
  const d = desde.value
  try {
    const r = await contactosChat(props.actor, d)
    if (d !== desde.value) return
    contactos.value = r.contactos
    if (props.actor === 'proveedor') contacto.value = r.contactos[0] ?? null
    fallo.value = false
  } catch {
    if (d === desde.value) fallo.value = !contactos.value.length
  } finally {
    if (d === desde.value) cargando.value = false
  }
}
async function ciclo() {
  clearTimeout(reloj)
  if (!document.hidden && !contacto.value) await cargar()
  clearTimeout(reloj)
  if (abierto.value) reloj = setTimeout(ciclo, CADA)
}
watch([abierto, desde], ([si, d], [antes, dAntes]) => {
  if (d !== dAntes) {
    contactos.value = []
    contacto.value = null
    buscar.value = ''
  }
  if (si) {
    cargando.value = !contactos.value.length
    ciclo()
  } else clearTimeout(reloj)
})
function volver(ultimo) {
  // La lista ya sale al día mientras llega la del servidor.
  if (ultimo) {
    const clave = contacto.value.clave
    contactos.value = [{ ...contactos.value.find((c) => c.clave === clave), ultimo, sin_leer: 0 }, ...contactos.value.filter((c) => c.clave !== clave)]
  }
  contacto.value = null
  ciclo()
}
const esc = (e) => {
  // Si hay una ventana abierta encima, Esc es para ella.
  if (e.key === 'Escape' && abierto.value && !e.defaultPrevented && !document.querySelector('body.el-popup-parent--hidden')) abierto.value = false
}
onMounted(() => {
  window.addEventListener('keydown', esc)
  document.addEventListener('visibilitychange', alVolver)
})
onUnmounted(() => {
  vivo = false
  document.body.classList.remove('con-chat')
  clearTimeout(reloj)
  clearTimeout(relojContador)
  window.removeEventListener('keydown', esc)
  document.removeEventListener('visibilitychange', alVolver)
})

// Sin tildes ni mayúsculas, por área o por obra.
const plano = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
const encontrados = computed(() => {
  const palabras = plano(buscar.value).split(/\s+/)
  return contactos.value.filter((c) => palabras.every((p) => plano(`${c.nombre} ${c.lugar}`).includes(p)))
})
const secciones = computed(() =>
  [
    ['Conversaciones', encontrados.value.filter((c) => c.ultimo)],
    [enProveedores.value ? 'Todos los proveedores' : 'Todas las áreas', encontrados.value.filter((c) => !c.ultimo)],
  ].filter(([, filas]) => filas.length)
)
const cuando = (en) => {
  const d = new Date(en)
  return d.toDateString() === new Date().toDateString() ? d.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' }) : d.toLocaleDateString('es-PE', { day: '2-digit', month: '2-digit' })
}
</script>

<template>
  <template v-if="desde">
    <!-- Por encima de las pantallas y por debajo de las ventanas (desde 2000). -->
    <button v-show="!abierto" type="button" class="fixed bottom-4 right-4 z-[1900] h-14 w-14 rounded-full bg-[#002060] text-white shadow-lg ring-2 ring-white/70 dark:ring-gray-700 flex items-center justify-center hover:brightness-125 print:hidden" title="Chat" :aria-label="sinLeer.total ? `Abrir el chat: ${sinLeer.total} sin leer` : 'Abrir el chat'" data-boton="chat" @click="abierto = true">
      <el-icon :size="28"><ChatDotRound /></el-icon>
      <span v-if="sinLeer.total" class="absolute -top-1 -right-1 min-w-6 h-6 px-1.5 rounded-full bg-red-600 text-white text-xs font-semibold leading-6 text-center ring-2 ring-white dark:ring-gray-900" data-contador>{{ tope(sinLeer.total) }}</span>
    </button>

    <Transition enter-active-class="transition-transform duration-200" leave-active-class="transition-transform duration-200" enter-from-class="translate-x-full" leave-to-class="translate-x-full">
      <aside v-if="abierto" class="fixed inset-y-0 right-0 z-[1900] w-full sm:w-[380px] flex flex-col bg-white dark:bg-gray-900 text-gray-800 dark:text-gray-100 shadow-2xl border-l border-gray-200 dark:border-gray-800 print:hidden" aria-label="Chat" data-panel="chat">
        <header class="flex items-center justify-between bg-[#002060] text-white px-4 h-14 shrink-0">
          <h2 class="font-semibold flex items-center gap-2"><el-icon><ChatDotRound /></el-icon>{{ contacto ? 'Chat' : 'Seleccionar chat' }}</h2>
          <button type="button" class="p-2 rounded-lg hover:bg-white/15" title="Cerrar" aria-label="Cerrar el chat" data-boton="chat-cerrar" @click="abierto = false"><el-icon :size="18"><Close /></el-icon></button>
        </header>

        <ConversacionChat v-if="contacto" :key="`${desde} ${contacto.clave}`" class="flex-1" :actor="actor" :desde="desde" :contacto="contacto" :unica="actor === 'proveedor'" @volver="volver" @leido="(r) => (sinLeer = r)" />

        <template v-else>
          <div v-if="conProveedores" class="grid grid-cols-2 border-b border-gray-200 dark:border-gray-800" role="tablist">
            <button v-for="[prov, t, n] in [[false, 'Áreas', sinLeerAreas], [true, 'Proveedores', sinLeer.por_punto[LOGISTICA] || 0]]" :key="t" type="button" role="tab" :aria-selected="prov === enProveedores" class="py-2.5 text-sm font-semibold border-b-2" :class="prov === enProveedores ? 'border-[#0070c0] text-[#0070c0] dark:text-sky-400' : 'border-transparent text-gray-500'" :data-pestana="t" @click="pestana(prov)">
              {{ t }}<span v-if="n" class="ml-2 inline-block min-w-5 px-1.5 rounded-full bg-red-500 text-white text-xs leading-5">{{ tope(n) }}</span>
            </button>
          </div>
          <div v-if="actor !== 'proveedor'" class="p-3 space-y-2 border-b border-gray-200 dark:border-gray-800">
            <el-select v-if="!enProveedores && areas.length > 1" v-model="desde" class="!w-full" aria-label="Escribir como" data-campo="chat-desde">
              <template #prefix>Escribir como</template>
              <el-option v-for="p in areas" :key="p.clave" :value="p.clave" :label="`${p.nombre} · ${p.lugar}${sinLeer.por_punto[p.clave] ? ` (${sinLeer.por_punto[p.clave]} sin leer)` : ''}`" />
            </el-select>
            <el-input v-model="buscar" :prefix-icon="Search" clearable :placeholder="enProveedores ? 'Buscar proveedor por nombre o RUC' : 'Buscar por nombre de área'" data-campo="chat-buscar" />
          </div>
          <div v-loading="cargando" class="flex-1 min-h-0 overflow-y-auto" data-chat="areas">
            <p v-if="fallo" class="px-4 py-8 text-center text-sm text-red-500">No se pudo cargar la lista. Reintentando…</p>
            <p v-else-if="!cargando && !encontrados.length && actor !== 'proveedor'" class="px-4 py-8 text-center text-sm text-gray-400">{{ !enProveedores ? 'Ninguna área coincide.' : contactos.length ? 'Ningún proveedor coincide.' : 'Todavía no hay proveedores registrados.' }}</p>
            <section v-for="[titulo, filas] in secciones" :key="titulo">
              <h3 class="px-4 py-1.5 text-xs font-semibold uppercase text-gray-500 bg-gray-100 dark:bg-gray-800">{{ titulo }}</h3>
              <button v-for="c in filas" :key="c.clave" type="button" class="w-full text-left flex items-center gap-3 px-4 py-2.5 border-b border-gray-100 dark:border-gray-800 hover:bg-sky-50 dark:hover:bg-gray-800" :data-area="c.nombre" :data-clave="c.clave" @click="contacto = c">
                <div class="flex-1 min-w-0">
                  <div class="flex justify-between gap-2"><span class="font-medium truncate">{{ c.nombre }}</span><span v-if="c.ultimo" class="text-xs text-gray-400 shrink-0">{{ cuando(c.ultimo.en) }}</span></div>
                  <div class="text-xs text-gray-500 truncate">{{ c.lugar }}</div>
                  <div v-if="c.ultimo" class="text-sm truncate" :class="c.sin_leer ? 'font-semibold' : 'text-gray-500'">{{ c.ultimo.mio ? 'Tú: ' : '' }}{{ c.ultimo.texto }}</div>
                  <div v-else-if="c.personas === 0" class="text-xs text-amber-600">Nadie con acceso todavía</div>
                </div>
                <span v-if="c.sin_leer" class="min-w-5 px-1.5 rounded-full bg-red-500 text-white text-xs leading-5 text-center shrink-0" data-sin-leer>{{ tope(c.sin_leer) }}</span>
              </button>
            </section>
          </div>
        </template>
      </aside>
    </Transition>
  </template>
</template>
