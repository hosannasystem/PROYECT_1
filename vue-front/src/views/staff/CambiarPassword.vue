<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { useAuthStore } from '@/stores/AuthStore'
import { Lock, OfficeBuilding } from '@element-plus/icons-vue'

/**
 * Pantalla obligatoria del primer ingreso: quien entra con una contraseña
 * temporal (p. ej. el gerente recién creado) no puede usar nada más del
 * sistema hasta elegir una propia. El backend lo exige igual.
 */
const router = useRouter()
const authStore = useAuthStore()
const user = computed(() => authStore.user || {})

const guardando = ref(false)
const errores = ref({})
const form = ref({ password_actual: '', password: '', password_confirmation: '' })

onMounted(async () => {
  // Datos frescos: si ya no tiene contraseña temporal, no hace nada acá.
  try {
    await authStore.fetchUser()
  } catch {
    return
  }
  if (!authStore.user?.debe_cambiar_password) router.replace({ name: authStore.staffHomeRoute })
})

async function guardar() {
  errores.value = {}
  if (form.value.password !== form.value.password_confirmation) {
    errores.value = { password_confirmation: ['Las contraseñas no coinciden.'] }
    return
  }
  guardando.value = true
  try {
    await authStore.actualizarPerfil(form.value)
    ElMessage.success('¡Listo! Tu contraseña fue cambiada.')
    router.replace({ name: authStore.staffHomeRoute })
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
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-gray-50 dark:bg-gray-950 p-4">
    <div class="w-full max-w-md bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-8">
      <div v-if="user.empresa" class="flex items-center gap-3 mb-6">
        <div class="w-12 h-12 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center overflow-hidden">
          <img v-if="user.empresa.logo_url" :src="user.empresa.logo_url" alt="" class="w-full h-full object-contain" />
          <el-icon v-else class="text-gray-400"><OfficeBuilding /></el-icon>
        </div>
        <div class="font-semibold">{{ user.empresa.razon_social }}</div>
      </div>

      <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
        <el-icon :size="20"><Lock /></el-icon>
        <h1 class="text-lg font-semibold">Crea tu contraseña</h1>
      </div>
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">
        Hola <b>{{ user.name }}</b>. Estás usando una contraseña temporal; por seguridad, elige una propia para continuar.
      </p>

      <el-form label-position="top" @submit.prevent="guardar">
        <el-form-item label="Contraseña temporal (la que te entregaron)" :error="errores.password_actual?.[0]">
          <el-input v-model="form.password_actual" type="password" show-password autocomplete="current-password" />
        </el-form-item>
        <el-form-item label="Nueva contraseña (mínimo 8 caracteres)" :error="errores.password?.[0]">
          <el-input v-model="form.password" type="password" show-password autocomplete="new-password" />
        </el-form-item>
        <el-form-item label="Repetir nueva contraseña" :error="errores.password_confirmation?.[0]">
          <el-input v-model="form.password_confirmation" type="password" show-password autocomplete="new-password" />
        </el-form-item>
        <el-button type="primary" native-type="submit" :loading="guardando" class="w-full">Guardar y continuar</el-button>
      </el-form>

      <div class="text-center mt-4">
        <el-button link @click="salir">Cerrar sesión</el-button>
      </div>
    </div>
  </div>
</template>
