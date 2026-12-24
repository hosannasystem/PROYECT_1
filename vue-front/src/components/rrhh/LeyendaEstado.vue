<script setup>
import { ref, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Plus, Edit, Delete, Top, Bottom } from '@element-plus/icons-vue'
import { guardarLeyendaEstadoRrhh } from '@/api/rrhhConfiguracion'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Leyenda para trabajador» de Estado de personal (hoja modelo): código y
 * nombre (T Trabajando, S Sin frente de trabajo, SIN Sin equipo). La usan los
 * operadores y conductores para decir por qué están parados. «Trabajando» es
 * el estado por defecto: se renombra, pero no se quita ni se desactiva.
 * leyenda: [{ id, codigo, nombre, trabajando, activo }]
 */
const props = defineProps({
  leyenda: { type: Array, default: () => [] },
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado'])

const filas = ref([])
const editando = ref(false)
const guardando = ref(false)
const errores = ref({})

function restaurar() {
  filas.value = props.leyenda.map((x) => ({ ...x }))
  errores.value = {}
  editando.value = false
}
watch(() => props.leyenda, restaurar, { immediate: true })

function agregar() {
  editando.value = true
  errores.value = {} // los avisos van por número de ítem
  filas.value.push({ id: null, codigo: '', nombre: '', trabajando: false, activo: true })
}
async function quitar(i) {
  const f = filas.value[i]
  if (f.id) {
    try {
      await ElMessageBox.confirm(`¿Quitar «${f.codigo} ${f.nombre}»? Se aplica al pulsar «Guardar». Si algún trabajador ya lo usó no se borra: queda inactivo.`, 'Quitar ítem', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
    } catch {
      return
    }
  }
  errores.value = {}
  filas.value.splice(i, 1)
}
function mover(i, paso) {
  errores.value = {}
  const [x] = filas.value.splice(i, 1)
  filas.value.splice(i + paso, 0, x)
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarLeyendaEstadoRrhh(filas.value.map(({ id, codigo, nombre, activo }) => ({ id, codigo, nombre, activo })))
    ElMessage.success(r.message)
    emit('guardado', r)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
const err = (clave) => errores.value[clave]?.[0]
</script>

<template>
  <div class="max-w-3xl">
    <el-alert type="info" :closable="false" show-icon class="!mb-4">
      Con esta leyenda los <b>operadores de maquinaria pesada</b> y los <b>conductores de equipo liviano</b> indican por qué están parados.
      A cada uno lo marcas en «Trabajadores de obra».
    </el-alert>
    <el-table :data="filas" border size="small" empty-text="Todavía no hay ítems." header-cell-class-name="cab-verde" data-tabla="leyenda-estado">
      <el-table-column label="CÓDIGO" width="120">
        <template #default="{ row, $index }">
          <el-input v-if="editando" v-model="row.codigo" maxlength="5" placeholder="Ej.: S" data-campo="codigo" />
          <b v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.codigo }}</b>
          <div v-if="err(`leyenda_estado.${$index}.codigo`)" class="text-xs text-red-500 mt-1" data-error>{{ err(`leyenda_estado.${$index}.codigo`) }}</div>
        </template>
      </el-table-column>
      <el-table-column label="NOMBRE" min-width="220">
        <template #default="{ row, $index }">
          <el-input v-if="editando" v-model="row.nombre" maxlength="60" placeholder="Ejemplo: SIN EQUIPO" data-campo="nombre" />
          <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
          <el-tag v-if="row.trabajando" type="success" size="small" :class="editando ? 'mt-1' : 'ml-2'" data-por-defecto>Por defecto</el-tag>
          <div v-if="err(`leyenda_estado.${$index}.nombre`)" class="text-xs text-red-500 mt-1" data-error>{{ err(`leyenda_estado.${$index}.nombre`) }}</div>
        </template>
      </el-table-column>
      <el-table-column label="ACTIVO" width="80" align="center">
        <template #default="{ row }">
          <el-switch v-if="editando" v-model="row.activo" :disabled="row.trabajando" data-campo="activo" />
          <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column v-if="editando" width="170" align="center">
        <template #default="{ row, $index }">
          <el-button size="small" :icon="Top" :disabled="$index === 0" title="Subir" @click="mover($index, -1)" />
          <el-button size="small" :icon="Bottom" :disabled="$index === filas.length - 1" title="Bajar" @click="mover($index, 1)" />
          <el-button size="small" type="danger" plain :icon="Delete" :disabled="row.trabajando" :title="row.trabajando ? 'Es el estado por defecto: no se quita' : 'Quitar'" data-boton="quitar-estado" @click="quitar($index)" />
        </template>
      </el-table-column>
    </el-table>
    <div class="text-xs text-gray-400 mt-1">Un ítem que algún trabajador ya usó no se borra: queda inactivo.</div>
    <div v-if="err('leyenda_estado')" class="text-sm text-red-500 mt-2" data-error-general>{{ err('leyenda_estado') }}</div>
    <div v-if="puedeEditar" class="flex flex-wrap gap-2 mt-4">
      <el-button type="success" :icon="Plus" :disabled="guardando" data-boton="agregar-estado" @click="agregar">Agregar ítem</el-button>
      <el-button v-if="!editando" type="warning" :icon="Edit" data-boton="editar-estados" @click="editando = true">Editar</el-button>
      <template v-else>
        <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar-estados" @click="guardar">Guardar</el-button>
        <el-button :disabled="guardando" data-boton="cancelar-estados" @click="restaurar">Cancelar</el-button>
      </template>
    </div>
  </div>
</template>

<style scoped>
:deep(.cab-verde.el-table__cell) { background: #00b050 !important; color: #fff; }
</style>
