<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Promotion, CircleCheckFilled, WarningFilled, Delete } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { verCorreoEnvio, guardarCorreoEnvio, quitarCorreoEnvio, probarCorreoEnvio } from '@/api/correoEnvio'
import { fechaHora } from '@/utils/requerimiento'

/**
 * «Correo de envío» (solo el gerente): el Gmail de la empresa con el que el
 * sistema les envía a los proveedores el requerimiento (PDF con sus
 * productos). Se usa una «contraseña de aplicación» de Google, no la clave
 * normal; se guarda cifrada y nunca se vuelve a mostrar.
 */
const datos = ref(null)
const form = reactive({ correo: '', nombre: '', clave: '' })
const destino = ref('')
const cargando = ref(true)
const guardando = ref(false)
const probando = ref(false)
const errores = reactive({ correo: '', nombre: '', clave: '' })
const errorPrueba = ref('')

const cambiaCorreo = computed(() => datos.value?.configurado && form.correo.trim().toLowerCase() !== datos.value.correo)
const pideClave = computed(() => !datos.value?.configurado || cambiaCorreo.value)

function llenar(d) {
  datos.value = d
  form.correo = d.correo || ''
  form.nombre = d.nombre || ''
  form.clave = ''
}

async function cargar() {
  cargando.value = true
  try {
    llenar((await verCorreoEnvio()).data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}

async function guardar() {
  Object.keys(errores).forEach((k) => (errores[k] = ''))
  guardando.value = true
  try {
    const r = await guardarCorreoEnvio({ correo: form.correo, nombre: form.nombre, clave: form.clave || undefined })
    llenar(r.data)
    errorPrueba.value = ''
    ElMessage.success(r.message)
  } catch (e) {
    const errs = e?.response?.data?.errors
    if (errs) Object.entries(errs).forEach(([k, v]) => (errores[k] = v[0]))
    else ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

async function probar() {
  errorPrueba.value = ''
  probando.value = true
  try {
    const r = await probarCorreoEnvio(destino.value.trim() || null)
    llenar(r.data)
    ElMessage.success(r.message)
  } catch (e) {
    const errs = e?.response?.data?.errors
    errorPrueba.value = errs ? Object.values(errs)[0][0] : e?.response?.data?.message || 'No se pudo enviar la prueba.'
  } finally {
    probando.value = false
  }
}

async function quitar() {
  try {
    await ElMessageBox.confirm('Se borrará el correo y su contraseña de aplicación. Los requerimientos ya no se enviarán por correo (solo por WhatsApp).', 'Quitar correo de envío', {
      confirmButtonText: 'Quitar',
      cancelButtonText: 'Volver',
      type: 'warning',
    })
  } catch {
    return
  }
  try {
    const r = await quitarCorreoEnvio()
    llenar(r.data)
    errorPrueba.value = ''
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo quitar.')
  }
}

onMounted(cargar)
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Correo de envío</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        La cuenta de Gmail de la empresa con la que el sistema les envía a los proveedores el requerimiento (con el PDF de sus productos).
      </p>
    </div>

    <div v-loading="cargando" class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,420px)] max-w-6xl">
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5">
        <div v-if="datos" class="mb-4" data-estado-correo>
          <div v-if="!datos.configurado" class="estado estado-no">
            <el-icon :size="22"><WarningFilled /></el-icon>
            <div><b>Sin configurar.</b> Los requerimientos solo se avisan por WhatsApp.</div>
          </div>
          <div v-else-if="!datos.probado_en" class="estado estado-medio">
            <el-icon :size="22"><WarningFilled /></el-icon>
            <div><b>Guardado, falta probar.</b> Presiona «Probar envío» para confirmar que funciona.</div>
          </div>
          <div v-else class="estado estado-ok">
            <el-icon :size="22"><CircleCheckFilled /></el-icon>
            <div><b>Funciona.</b> Probado el {{ fechaHora(datos.probado_en).texto }}</div>
          </div>
        </div>

        <el-form label-position="top" @submit.prevent="guardar">
          <el-form-item label="Correo Gmail de la empresa" :error="errores.correo">
            <el-input v-model="form.correo" placeholder="logistica.miempresa@gmail.com" autocomplete="off" data-correo />
          </el-form-item>
          <el-form-item label="Nombre que verá el proveedor (opcional)" :error="errores.nombre">
            <el-input v-model="form.nombre" :placeholder="datos?.razon_social || 'Ej.: LOGÍSTICA LOS LOROS'" maxlength="100" class="mayus" data-nombre />
          </el-form-item>
          <el-form-item :error="errores.clave">
            <template #label>
              Contraseña de aplicación
              <span v-if="!pideClave" class="text-xs text-gray-400 font-normal">(ya guardada: escribe otra solo si quieres cambiarla)</span>
              <span v-else-if="cambiaCorreo" class="text-xs text-amber-600 font-normal">(cambiaste el correo: escribe la de esa cuenta)</span>
            </template>
            <el-input v-model="form.clave" type="password" show-password autocomplete="new-password"
              :placeholder="pideClave ? 'abcd efgh ijkl mnop (16 letras)' : '•••• •••• •••• ••••'" data-clave />
          </el-form-item>
          <div class="flex flex-wrap gap-2">
            <el-button type="primary" native-type="submit" :loading="guardando" data-guardar>Guardar</el-button>
            <el-button v-if="datos?.configurado" type="danger" plain :icon="Delete" data-quitar @click="quitar">Quitar</el-button>
          </div>
        </el-form>

        <template v-if="datos?.configurado">
          <el-divider />
          <h3 class="font-semibold mb-1">Probar envío</h3>
          <p class="text-sm text-gray-500 mb-2">Se envía un correo de prueba a la misma cuenta, o al correo que escribas aquí.</p>
          <div class="flex flex-wrap gap-2">
            <el-input v-model="destino" :placeholder="datos.correo" class="!w-72" data-destino />
            <el-button type="success" :icon="Promotion" :loading="probando" data-probar @click="probar">Probar envío</el-button>
          </div>
          <el-alert v-if="errorPrueba" type="error" :closable="false" show-icon class="mt-3" :title="errorPrueba" data-error-prueba />
        </template>
      </section>

      <aside class="rounded-2xl bg-blue-50 dark:bg-blue-900/20 ring-1 ring-blue-200 dark:ring-blue-800 p-5 text-sm text-gray-700 dark:text-gray-200">
        <h3 class="font-semibold mb-2 text-brand-primary dark:text-white">¿Cómo obtengo la contraseña de aplicación?</h3>
        <p class="mb-2">Gmail no deja que otros sistemas usen tu clave normal. Hay que crear una «contraseña de aplicación» (solo se hace una vez):</p>
        <ol class="list-decimal pl-5 space-y-1.5">
          <li>Entra a <b>myaccount.google.com</b> con la cuenta Gmail de la empresa.</li>
          <li>Ve a <b>Seguridad</b> y activa la <b>Verificación en dos pasos</b> (si ya está activa, sigue).</li>
          <li>En el buscador de arriba escribe <b>«Contraseñas de aplicaciones»</b> y ábrelo.</li>
          <li>Escribe un nombre, por ejemplo <b>HOSANNA</b>, y presiona <b>Crear</b>.</li>
          <li>Google muestra <b>16 letras</b> (ej.: <span class="font-mono">abcd efgh ijkl mnop</span>). Cópialas aquí y presiona <b>Guardar</b>.</li>
          <li>Presiona <b>Probar envío</b> y revisa que llegue el correo.</li>
        </ol>
        <p class="mt-3 text-xs text-gray-500">La contraseña se guarda cifrada y nadie la puede volver a ver. Si la borras en Google, aquí dejará de funcionar: crea otra y guárdala.</p>
      </aside>
    </div>
  </StaffLayout>
</template>

<style scoped>
.estado {
  display: flex;
  gap: 10px;
  align-items: center;
  padding: 10px 14px;
  border-radius: 10px;
  font-size: 14px;
}
.estado-no {
  background: #fdf6ec;
  border: 1px solid #f5dab1;
  color: #7a4d0b;
}
.estado-medio {
  background: #ecf5ff;
  border: 1px solid #b3d8ff;
  color: #1d4e89;
}
.estado-ok {
  background: #e8f7ee;
  border: 1px solid #b7e4c7;
  color: #1d5e37;
}
.mayus :deep(input) {
  text-transform: uppercase;
}
</style>
