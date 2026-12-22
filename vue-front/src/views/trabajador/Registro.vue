<script setup>
import { ref, reactive, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { CircleCheckFilled, WarningFilled } from '@element-plus/icons-vue'
import { verRegistroTrabajador, registrarTrabajador } from '@/api/registroTrabajador'

/**
 * Página del link que manda Recursos Humanos (pública, sin usuario). El
 * trabajador escribe su DNI, sus nombres, su celular y crea su clave. Queda
 * pendiente hasta que Recursos Humanos lo apruebe; después entra con su DNI
 * y su clave.
 */
const route = useRoute()
const token = route.params.token

const estado = ref('cargando') // cargando | formulario | no-existe | error | listo
const info = ref(null)
const enviando = ref(false)
const errores = ref({})
const resultado = ref(null)
const datos = reactive({ numero_documento: '', apellido_paterno: '', apellido_materno: '', nombres: '', celular: '', correo: '', password: '', password_confirmation: '' })

onMounted(async () => {
  try {
    info.value = (await verRegistroTrabajador(token)).data
    estado.value = 'formulario'
  } catch (e) {
    estado.value = e?.response?.status === 404 ? 'no-existe' : 'error'
  }
})

const err = (k) => errores.value[k]?.[0] || ''

async function enviar() {
  errores.value = {}
  enviando.value = true
  try {
    resultado.value = (await registrarTrabajador(token, { ...datos })).data
    estado.value = 'listo'
    window.scrollTo({ top: 0 })
  } catch (e) {
    const s = e?.response?.status
    if (s === 422) {
      errores.value = e.response.data.errors || {}
      ElMessage.error('Revisa los datos marcados en rojo.')
    } else if (s === 404) {
      estado.value = 'no-existe'
    } else if (s === 429) {
      ElMessage.error('Demasiados intentos. Espera un minuto y vuelve a intentarlo.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo enviar el registro. Inténtalo de nuevo.')
    }
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-gray-50 dark:bg-gray-950 text-gray-800 dark:text-gray-100 py-6 px-3 sm:px-6">
    <div class="max-w-2xl mx-auto">
      <div v-if="info" class="flex items-center gap-3 mb-5">
        <img v-if="info.empresa.logo_url" :src="info.empresa.logo_url" alt="" class="h-12 w-12 rounded-lg object-contain bg-white ring-1 ring-gray-200" />
        <div>
          <div class="text-xs uppercase tracking-wide text-gray-500">Registro de trabajador</div>
          <div class="text-xl font-semibold text-brand-primary dark:text-white" data-empresa>{{ info.empresa.razon_social }}</div>
          <div v-if="info.proyecto" class="text-sm text-gray-500" data-proyecto>Proyecto: {{ info.proyecto }}</div>
        </div>
      </div>

      <div v-if="estado === 'cargando'" v-loading="true" class="h-64" />

      <div v-else-if="estado === 'no-existe' || estado === 'error'" class="tarjeta text-center py-14" data-estado="no-existe">
        <el-icon :size="48" color="#e6a23c"><WarningFilled /></el-icon>
        <h1 class="text-lg font-semibold mt-3">{{ estado === 'no-existe' ? 'Este link no existe o ya no está activo' : 'No se pudo abrir el registro' }}</h1>
        <p class="text-sm text-gray-500 mt-2">{{ estado === 'no-existe' ? 'Pide un link nuevo al área de Recursos Humanos.' : 'Revisa tu conexión y vuelve a cargar la página.' }}</p>
      </div>

      <div v-else-if="estado === 'listo'" class="tarjeta text-center py-14" data-estado="listo">
        <el-icon :size="56" color="#00b050"><CircleCheckFilled /></el-icon>
        <h1 class="text-xl font-semibold mt-3">¡Registro enviado!</h1>
        <p class="mt-3"><b>{{ resultado.nombre }}</b> (DNI {{ resultado.numero_documento }}) se registró en <b>{{ resultado.empresa }}</b>.</p>
        <p class="text-sm text-gray-500 mt-2 max-w-md mx-auto">
          Recursos Humanos revisará tus datos y te aprobará. Cuando estés aprobado entrarás al sistema con tu <b>DNI</b> y la <b>clave</b>
          que acabas de crear.
        </p>
        <router-link :to="{ name: 'login', query: { actor: 'trabajador' } }" class="inline-block mt-5 text-sm text-brand-primary dark:text-white underline" data-enlace="ir-login">
          Ir a la pantalla de ingreso
        </router-link>
      </div>

      <form v-else class="tarjeta" @submit.prevent="enviar">
        <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
          Escribe tus datos tal como figuran en tu DNI y crea una clave. Con tu DNI y esa clave entrarás al sistema cuando Recursos Humanos te apruebe.
        </p>
        <el-form label-position="top" @submit.prevent>
          <h2 class="titulo">1. Tus datos</h2>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
            <el-form-item label="DNI" required :error="err('numero_documento')">
              <el-input v-model="datos.numero_documento" maxlength="8" inputmode="numeric" placeholder="8 dígitos" data-campo="numero_documento" />
            </el-form-item>
            <div />
            <el-form-item label="Apellido paterno" required :error="err('apellido_paterno')"><el-input v-model="datos.apellido_paterno" maxlength="60" data-campo="apellido_paterno" /></el-form-item>
            <el-form-item label="Apellido materno" :error="err('apellido_materno')"><el-input v-model="datos.apellido_materno" maxlength="60" data-campo="apellido_materno" /></el-form-item>
            <el-form-item label="Nombres" required class="sm:col-span-2" :error="err('nombres')"><el-input v-model="datos.nombres" maxlength="80" data-campo="nombres" /></el-form-item>
            <el-form-item label="Celular" required :error="err('celular')"><el-input v-model="datos.celular" maxlength="20" inputmode="tel" data-campo="celular" /></el-form-item>
            <el-form-item label="Correo (opcional)" :error="err('correo')"><el-input v-model="datos.correo" maxlength="150" inputmode="email" data-campo="correo" /></el-form-item>
          </div>
          <h2 class="titulo mt-2">2. Tu clave para entrar</h2>
          <p class="text-sm text-gray-500 mb-3">Mínimo 8 caracteres. Guárdala bien.</p>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
            <el-form-item label="Clave" required :error="err('password')">
              <el-input v-model="datos.password" type="password" show-password maxlength="100" autocomplete="new-password" data-campo="password" />
            </el-form-item>
            <el-form-item label="Repite la clave" required>
              <el-input v-model="datos.password_confirmation" type="password" show-password maxlength="100" autocomplete="new-password" data-campo="password_confirmation" />
            </el-form-item>
          </div>
        </el-form>
        <div class="flex justify-end mt-2">
          <el-button type="primary" size="large" :loading="enviando" class="boton-guardar" data-boton="enviar-registro" @click="enviar">Enviar registro</el-button>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
:deep(.el-form-item__error) {
  position: static;
  padding-top: 2px;
}
.tarjeta {
  background: var(--el-bg-color);
  border-radius: 1rem;
  box-shadow: 0 1px 2px rgb(0 0 0 / 0.05);
  border: 1px solid var(--el-border-color-lighter);
  padding: 1.25rem;
}
.titulo {
  font-weight: 700;
  color: #fff;
  background: #002060;
  display: inline-block;
  padding: 4px 12px;
  border-radius: 6px;
  margin-bottom: 14px;
}
.boton-guardar {
  --el-button-bg-color: #c55a11;
  --el-button-border-color: #c55a11;
  --el-button-hover-bg-color: #a84c0e;
  --el-button-hover-border-color: #a84c0e;
}
</style>
