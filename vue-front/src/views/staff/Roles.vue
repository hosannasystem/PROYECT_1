<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { listarRoles, crearRol, actualizarRol, eliminarRol } from '@/api/roles'
import { listarPermisos } from '@/api/permisos'
import { usePaginacion } from '@/composables/usePaginacion'
import { coincideTexto } from '@/utils/texto'
import { Plus, Search } from '@element-plus/icons-vue'

const roles = ref([])
const permisos = ref([])
const cargando = ref(false)
const dialogoVisible = ref(false)
const guardando = ref(false)
const editando = ref(null) // null = creando

const form = ref({ name: '', permissions: [] })

// Roles que usa el sistema por su nombre: no se borran (y gerente no se renombra).
const ROLES_DEL_SISTEMA = ['super_admin', 'gerente']

const busqueda = ref('')
const rolesFiltrados = computed(() =>
  roles.value.filter(
    (r) => coincideTexto(r.name, busqueda.value) || r.permissions?.some((p) => coincideTexto(p.name, busqueda.value))
  )
)

const { paginaActual, tamanoPagina, datosPaginados: rolesPaginados } = usePaginacion(rolesFiltrados)

async function cargar() {
  cargando.value = true
  try {
    const [{ data: datosRoles }, { data: datosPermisos }] = await Promise.all([listarRoles(), listarPermisos()])
    roles.value = datosRoles
    permisos.value = datosPermisos
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}

function abrirNuevo() {
  editando.value = null
  form.value = { name: '', permissions: [] }
  dialogoVisible.value = true
}

function abrirEditar(rol) {
  editando.value = rol
  form.value = {
    name: rol.name,
    permissions: rol.permissions?.map((p) => p.name) || [],
  }
  dialogoVisible.value = true
}

async function guardar() {
  guardando.value = true
  try {
    if (editando.value) {
      await actualizarRol(editando.value.id, form.value)
    } else {
      await crearRol(form.value)
    }
    dialogoVisible.value = false
    await cargar()
    ElMessage.success('Guardado correctamente.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

async function eliminar(rol) {
  try {
    await ElMessageBox.confirm(`¿Eliminar el rol "${rol.name}"?`, 'Confirmar', { type: 'warning' })
    await eliminarRol(rol.id)
    await cargar()
    ElMessage.success('Eliminado correctamente.')
  } catch (e) {
    if (e !== 'cancel') ElMessage.error(e?.response?.data?.message || 'No se pudo eliminar.')
  }
}

onMounted(cargar)
</script>

<template>
  <StaffLayout>
    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Roles y permisos</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Roles de staff y qué puede hacer cada uno.</p>
      </div>
      <el-button type="primary" :icon="Plus" @click="abrirNuevo" class="self-start sm:self-auto">Nuevo rol</el-button>
    </div>

    <el-input v-model="busqueda" :prefix-icon="Search" placeholder="Buscar por rol o permiso..." clearable class="mb-4 max-w-sm" />

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table :data="rolesPaginados" v-loading="cargando">
        <el-table-column prop="name" label="Rol" min-width="160" />
        <el-table-column label="Permisos" min-width="300">
          <template #default="{ row }">
            <el-tag v-for="p in row.permissions" :key="p.id" size="small" class="mr-1 mb-1">{{ p.name }}</el-tag>
            <span v-if="!row.permissions?.length" class="text-gray-400">Sin permisos</span>
          </template>
        </el-table-column>
        <el-table-column label="Acciones" width="160">
          <template #default="{ row }">
            <el-button size="small" :disabled="row.name === 'super_admin'" @click="abrirEditar(row)">Editar</el-button>
            <el-button size="small" type="danger" :disabled="ROLES_DEL_SISTEMA.includes(row.name)" @click="eliminar(row)">Eliminar</el-button>
          </template>
        </el-table-column>
      </el-table>
      <div class="flex justify-end p-3 border-t border-gray-200 dark:border-gray-800">
        <el-pagination
          v-model:current-page="paginaActual"
          v-model:page-size="tamanoPagina"
          :page-sizes="[15, 30, 50, 100]"
          :total="rolesFiltrados.length"
          layout="sizes, prev, pager, next"
        />
      </div>
    </div>

    <el-dialog v-model="dialogoVisible" :title="editando ? 'Editar rol' : 'Nuevo rol'" width="90%" style="max-width: 480px">
      <el-form :model="form" label-position="top">
        <el-form-item label="Nombre">
          <el-input v-model="form.name" :disabled="editando?.name === 'gerente'" />
        </el-form-item>
        <el-form-item label="Permisos">
          <el-checkbox-group v-model="form.permissions">
            <el-checkbox v-for="p in permisos" :key="p.name" :value="p.name" :label="p.name" :disabled="p.solo_super_admin" />
          </el-checkbox-group>
          <p class="w-full text-xs text-gray-500 mt-1">Los permisos bloqueados son exclusivos del Super Admin.</p>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogoVisible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </StaffLayout>
</template>
