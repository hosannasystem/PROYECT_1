<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Plus, Delete, CircleCheckFilled, WarningFilled } from '@element-plus/icons-vue'
import { verRegistroProveedor, registrarProveedor } from '@/api/registroProveedor'

/**
 * Página del link que manda Logística (pública, sin usuario). El proveedor
 * llena sus datos generales y sus cuentas bancarias (como en las hojas
 * «Datos generales» y «Datos bancarios») y crea su clave. Queda pendiente
 * hasta que Logística lo apruebe; después entra con su RUC y su clave.
 */
const route = useRoute()
const token = route.params.token

const estado = ref('cargando') // cargando | formulario | no-existe | listo
const info = ref(null)
const enviando = ref(false)
const errores = ref({})
const resultado = ref(null)

const datos = reactive({
  ruc: '',
  razon_social: '',
  direccion: '',
  distrito: '',
  provincia: '',
  departamento: '',
  celular: '',
  correo: '',
  fecha_inicio_actividad: '',
  actividad_1: '',
  ciiu_1: '',
  actividad_2: '',
  ciiu_2: '',
  actividad_3: '',
  ciiu_3: '',
  comentario: '',
  password: '',
  password_confirmation: '',
})
const cuentas = ref([])
let clave = 0

const cuentaNueva = () => ({
  _k: ++clave,
  banco: '',
  nomenclatura: '',
  numero_cuenta: '',
  cci: '',
  moneda_id: info.value?.monedas?.[0]?.id ?? null,
})

const hoy = new Date()
const fechaFutura = (d) => d > hoy

onMounted(async () => {
  try {
    info.value = (await verRegistroProveedor(token)).data
    cuentas.value = [cuentaNueva()]
    estado.value = 'formulario'
  } catch (e) {
    estado.value = e?.response?.status === 404 ? 'no-existe' : 'error'
  }
})

const err = (k) => errores.value[k]?.[0] || ''
const hayErroresCuentas = computed(() => Object.keys(errores.value).some((k) => k.startsWith('cuentas')))

/** Al escribir: textos en mayúsculas; números sin letras. */
const mayus = (campo) => (v) => (datos[campo] = (v || '').toUpperCase())
const soloNumeros = (campo, largo) => (v) => (datos[campo] = (v || '').replace(/\D/g, '').slice(0, largo))

function agregarCuenta() {
  if (cuentas.value.length >= (info.value?.max_cuentas || 20)) return
  cuentas.value.push(cuentaNueva())
}
function quitarCuenta(i) {
  cuentas.value.splice(i, 1)
  // Los errores de las cuentas se refieren a su posición: se limpian.
  errores.value = Object.fromEntries(Object.entries(errores.value).filter(([k]) => !k.startsWith('cuentas')))
}
function sugerirBancos(texto, responder) {
  const t = (texto || '').toUpperCase()
  responder((info.value?.bancos || []).filter((b) => b.includes(t)).map((value) => ({ value })))
}

async function enviar() {
  errores.value = {}
  enviando.value = true
  try {
    const cuerpo = {
      ...datos,
      cuentas: cuentas.value.map(({ _k, ...c }) => c), // eslint-disable-line no-unused-vars
    }
    const r = await registrarProveedor(token, cuerpo)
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
      </div>

      <form v-else class="space-y-5" @submit.prevent="enviar">
        <p class="text-sm text-gray-600 dark:text-gray-400">
          Llena tus datos tal como figuran en SUNAT y tus cuentas bancarias para los pagos. Al final crea una clave: con tu RUC y esa clave
          entrarás al sistema cuando el área de Logística te apruebe.
        </p>

        <!-- 1. Datos generales -->
        <section class="tarjeta">
          <h2 class="titulo">1. Datos generales</h2>
          <el-form label-position="top" class="grid grid-cols-1 md:grid-cols-6 gap-x-4" @submit.prevent>
            <el-form-item label="RUC" required :error="err('ruc')" class="md:col-span-2">
              <el-input :model-value="datos.ruc" inputmode="numeric" maxlength="11" placeholder="11 números" @update:model-value="soloNumeros('ruc', 11)($event)" />
            </el-form-item>
            <el-form-item label="Nombre o razón social" required :error="err('razon_social')" class="md:col-span-4">
              <el-input :model-value="datos.razon_social" maxlength="200" placeholder="Ej.: PEPITO SAC" @update:model-value="mayus('razon_social')($event)" />
            </el-form-item>
            <el-form-item label="Dirección" required :error="err('direccion')" class="md:col-span-6">
              <el-input :model-value="datos.direccion" maxlength="200" placeholder="Ej.: JR LOS LAURELES S/N" @update:model-value="mayus('direccion')($event)" />
            </el-form-item>
            <el-form-item label="Distrito" required :error="err('distrito')" class="md:col-span-2">
              <el-input :model-value="datos.distrito" maxlength="100" @update:model-value="mayus('distrito')($event)" />
            </el-form-item>
            <el-form-item label="Provincia" required :error="err('provincia')" class="md:col-span-2">
              <el-input :model-value="datos.provincia" maxlength="100" @update:model-value="mayus('provincia')($event)" />
            </el-form-item>
            <el-form-item label="Departamento" required :error="err('departamento')" class="md:col-span-2">
              <el-input :model-value="datos.departamento" maxlength="100" @update:model-value="mayus('departamento')($event)" />
            </el-form-item>
            <el-form-item label="Celular" required :error="err('celular')" class="md:col-span-2">
              <el-input :model-value="datos.celular" inputmode="tel" maxlength="15" placeholder="Ej.: 976286123" @update:model-value="soloNumeros('celular', 15)($event)" />
            </el-form-item>
            <el-form-item label="Correo" required :error="err('correo')" class="md:col-span-2">
              <el-input v-model.trim="datos.correo" type="email" maxlength="150" placeholder="Ej.: ventas@empresa.com" />
            </el-form-item>
            <el-form-item label="Fecha de inicio de actividad" :error="err('fecha_inicio_actividad')" class="md:col-span-2">
              <el-date-picker
                v-model="datos.fecha_inicio_actividad"
                type="date"
                format="DD/MM/YYYY"
                value-format="YYYY-MM-DD"
                placeholder="dd/mm/aaaa"
                :disabled-date="fechaFutura"
                class="!w-full"
              />
            </el-form-item>
          </el-form>

          <div class="subtitulo">Actividad económica según SUNAT</div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div v-for="n in 3" :key="n" class="actividad">
              <el-form label-position="top" @submit.prevent>
                <el-form-item :label="`Actividad ${n}`" :required="n === 1" :error="err(`actividad_${n}`)">
                  <el-input
                    :model-value="datos[`actividad_${n}`]"
                    maxlength="150"
                    :placeholder="n === 1 ? 'Ej.: FERRETERÍA' : 'Opcional'"
                    @update:model-value="mayus(`actividad_${n}`)($event)"
                  />
                </el-form-item>
                <el-form-item label="CIIU" :error="err(`ciiu_${n}`)" class="!mb-0">
                  <el-input
                    :model-value="datos[`ciiu_${n}`]"
                    inputmode="numeric"
                    maxlength="10"
                    placeholder="Ej.: 4752"
                    @update:model-value="soloNumeros(`ciiu_${n}`, 10)($event)"
                  />
                </el-form-item>
              </el-form>
            </div>
          </div>

          <el-form label-position="top" class="mt-4" @submit.prevent>
            <el-form-item label="Comentario" :error="err('comentario')" class="!mb-0">
              <el-input
                :model-value="datos.comentario"
                type="textarea"
                :rows="2"
                maxlength="500"
                show-word-limit
                placeholder="Opcional. Ej.: POR CONTACTO DE GERENTE"
                @update:model-value="mayus('comentario')($event)"
              />
            </el-form-item>
          </el-form>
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

          <div class="overflow-x-auto">
            <table class="bancos">
              <thead>
                <tr>
                  <th class="w-12">Ítem</th>
                  <th>Banco</th>
                  <th class="w-40">Nomenclatura</th>
                  <th>Número de cuenta</th>
                  <th>CCI ({{ info?.largo_cci || 20 }} números)</th>
                  <th class="w-28">Moneda</th>
                  <th class="w-12"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!cuentas.length">
                  <td colspan="7" class="text-center text-gray-500 py-4">Agrega al menos una cuenta con «Agregar ítem».</td>
                </tr>
                <tr v-for="(c, i) in cuentas" :key="c._k">
                  <td class="text-center">{{ i + 1 }}</td>
                  <td>
                    <el-autocomplete
                      :model-value="c.banco"
                      :fetch-suggestions="sugerirBancos"
                      maxlength="100"
                      placeholder="Ej.: BCP"
                      :class="{ 'con-error': err(`cuentas.${i}.banco`) }"
                      class="w-full"
                      @update:model-value="(v) => (c.banco = (v || '').toUpperCase())"
                      @select="(s) => (c.banco = s.value)"
                    />
                    <div v-if="err(`cuentas.${i}.banco`)" class="msg-error">{{ err(`cuentas.${i}.banco`) }}</div>
                  </td>
                  <td>
                    <el-select v-model="c.nomenclatura" placeholder="Elige" :class="{ 'con-error': err(`cuentas.${i}.nomenclatura`) }">
                      <el-option v-for="n in info?.nomenclaturas || []" :key="n" :label="n" :value="n" />
                    </el-select>
                    <div v-if="err(`cuentas.${i}.nomenclatura`)" class="msg-error">{{ err(`cuentas.${i}.nomenclatura`) }}</div>
                  </td>
                  <td>
                    <el-input
                      :model-value="c.numero_cuenta"
                      maxlength="30"
                      inputmode="numeric"
                      placeholder="Ej.: 191-2345678-0-12"
                      :class="{ 'con-error': err(`cuentas.${i}.numero_cuenta`) }"
                      @update:model-value="(v) => (c.numero_cuenta = (v || '').replace(/[^\d-]/g, ''))"
                    />
                    <div v-if="err(`cuentas.${i}.numero_cuenta`)" class="msg-error">{{ err(`cuentas.${i}.numero_cuenta`) }}</div>
                  </td>
                  <td>
                    <el-input
                      :model-value="c.cci"
                      :maxlength="info?.largo_cci || 20"
                      inputmode="numeric"
                      placeholder="Opcional"
                      :class="{ 'con-error': err(`cuentas.${i}.cci`) }"
                      @update:model-value="(v) => (c.cci = (v || '').replace(/\D/g, ''))"
                    />
                    <div v-if="err(`cuentas.${i}.cci`)" class="msg-error">{{ err(`cuentas.${i}.cci`) }}</div>
                  </td>
                  <td>
                    <el-select v-model="c.moneda_id" placeholder="Elige" :class="{ 'con-error': err(`cuentas.${i}.moneda_id`) }">
                      <el-option v-for="m in info?.monedas || []" :key="m.id" :label="m.codigo" :value="m.id">
                        <span>{{ m.codigo }}</span>
                        <span class="text-xs text-gray-500 ml-2">{{ m.nombre }}</span>
                      </el-option>
                    </el-select>
                    <div v-if="err(`cuentas.${i}.moneda_id`)" class="msg-error">{{ err(`cuentas.${i}.moneda_id`) }}</div>
                  </td>
                  <td class="text-center">
                    <el-button link type="danger" :icon="Delete" title="Quitar esta cuenta" @click="quitarCuenta(i)" />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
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
/* Mensajes de error debajo del campo, sin encimarse con el siguiente. */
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
.subtitulo {
  font-weight: 600;
  color: #0f6b94;
  margin: 4px 0 8px;
}
.actividad {
  border: 1px solid var(--el-border-color-lighter);
  border-radius: 10px;
  padding: 10px 12px;
}
.bancos {
  width: 100%;
  min-width: 860px;
  border-collapse: collapse;
  font-size: 13px;
}
.bancos th {
  background: #00b0f0;
  color: #002060;
  font-weight: 600;
  padding: 6px 8px;
  text-align: left;
  border: 1px solid #002060;
}
.bancos td {
  border: 1px solid var(--el-border-color);
  padding: 6px;
  vertical-align: top;
}
.bancos :deep(.el-select),
.bancos :deep(.el-autocomplete) {
  width: 100%;
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper),
.con-error:deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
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
