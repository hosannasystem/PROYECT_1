<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { ChatLineSquare, CircleCheckFilled } from '@element-plus/icons-vue'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { mensajesTrabajador, aceptarMensajesTrabajador } from '@/api/auth'

/**
 * Los mensajes de condiciones que escribió Recursos Humanos (Configuración
 * de RRHH). El trabajador debe pulsar «Acepto haber leído los mensajes»
 * para seguir; si RRHH los cambia, debe aceptarlos otra vez.
 */
const router = useRouter()
const authStore = useAuthStore()

const cargando = ref(true)
const aceptando = ref(false)
const datos = ref({ mensajes: [], version: 0, debe_aceptar: false, aceptados_en: null })
const debeAceptar = computed(() => datos.value.debe_aceptar)

const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')

async function cargar() {
  cargando.value = true
  try {
    const { data } = await mensajesTrabajador()
    datos.value = data
    if (authStore.trabajador) authStore.trabajador.debe_aceptar_mensajes = !!data.debe_aceptar
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los mensajes.')
  } finally {
    cargando.value = false
  }
}

async function aceptar() {
  aceptando.value = true
  try {
    const r = await aceptarMensajesTrabajador(datos.value.version)
    authStore.setUserTrabajador(r.data)
    ElMessage.success(r.message)
    router.replace({ name: 'trabajador-home' })
  } catch (e) {
    const msg = e?.response?.data?.errors?.version?.[0] || e?.response?.data?.message || 'No se pudo guardar.'
    ElMessage({ type: 'warning', message: msg, duration: 6000, showClose: true })
    // RRHH los cambió mientras los leía: se muestran los nuevos.
    await cargar()
  } finally {
    aceptando.value = false
  }
}

onMounted(cargar)
</script>

<template>
  <TrabajadorLayout :bloqueado="debeAceptar">
    <div class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 sm:p-7" v-loading="cargando">
      <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
        <el-icon :size="20"><ChatLineSquare /></el-icon>
        <h1 class="text-lg font-semibold">Mensajes de Recursos Humanos</h1>
      </div>
      <p v-if="debeAceptar" class="text-sm text-gray-500 mb-5">Lee con atención estos mensajes. Para continuar, pulsa el botón de abajo.</p>
      <p v-else-if="datos.aceptados_en" class="text-sm text-green-700 dark:text-green-400 mb-5 flex items-center gap-1" data-texto="aceptados">
        <el-icon><CircleCheckFilled /></el-icon> Aceptaste estos mensajes el {{ fechaHora(datos.aceptados_en) }}.
      </p>
      <p v-else class="text-sm text-gray-500 mb-5">Estos son los mensajes de Recursos Humanos.</p>

      <el-empty v-if="!cargando && !datos.mensajes.length" description="Recursos Humanos aún no ha escrito mensajes." :image-size="70" />

      <ol class="space-y-3" data-lista="mensajes">
        <li v-for="m in datos.mensajes" :key="m.numero" class="flex gap-3 rounded-xl bg-gray-50 dark:bg-gray-800/60 p-4">
          <span class="shrink-0 w-7 h-7 rounded-full bg-brand-primary text-white text-sm font-semibold flex items-center justify-center">{{ m.numero }}</span>
          <p class="text-sm leading-relaxed whitespace-pre-line break-words">{{ m.texto }}</p>
        </li>
      </ol>

      <el-button v-if="debeAceptar" type="primary" size="large" class="w-full mt-6" :loading="aceptando" data-boton="aceptar-mensajes" @click="aceptar">
        Acepto haber leído los mensajes
      </el-button>
    </div>
  </TrabajadorLayout>
</template>
