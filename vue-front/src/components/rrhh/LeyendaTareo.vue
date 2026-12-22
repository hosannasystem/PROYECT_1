<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Plus, Delete, Top, Bottom, Edit, Close } from '@element-plus/icons-vue'
import { guardarLeyendaRrhh } from '@/api/rrhhConfiguracion'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Leyenda de tareo» (hoja «10. LEYENDA DE TAREO»): con qué se marca cada
 * día del tareo y cuántas horas cuenta para RÉGIMEN COMÚN y para RÉGIMEN DE
 * CONSTRUCCIÓN CIVIL, y las horas proyectadas al mes. Como en el modelo:
 * la tabla se ve cerrada hasta pulsar «Editar»; luego «Crear ítem» y
 * «Guardar» (todo de una vez). Recursos Humanos edita; el gerente solo ve.
 * Estas horas las usarán por defecto el tareo, Producción y otras áreas.
 */
const props = defineProps({
  datos: { type: Object, required: true }, // { leyenda: [...], horas_mes: { comun, rcc } }
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado'])

const editando = ref(false)
const guardando = ref(false)
const errores = ref({})
const filas = ref([])
const horasMes = ref({ comun: 240, rcc: 300 })

function copiar() {
  filas.value = (props.datos.leyenda || []).map((l) => ({ id: l.id, descripcion: l.descripcion, abreviatura: l.abreviatura, codigo: l.codigo, horas_comun: l.horas_comun, horas_rcc: l.horas_rcc, activo: l.activo }))
  horasMes.value = { ...(props.datos.horas_mes || { comun: 240, rcc: 300 }) }
  errores.value = {}
}
copiar()
// Si llegan datos nuevos (por ejemplo, tras guardar otra pestaña) y no se está editando, se muestran.
watch(() => props.datos, () => { if (!editando.value) copiar() })

const original = computed(() => JSON.stringify({ l: (props.datos.leyenda || []).map((l) => [l.id, l.descripcion, l.abreviatura, l.codigo, l.horas_comun, l.horas_rcc, l.activo]), h: props.datos.horas_mes }))
const actual = computed(() => JSON.stringify({ l: filas.value.map((l) => [l.id, l.descripcion, l.abreviatura, l.codigo, l.horas_comun, l.horas_rcc, l.activo]), h: horasMes.value }))
const hayCambios = computed(() => editando.value && original.value !== actual.value)
const activos = computed(() => filas.value.filter((f) => f.activo).length)

const err = (i, campo) => errores.value[`leyenda.${i}.${campo}`]?.[0]
const errMes = (r) => errores.value[`horas_mes.${r}`]?.[0]
const horas = (h) => (h === null || h === undefined ? '' : Number(h).toLocaleString('es-PE', { maximumFractionDigits: 1 }))
const mayus = (fila, campo) => { fila[campo] = (fila[campo] || '').toUpperCase() }

function crearItem() {
  const max = Math.max(0, ...filas.value.map((f) => Number(f.codigo) || 0))
  filas.value.push({ id: null, descripcion: '', abreviatura: '', codigo: Math.min(max + 1, 999), horas_comun: 0, horas_rcc: 0, activo: true })
}

function mover(i, paso) {
  const j = i + paso
  if (j < 0 || j >= filas.value.length) return
  const [x] = filas.value.splice(i, 1)
  filas.value.splice(j, 0, x)
  errores.value = {} // los mensajes de error van por número de fila
}

async function quitar(i) {
  const f = filas.value[i]
  if (f.id || f.descripcion.trim()) {
    try {
      await ElMessageBox.confirm(`¿Quitar «${f.descripcion || 'el ítem ' + (i + 1)}»? Se borra al pulsar «Guardar». (Si un día ya se usó en un tareo, solo se desactivará).`, 'Quitar ítem', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
    } catch {
      return
    }
  }
  filas.value.splice(i, 1)
  errores.value = {}
}

async function cancelar() {
  if (hayCambios.value) {
    try {
      await ElMessageBox.confirm('Se perderán los cambios que no guardaste. ¿Salir sin guardar?', 'Cancelar', { confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Seguir editando', type: 'warning' })
    } catch {
      return
    }
  }
  editando.value = false
  copiar()
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarLeyendaRrhh(filas.value, horasMes.value)
    editando.value = false
    emit('guardado', r) // el padre actualiza los datos (y con ellos esta tabla)
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage({ type: 'error', message: errorDe(e, 'No se pudo guardar.'), duration: 7000, showClose: true })
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div data-leyenda>
    <p class="text-sm text-gray-500 mb-3">
      Con estos ítems se marcará cada día del tareo. Las horas salen por defecto en el tareo, en Producción y en las áreas que necesiten ver horas,
      según el régimen del trabajador.
    </p>
    <el-alert v-if="errores.leyenda" type="error" :closable="false" show-icon class="!mb-3" :title="errores.leyenda[0]" data-error-leyenda />

    <!-- Al editar, las horas del mes van debajo para que la tabla tenga todo el ancho. -->
    <div class="flex flex-col gap-4 items-start" :class="editando ? '' : 'xl:flex-row'">
      <!-- Tabla de la leyenda -->
      <div class="w-full min-w-0 overflow-x-auto">
        <el-table :data="filas" border size="small" class="leyenda-tabla" :row-class-name="({ row }) => (row.activo ? '' : 'fila-inactiva')" empty-text="No hay ítems." data-tabla="leyenda">
          <el-table-column label="Ítem" width="58" align="center">
            <template #default="{ $index }"><span :data-item="$index + 1">{{ $index + 1 }}</span></template>
          </el-table-column>
          <el-table-column label="Descripción" min-width="190">
            <template #default="{ row, $index }">
              <div :data-celda="`descripcion-${$index}`">
                <el-input v-if="editando" v-model="row.descripcion" maxlength="60" placeholder="Ej.: VACACIONES" @input="mayus(row, 'descripcion')" />
                <span v-else>{{ row.descripcion }}</span>
                <div v-if="err($index, 'descripcion')" class="celda-error">{{ err($index, 'descripcion') }}</div>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="Abreviatura" width="110" align="center">
            <template #default="{ row, $index }">
              <div :data-celda="`abreviatura-${$index}`">
                <el-input v-if="editando" v-model="row.abreviatura" maxlength="5" placeholder="Ej.: V" class="text-center" @input="mayus(row, 'abreviatura')" />
                <b v-else>{{ row.abreviatura }}</b>
                <div v-if="err($index, 'abreviatura')" class="celda-error">{{ err($index, 'abreviatura') }}</div>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="Código" width="100" align="center">
            <template #default="{ row, $index }">
              <div :data-celda="`codigo-${$index}`">
                <el-input-number v-if="editando" v-model="row.codigo" :min="1" :max="999" :step="1" step-strictly :controls="false" class="!w-[70px]" />
                <span v-else>{{ row.codigo }}</span>
                <div v-if="err($index, 'codigo')" class="celda-error">{{ err($index, 'codigo') }}</div>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="Para régimen común" align="center">
            <el-table-column label="Cantidad de horas trabajadas" width="140" align="center">
              <template #default="{ row, $index }">
                <div :data-celda="`horas_comun-${$index}`">
                  <el-input-number v-if="editando" v-model="row.horas_comun" :min="0" :max="24" :step="0.5" step-strictly :precision="1" controls-position="right" class="!w-[110px]" />
                  <span v-else>{{ horas(row.horas_comun) }}</span>
                  <div v-if="err($index, 'horas_comun')" class="celda-error">{{ err($index, 'horas_comun') }}</div>
                </div>
              </template>
            </el-table-column>
          </el-table-column>
          <el-table-column label="Para régimen construcción civil" align="center">
            <el-table-column label="Cantidad de horas trabajadas" width="140" align="center">
              <template #default="{ row, $index }">
                <div :data-celda="`horas_rcc-${$index}`">
                  <el-input-number v-if="editando" v-model="row.horas_rcc" :min="0" :max="24" :step="0.5" step-strictly :precision="1" controls-position="right" class="!w-[110px]" />
                  <span v-else>{{ horas(row.horas_rcc) }}</span>
                  <div v-if="err($index, 'horas_rcc')" class="celda-error">{{ err($index, 'horas_rcc') }}</div>
                </div>
              </template>
            </el-table-column>
          </el-table-column>
          <el-table-column label="Activo" width="80" align="center">
            <template #default="{ row, $index }">
              <div :data-celda="`activo-${$index}`">
                <el-switch v-if="editando" v-model="row.activo" />
                <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
              </div>
            </template>
          </el-table-column>
          <el-table-column v-if="editando" label="" width="150" align="center">
            <template #default="{ $index }">
              <div class="flex justify-center gap-1">
                <el-button size="small" :icon="Top" :disabled="$index === 0" title="Subir" :data-boton="`subir-${$index}`" @click="mover($index, -1)" />
                <el-button size="small" :icon="Bottom" :disabled="$index === filas.length - 1" title="Bajar" :data-boton="`bajar-${$index}`" @click="mover($index, 1)" />
                <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" :data-boton="`quitar-${$index}`" @click="quitar($index)" />
              </div>
            </template>
          </el-table-column>
        </el-table>
      </div>

      <!-- Horas proyectadas al mes -->
      <div class="shrink-0 w-full sm:w-auto rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden" data-horas-mes>
        <div class="grid grid-cols-2 text-center text-xs font-semibold text-white bg-brand-primary">
          <div class="px-3 py-2 border-r border-white/30">Horas proyectadas mensual<br>R. común</div>
          <div class="px-3 py-2">Horas proyectadas mensual<br>R. construcción civil</div>
        </div>
        <div class="grid grid-cols-2 text-center">
          <div class="px-3 py-4 border-r border-gray-200 dark:border-gray-700" data-celda="mes-comun">
            <el-input-number v-if="editando" v-model="horasMes.comun" :min="0" :max="744" :step="0.5" step-strictly :precision="1" :controls="false" class="!w-[90px]" />
            <span v-else class="text-2xl font-semibold">{{ horas(horasMes.comun) }}</span>
            <div v-if="errMes('comun')" class="celda-error">{{ errMes('comun') }}</div>
          </div>
          <div class="px-3 py-4" data-celda="mes-rcc">
            <el-input-number v-if="editando" v-model="horasMes.rcc" :min="0" :max="744" :step="0.5" step-strictly :precision="1" :controls="false" class="!w-[90px]" />
            <span v-else class="text-2xl font-semibold">{{ horas(horasMes.rcc) }}</span>
            <div v-if="errMes('rcc')" class="celda-error">{{ errMes('rcc') }}</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Botones (como en el modelo: Crear ítem, Guardar, Editar) -->
    <div v-if="puedeEditar" class="flex flex-wrap items-center gap-2 mt-4">
      <template v-if="!editando">
        <el-button type="primary" plain :icon="Edit" data-boton="editar-leyenda" @click="editando = true">Editar</el-button>
      </template>
      <template v-else>
        <el-button :icon="Plus" :disabled="guardando" data-boton="crear-item" @click="crearItem">Crear ítem</el-button>
        <el-button type="primary" :icon="Check" :loading="guardando" :disabled="!hayCambios" data-boton="guardar-leyenda" @click="guardar">Guardar</el-button>
        <el-button :icon="Close" :disabled="guardando" data-boton="cancelar-leyenda" @click="cancelar">Cancelar</el-button>
        <span class="text-xs text-gray-500">{{ filas.length }} ítems, {{ activos }} activos.</span>
      </template>
    </div>
  </div>
</template>

<style scoped>
.celda-error {
  color: var(--el-color-danger);
  font-size: 11px;
  line-height: 1.2;
  margin-top: 2px;
  white-space: normal;
}
.leyenda-tabla :deep(.fila-inactiva) {
  color: var(--el-text-color-placeholder);
}
.leyenda-tabla :deep(th.el-table__cell) {
  white-space: normal;
}
</style>
