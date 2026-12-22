<script setup>
import { ref, watch, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { useAuthStore } from '@/stores/AuthStore'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()

// ?actor=proveedor (desde «¡Registro enviado!») abre la pestaña Proveedor.
const tab = ref('empleado')
watch(
  () => route.query.actor,
  (actor) => {
    if (['empleado', 'staff', 'proveedor', 'trabajador'].includes(actor)) tab.value = actor
  },
  { immediate: true },
)
const cargando = ref(false)

const formEmpleado = ref({ email: '', password: '' })
const formStaff = ref({ email: '', password: '' })
const formProveedor = ref({ ruc: '', password: '', empresa_id: null })
// Mismo RUC y clave en varias empresas: con cuál entra.
const empresasProveedor = ref([])
const formTrabajador = ref({ dni: '', password: '', empresa_id: null })
const empresasTrabajador = ref([])

// Motivo por el que se cerró la sesión (cuenta o empresa desactivada).
onMounted(() => {
  const aviso = sessionStorage.getItem('aviso_login')
  if (aviso) {
    sessionStorage.removeItem('aviso_login')
    const actor = sessionStorage.getItem('aviso_login_actor')
    tab.value = ['empleado', 'proveedor', 'trabajador'].includes(actor) ? actor : 'staff'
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

async function entrarProveedor() {
  if (empresasProveedor.value.length && !formProveedor.value.empresa_id) {
    ElMessage.warning('Elige con qué empresa quieres entrar.')
    return
  }
  cargando.value = true
  try {
    const empresas = await authStore.loginProveedor(formProveedor.value)
    if (empresas) {
      empresasProveedor.value = empresas
      formProveedor.value.empresa_id = null
      return
    }
    router.push({ name: 'proveedor-home' })
  } catch (e) {
    ElMessage.error(e?.response?.status === 429 ? 'Demasiados intentos. Espera un minuto.' : e?.response?.data?.message || 'No se pudo iniciar sesión.')
  } finally {
    cargando.value = false
  }
}

async function entrarTrabajador() {
  if (empresasTrabajador.value.length && !formTrabajador.value.empresa_id) {
    ElMessage.warning('Elige con qué empresa quieres entrar.')
    return
  }
  cargando.value = true
  try {
    const empresas = await authStore.loginTrabajador(formTrabajador.value)
    if (empresas) {
      empresasTrabajador.value = empresas
      formTrabajador.value.empresa_id = null
      return
    }
    const t = authStore.trabajador
    router.push({ name: t?.debe_cambiar_password ? 'trabajador-cambiar-clave' : t?.debe_aceptar_mensajes ? 'trabajador-mensajes' : 'trabajador-home' })
  } catch (e) {
    const msg = e?.response?.status === 429 ? 'Demasiados intentos. Espera un minuto.' : e?.response?.data?.message || 'No se pudo iniciar sesión.'
    ElMessage({ type: 'error', message: msg, duration: 8000, showClose: true })
  } finally {
    cargando.value = false
  }
}

function olvidarEmpresaTrabajador() {
  empresasTrabajador.value = []
  formTrabajador.value.empresa_id = null
}

/** Si cambia el RUC o la clave, se vuelve a preguntar la empresa. */
function olvidarEmpresa() {
  empresasProveedor.value = []
  formProveedor.value.empresa_id = null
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

        <el-tabs v-model="tab" stretch class="tabs-login">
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

          <el-tab-pane label="Trabajador" name="trabajador">
            <el-form :model="formTrabajador" label-position="top" data-form="login-trabajador" @submit.prevent="entrarTrabajador">
              <el-form-item label="DNI">
                <el-input
                  :model-value="formTrabajador.dni"
                  inputmode="numeric"
                  maxlength="8"
                  autocomplete="username"
                  placeholder="8 números"
                  data-campo="dni"
                  @update:model-value="(v) => { formTrabajador.dni = (v || '').replace(/\D/g, '').slice(0, 8); olvidarEmpresaTrabajador() }"
                />
              </el-form-item>
              <el-form-item label="Clave">
                <el-input v-model="formTrabajador.password" type="password" show-password autocomplete="current-password" data-campo="clave" @input="olvidarEmpresaTrabajador" />
              </el-form-item>
              <el-form-item v-if="empresasTrabajador.length" label="Trabajas en varias empresas. ¿Con cuál entras?">
                <el-radio-group v-model="formTrabajador.empresa_id" class="flex flex-col !items-start gap-1">
                  <el-radio v-for="e in empresasTrabajador" :key="e.id" :value="e.id">{{ e.razon_social }}</el-radio>
                </el-radio-group>
              </el-form-item>
              <el-button type="primary" native-type="submit" :loading="cargando" class="w-full">Ingresar</el-button>
              <p class="text-xs text-gray-500 mt-3">¿Aún no tienes cuenta? Pide el link de registro a Recursos Humanos.</p>
              <p class="text-xs text-gray-500 mt-1">¿Olvidaste tu clave? Pide a Recursos Humanos que te dé una nueva.</p>
            </el-form>
          </el-tab-pane>

          <el-tab-pane label="Proveedor" name="proveedor">
            <el-form :model="formProveedor" label-position="top" @submit.prevent="entrarProveedor">
              <el-form-item label="RUC">
                <el-input
                  :model-value="formProveedor.ruc"
                  inputmode="numeric"
                  maxlength="11"
                  autocomplete="username"
                  placeholder="11 números"
                  @update:model-value="(v) => { formProveedor.ruc = (v || '').replace(/\D/g, '').slice(0, 11); olvidarEmpresa() }"
                />
              </el-form-item>
              <el-form-item label="Clave">
                <el-input v-model="formProveedor.password" type="password" show-password autocomplete="current-password" @input="olvidarEmpresa" />
              </el-form-item>
              <el-form-item v-if="empresasProveedor.length" label="Eres proveedor de varias empresas. ¿Con cuál entras?">
                <el-radio-group v-model="formProveedor.empresa_id" class="flex flex-col !items-start gap-1">
                  <el-radio v-for="e in empresasProveedor" :key="e.id" :value="e.id">{{ e.razon_social }}</el-radio>
                </el-radio-group>
              </el-form-item>
              <el-button type="primary" native-type="submit" :loading="cargando" class="w-full">Ingresar</el-button>
              <p class="text-xs text-gray-500 mt-3">¿Aún no estás registrado? Pide el link de registro al área de Logística de la empresa.</p>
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

<style scoped>
/* Cuatro pestañas (Empleado, Trabajador, Proveedor, Personal): que entren todas sin flechas. */
.tabs-login :deep(.el-tabs__item) {
  padding: 0 6px;
  font-size: 13px;
}
</style>
