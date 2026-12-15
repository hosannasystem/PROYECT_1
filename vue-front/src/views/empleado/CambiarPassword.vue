<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { useAuthStore } from '@/stores/AuthStore'
import { Lock, OfficeBuilding } from '@element-plus/icons-vue'

/**
 * Primer ingreso del empleado: con la contraseña temporal que le dio el
 * gerente no puede usar nada más hasta elegir una propia. El backend lo
 * exige igual. También sirve para cambiarla después (desde su menú).
 */
const router = useRouter()
const authStore = useAuthStore()
const empleado = computed(() => authStore.empleado || {})
const esTemporal = computed(() => !!empleado.value.debe_cambiar_password)

const guardando = ref(false)
const errores = ref({})
const form = ref({ password_actual: '', password: '', password_confirmation: '' })

onMounted(async () => {
  try {
    await authStore.fetchUser()
  } catch {
    /* si la sesión se cerró, el interceptor ya lleva al login */
  }
})

async function guardar() {
  errores.value = {}
  if (form.value.password !== form.value.password_confirmation) {
    errores.value = { password_confirmation: ['Las contraseñas no coinciden.'] }
    return
  }
  guardando.value = true
  try {
    await authStore.cambiarPasswordEmpleado(form.value)
    ElMessage.success('¡Listo! Tu contraseña fue cambiada.')
    router.replace({ name: 'empleado-home' })
  } catch (e) {
    if (e?.response?.status === 422) errores.value = e.response.data.errors || {}
    else ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar la contraseña.')
  } finally {
    guardando.value = false
  }
}

async function salir() {
  await authStore.logout()
  router.replace({ name: 'login' })
}

function volver() {
  router.replace({ name: 'empleado-home' })
}
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-gray-50 dark:bg-gray-950 p-4">
    <div class="w-full max-w-md bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-8">
      <div v-if="empleado.empresa" class="flex items-center gap-3 mb-6">
        <div class="w-12 h-12 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center overflow-hidden">
          <img v-if="empleado.empresa.logo_url" :src="empleado.empresa.logo_url" alt="" class="w-full h-full object-contain" />
          <el-icon v-else class="text-gray-400"><OfficeBuilding /></el-icon>
        </div>
        <div class="font-semibold">{{ empleado.empresa.razon_social }}</div>
      </div>

      <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
        <el-icon :size="20"><Lock /></el-icon>
        <h1 class="text-lg font-semibold">{{ esTemporal ? 'Crea tu contraseña' : 'Cambiar contraseña' }}</h1>
      </div>
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">
        Hola <b>{{ empleado.nombre_completo }}</b>.
        <template v-if="esTemporal">Estás usando una contraseña temporal; por seguridad, elige una propia para continuar.</template>
        <template v-else>Escribe tu contraseña actual y la nueva.</template>
      </p>

      <el-form label-position="top" @submit.prevent="guardar">
        <el-form-item :label="esTemporal ? 'Contraseña temporal (la que te entregaron)' : 'Contraseña actual'" :error="errores.password_actual?.[0]">
          <el-input v-model="form.password_actual" type="password" show-password autocomplete="current-password" />
        </el-form-item>
        <el-form-item label="Nueva contraseña (mínimo 8 caracteres)" :error="errores.password?.[0]">
          <el-input v-model="form.password" type="password" show-password autocomplete="new-password" />
        </el-form-item>
        <el-form-item label="Repetir nueva contraseña" :error="errores.password_confirmation?.[0]">
          <el-input v-model="form.password_confirmation" type="password" show-password autocomplete="new-password" />
        </el-form-item>
        <el-button type="primary" native-type="submit" :loading="guardando" class="w-full">
          {{ esTemporal ? 'Guardar y continuar' : 'Guardar' }}
        </el-button>
      </el-form>

      <div class="text-center mt-4">
        <el-button v-if="!esTemporal" link @click="volver">Volver</el-button>
        <el-button link @click="salir">Cerrar sesión</el-button>
      </div>
    </div>
  </div>
</template>
