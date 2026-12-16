<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Plus, CircleCheckFilled, WarningFilled } from '@element-plus/icons-vue'
import { verRegistroProveedor, registrarProveedor } from '@/api/registroProveedor'
import FormDatosProveedor from '@/components/FormDatosProveedor.vue'
import CuentasBancariasProveedor from '@/components/CuentasBancariasProveedor.vue'
import { datosVacios, cuentaNueva, cuentaParaApi, sinErroresDeCuentas } from '@/utils/proveedor'

/**
 * Página del link que manda Logística (pública, sin usuario). El proveedor
 * llena sus datos generales y sus cuentas bancarias (como en las hojas
 * «Datos generales» y «Datos bancarios») y crea su clave. Queda pendiente
 * hasta que Logística lo apruebe; después entra con su RUC y su clave.
 */
const route = useRoute()
const token = route.params.token

const estado = ref('cargando') // cargando | formulario | no-existe | error | listo
const info = ref(null)
const enviando = ref(false)
const errores = ref({})
const resultado = ref(null)

const datos = reactive({ ...datosVacios(), password: '', password_confirmation: '' })
const cuentas = ref([])

onMounted(async () => {
  try {
    info.value = (await verRegistroProveedor(token)).data
    cuentas.value = [cuentaNueva(info.value)]
    estado.value = 'formulario'
  } catch (e) {
    estado.value = e?.response?.status === 404 ? 'no-existe' : 'error'
  }
})

const err = (k) => errores.value[k]?.[0] || ''
const hayErroresCuentas = computed(() => Object.keys(errores.value).some((k) => k.startsWith('cuentas')))

function agregarCuenta() {
  if (cuentas.value.length < (info.value?.max_cuentas || 20)) cuentas.value.push(cuentaNueva(info.value))
}

async function enviar() {
  errores.value = {}
  enviando.value = true
  try {
    const r = await registrarProveedor(token, { ...datos, cuentas: cuentas.value.map(cuentaParaApi) })
    resultado.value = r.data
    estado.value = 'listo'
    window.scrollTo({ top: 0 })
  } catch (e) {
    const s = e?.response?.status
    if (s === 422) {
      errores.value = e.response.data.errors || {}
      ElMessage.error('Revisa los datos marcados en rojo.')
      setTimeout(() => document.querySelector('.is-error, .msg-error')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 50)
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
    <div class="max-w-5xl mx-auto">
      <!-- Encabezado con la empresa -->
      <div v-if="info" class="flex items-center gap-3 mb-5">
        <img v-if="info.empresa.logo_url" :src="info.empresa.logo_url" alt="" class="h-12 w-12 rounded-lg object-contain bg-white ring-1 ring-gray-200" />
        <div>
          <div class="text-xs uppercase tracking-wide text-gray-500">Registro de proveedor</div>
          <div class="text-xl font-semibold text-brand-primary dark:text-white">{{ info.empresa.razon_social }}</div>
        </div>
      </div>

      <div v-if="estado === 'cargando'" v-loading="true" class="h-64" />

      <div v-else-if="estado === 'no-existe' || estado === 'error'" class="tarjeta text-center py-14">
        <el-icon :size="48" color="#e6a23c"><WarningFilled /></el-icon>
        <h1 class="text-lg font-semibold mt-3">
          {{ estado === 'no-existe' ? 'Este link no existe o ya no está activo' : 'No se pudo abrir el registro' }}
        </h1>
        <p class="text-sm text-gray-500 mt-2">
          {{ estado === 'no-existe' ? 'Pide un link nuevo al área de Logística de la empresa.' : 'Revisa tu conexión y vuelve a cargar la página.' }}
        </p>
      </div>

      <div v-else-if="estado === 'listo'" class="tarjeta text-center py-14">
        <el-icon :size="56" color="#00b050"><CircleCheckFilled /></el-icon>
        <h1 class="text-xl font-semibold mt-3">¡Registro enviado!</h1>
        <p class="mt-3">
          <b>{{ resultado.razon_social }}</b> (RUC {{ resultado.ruc }}) quedó registrado como proveedor de <b>{{ resultado.empresa }}</b>.
        </p>
        <p class="text-sm text-gray-500 mt-2 max-w-xl mx-auto">
          El área de Logística revisará tus datos y te aprobará. Para entrar al sistema usa tu <b>RUC</b> y la <b>clave</b> que acabas de crear,
          en la pestaña «Proveedor» de la página de ingreso.
        </p>
        <router-link to="/login?actor=proveedor" class="inline-block mt-5">
          <el-button type="primary">Ir a la página de ingreso</el-button>
        </router-link>
      </div>

      <form v-else class="space-y-5" @submit.prevent="enviar">
        <p class="text-sm text-gray-600 dark:text-gray-400">
          Llena tus datos tal como figuran en SUNAT y tus cuentas bancarias para los pagos. Al final crea una clave: con tu RUC y esa clave
          entrarás al sistema cuando el área de Logística te apruebe.
        </p>

        <!-- 1. Datos generales -->
        <section class="tarjeta">
          <h2 class="titulo">1. Datos generales</h2>
          <FormDatosProveedor :datos="datos" :errores="errores" />
        </section>

        <!-- 2. Datos bancarios -->
        <section class="tarjeta">
          <div class="flex flex-wrap items-center gap-2 mb-3">
            <h2 class="titulo !mb-0">2. Datos bancarios</h2>
            <el-button type="primary" :icon="Plus" class="ml-auto" :disabled="cuentas.length >= (info?.max_cuentas || 20)" @click="agregarCuenta">
              Agregar ítem
            </el-button>
          </div>
          <div v-if="err('cuentas')" class="msg-error mb-2">{{ err('cuentas') }}</div>
          <CuentasBancariasProveedor :cuentas="cuentas" :listas="info" :errores="errores" @quitada="errores = sinErroresDeCuentas(errores)" />
          <p v-if="hayErroresCuentas && !err('cuentas')" class="msg-error mt-2">Revisa las cuentas marcadas en rojo.</p>
        </section>

        <!-- 3. Clave -->
        <section class="tarjeta">
          <h2 class="titulo">3. Tu clave para entrar</h2>
          <p class="text-sm text-gray-500 mb-3">
            Entrarás con tu RUC <b v-if="datos.ruc">{{ datos.ruc }}</b> y esta clave. Mínimo 8 caracteres. Guárdala bien.
          </p>
          <el-form label-position="top" class="grid grid-cols-1 md:grid-cols-2 gap-x-4" @submit.prevent>
            <el-form-item label="Clave" required :error="err('password')">
              <el-input v-model="datos.password" type="password" show-password maxlength="100" autocomplete="new-password" />
            </el-form-item>
            <el-form-item label="Repite la clave" required>
              <el-input v-model="datos.password_confirmation" type="password" show-password maxlength="100" autocomplete="new-password" />
            </el-form-item>
          </el-form>
        </section>

        <div class="flex justify-end pb-8">
          <el-button type="primary" size="large" native-type="submit" :loading="enviando" class="boton-guardar">Enviar registro</el-button>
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
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
/* «Guardar» en naranja, como en sus hojas. */
.boton-guardar {
  --el-button-bg-color: #c55a11;
  --el-button-border-color: #c55a11;
  --el-button-hover-bg-color: #a84c0e;
  --el-button-hover-border-color: #a84c0e;
}
</style>
