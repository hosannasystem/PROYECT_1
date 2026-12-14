<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { listarUsuarios, crearUsuario, actualizarUsuario, eliminarUsuario } from '@/api/usuarios'
import { listarRoles } from '@/api/roles'
import { listarEmpleados } from '@/api/empleados'
import { usePaginacion } from '@/composables/usePaginacion'
import { coincideTexto } from '@/utils/texto'
import { Plus, Search } from '@element-plus/icons-vue'

const usuarios = ref([])
const roles = ref([])
const empleados = ref([])
const cargando = ref(false)
const dialogoVisible = ref(false)
const guardando = ref(false)
const editando = ref(null) // null = creando

const form = ref({ name: '', email: '', password: '', roles: [], activo: true })

// Roles que asigna solo el sistema: no se ofrecen aquí, y quien los tiene
// no se borra ni cambia de rol. El Super Admin además no se desactiva.
const ROLES_DEL_SISTEMA = ['super_admin', 'gerente']
const tieneRol = (usuario, nombres) => usuario?.roles?.some((r) => nombres.includes(r.name))
const rolesAsignables = computed(() => roles.value.filter((r) => !ROLES_DEL_SISTEMA.includes(r.name)))
const editandoRolFijo = computed(() => tieneRol(editando.value, ROLES_DEL_SISTEMA))
const editandoSuperAdmin = computed(() => tieneRol(editando.value, ['super_admin']))

const busqueda = ref('')
const usuariosFiltrados = computed(() =>
  usuarios.value.filter(
    (u) =>
      coincideTexto(u.name, busqueda.value) ||
      coincideTexto(u.email, busqueda.value) ||
      u.roles?.some((r) => coincideTexto(r.name, busqueda.value))
  )
)

const { paginaActual, tamanoPagina, datosPaginados: usuariosPaginados } = usePaginacion(usuariosFiltrados)

async function cargar() {
  cargando.value = true
  try {
    const [{ data: datosUsuarios }, { data: datosRoles }, { data: datosEmpleados }] = await Promise.all([
      listarUsuarios(),
      listarRoles(),
      // Las sugerencias de empleados son opcionales: sin permiso de
      // empleados (p. ej. el Super Admin) la pantalla sigue funcionando.
      listarEmpleados().catch(() => ({ data: [] })),
    ])
    usuarios.value = datosUsuarios
    roles.value = datosRoles
    empleados.value = datosEmpleados
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}

function buscarEmpleadosSugerencias(consulta, callback) {
  if (!consulta?.trim()) return callback([])
  const resultados = empleados.value
    .filter((e) => coincideTexto(e.nombre_completo, consulta) || coincideTexto(e.dni, consulta))
    .slice(0, 10)
    .map((e) => ({ value: e.nombre_completo, empleado: e }))
  callback(resultados)
}

function seleccionarEmpleado(item) {
  form.value.email = item.empleado.email || ''
}

function abrirNuevo() {
  editando.value = null
  form.value = { name: '', email: '', password: '', roles: rolesAsignables.value[0] ? [rolesAsignables.value[0].name] : [], activo: true }
  dialogoVisible.value = true
}

function abrirEditar(usuario) {
  editando.value = usuario
  form.value = {
    name: usuario.name,
    email: usuario.email,
    password: '',
    roles: usuario.roles?.map((r) => r.name) || [],
    activo: usuario.activo,
  }
  dialogoVisible.value = true
}

async function guardar() {
  guardando.value = true
  try {
    if (editando.value) {
      await actualizarUsuario(editando.value.id, form.value)
    } else {
      await crearUsuario(form.value)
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

async function eliminar(usuario) {
  try {
    await ElMessageBox.confirm(`¿Eliminar a "${usuario.name}"?`, 'Confirmar', { type: 'warning' })
    await eliminarUsuario(usuario.id)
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
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Usuarios</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Cuentas de staff, roles y permisos.</p>
      </div>
      <el-button type="primary" :icon="Plus" @click="abrirNuevo" class="self-start sm:self-auto">Nuevo usuario</el-button>
    </div>

    <el-input v-model="busqueda" :prefix-icon="Search" placeholder="Buscar por nombre, correo o rol..." clearable class="mb-4 max-w-sm" />

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table :data="usuariosPaginados" v-loading="cargando">
        <el-table-column prop="name" label="Nombre" min-width="180" />
        <el-table-column prop="email" label="Correo" min-width="220" />
        <el-table-column label="Roles" width="220">
          <template #default="{ row }">
            <el-tag v-for="r in row.roles" :key="r.id" size="small" class="mr-1 mb-1">{{ r.name }}</el-tag>
            <span v-if="!row.roles?.length">—</span>
          </template>
        </el-table-column>
        <el-table-column label="Activo" width="90">
          <template #default="{ row }">
            <el-tag :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Acciones" width="160">
          <template #default="{ row }">
            <el-button size="small" @click="abrirEditar(row)">Editar</el-button>
            <el-button size="small" type="danger" :disabled="tieneRol(row, ROLES_DEL_SISTEMA)" @click="eliminar(row)">Eliminar</el-button>
          </template>
        </el-table-column>
      </el-table>
      <div class="flex justify-end p-3 border-t border-gray-200 dark:border-gray-800">
        <el-pagination
          v-model:current-page="paginaActual"
          v-model:page-size="tamanoPagina"
          :page-sizes="[15, 30, 50, 100]"
          :total="usuariosFiltrados.length"
          layout="sizes, prev, pager, next"
        />
      </div>
    </div>

    <el-dialog v-model="dialogoVisible" :title="editando ? 'Editar usuario' : 'Nuevo usuario'" width="90%" style="max-width: 420px">
      <el-form :model="form" label-position="top">
        <el-form-item label="Nombre">
          <el-autocomplete
            v-model="form.name"
            :fetch-suggestions="buscarEmpleadosSugerencias"
            placeholder="Escribí para buscar un empleado por nombre o DNI..."
            class="w-full"
            @select="seleccionarEmpleado"
          >
            <template #default="{ item }">
              <div class="flex justify-between gap-3">
                <span>{{ item.value }}</span>
                <span class="text-gray-400 text-xs">DNI {{ item.empleado.dni }}</span>
              </div>
            </template>
          </el-autocomplete>
        </el-form-item>
        <el-form-item label="Correo">
          <el-input v-model="form.email" type="email" />
        </el-form-item>
        <el-form-item :label="editando ? 'Contraseña (dejar vacío para no cambiar)' : 'Contraseña'">
          <el-input v-model="form.password" type="password" show-password />
        </el-form-item>
        <el-form-item v-if="editandoRolFijo" label="Roles">
          <el-tag v-for="r in form.roles" :key="r" class="mr-1">{{ r }}</el-tag>
          <span class="ml-2 text-xs text-gray-500">Este rol lo asigna el sistema y no se puede cambiar.</span>
        </el-form-item>
        <el-form-item v-else label="Roles">
          <el-select v-model="form.roles" multiple class="w-full" placeholder="Seleccioná uno o más roles">
            <el-option v-for="r in rolesAsignables" :key="r.id" :value="r.name" :label="r.name" />
          </el-select>
        </el-form-item>
        <el-form-item v-if="!editandoSuperAdmin" label="Activo">
          <el-switch v-model="form.activo" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogoVisible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </StaffLayout>
</template>
