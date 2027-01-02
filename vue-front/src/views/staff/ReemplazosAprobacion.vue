<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Delete } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { listarReemplazos, crearReemplazo, actualizarReemplazo, eliminarReemplazo } from '@/api/aprobaciones'

/**
 * Reemplazos por ausencia: un empleado aprueba requerimientos por un área
 * (y, si es de proyecto, por ese proyecto) entre dos fechas. El titular
 * también puede aprobar esos días; vale el primero que lo hace.
 */
const lista = ref([])
const areas = ref([])
const proyectos = ref([])
const empleados = ref([])
const hoy = ref('')
const cargando = ref(true)

const dialogo = ref(false)
const guardando = ref(false)
const editandoId = ref(null)
const form = reactive({ area_id: null, proyecto_id: null, empleado_id: null, fechas: null, motivo: '' })
const errores = ref({})

function poner(r) {
  lista.value = r.data
  areas.value = r.areas
  proyectos.value = r.proyectos
  empleados.value = r.empleados
  hoy.value = r.hoy
}

async function cargar() {
  cargando.value = true
  try {
    poner(await listarReemplazos())
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}

const formato = (n) => String(n ?? '').padStart(4, '0')
const textoArea = (a) => (a ? (a.del_sistema || a.nombre === 'Gerente general' ? 'Gerente general (el gerente)' : `${formato(a.codigo)} · ${a.nombre}`) : '')
const textoProyecto = (p) => (p ? `${p.codigo} — ${p.nombre}` : '')
const textoEmpleado = (e) => `${e.nombre_completo} — ${e.area?.nombre || ''}${e.proyecto ? ' (' + e.proyecto.codigo + ')' : ''}`
const fecha = (f) => (f ? f.split('-').reverse().join('/') : '')

const areaElegida = computed(() => areas.value.find((a) => a.id === form.area_id))
const pideProyecto = computed(() => areaElegida.value?.tipo === 'proyecto')
const gruposAreas = computed(() => [
  { titulo: 'Corporativas', areas: areas.value.filter((a) => a.tipo === 'corporativo' && a.activo) },
  { titulo: 'De proyecto', areas: areas.value.filter((a) => a.tipo === 'proyecto' && a.activo) },
])

function situacion(r) {
  if (r.hasta < hoy.value) return { texto: 'Terminado', tipo: 'info' }
  if (r.desde > hoy.value) return { texto: 'Próximo', tipo: 'warning' }
  return { texto: 'Vigente', tipo: 'success' }
}

function abrirNuevo() {
  editandoId.value = null
  Object.assign(form, { area_id: null, proyecto_id: null, empleado_id: null, fechas: null, motivo: '' })
  errores.value = {}
  dialogo.value = true
}

function abrirEditar(r) {
  editandoId.value = r.id
  Object.assign(form, { area_id: r.area_id, proyecto_id: r.proyecto_id, empleado_id: r.empleado_id, fechas: [r.desde, r.hasta], motivo: r.motivo || '' })
  errores.value = {}
  dialogo.value = true
}

async function guardar() {
  errores.value = {}
  const datos = {
    area_id: form.area_id,
    proyecto_id: pideProyecto.value ? form.proyecto_id : null,
    empleado_id: form.empleado_id,
    desde: form.fechas?.[0] || null,
    hasta: form.fechas?.[1] || null,
    motivo: form.motivo.trim() || null,
  }
  guardando.value = true
  try {
    poner(editandoId.value ? await actualizarReemplazo(editandoId.value, datos) : await crearReemplazo(datos))
    dialogo.value = false
    ElMessage.success(editandoId.value ? 'Reemplazo actualizado.' : 'Reemplazo registrado.')
  } catch (e) {
    if (e?.response?.status === 422) {
      const lista = e.response.data.errors || {}
      errores.value = Object.fromEntries(Object.entries(lista).map(([k, v]) => [k === 'desde' || k === 'hasta' ? 'fechas' : k, v[0]]))
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
    }
  } finally {
    guardando.value = false
  }
}

async function eliminar(r) {
  try {
    await ElMessageBox.confirm(`¿Eliminar el reemplazo de ${r.empleado?.nombre_completo}? Desde ahora ya no podrá aprobar por «${r.area?.nombre}».`, 'Eliminar reemplazo', {
      confirmButtonText: 'Eliminar',
      cancelButtonText: 'Cancelar',
      type: 'warning',
    })
  } catch {
    return
  }
  try {
    poner(await eliminarReemplazo(r.id))
    ElMessage.success('Reemplazo eliminado.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo eliminar.')
  }
}

onMounted(cargar)
</script>

<template>
  <StaffLayout>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Reemplazos por ausencia</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          Cuando quien aprueba se ausenta (por ejemplo, el Residente de obra), designa a otra persona por esos días.
          El titular también puede aprobar mientras tanto. En el requerimiento queda «en reemplazo de».
        </p>
      </div>
      <el-button type="primary" :icon="Plus" @click="abrirNuevo">Nuevo reemplazo</el-button>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table :data="lista" v-loading="cargando" border class="tabla-excel" empty-text="No hay reemplazos registrados.">
        <el-table-column label="Ítem" width="64" align="center">
          <template #default="{ $index }">{{ $index + 1 }}</template>
        </el-table-column>
        <el-table-column label="Reemplaza a" min-width="220">
          <template #default="{ row }">
            <div class="font-medium">{{ textoArea(row.area) }}</div>
            <div v-if="row.proyecto" class="text-xs text-gray-500">{{ textoProyecto(row.proyecto) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Quién aprueba" min-width="220">
          <template #default="{ row }">
            <div>{{ row.empleado?.nombre_completo }}</div>
            <div class="text-xs text-gray-500">{{ row.empleado?.area?.nombre }}{{ row.empleado?.proyecto ? ' (' + row.empleado.proyecto.codigo + ')' : '' }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Desde" width="110"><template #default="{ row }">{{ fecha(row.desde) }}</template></el-table-column>
        <el-table-column label="Hasta" width="110"><template #default="{ row }">{{ fecha(row.hasta) }}</template></el-table-column>
        <el-table-column label="Motivo" min-width="160" prop="motivo" />
        <el-table-column label="Situación" width="110">
          <template #default="{ row }"><el-tag :type="situacion(row).tipo" size="small">{{ situacion(row).texto }}</el-tag></template>
        </el-table-column>
        <el-table-column label="Acciones" width="110" align="center">
          <template #default="{ row }">
            <el-tooltip content="Editar" placement="top"><el-button :icon="Edit" circle size="small" @click="abrirEditar(row)" /></el-tooltip>
            <el-tooltip content="Eliminar" placement="top"><el-button :icon="Delete" circle size="small" type="danger" plain @click="eliminar(row)" /></el-tooltip>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <el-dialog v-model="dialogo" :title="editandoId ? 'Editar reemplazo' : 'Nuevo reemplazo'" width="560px" :close-on-click-modal="false">
      <el-form label-position="top" @submit.prevent>
        <el-form-item label="Reemplaza a (quién se ausenta)" :error="errores.area_id">
          <el-select v-model="form.area_id" placeholder="Elige el área" filterable class="w-full" @change="form.proyecto_id = null">
            <el-option-group v-for="g in gruposAreas" :key="g.titulo" :label="g.titulo">
              <el-option v-for="a in g.areas" :key="a.id" :label="textoArea(a)" :value="a.id" />
            </el-option-group>
          </el-select>
        </el-form-item>
        <el-form-item v-if="pideProyecto" label="Proyecto" :error="errores.proyecto_id">
          <el-select v-model="form.proyecto_id" placeholder="Elige el proyecto" filterable class="w-full">
            <el-option v-for="p in proyectos" :key="p.id" :label="textoProyecto(p)" :value="p.id" />
          </el-select>
        </el-form-item>
        <el-form-item label="Quién aprueba en su lugar" :error="errores.empleado_id">
          <el-select v-model="form.empleado_id" placeholder="Elige el empleado" filterable class="w-full" no-data-text="No hay empleados con acceso al sistema">
            <el-option v-for="e in empleados" :key="e.id" :label="textoEmpleado(e)" :value="e.id" />
          </el-select>
          <div class="text-xs text-gray-500 mt-1">Solo aparecen empleados activos que tienen acceso al sistema.</div>
        </el-form-item>
        <el-form-item label="Días de ausencia (desde – hasta)" :error="errores.fechas">
          <el-date-picker
            v-model="form.fechas"
            type="daterange" single-panel
            value-format="YYYY-MM-DD"
            format="DD/MM/YYYY"
            start-placeholder="Desde"
            end-placeholder="Hasta"
            range-separator="a"
            class="!w-full"
          />
        </el-form-item>
        <el-form-item label="Motivo (opcional)" :error="errores.motivo">
          <el-input v-model="form.motivo" maxlength="200" placeholder="Ej.: VACACIONES" @input="form.motivo = form.motivo.toUpperCase()" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogo = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </StaffLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
</style>
