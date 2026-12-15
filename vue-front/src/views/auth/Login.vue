<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { useAuthStore } from '@/stores/AuthStore'

const router = useRouter()
const authStore = useAuthStore()

const tab = ref('empleado')
const cargando = ref(false)

const formEmpleado = ref({ email: '', password: '' })
const formStaff = ref({ email: '', password: '' })

// Motivo por el que se cerró la sesión (cuenta o empresa desactivada).
onMounted(() => {
  const aviso = sessionStorage.getItem('aviso_login')
  if (aviso) {
    sessionStorage.removeItem('aviso_login')
    tab.value = sessionStorage.getItem('aviso_login_actor') === 'empleado' ? 'empleado' : 'staff'
    sessionStorage.removeItem('aviso_login_actor')
    ElMessage({ type: 'warning', message: aviso, duration: 8000, showClose: true })
  }
})

async function entrarEmpleado() {
  cargando.value = true
  try {
    await authStore.loginEmpleado(formEmpleado.value)
    router.push({ name: authStore.empleado?.debe_cambiar_password ? 'empleado-cambiar-password' : 'empleado-home' })
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo iniciar sesión.')
  } finally {
    cargando.value = false
  }
}

async function entrarStaff() {
  cargando.value = true
  try {
    await authStore.loginStaff(formStaff.value)
    router.push({ name: authStore.staffHomeRoute })
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo iniciar sesión.')
  } finally {
    cargando.value = false
  }
}
</script>

<template>
  <div class="min-h-screen flex bg-brand-primary">
    <!-- Panel institucional -->
    <div class="hidden md:flex md:w-1/2 flex-col justify-between p-12 text-white">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-lg bg-brand-success flex items-center justify-center font-bold">P1</div>
        <span class="font-semibold tracking-wide">PROYECT_1</span>
      </div>
      <div>
        <h1 class="text-3xl font-bold leading-tight mb-3">PROYECT_1</h1>
        <p class="text-brand-primary-100/80 max-w-sm">
          Plantilla base con login dual (empleado/staff) y roles/permisos listos para el dominio real.
        </p>
        <div class="flex gap-2 mt-6">
          <span class="h-1.5 w-10 rounded-full bg-brand-success"></span>
          <span class="h-1.5 w-10 rounded-full bg-brand-warning"></span>
          <span class="h-1.5 w-10 rounded-full bg-white/30"></span>
        </div>
      </div>
      <p class="text-xs text-white/40">PROYECT_1</p>
    </div>

    <!-- Formulario -->
    <div class="flex-1 flex items-center justify-center bg-gray-50 dark:bg-gray-950 px-4 py-10">
      <div class="w-full max-w-sm bg-white dark:bg-gray-900 rounded-2xl shadow-xl border border-gray-100 dark:border-gray-800 p-7">
        <div class="md:hidden flex items-center gap-2 mb-6">
          <div class="w-8 h-8 rounded-lg bg-brand-primary flex items-center justify-center text-white text-xs font-bold">P1</div>
          <span class="font-semibold text-brand-primary dark:text-white">PROYECT_1</span>
        </div>
        <h1 class="hidden md:block text-lg font-semibold text-brand-primary dark:text-white mb-5">Iniciar sesión</h1>

        <el-tabs v-model="tab" stretch>
          <el-tab-pane label="Empleado" name="empleado">
            <el-form :model="formEmpleado" label-position="top" @submit.prevent="entrarEmpleado">
              <el-form-item label="Correo">
                <el-input v-model="formEmpleado.email" type="email" autocomplete="username" />
              </el-form-item>
              <el-form-item label="Contraseña">
                <el-input v-model="formEmpleado.password" type="password" show-password autocomplete="current-password" />
              </el-form-item>
              <el-button type="primary" native-type="submit" :loading="cargando" class="w-full">Ingresar</el-button>
            </el-form>
          </el-tab-pane>

          <el-tab-pane label="Personal" name="staff">
            <el-form :model="formStaff" label-position="top" @submit.prevent="entrarStaff">
              <el-form-item label="Correo">
                <el-input v-model="formStaff.email" type="email" autocomplete="username" />
              </el-form-item>
              <el-form-item label="Contraseña">
                <el-input v-model="formStaff.password" type="password" show-password autocomplete="current-password" />
              </el-form-item>
              <el-button type="primary" native-type="submit" :loading="cargando" class="w-full">Ingresar</el-button>
            </el-form>
          </el-tab-pane>
        </el-tabs>
      </div>
    </div>
  </div>
</template>
