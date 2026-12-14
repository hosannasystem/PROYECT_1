<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import StaffLayout from '@/layouts/StaffLayout.vue'
import {
  listarEmpresas,
  crearEmpresa,
  actualizarEmpresa,
  subirLogoEmpresa,
  quitarLogoEmpresa,
  cambiarEstadoEmpresa,
  restablecerPasswordGerente,
} from '@/api/empresas'
import { listarDepartamentos, listarProvincias, listarDistritos } from '@/api/ubigeo'
import { usePaginacion } from '@/composables/usePaginacion'
import { coincideTexto } from '@/utils/texto'
import { Plus, Search, Picture, Delete, CopyDocument, OfficeBuilding, Key } from '@element-plus/icons-vue'

const LOGO_MAX_MB = 2
const LOGO_TIPOS = ['image/jpeg', 'image/png', 'image/webp']

// ---------- Lista ----------
const empresas = ref([])
const cargando = ref(false)
const busqueda = ref('')

const empresasFiltradas = computed(() =>
  empresas.value.filter(
    (e) => coincideTexto(e.razon_social, busqueda.value) || coincideTexto(e.ruc, busqueda.value)
  )
)
const { paginaActual, tamanoPagina, datosPaginados: empresasPaginadas } = usePaginacion(empresasFiltradas)

function ubicacion(empresa) {
  const d = empresa.distrito
  return d ? `${d.nombre}, ${d.provincia?.nombre}, ${d.provincia?.departamento?.nombre}` : '—'
}

async function cargar() {
  cargando.value = true
  try {
    const { data } = await listarEmpresas()
    empresas.value = data
    // Si el panel de detalles está abierto, mostrar los datos recién guardados.
    if (detalle.value) detalle.value = data.find((e) => e.id === detalle.value.id) || null
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista de empresas.')
  } finally {
    cargando.value = false
  }
}

// ---------- Detalles (panel lateral al hacer clic en una fila) ----------
const detalle = ref(null)
const detalleVisible = ref(false)

function verDetalle(empresa) {
  detalle.value = empresa
  detalleVisible.value = true
}

function fecha(valor) {
  return valor
    ? new Date(valor).toLocaleString('es-PE', { day: '2-digit', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })
    : '—'
}

// ---------- Ubigeo (desplegables en cascada) ----------
const departamentos = ref([])
const provincias = ref([])
const distritos = ref([])

async function cargarDepartamentos() {
  if (departamentos.value.length) return
  const { data } = await listarDepartamentos()
  departamentos.value = data
}

async function alCambiarDepartamento(id) {
  form.value.provincia_id = ''
  form.value.distrito_id = ''
  provincias.value = []
  distritos.value = []
  if (id) provincias.value = (await listarProvincias(id)).data
}

async function alCambiarProvincia(id) {
  form.value.distrito_id = ''
  distritos.value = []
  if (id) distritos.value = (await listarDistritos(id)).data
}

// ---------- Formulario ----------
const dialogoVisible = ref(false)
const guardando = ref(false)
const editando = ref(null) // null = creando
const errores = ref({}) // errores por campo que devuelve el backend
const inputLogo = ref(null)

const formVacio = () => ({
  razon_social: '',
  ruc: '',
  direccion: '',
  departamento_id: '',
  provincia_id: '',
  distrito_id: '',
  correo: '',
  telefono: '',
  gerente_nombre: '',
  gerente_correo: '',
})
const form = ref(formVacio())

// Logo: archivo nuevo elegido, vista previa, y si se pidió quitar el actual.
const logoArchivo = ref(null)
const logoPreview = ref(null)
const quitarLogo = ref(false)

function limpiarLogo() {
  if (logoArchivo.value && logoPreview.value) URL.revokeObjectURL(logoPreview.value)
  logoArchivo.value = null
  logoPreview.value = null
  quitarLogo.value = false
}

async function abrirNuevo() {
  editando.value = null
  errores.value = {}
  form.value = formVacio()
  limpiarLogo()
  provincias.value = []
  distritos.value = []
  dialogoVisible.value = true
  await cargarDepartamentos()
}

async function abrirEditar(empresa) {
  editando.value = empresa
  errores.value = {}
  limpiarLogo()
  logoPreview.value = empresa.logo_url

  const distrito = empresa.distrito
  const provinciaId = distrito?.provincia?.id || ''
  const departamentoId = distrito?.provincia?.departamento?.id || ''

  form.value = {
    ...formVacio(),
    razon_social: empresa.razon_social,
    ruc: empresa.ruc,
    direccion: empresa.direccion,
    departamento_id: departamentoId,
    provincia_id: provinciaId,
    distrito_id: empresa.distrito_id,
    correo: empresa.correo,
    telefono: empresa.telefono,
  }
  dialogoVisible.value = true

  // Precargar las listas para que los desplegables muestren lo guardado.
  const [, prov, dist] = await Promise.all([
    cargarDepartamentos(),
    departamentoId ? listarProvincias(departamentoId) : { data: [] },
    provinciaId ? listarDistritos(provinciaId) : { data: [] },
  ])
  provincias.value = prov.data
  distritos.value = dist.data
}

function elegirLogo() {
  inputLogo.value?.click()
}

function alElegirLogo(evento) {
  const archivo = evento.target.files?.[0]
  evento.target.value = '' // permite volver a elegir el mismo archivo
  if (!archivo) return

  if (!LOGO_TIPOS.includes(archivo.type)) {
    ElMessage.warning('El logo debe ser una imagen JPG, PNG o WEBP.')
    return
  }
  if (archivo.size > LOGO_MAX_MB * 1024 * 1024) {
    ElMessage.warning(`El logo no debe pesar más de ${LOGO_MAX_MB} MB.`)
    return
  }

  limpiarLogo()
  logoArchivo.value = archivo
  logoPreview.value = URL.createObjectURL(archivo)
}

function borrarLogo() {
  limpiarLogo()
  quitarLogo.value = !!editando.value?.logo_url
}

function datosEmpresa() {
  const { razon_social, ruc, direccion, distrito_id, correo, telefono } = form.value
  return { razon_social, ruc, direccion, distrito_id, correo, telefono }
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    if (editando.value) {
      const id = editando.value.id
      await actualizarEmpresa(id, datosEmpresa())
      if (logoArchivo.value) await subirLogoEmpresa(id, logoArchivo.value)
      else if (quitarLogo.value) await quitarLogoEmpresa(id)
      dialogoVisible.value = false
      ElMessage.success('Empresa actualizada.')
    } else {
      const datos = new FormData()
      Object.entries({ ...datosEmpresa(), gerente_nombre: form.value.gerente_nombre, gerente_correo: form.value.gerente_correo })
        .forEach(([campo, valor]) => datos.append(campo, valor ?? ''))
      if (logoArchivo.value) datos.append('logo', logoArchivo.value)

      const { data } = await crearEmpresa(datos)
      dialogoVisible.value = false
      mostrarAcceso(data.empresa, data.acceso_gerente)
    }
    limpiarLogo()
    await cargar()
  } catch (e) {
    if (e?.response?.status === 422) {
      errores.value = e.response.data.errors || {}
      ElMessage.warning('Revisa los campos marcados en rojo.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar la empresa.')
    }
  } finally {
    guardando.value = false
  }
}

// ---------- Datos de acceso del gerente (se muestran una sola vez) ----------
const accesoVisible = ref(false)
const acceso = ref(null)

function mostrarAcceso(empresa, datos, titulo = 'Empresa creada') {
  acceso.value = { titulo, empresa: empresa.razon_social, ...datos, url: window.location.origin }
  accesoVisible.value = true
}

// ---------- Restablecer contraseña del gerente ----------
const restableciendo = ref(false)

async function restablecerPassword(empresa) {
  try {
    await ElMessageBox.confirm(
      `Se generará una nueva contraseña temporal para ${empresa.gerente.name}. La anterior dejará de funcionar y se cerrarán sus sesiones abiertas. ¿Continuar?`,
      'Restablecer contraseña del gerente',
      { confirmButtonText: 'Restablecer', cancelButtonText: 'Cancelar', type: 'warning' }
    )
  } catch {
    return
  }
  restableciendo.value = true
  try {
    const { data } = await restablecerPasswordGerente(empresa.id)
    mostrarAcceso(data.empresa, data.acceso_gerente, 'Contraseña restablecida')
    await cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo restablecer la contraseña.')
  } finally {
    restableciendo.value = false
  }
}

const textoAcceso = computed(() =>
  acceso.value
    ? `Acceso a HOSANNA SYSTEM — ${acceso.value.empresa}\n` +
      `Página: ${acceso.value.url}\n` +
      `Correo: ${acceso.value.correo}\n` +
      `Contraseña temporal: ${acceso.value.password_temporal}\n` +
      `Al ingresar por primera vez, el sistema te pedirá cambiarla.`
    : ''
)

// Respaldo para navegadores que bloquean navigator.clipboard (sin HTTPS, por ejemplo).
function copiarConRespaldo(texto) {
  const area = document.createElement('textarea')
  area.value = texto
  area.setAttribute('readonly', '')
  area.style.position = 'fixed'
  area.style.opacity = '0'
  document.body.appendChild(area)
  area.select()
  const ok = document.execCommand('copy')
  document.body.removeChild(area)
  return ok
}

async function copiarAcceso() {
  let copiado = false
  try {
    await navigator.clipboard.writeText(textoAcceso.value)
    copiado = true
  } catch {
    copiado = copiarConRespaldo(textoAcceso.value)
  }
  if (copiado) ElMessage.success('Datos de acceso copiados.')
  else ElMessage.warning('No se pudo copiar automáticamente: selecciona el texto y cópialo a mano.')
}

async function cerrarAcceso() {
  try {
    await ElMessageBox.confirm(
      'Después de cerrar esta ventana ya no se podrá ver la contraseña temporal. ¿Ya la copiaste?',
      'Antes de cerrar',
      { confirmButtonText: 'Sí, cerrar', cancelButtonText: 'Volver', type: 'warning' }
    )
    accesoVisible.value = false
    acceso.value = null
  } catch {
    /* sigue abierta */
  }
}

// ---------- Activar / desactivar ----------
async function alternarEstado(empresa) {
  const activar = !empresa.activo
  try {
    await ElMessageBox.confirm(
      activar
        ? `¿Activar "${empresa.razon_social}"? Su gente podrá volver a ingresar.`
        : `¿Desactivar "${empresa.razon_social}"? Nadie de esta empresa podrá ingresar y se cerrarán sus sesiones abiertas. Sus datos se conservan.`,
      activar ? 'Activar empresa' : 'Desactivar empresa',
      { confirmButtonText: activar ? 'Activar' : 'Desactivar', cancelButtonText: 'Cancelar', type: activar ? 'info' : 'warning' }
    )
    await cambiarEstadoEmpresa(empresa.id, activar)
    ElMessage.success(activar ? 'Empresa activada.' : 'Empresa desactivada.')
    await cargar()
  } catch (e) {
    if (e !== 'cancel') ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar el estado.')
  }
}

onMounted(cargar)
</script>

<template>
  <StaffLayout>
    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Empresas</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Empresas del sistema y su gerente.</p>
      </div>
      <el-button type="primary" :icon="Plus" @click="abrirNuevo" class="self-start sm:self-auto">Nueva empresa</el-button>
    </div>

    <el-input v-model="busqueda" :prefix-icon="Search" placeholder="Buscar por nombre o RUC..." clearable class="mb-4 max-w-sm" />

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="empresasPaginadas"
        v-loading="cargando"
        row-class-name="cursor-pointer"
        @row-click="verDetalle" empty-text="Todavía no hay empresas. Crea la primera con «Nueva empresa».">
        <el-table-column label="Empresa" min-width="230">
          <template #default="{ row }">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 shrink-0 rounded-lg bg-gray-100 dark:bg-gray-800 flex items-center justify-center overflow-hidden">
                <img v-if="row.logo_url" :src="row.logo_url" alt="" class="w-full h-full object-contain" />
                <el-icon v-else class="text-gray-400"><OfficeBuilding /></el-icon>
              </div>
              <div class="min-w-0">
                <div class="font-medium truncate">{{ row.razon_social }}</div>
                <div class="text-xs text-gray-500">RUC {{ row.ruc }}</div>
              </div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Ubicación" min-width="180">
          <template #default="{ row }">
            <div class="text-sm">{{ ubicacion(row) }}</div>
            <div class="text-xs text-gray-500 truncate">{{ row.direccion }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Contacto" min-width="180">
          <template #default="{ row }">
            <div class="text-sm truncate">{{ row.correo }}</div>
            <div class="text-xs text-gray-500">{{ row.telefono }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Gerente" min-width="170">
          <template #default="{ row }">
            <template v-if="row.gerente">
              <div class="text-sm truncate">{{ row.gerente.name }}</div>
              <div class="text-xs text-gray-500 truncate">{{ row.gerente.email }}</div>
            </template>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="Estado" width="110" align="center">
          <template #default="{ row }">
            <el-tag :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Activa' : 'Inactiva' }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Acciones" width="190">
          <template #default="{ row }">
            <el-button size="small" @click.stop="abrirEditar(row)">Editar</el-button>
            <el-button size="small" :type="row.activo ? 'danger' : 'success'" plain @click.stop="alternarEstado(row)">
              {{ row.activo ? 'Desactivar' : 'Activar' }}
            </el-button>
          </template>
        </el-table-column>
      </el-table>
      <div class="flex justify-end p-3 border-t border-gray-200 dark:border-gray-800">
        <el-pagination
          v-model:current-page="paginaActual"
          v-model:page-size="tamanoPagina"
          :page-sizes="[15, 30, 50, 100]"
          :total="empresasFiltradas.length"
          layout="sizes, prev, pager, next"
        />
      </div>
    </div>

    <!-- Detalles de la empresa -->
    <el-drawer v-model="detalleVisible" title="Detalles de la empresa" size="min(460px, 100vw)">
      <template v-if="detalle">
        <div class="flex items-center gap-4 mb-6">
          <div class="w-20 h-20 shrink-0 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center overflow-hidden">
            <img v-if="detalle.logo_url" :src="detalle.logo_url" alt="Logo" class="w-full h-full object-contain" />
            <el-icon v-else :size="32" class="text-gray-400"><OfficeBuilding /></el-icon>
          </div>
          <div class="min-w-0">
            <div class="text-lg font-semibold leading-tight">{{ detalle.razon_social }}</div>
            <div class="text-sm text-gray-500 mb-1">RUC {{ detalle.ruc }}</div>
            <el-tag :type="detalle.activo ? 'success' : 'info'" size="small">{{ detalle.activo ? 'Activa' : 'Inactiva' }}</el-tag>
          </div>
        </div>

        <h3 class="text-sm font-semibold text-brand-primary dark:text-gray-200 mb-2 pb-1 border-b border-gray-200 dark:border-gray-800">Contacto</h3>
        <dl class="grid grid-cols-[110px_1fr] gap-y-2 text-sm mb-5">
          <dt class="text-gray-500">Correo</dt>
          <dd class="break-all">{{ detalle.correo }}</dd>
          <dt class="text-gray-500">Teléfono</dt>
          <dd>{{ detalle.telefono }}</dd>
        </dl>

        <h3 class="text-sm font-semibold text-brand-primary dark:text-gray-200 mb-2 pb-1 border-b border-gray-200 dark:border-gray-800">Ubicación</h3>
        <dl class="grid grid-cols-[110px_1fr] gap-y-2 text-sm mb-5">
          <dt class="text-gray-500">Dirección</dt>
          <dd>{{ detalle.direccion }}</dd>
          <dt class="text-gray-500">Distrito</dt>
          <dd>{{ detalle.distrito?.nombre || '—' }}</dd>
          <dt class="text-gray-500">Provincia</dt>
          <dd>{{ detalle.distrito?.provincia?.nombre || '—' }}</dd>
          <dt class="text-gray-500">Departamento</dt>
          <dd>{{ detalle.distrito?.provincia?.departamento?.nombre || '—' }}</dd>
        </dl>

        <h3 class="text-sm font-semibold text-brand-primary dark:text-gray-200 mb-2 pb-1 border-b border-gray-200 dark:border-gray-800">Gerente</h3>
        <dl v-if="detalle.gerente" class="grid grid-cols-[110px_1fr] gap-y-2 text-sm mb-5">
          <dt class="text-gray-500">Nombre</dt>
          <dd>{{ detalle.gerente.name }}</dd>
          <dt class="text-gray-500">Correo</dt>
          <dd class="break-all">{{ detalle.gerente.email }}</dd>
          <dt class="text-gray-500">Cuenta</dt>
          <dd>
            <el-tag :type="detalle.gerente.activo ? 'success' : 'info'" size="small">{{ detalle.gerente.activo ? 'Activa' : 'Inactiva' }}</el-tag>
          </dd>
          <dt class="text-gray-500">Contraseña</dt>
          <dd>
            <el-tag v-if="detalle.gerente.debe_cambiar_password" type="warning" size="small">Temporal — aún no ingresó</el-tag>
            <el-tag v-else type="success" size="small">Ya la cambió</el-tag>
          </dd>
          <dt></dt>
          <dd>
            <el-button size="small" :icon="Key" :loading="restableciendo" @click="restablecerPassword(detalle)">
              Restablecer contraseña
            </el-button>
          </dd>
        </dl>
        <p v-else class="text-sm text-gray-400 mb-5">Sin gerente.</p>

        <h3 class="text-sm font-semibold text-brand-primary dark:text-gray-200 mb-2 pb-1 border-b border-gray-200 dark:border-gray-800">Registro</h3>
        <dl class="grid grid-cols-[110px_1fr] gap-y-2 text-sm">
          <dt class="text-gray-500">Creada</dt>
          <dd>{{ fecha(detalle.created_at) }}</dd>
          <dt class="text-gray-500">Modificada</dt>
          <dd>{{ fecha(detalle.updated_at) }}</dd>
        </dl>
      </template>

      <template #footer>
        <div v-if="detalle" class="flex justify-end gap-2">
          <el-button :type="detalle.activo ? 'danger' : 'success'" plain @click="alternarEstado(detalle)">
            {{ detalle.activo ? 'Desactivar' : 'Activar' }}
          </el-button>
          <el-button type="primary" @click="abrirEditar(detalle)">Editar</el-button>
        </div>
      </template>
    </el-drawer>

    <!-- Crear / editar empresa -->
    <el-dialog
      v-model="dialogoVisible"
      :title="editando ? 'Editar empresa' : 'Nueva empresa'"
      width="95%"
      style="max-width: 760px"
      :close-on-click-modal="false"
    >
      <el-form :model="form" label-position="top" @submit.prevent>
        <h3 class="text-sm font-semibold text-brand-primary dark:text-gray-200 mb-3 mt-2 pb-1 border-b border-gray-200 dark:border-gray-800">Datos de la empresa</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
          <el-form-item label="Nombre (razón social)" required :error="errores.razon_social?.[0]" class="sm:col-span-2">
            <el-input v-model="form.razon_social" placeholder="Ej.: LOS LOROS SAC" maxlength="150" />
          </el-form-item>
          <el-form-item label="RUC" required :error="errores.ruc?.[0]">
            <el-input v-model="form.ruc" placeholder="11 dígitos" maxlength="11" inputmode="numeric" />
          </el-form-item>
          <el-form-item label="Teléfono" required :error="errores.telefono?.[0]">
            <el-input v-model="form.telefono" placeholder="Ej.: 986989989" maxlength="15" inputmode="numeric" />
          </el-form-item>
          <el-form-item label="Correo" required :error="errores.correo?.[0]" class="sm:col-span-2">
            <el-input v-model="form.correo" type="email" placeholder="Ej.: contacto@empresa.com" maxlength="150" />
          </el-form-item>
        </div>

        <h3 class="text-sm font-semibold text-brand-primary dark:text-gray-200 mb-3 mt-2 pb-1 border-b border-gray-200 dark:border-gray-800">Ubicación</h3>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-4">
          <el-form-item label="Departamento" required>
            <el-select v-model="form.departamento_id" filterable placeholder="Elegir" class="w-full" @change="alCambiarDepartamento">
              <el-option v-for="d in departamentos" :key="d.id" :value="d.id" :label="d.nombre" />
            </el-select>
          </el-form-item>
          <el-form-item label="Provincia" required>
            <el-select
              v-model="form.provincia_id"
              filterable
              :placeholder="form.departamento_id ? 'Elegir' : 'Primero el departamento'"
              :disabled="!form.departamento_id"
              class="w-full"
              @change="alCambiarProvincia"
            >
              <el-option v-for="p in provincias" :key="p.id" :value="p.id" :label="p.nombre" />
            </el-select>
          </el-form-item>
          <el-form-item label="Distrito" required :error="errores.distrito_id?.[0]">
            <el-select
              v-model="form.distrito_id"
              filterable
              :placeholder="form.provincia_id ? 'Elegir' : 'Primero la provincia'"
              :disabled="!form.provincia_id"
              class="w-full"
            >
              <el-option v-for="d in distritos" :key="d.id" :value="d.id" :label="d.nombre" />
            </el-select>
          </el-form-item>
          <el-form-item label="Dirección" required :error="errores.direccion?.[0]" class="sm:col-span-3">
            <el-input v-model="form.direccion" placeholder="Ej.: JR. MARANATA S/N" maxlength="200" />
          </el-form-item>
        </div>

        <h3 class="text-sm font-semibold text-brand-primary dark:text-gray-200 mb-3 mt-2 pb-1 border-b border-gray-200 dark:border-gray-800">Logo <span class="font-normal text-gray-400">(opcional)</span></h3>
        <el-form-item :error="errores.logo?.[0]">
          <div class="flex items-center gap-4">
            <div class="w-24 h-24 rounded-xl border border-dashed border-gray-300 dark:border-gray-700 flex items-center justify-center overflow-hidden bg-gray-50 dark:bg-gray-800">
              <img v-if="logoPreview" :src="logoPreview" alt="Logo" class="w-full h-full object-contain" />
              <el-icon v-else :size="28" class="text-gray-400"><Picture /></el-icon>
            </div>
            <div class="flex flex-col gap-2">
              <div>
                <el-button :icon="Picture" @click="elegirLogo">{{ logoPreview ? 'Cambiar logo' : 'Subir logo' }}</el-button>
                <el-button v-if="logoPreview" :icon="Delete" type="danger" plain @click="borrarLogo">Quitar</el-button>
              </div>
              <span class="text-xs text-gray-500">JPG, PNG o WEBP, hasta {{ LOGO_MAX_MB }} MB.</span>
              <span v-if="quitarLogo" class="text-xs text-amber-600">El logo actual se quitará al guardar.</span>
            </div>
            <input ref="inputLogo" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="alElegirLogo" />
          </div>
        </el-form-item>

        <h3 class="text-sm font-semibold text-brand-primary dark:text-gray-200 mb-3 mt-2 pb-1 border-b border-gray-200 dark:border-gray-800">Gerente</h3>
        <template v-if="!editando">
          <p class="text-xs text-gray-500 mb-3">
            Se creará su cuenta automáticamente con una contraseña temporal, que deberá cambiar en su primer ingreso.
          </p>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
            <el-form-item label="Nombre completo" required :error="errores.gerente_nombre?.[0]">
              <el-input v-model="form.gerente_nombre" placeholder="Ej.: Juan Pérez" maxlength="100" />
            </el-form-item>
            <el-form-item label="Correo (será su usuario)" required :error="errores.gerente_correo?.[0]">
              <el-input v-model="form.gerente_correo" type="email" placeholder="Ej.: gerente@empresa.com" maxlength="150" />
            </el-form-item>
          </div>
        </template>
        <div v-else class="text-sm">
          <template v-if="editando.gerente">
            <span class="font-medium">{{ editando.gerente.name }}</span>
            <span class="text-gray-500"> — {{ editando.gerente.email }}</span>
          </template>
          <span v-else class="text-gray-400">Sin gerente</span>
        </div>
      </el-form>

      <template #footer>
        <el-button @click="dialogoVisible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>

    <!-- Datos de acceso del gerente (empresa recién creada o contraseña restablecida) -->
    <el-dialog
      v-model="accesoVisible"
      :title="acceso?.titulo || 'Empresa creada'"
      width="95%"
      style="max-width: 480px"
      :close-on-click-modal="false"
      :close-on-press-escape="false"
      :show-close="false"
    >
      <template v-if="acceso">
        <el-alert type="warning" :closable="false" show-icon class="mb-4">
          Copia estos datos y entrégaselos al gerente. La contraseña temporal <b>solo se muestra ahora</b>.
        </el-alert>
        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
          <dt class="text-gray-500">Empresa</dt>
          <dd class="font-medium">{{ acceso.empresa }}</dd>
          <dt class="text-gray-500">Gerente</dt>
          <dd>{{ acceso.nombre }}</dd>
          <dt class="text-gray-500">Página</dt>
          <dd>{{ acceso.url }}</dd>
          <dt class="text-gray-500">Correo</dt>
          <dd class="font-mono">{{ acceso.correo }}</dd>
          <dt class="text-gray-500">Contraseña</dt>
          <dd class="font-mono text-base font-semibold tracking-wider">{{ acceso.password_temporal }}</dd>
        </dl>
      </template>
      <template #footer>
        <el-button :icon="CopyDocument" type="primary" @click="copiarAcceso">Copiar datos</el-button>
        <el-button @click="cerrarAcceso">Cerrar</el-button>
      </template>
    </el-dialog>
  </StaffLayout>
</template>

