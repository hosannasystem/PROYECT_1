<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Lock } from '@element-plus/icons-vue'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'

/** El proveedor cambia su clave (las demás sesiones abiertas se cierran). */
const router = useRouter()
const authStore = useAuthStore()
const guardando = ref(false)
const errores = ref({})
const form = ref({ password_actual: '', password: '', password_confirmation: '' })
const err = (k) => errores.value[k]?.[0] || ''

async function guardar() {
  errores.value = {}
  guardando.value = true
  try {
    await authStore.cambiarPasswordProveedor(form.value)
    ElMessage.success('¡Listo! Tu clave fue cambiada.')
    router.replace({ name: 'proveedor-home' })
  } catch (e) {
    if (e?.response?.status === 422) errores.value = e.response.data.errors || {}
    else ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar la clave.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <ProveedorLayout>
    <div class="max-w-md bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-7">
      <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
        <el-icon :size="20"><Lock /></el-icon>
        <h1 class="text-lg font-semibold">Cambiar clave</h1>
      </div>
      <p class="text-sm text-gray-500 mb-5">Escribe tu clave actual y la nueva (mínimo 8 caracteres). Entras siempre con tu RUC y tu clave.</p>
      <el-form label-position="top" @submit.prevent="guardar">
        <el-form-item label="Clave actual" :error="err('password_actual')">
          <el-input v-model="form.password_actual" type="password" show-password autocomplete="current-password" />
        </el-form-item>
        <el-form-item label="Nueva clave" :error="err('password')">
          <el-input v-model="form.password" type="password" show-password autocomplete="new-password" />
        </el-form-item>
        <el-form-item label="Repite la nueva clave">
          <el-input v-model="form.password_confirmation" type="password" show-password autocomplete="new-password" />
        </el-form-item>
        <el-button type="primary" native-type="submit" :loading="guardando" class="w-full">Cambiar clave</el-button>
      </el-form>
    </div>
  </ProveedorLayout>
</template>
