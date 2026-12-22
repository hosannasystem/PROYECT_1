<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Plus, Delete, Top, Bottom, Edit, Close } from '@element-plus/icons-vue'
import { guardarLeyendaRoosterRrhh } from '@/api/rrhhConfiguracion'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Leyenda del rooster» (hoja «11. ROOSTER», punto 6): con qué letras se
 * llena el rooster (ASISTIR A, DÍA LIBRE DL, LIQUIDAR L…), su color y cómo
 * cuenta en el CONTEO (guardia, libre o no cuenta). Aparte de la leyenda del
 * tareo. Como en el modelo: «Editar», «Agregar ítem» y «Guardar».
 * Recursos Humanos edita; el gerente solo ve.
 */
const props = defineProps({
  datos: { type: Object, required: true }, // { leyenda_rooster: [...], cuentas_rooster: [{ valor, texto }] }
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado'])

const editando = ref(false)
const guardando = ref(false)
const errores = ref({})
const filas = ref([])
const COLORES = ['#9DDCF9', '#F2A7E8', '#C65911', '#A9D08E', '#FFD966', '#F4B183', '#BDD7EE', '#D9D9D9', '#FF7C80', '#8EA9DB']

const campos = (l) => [l.id, l.descripcion, l.abreviatura, l.color, l.cuenta, l.activo]
function copiar() {
  filas.value = (props.datos.leyenda_rooster || []).map((l) => ({ id: l.id, descripcion: l.descripcion, abreviatura: l.abreviatura, color: l.color, cuenta: l.cuenta, activo: l.activo }))
  errores.value = {}
}
copiar()
watch(() => props.datos, () => { if (!editando.value) copiar() })

const hayCambios = computed(() => editando.value && JSON.stringify((props.datos.leyenda_rooster || []).map(campos)) !== JSON.stringify(filas.value.map(campos)))
const activos = computed(() => filas.value.filter((f) => f.activo).length)
const cuentas = computed(() => props.datos.cuentas_rooster || [])
const textoCuenta = (v) => cuentas.value.find((c) => c.valor === v)?.texto || v

const err = (i, campo) => errores.value[`leyenda_rooster.${i}.${campo}`]?.[0]
const mayus = (fila, campo) => { fila[campo] = (fila[campo] || '').toUpperCase() }
/** Texto oscuro o claro según el color de fondo, para que se lea la letra. */
const tinta = (hex) => {
  const m = /^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(hex || '')
  if (!m) return '#1f2937'
  const [r, g, b] = m.slice(1).map((x) => parseInt(x, 16))
  return r * 0.299 + g * 0.587 + b * 0.114 > 150 ? '#1f2937' : '#ffffff'
}

function agregarItem() {
  const usado = new Set(filas.value.map((f) => f.color))
  filas.value.push({ id: null, descripcion: '', abreviatura: '', color: COLORES.find((c) => !usado.has(c)) || '#D9D9D9', cuenta: 'nada', activo: true })
}

function mover(i, paso) {
  const j = i + paso
  if (j < 0 || j >= filas.value.length) return
  const [x] = filas.value.splice(i, 1)
  filas.value.splice(j, 0, x)
  errores.value = {}
}

async function quitar(i) {
  const f = filas.value[i]
  if (f.id || f.descripcion.trim()) {
    try {
      await ElMessageBox.confirm(`¿Quitar «${f.descripcion || 'el ítem ' + (i + 1)}»? Se borra al pulsar «Guardar». (Si ya se usó en un rooster, solo se desactivará).`, 'Quitar ítem', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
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
    const r = await guardarLeyendaRoosterRrhh(filas.value)
    editando.value = false
    emit('guardado', r)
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
  <div data-leyenda-rooster>
    <p class="text-sm text-gray-500 mb-3">
      Con estas letras se llena el rooster. «Cuenta como» dice en qué columna del CONTEO suma cada letra: <b>Guardia</b>, <b>Libres</b> o ninguna.
      Es aparte de la leyenda del tareo.
    </p>
    <el-alert v-if="errores.leyenda_rooster" type="error" :closable="false" show-icon class="!mb-3" :title="errores.leyenda_rooster[0]" data-error-leyenda-rooster />

    <div class="w-full max-w-3xl overflow-x-auto">
      <el-table :data="filas" border size="small" class="leyenda-tabla" :row-class-name="({ row }) => (row.activo ? '' : 'fila-inactiva')" empty-text="No hay ítems." data-tabla="leyenda-rooster">
        <el-table-column label="Ítem" width="58" align="center">
          <template #default="{ $index }"><span :data-item="$index + 1">{{ $index + 1 }}</span></template>
        </el-table-column>
        <el-table-column label="Descripción" min-width="170">
          <template #default="{ row, $index }">
            <div :data-celda="`descripcion-${$index}`">
              <el-input v-if="editando" v-model="row.descripcion" maxlength="40" placeholder="Ej.: VIAJE" @input="mayus(row, 'descripcion')" />
              <span v-else>{{ row.descripcion }}</span>
              <div v-if="err($index, 'descripcion')" class="celda-error">{{ err($index, 'descripcion') }}</div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Abreviatura" width="110" align="center">
          <template #default="{ row, $index }">
            <div :data-celda="`abreviatura-${$index}`">
              <el-input v-if="editando" v-model="row.abreviatura" maxlength="5" placeholder="Ej.: V" @input="mayus(row, 'abreviatura')" />
              <span v-else class="letra" :style="{ background: row.color, color: tinta(row.color) }">{{ row.abreviatura }}</span>
              <div v-if="err($index, 'abreviatura')" class="celda-error">{{ err($index, 'abreviatura') }}</div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Color" width="90" align="center">
          <template #default="{ row, $index }">
            <div :data-celda="`color-${$index}`">
              <el-color-picker v-if="editando" v-model="row.color" :predefine="COLORES" size="small" @change="(v) => (row.color = (v || '').toUpperCase())" />
              <span v-else class="muestra" :style="{ background: row.color }" :title="row.color" />
              <div v-if="err($index, 'color')" class="celda-error">{{ err($index, 'color') }}</div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Cuenta como" width="150" align="center">
          <template #default="{ row, $index }">
            <div :data-celda="`cuenta-${$index}`">
              <el-select v-if="editando" v-model="row.cuenta" size="small">
                <el-option v-for="c in cuentas" :key="c.valor" :label="c.texto" :value="c.valor" />
              </el-select>
              <span v-else>{{ textoCuenta(row.cuenta) }}</span>
              <div v-if="err($index, 'cuenta')" class="celda-error">{{ err($index, 'cuenta') }}</div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Activo" width="80" align="center">
          <template #default="{ row, $index }">
            <div :data-celda="`activo-${$index}`">
              <el-switch v-if="editando" v-model="row.activo" />
              <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
            </div>
          </template>
        </el-table-column>
        <el-table-column v-if="editando" label="" width="130" align="center">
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

    <div v-if="puedeEditar" class="flex flex-wrap items-center gap-2 mt-4">
      <el-button v-if="!editando" type="primary" plain :icon="Edit" data-boton="editar-leyenda-rooster" @click="editando = true">Editar</el-button>
      <template v-else>
        <el-button :icon="Plus" :disabled="guardando" data-boton="agregar-item-rooster" @click="agregarItem">Agregar ítem</el-button>
        <el-button type="primary" :icon="Check" :loading="guardando" :disabled="!hayCambios" data-boton="guardar-leyenda-rooster" @click="guardar">Guardar</el-button>
        <el-button :icon="Close" :disabled="guardando" data-boton="cancelar-leyenda-rooster" @click="cancelar">Cancelar</el-button>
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
.letra {
  display: inline-block;
  min-width: 34px;
  padding: 1px 6px;
  border-radius: 4px;
  font-weight: 700;
}
.muestra {
  display: inline-block;
  width: 26px;
  height: 18px;
  border-radius: 4px;
  border: 1px solid rgba(0, 0, 0, 0.15);
  vertical-align: middle;
}
</style>
