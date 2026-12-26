<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ChatLineSquare, Document, Checked, Suitcase, Van, SwitchFilled, Memo, VideoPause, Tools } from '@element-plus/icons-vue'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { misHerramientas } from '@/api/misHerramientas'
import { fechaHora } from '@/utils/estadoPersonal'

/**
 * Inicio del trabajador. Saluda, muestra sus datos y lleva a «Mi ficha» (donde
 * llena su ficha y descarga sus formatos en PDF), a los mensajes de RRHH y a
 * sus herramientas, con un aviso si tiene algo vencido. Al operador o
 * conductor le muestra además su estado (trabajando o parado).
 */
const authStore = useAuthStore()
const router = useRouter()
const t = computed(() => authStore.trabajador)

const herramientas = ref(null) // resumen; si no se puede leer, no hay aviso
const num = (n) => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 3 })

// Al abrir, se actualizan sus datos (por si RRHH cambió los mensajes).
onMounted(async () => {
  try {
    await authStore.fetchUser()
    if (authStore.trabajador?.debe_aceptar_mensajes) router.replace({ name: 'trabajador-mensajes' })
    else herramientas.value = (await misHerramientas('trabajador')).resumen
  } catch {
    /* sin conexión: se queda con lo que tenía */
  }
})
</script>

<template>
  <TrabajadorLayout>
    <div class="space-y-4">
      <div class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 sm:p-7">
        <h1 class="text-xl font-semibold text-brand-primary dark:text-white" data-texto="saludo">¡Hola, {{ t?.nombres }}!</h1>
        <p class="text-sm text-gray-500 mt-1">Bienvenido al sistema de {{ t?.empresa?.razon_social }}.</p>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 mt-5 text-sm">
          <div><dt class="text-gray-500 text-xs">Apellidos y nombres</dt><dd class="font-medium">{{ t?.nombre_completo }}</dd></div>
          <div><dt class="text-gray-500 text-xs">DNI</dt><dd class="font-medium">{{ t?.numero_documento }}</dd></div>
          <div v-if="t?.proyecto"><dt class="text-gray-500 text-xs">Proyecto</dt><dd class="font-medium">{{ t.proyecto.codigo }} — {{ t.proyecto.nombre }}</dd></div>
          <div><dt class="text-gray-500 text-xs">Celular</dt><dd class="font-medium">{{ t?.celular || '—' }}</dd></div>
        </dl>
      </div>

      <router-link v-if="herramientas?.vencidas" to="/trabajador/mis-herramientas" class="block rounded-2xl border border-red-300 bg-red-50 dark:bg-red-950/40 dark:border-red-800 p-4 text-sm text-red-700 dark:text-red-300" data-aviso="herramientas-vencidas">
        <b>{{ herramientas.vencidas === 1 ? 'Tienes 1 herramienta vencida.' : `Tienes ${herramientas.vencidas} herramientas vencidas.` }}</b> Ya pasó la fecha de devolución: pulsa aquí para ver el detalle.
      </router-link>

      <router-link v-if="t?.parado" to="/trabajador/mi-estado" class="block rounded-2xl border border-red-300 bg-red-50 dark:bg-red-950/40 dark:border-red-800 p-4 text-sm text-red-700 dark:text-red-300" data-aviso="parado">
        <b>Figuras «{{ t.parado.nombre }}»</b> desde el {{ fechaHora(t.parado.inicio) }}. Si ya volviste a trabajar, pulsa aquí y pon la hora.
      </router-link>

      <router-link v-if="t?.equipos_por_recibir" to="/trabajador/mis-equipos" class="block rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-4 text-sm text-amber-800 dark:text-amber-300" data-aviso="equipo-por-recibir">
        <b>{{ t.equipos_por_recibir === 1 ? 'Tienes 1 equipo por recibir.' : `Tienes ${t.equipos_por_recibir} equipos por recibir.` }}</b> Pulsa aquí para revisar sus accesorios y recibirlo.
      </router-link>

      <router-link v-if="t?.partes_observados" to="/trabajador/partes-diarios" class="block rounded-2xl border border-red-300 bg-red-50 dark:bg-red-950/40 dark:border-red-800 p-4 text-sm text-red-700 dark:text-red-300" data-aviso="partes-observados">
        <b>{{ t.partes_observados === 1 ? 'Te devolvieron 1 parte diario para corregir.' : `Te devolvieron ${t.partes_observados} partes diarios para corregir.` }}</b> Pulsa aquí para ver el motivo.
      </router-link>

      <router-link v-if="t?.partes_por_aceptar" to="/trabajador/partes-diarios" class="block rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-4 text-sm text-amber-800 dark:text-amber-300" data-aviso="partes-por-aceptar">
        <b>{{ t.partes_por_aceptar === 1 ? 'Tienes 1 parte diario por aceptar.' : `Tienes ${t.partes_por_aceptar} partes diarios por aceptar.` }}</b> El controlador lo llenó por ti: pulsa aquí para revisarlo.
      </router-link>

      <router-link v-if="t?.partes_sin_terminar" to="/trabajador/partes-diarios" class="block rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-4 text-sm text-amber-800 dark:text-amber-300" data-aviso="partes-sin-terminar">
        <b>{{ t.partes_sin_terminar === 1 ? 'Dejaste 1 parte diario sin terminar.' : `Dejaste ${t.partes_sin_terminar} partes diarios sin terminar.` }}</b> Pulsa aquí para completarlo.
      </router-link>

      <router-link v-if="t?.mantenimientos_por_hacer" to="/trabajador/mantenimiento" class="block rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-4 text-sm text-amber-800 dark:text-amber-300" data-aviso="mantenimientos">
        <b>{{ t.mantenimientos_por_hacer === 1 ? 'A tu equipo le toca 1 mantenimiento.' : `A tu equipo le tocan ${t.mantenimientos_por_hacer} mantenimientos.` }}</b> Pulsa aquí para ver cuál y avisa al área de equipos.
      </router-link>

      <router-link v-if="t?.paradas_observadas" to="/trabajador/paradas-equipo" class="block rounded-2xl border border-red-300 bg-red-50 dark:bg-red-950/40 dark:border-red-800 p-4 text-sm text-red-700 dark:text-red-300" data-aviso="paradas-observadas">
        <b>{{ t.paradas_observadas === 1 ? 'Te devolvieron 1 hoja de parada para corregir.' : `Te devolvieron ${t.paradas_observadas} hojas de parada para corregir.` }}</b> Pulsa aquí para ver el motivo.
      </router-link>

      <router-link v-if="t?.paradas_por_aceptar" to="/trabajador/paradas-equipo" class="block rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-4 text-sm text-amber-800 dark:text-amber-300" data-aviso="paradas-por-aceptar">
        <b>{{ t.paradas_por_aceptar === 1 ? 'Tienes 1 hoja de parada por aceptar.' : `Tienes ${t.paradas_por_aceptar} hojas de parada por aceptar.` }}</b> El controlador la llenó por ti: pulsa aquí para revisarla.
      </router-link>

      <router-link v-if="t?.paradas_sin_terminar" to="/trabajador/paradas-equipo" class="block rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-4 text-sm text-amber-800 dark:text-amber-300" data-aviso="paradas-sin-terminar">
        <b>{{ t.paradas_sin_terminar === 1 ? 'Tienes 1 hoja de parada sin terminar.' : `Tienes ${t.paradas_sin_terminar} hojas de parada sin terminar.` }}</b> Complétala cuando el equipo vuelva a trabajar.
      </router-link>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <router-link v-if="t?.usa_partes" to="/trabajador/partes-diarios" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40" data-tarjeta="partes-diarios">
          <el-icon :size="24" class="text-brand-primary"><Memo /></el-icon>
          <div>
            <div class="font-medium">Partes diarios</div>
            <div class="text-xs text-gray-500">Anota el horómetro o kilometraje, el combustible y el trabajo de tu turno.</div>
          </div>
        </router-link>
        <router-link v-if="t?.usa_paradas" to="/trabajador/paradas-equipo" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40" data-tarjeta="paradas-equipo">
          <el-icon :size="24" class="text-brand-primary"><VideoPause /></el-icon>
          <div>
            <div class="font-medium">Paradas de equipo</div>
            <div class="text-xs text-gray-500">Si tu equipo se para, llena aquí su hoja de parada.</div>
          </div>
        </router-link>
        <router-link v-if="t?.usa_equipos" to="/trabajador/mantenimiento" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40" data-tarjeta="mantenimiento">
          <el-icon :size="24" class="text-brand-primary"><Tools /></el-icon>
          <div>
            <div class="font-medium">Mantenimiento de equipo</div>
            <div class="text-xs text-gray-500">Mira el cronograma de tu equipo y reporta si le pasa algo.</div>
          </div>
        </router-link>
        <router-link v-if="t?.usa_equipos" to="/trabajador/mis-equipos" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40" data-tarjeta="mis-equipos">
          <el-icon :size="24" class="text-brand-primary"><Van /></el-icon>
          <div>
            <div class="font-medium">Mis equipos</div>
            <div class="text-xs text-gray-500">Recibe y entrega el equipo que manejas, con sus accesorios.</div>
          </div>
        </router-link>
        <router-link v-if="t?.usa_estado" to="/trabajador/mi-estado" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40" data-tarjeta="mi-estado">
          <el-icon :size="24" class="text-brand-primary"><SwitchFilled /></el-icon>
          <div>
            <div class="font-medium">Cambiar mi estado</div>
            <div class="text-xs text-gray-500">Avisa si estás parado: sin equipo, sin frente de trabajo…</div>
          </div>
        </router-link>
        <router-link to="/trabajador/mensajes" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40">
          <el-icon :size="24" class="text-brand-primary"><ChatLineSquare /></el-icon>
          <div>
            <div class="font-medium">Mensajes de Recursos Humanos</div>
            <div class="text-xs text-gray-500">Vuelve a leer las condiciones que aceptaste.</div>
          </div>
        </router-link>
        <router-link to="/trabajador/mi-ficha" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40" data-tarjeta="mi-ficha">
          <el-icon :size="24" class="text-brand-primary"><Document /></el-icon>
          <div>
            <div class="font-medium">Mi ficha y mis formatos</div>
            <div class="text-xs text-gray-500">Llena tu ficha y, cuando esté completa, descarga tus formatos para firmarlos.</div>
          </div>
        </router-link>
        <router-link to="/trabajador/mis-requisitos" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40" data-tarjeta="mis-requisitos">
          <el-icon :size="24" class="text-brand-primary"><Checked /></el-icon>
          <div>
            <div class="font-medium">Mis requisitos</div>
            <div class="text-xs text-gray-500">Mira qué copias ya entregaste, tu inducción y cómo va la revisión de Recursos Humanos.</div>
          </div>
        </router-link>
        <router-link to="/trabajador/mis-herramientas" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 flex gap-3 hover:ring-brand-primary/40" data-tarjeta="mis-herramientas">
          <el-icon :size="24" class="text-brand-primary"><Suitcase /></el-icon>
          <div>
            <div class="font-medium">Mis herramientas</div>
            <div class="text-xs text-gray-500">{{ herramientas?.por_devolver ? `Tienes ${num(herramientas.por_devolver)} por devolver.` : 'Mira lo que tienes a tu cargo y lo que ya devolviste.' }}</div>
          </div>
        </router-link>
      </div>
    </div>
  </TrabajadorLayout>
</template>
