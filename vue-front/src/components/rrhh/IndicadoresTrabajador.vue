<script setup>
import { ref, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Plus, Edit, Delete, Top, Bottom } from '@element-plus/icons-vue'
import { guardarIndicadoresRrhh } from '@/api/rrhhConfiguracion'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Tabla de indicadores para trabajador» (hoja modelo): los indicadores con
 * que las áreas evalúan al personal de obra y la leyenda del puntaje (1 a 5;
 * de ella sale el tipo positivo o negativo). Recursos Humanos la edita.
 * indicadores: [{ id, nombre, activo }] · puntajes: [{ puntaje, texto, tipo, tipo_texto }]
 */
const props = defineProps({
  indicadores: { type: Array, default: () => [] },
  puntajes: { type: Array, default: () => [] },
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado'])

const filas = ref([])
const editando = ref(false)
const guardando = ref(false)
const errores = ref({})

function restaurar() {
  filas.value = props.indicadores.map((x) => ({ ...x }))
  errores.value = {}
  editando.value = false
}
watch(() => props.indicadores, restaurar, { immediate: true })

function agregar() {
  editando.value = true
  errores.value = {} // los avisos van por número de ítem
  filas.value.push({ id: null, nombre: '', activo: true })
}
async function quitar(i) {
  const f = filas.value[i]
  if (f.id) {
    try {
      await ElMessageBox.confirm(`¿Quitar «${f.nombre}»? Se aplica al pulsar «Guardar». Si ya tiene acciones registradas no se borra: queda inactivo.`, 'Quitar indicador', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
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
    const r = await guardarIndicadoresRrhh(filas.value)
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
  <div>
    <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-5xl">
      Con estos indicadores las áreas del proyecto evalúan a los trabajadores y al staff. El <b>tipo</b> (positivo o negativo) sale solo según el puntaje.
    </el-alert>
    <div class="flex flex-wrap items-start gap-6">
      <div class="w-full max-w-2xl">
        <el-table :data="filas" border size="small" empty-text="Todavía no hay indicadores." header-cell-class-name="cab-azul" data-tabla="indicadores">
          <el-table-column label="ÍTEM" width="60" align="center"><template #default="{ $index }">{{ $index + 1 }}</template></el-table-column>
          <el-table-column label="DESCRIPCIÓN DE INDICADOR" min-width="200">
            <template #default="{ row, $index }">
              <el-input v-if="editando" v-model="row.nombre" maxlength="60" placeholder="Ejemplo: PUNTUALIDAD" data-campo="nombre" />
              <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
              <div v-if="err(`indicadores.${$index}.nombre`)" class="text-xs text-red-500 mt-1" data-error>{{ err(`indicadores.${$index}.nombre`) }}</div>
            </template>
          </el-table-column>
          <el-table-column label="PUNTAJE" width="90" align="center">01-05</el-table-column>
          <el-table-column label="ACTIVO" width="80" align="center">
            <template #default="{ row }">
              <el-switch v-if="editando" v-model="row.activo" data-campo="activo" />
              <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
            </template>
          </el-table-column>
          <el-table-column v-if="editando" width="170" align="center">
            <template #default="{ $index }">
              <el-button size="small" :icon="Top" :disabled="$index === 0" title="Subir" @click="mover($index, -1)" />
              <el-button size="small" :icon="Bottom" :disabled="$index === filas.length - 1" title="Bajar" @click="mover($index, 1)" />
              <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-indicador" @click="quitar($index)" />
            </template>
          </el-table-column>
        </el-table>
        <div class="text-xs text-gray-400 mt-1">Un indicador que ya tiene acciones registradas no se borra: queda inactivo.</div>
        <div v-if="err('indicadores')" class="text-sm text-red-500 mt-2">{{ err('indicadores') }}</div>
        <div v-if="puedeEditar" class="flex flex-wrap gap-2 mt-4">
          <el-button type="success" :icon="Plus" :disabled="guardando" data-boton="agregar-indicador" @click="agregar">Agregar</el-button>
          <el-button v-if="!editando" type="warning" :icon="Edit" :disabled="!filas.length" data-boton="editar-indicadores" @click="editando = true">Editar</el-button>
          <template v-else>
            <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar-indicadores" @click="guardar">Guardar</el-button>
            <el-button :disabled="guardando" data-boton="cancelar-indicadores" @click="restaurar">Cancelar</el-button>
          </template>
        </div>
      </div>

      <div class="w-full max-w-xs">
        <el-table :data="puntajes" border size="small" header-cell-class-name="cab-azul" data-tabla="puntajes">
          <el-table-column label="LEYENDA" prop="puntaje" width="85" align="center" />
          <el-table-column label="DESCRIPCIÓN" prop="texto" />
          <el-table-column label="TIPO" width="95" align="center">
            <template #default="{ row }"><el-tag :type="row.tipo === 'positivo' ? 'success' : 'danger'" size="small">{{ row.tipo_texto }}</el-tag></template>
          </el-table-column>
        </el-table>
      </div>
    </div>
  </div>
</template>

<style scoped>
:deep(.cab-azul.el-table__cell) { background: #002060 !important; color: #fff; }
</style>
