<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Lock } from '@element-plus/icons-vue'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * El trabajador cambia su clave. Es obligatorio cuando Recursos Humanos le
 * dio una clave temporal (porque olvidó la suya). Las demás sesiones
 * abiertas se cierran.
 */
const router = useRouter()
const authStore = useAuthStore()
const temporal = computed(() => !!authStore.trabajador?.debe_cambiar_password)
const guardando = ref(false)
const errores = ref({})
const form = ref({ password_actual: '', password: '', password_confirmation: '' })
const err = (k) => errores.value[k]?.[0] || ''

async function guardar() {
  errores.value = {}
  guardando.value = true
  try {
    await authStore.cambiarPasswordTrabajador(form.value)
    ElMessage.success('¡Listo! Tu clave fue cambiada.')
    const t = authStore.trabajador
    router.replace({ name: t?.debe_aceptar_mensajes ? 'trabajador-mensajes' : 'trabajador-home' })
  } catch (e) {
    if (e?.response?.status === 422) errores.value = e.response.data.errors || {}
    else ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar la clave.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <TrabajadorLayout :bloqueado="temporal">
    <div class="max-w-md mx-auto bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-6 sm:p-7">
      <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
        <el-icon :size="20"><Lock /></el-icon>
        <h1 class="text-lg font-semibold">{{ temporal ? 'Crea tu nueva clave' : 'Cambiar clave' }}</h1>
      </div>
      <p v-if="temporal" class="text-sm text-gray-500 mb-5" data-texto="clave-temporal">
        Entraste con la clave temporal que te dio Recursos Humanos. Ahora crea tu propia clave (mínimo 8 caracteres). Desde hoy entrarás con tu DNI y esa clave.
      </p>
      <p v-else class="text-sm text-gray-500 mb-5">Escribe tu clave actual y la nueva (mínimo 8 caracteres). Entras siempre con tu DNI y tu clave.</p>
      <el-form label-position="top" data-form="cambiar-clave" @submit.prevent="guardar">
        <el-form-item :label="temporal ? 'Clave temporal (la que te dio RRHH)' : 'Clave actual'" :error="err('password_actual')">
          <el-input v-model="form.password_actual" type="password" show-password autocomplete="current-password" data-campo="actual" />
        </el-form-item>
        <el-form-item label="Nueva clave" :error="err('password')">
          <el-input v-model="form.password" type="password" show-password autocomplete="new-password" data-campo="nueva" />
        </el-form-item>
        <el-form-item label="Repite la nueva clave">
          <el-input v-model="form.password_confirmation" type="password" show-password autocomplete="new-password" data-campo="repetir" />
        </el-form-item>
        <el-button type="primary" native-type="submit" size="large" :loading="guardando" class="w-full">Guardar mi nueva clave</el-button>
      </el-form>
    </div>
  </TrabajadorLayout>
</template>
