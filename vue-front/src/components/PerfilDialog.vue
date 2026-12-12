<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { useAuthStore } from '@/stores/AuthStore'
import { OfficeBuilding } from '@element-plus/icons-vue'

const visible = defineModel({ type: Boolean, default: false })

const authStore = useAuthStore()
const user = computed(() => authStore.user || {})

// Nombre legible de cada rol del sistema; los demás se muestran tal cual.
const NOMBRES_ROL = { super_admin: 'Super Admin', gerente: 'Gerente' }
const roles = computed(() => (user.value.roles || []).map((r) => NOMBRES_ROL[r.name] || r.name))

const iniciales = computed(() =>
  (user.value.name || '').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase() || '··'
)

function fecha(valor) {
  return valor ? new Date(valor).toLocaleDateString('es-PE', { day: '2-digit', month: 'long', year: 'numeric' }) : '—'
}

// ---------- Cambiar contraseña ----------
const cambiando = ref(false)
const guardando = ref(false)
const errores = ref({})
const vacio = () => ({ password_actual: '', password: '', password_confirmation: '' })
const form = ref(vacio())

function reiniciar() {
  cambiando.value = false
  errores.value = {}
  form.value = vacio()
}

// Al abrir: datos frescos del servidor y formulario limpio.
watch(visible, (abierto) => {
  if (!abierto) return
  reiniciar()
  authStore.fetchUser().catch(() => {})
})

async function guardarPassword() {
  errores.value = {}
  if (form.value.password !== form.value.password_confirmation) {
    errores.value = { password_confirmation: ['Las contraseñas no coinciden.'] }
    return
  }
  guardando.value = true
  try {
    await authStore.actualizarPerfil(form.value)
    ElMessage.success('Contraseña actualizada.')
    reiniciar()
  } catch (e) {
    if (e?.response?.status === 422) errores.value = e.response.data.errors || {}
    else ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar la contraseña.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" title="Mi perfil" width="95%" style="max-width: 440px">
    <div class="flex items-center gap-4 mb-5">
      <div class="w-14 h-14 shrink-0 rounded-full bg-brand-primary text-white flex items-center justify-center text-lg font-semibold">
        {{ iniciales }}
      </div>
      <div class="min-w-0">
        <div class="text-base font-semibold truncate">{{ user.name }}</div>
        <div class="text-sm text-gray-500 truncate">{{ user.email }}</div>
        <div class="mt-1">
          <el-tag v-for="r in roles" :key="r" size="small" class="mr-1">{{ r }}</el-tag>
        </div>
      </div>
    </div>

    <dl class="grid grid-cols-[110px_1fr] gap-y-2 text-sm mb-5">
      <dt class="text-gray-500">Empresa</dt>
      <dd>
        <div v-if="user.empresa" class="flex items-center gap-2">
          <img v-if="user.empresa.logo_url" :src="user.empresa.logo_url" alt="" class="w-6 h-6 rounded object-contain" />
          <el-icon v-else class="text-gray-400"><OfficeBuilding /></el-icon>
          <span>{{ user.empresa.razon_social }}</span>
        </div>
        <span v-else class="text-gray-500">Ninguna — administra todas las empresas</span>
      </dd>
      <dt class="text-gray-500">Estado</dt>
      <dd>
        <el-tag :type="user.activo ? 'success' : 'info'" size="small">{{ user.activo ? 'Activo' : 'Inactivo' }}</el-tag>
      </dd>
      <dt class="text-gray-500">Usuario desde</dt>
      <dd>{{ fecha(user.created_at) }}</dd>
    </dl>

    <div class="border-t border-gray-200 dark:border-gray-800 pt-4">
      <el-button v-if="!cambiando" @click="cambiando = true">Cambiar contraseña</el-button>

      <el-form v-else label-position="top" @submit.prevent="guardarPassword">
        <el-form-item label="Contraseña actual" :error="errores.password_actual?.[0]">
          <el-input v-model="form.password_actual" type="password" show-password autocomplete="current-password" />
        </el-form-item>
        <el-form-item label="Nueva contraseña (mínimo 8 caracteres)" :error="errores.password?.[0]">
          <el-input v-model="form.password" type="password" show-password autocomplete="new-password" />
        </el-form-item>
        <el-form-item label="Repetir nueva contraseña" :error="errores.password_confirmation?.[0]">
          <el-input v-model="form.password_confirmation" type="password" show-password autocomplete="new-password" />
        </el-form-item>
        <div class="flex justify-end gap-2">
          <el-button @click="reiniciar">Cancelar</el-button>
          <el-button type="primary" native-type="submit" :loading="guardando">Guardar contraseña</el-button>
        </div>
      </el-form>
    </div>
  </el-dialog>
</template>
