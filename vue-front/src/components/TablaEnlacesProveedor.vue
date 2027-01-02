<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, CopyDocument, Delete, EditPen } from '@element-plus/icons-vue'
import {
  listarEnlacesProveedor,
  crearEnlaceProveedor,
  actualizarEnlaceProveedor,
  eliminarEnlaceProveedor,
} from '@/api/proveedores'
import { listarRubros } from '@/api/rubrosProveedor'
import ElegirRubros from '@/components/ElegirRubros.vue'

/**
 * «Crear link para proveedor» (Logística). Cada link se copia y se manda
 * al proveedor (WhatsApp, correo); con él llena sus datos y crea su clave.
 * Antes se elige qué tipo de proveedor será (uno o varios rubros): el que
 * se registra con él queda con esos rubros.
 * Un link sirve para varios proveedores. No vence: se desactiva o se
 * elimina cuando se quiera (los proveedores ya registrados se quedan).
 */
const enlaces = ref([])
const cargando = ref(false)
const creando = ref(false)
const ocupado = ref(null)
const nombreNuevo = ref('')
const rubros = ref([])
const rubrosNuevo = ref([])
const cambiando = ref(null) // el link al que se le cambian los rubros
const dlgRubros = computed({ get: () => !!cambiando.value, set: (v) => !v && (cambiando.value = null) })

async function cargar() {
  cargando.value = true
  try {
    const [e, r] = await Promise.all([listarEnlacesProveedor(), listarRubros()])
    enlaces.value = e.data
    rubros.value = r.data.filter((x) => x.activo)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los links.')
  } finally {
    cargando.value = false
  }
}

async function crear() {
  if (!rubrosNuevo.value.length) return ElMessage.warning('Elige primero qué tipo de proveedor será.')
  creando.value = true
  try {
    const { data } = await crearEnlaceProveedor(nombreNuevo.value.trim(), rubrosNuevo.value)
    enlaces.value.unshift(data)
    nombreNuevo.value = ''
    rubrosNuevo.value = []
    await copiar(data.url, 'Link creado y copiado. Pégalo en WhatsApp o en un correo para el proveedor.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.rubros?.[0] || e?.response?.data?.message || 'No se pudo crear el link.')
  } finally {
    creando.value = false
  }
}

async function copiar(url, aviso = 'Link copiado.') {
  try {
    await navigator.clipboard.writeText(url)
  } catch {
    // Navegadores que no dejan usar el portapapeles: copiar a la antigua.
    const caja = document.createElement('textarea')
    caja.value = url
    caja.setAttribute('readonly', '')
    caja.style.position = 'fixed'
    caja.style.opacity = '0'
    document.body.appendChild(caja)
    caja.select()
    const ok = document.execCommand('copy')
    caja.remove()
    if (!ok) {
      // Último recurso: mostrar el link completo para copiarlo a mano.
      ElMessageBox.alert(url, 'Copia este link', {
        confirmButtonText: 'Listo',
        customClass: 'caja-link',
      }).catch(() => {})
      return
    }
  }
  ElMessage.success(aviso)
}

function reemplazar(data) {
  const i = enlaces.value.findIndex((e) => e.id === data.id)
  if (i >= 0) enlaces.value[i] = data
}

async function cambiarActivo(enlace, activo) {
  ocupado.value = enlace.id
  try {
    const { data } = await actualizarEnlaceProveedor(enlace.id, { activo })
    reemplazar(data)
    ElMessage.success(activo ? 'Link activado: ya se puede usar.' : 'Link desactivado: ya no se puede usar para registrarse.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar el estado del link.')
  } finally {
    ocupado.value = null
  }
}

async function guardarRubros(ids) {
  try {
    reemplazar((await actualizarEnlaceProveedor(cambiando.value.id, { rubros: ids })).data)
    ElMessage.success('Guardado. Vale para los que se registren desde ahora.')
    return true
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.rubros?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  }
}

async function cambiarNombre(enlace) {
  let valor
  try {
    ;({ value: valor } = await ElMessageBox.prompt('Para reconocer el link (ej.: FERRETERÍAS). Puede quedar vacío.', 'Nombre del link', {
      inputValue: enlace.nombre || '',
      inputPlaceholder: 'Sin nombre',
      inputValidator: (v) => (v || '').trim().length <= 100 || 'Máximo 100 caracteres.',
      confirmButtonText: 'Guardar',
      cancelButtonText: 'Cancelar',
    }))
  } catch {
    return
  }
  ocupado.value = enlace.id
  try {
    const { data } = await actualizarEnlaceProveedor(enlace.id, { nombre: (valor || '').trim() || null })
    reemplazar(data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar el nombre.')
  } finally {
    ocupado.value = null
  }
}

async function eliminar(enlace) {
  const registrados = enlace.proveedores_count
    ? ` Los ${enlace.proveedores_count} proveedor(es) que ya se registraron con él se quedan.`
    : ''
  try {
    await ElMessageBox.confirm(`El link dejará de funcionar para siempre.${registrados} ¿Eliminarlo?`, 'Eliminar link', {
      confirmButtonText: 'Sí, eliminar',
      cancelButtonText: 'Volver',
      type: 'warning',
    })
  } catch {
    return
  }
  ocupado.value = enlace.id
  try {
    await eliminarEnlaceProveedor(enlace.id)
    enlaces.value = enlaces.value.filter((e) => e.id !== enlace.id)
    ElMessage.success('Link eliminado.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo eliminar el link.')
  } finally {
    ocupado.value = null
  }
}

const fecha = (iso) => (iso ? new Date(iso).toLocaleDateString('es-PE', { day: '2-digit', month: '2-digit', year: 'numeric' }) : '')

onMounted(cargar)
</script>

<template>
  <div>
    <div class="mb-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <p class="mb-1 font-semibold">¿Qué tipo de proveedor será?</p>
      <p class="mb-2 text-sm text-gray-500">Marca uno o varios. Quien se registre con el link queda con lo que marques aquí.</p>
      <el-checkbox-group v-model="rubrosNuevo" data-rubros-link>
        <el-checkbox v-for="r in rubros" :key="r.id" :value="r.id" :data-rubro="r.nombre">{{ r.nombre }}</el-checkbox>
      </el-checkbox-group>
      <p v-if="!cargando && !rubros.length" class="text-sm text-amber-600">No hay rubros activos: créalos en «Rubros de proveedores».</p>
    <div class="mt-3 flex flex-wrap items-center gap-2">
      <el-input
        v-model="nombreNuevo"
        maxlength="100"
        clearable
        placeholder="Nombre del link (opcional), ej.: FERRETERÍAS"
        class="nombre-link"
        @input="(v) => (nombreNuevo = (v || '').toUpperCase())"
        @keyup.enter="crear"
      />
      <el-button type="primary" :icon="Plus" :loading="creando" :disabled="!rubrosNuevo.length" data-crear-link @click="crear">Crear link</el-button>
      <span v-if="!rubrosNuevo.length" class="text-sm text-gray-500">Elige el tipo de proveedor para poder crearlo.</span>
    </div>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="enlaces"
        row-key="id"
        v-loading="cargando"
        border
        class="tabla-excel"
        :row-class-name="({ row }) => (row.activo ? '' : 'fila-inactiva')"
        empty-text="Todavía no hay links. Usa «Crear link»."
      >
        <el-table-column label="Ítem" width="64" align="center">
          <template #default="{ $index }">{{ $index + 1 }}</template>
        </el-table-column>
        <el-table-column label="Nombre" min-width="170">
          <template #default="{ row }">
            <span>{{ row.nombre || '—' }}</span>
            <el-button link :icon="EditPen" class="ml-1" title="Cambiar nombre" :disabled="ocupado === row.id" @click="cambiarNombre(row)" />
          </template>
        </el-table-column>
        <el-table-column label="Tipo de proveedor" min-width="215">
          <template #default="{ row }">
            <el-tag v-for="r in row.rubros" :key="r.id" size="small" class="mr-1">{{ r.nombre }}</el-tag>
            <el-button link type="primary" size="small" :disabled="ocupado === row.id" @click="cambiando = row">{{ row.rubros.length ? 'Cambiar' : 'Elegir' }}</el-button>
          </template>
        </el-table-column>
        <el-table-column label="Link" min-width="260">
          <template #default="{ row }">
            <div class="flex items-center gap-2">
              <span class="link-texto" :title="row.url">{{ row.url }}</span>
              <el-button size="small" :icon="CopyDocument" :disabled="!row.activo" @click="copiar(row.url)">Copiar</el-button>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Proveedores registrados" width="120" align="center" prop="proveedores_count" />
        <el-table-column label="Creado" width="160">
          <template #default="{ row }">
            <div>{{ fecha(row.created_at) }}</div>
            <div v-if="row.creado_por" class="text-xs text-gray-500">{{ row.creado_por }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Estado" width="130" align="center">
          <template #default="{ row }">
            <el-switch
              :model-value="row.activo"
              :loading="ocupado === row.id"
              inline-prompt
              active-text="Activo"
              inactive-text="Inactivo"
              style="--el-switch-on-color: #00b050"
              @change="(v) => cambiarActivo(row, v)"
            />
          </template>
        </el-table-column>
        <el-table-column label="" width="110" align="center">
          <template #default="{ row }">
            <el-button size="small" type="danger" plain :icon="Delete" :disabled="ocupado === row.id" @click="eliminar(row)">Eliminar</el-button>
          </template>
        </el-table-column>
      </el-table>
    </div>
    <ElegirRubros v-model="dlgRubros" :rubros="rubros" :elegidos="cambiando?.rubros" nota="Vale para los proveedores que se registren desde ahora con este link. Los ya registrados se cambian en «Relación de proveedores»." :guardar="guardarRubros" />
  </div>
</template>

<style scoped>
.tabla-excel {
  --el-table-header-bg-color: #002060;
  --el-table-header-text-color: #fff;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-excel :deep(.fila-inactiva) {
  color: var(--el-text-color-secondary);
}
.nombre-link {
  width: 24rem;
  max-width: 100%;
}
.link-texto {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-family: ui-monospace, monospace;
  font-size: 12px;
  min-width: 0;
  flex: 1;
}
</style>

<style>
/* Ventana con el link completo: que se pueda seleccionar y no se corte. */
.caja-link .el-message-box__message {
  word-break: break-all;
  user-select: all;
  font-family: ui-monospace, monospace;
  font-size: 12px;
}
</style>
