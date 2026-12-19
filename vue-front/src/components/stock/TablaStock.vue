<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Position, Clock, Check, Close } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import { opcionesStock, listarStock, historialStock, actualizarUbicaciones } from '@/api/stockMateriales'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaHora } from '@/utils/requerimiento'

/**
 * Tabla de la hoja «2.3 Ver stock de materiales»: cada fila es material +
 * área que lo pidió + ubicación, con su cantidad y las guías con que llegó.
 * El responsable del almacén (puede_mover) usa «Actualizar ubicación de
 * material»: se activa toda la columna y en cada fila escribe la nueva
 * ubicación y cuánto mueve (todo o una parte); «Guardar» graba todos los
 * cambios juntos (si uno tiene error, no se graba ninguno). Cada fila
 * tiene su historial de cambios de ubicación. Los demás solo ven.
 */
const props = defineProps({
  actor: { type: String, default: 'empleado' }, // 'empleado' | 'staff'
  vista: { type: String, default: 'almacen' }, // 'almacen' | 'consulta' | 'area'
  sinAlmacenes: { type: String, default: 'No hay almacenes para mostrar.' },
  vacio: { type: String, default: 'Todavía no hay stock: llega con los ingresos registrados en «Ingreso a almacén».' },
})

const route = useRoute()
const router = useRouter()
const op = ref(null) // opciones: almacenes, puede_mover, areas
const almacenId = ref(null) // null = todos
const buscar = ref('')
const filas = ref([])
const cargando = ref(true)
const editando = ref(false)
const guardando = ref(false)
const cambios = reactive({}) // clave de fila → { hasta, cantidad }
const errores = reactive({}) // clave de fila → { hasta, cantidad }

const puedeMover = computed(() => !!op.value?.puede_mover)
const verAlmacen = computed(() => !almacenId.value && (op.value?.almacenes?.length || 0) > 1)
// Una fila: almacén + material (o descripción) + unidad + área + ubicación + código de inventario.
const clave = (f) => [f.almacen_id, f.material_id || '', f.material_id ? '' : f.descripcion, f.unidad_medida_id, f.area_id || '', f.ubicacion || '', f.codigo_inventario || ''].join('|')
const pendientes = computed(() => filas.value.filter((f) => (cambios[clave(f)]?.hasta || '').trim() !== ''))

async function cargar() {
  cargando.value = true
  try {
    const r = await listarStock(props.actor, props.vista, { almacen_id: almacenId.value || undefined, buscar: buscar.value.trim() || undefined })
    filas.value = r.data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el stock.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(cargar, 400)
watch(almacenId, (v) => {
  router.replace({ query: { ...route.query, almacen: v || undefined } })
  if (!editando.value) cargar()
})

function limpiar(obj) {
  Object.keys(obj).forEach((k) => delete obj[k])
}

/** «Actualizar ubicación de material»: activa la columna; por defecto se mueve toda la cantidad. */
function activar() {
  limpiar(cambios)
  limpiar(errores)
  filas.value.forEach((f) => (cambios[clave(f)] = { hasta: '', cantidad: f.stock }))
  editando.value = true
}

async function cancelar() {
  if (pendientes.value.length) {
    try {
      await ElMessageBox.confirm('Hay ubicaciones escritas sin guardar. ¿Descartarlas?', 'Cancelar', { confirmButtonText: 'Descartar', cancelButtonText: 'Seguir editando', type: 'warning' })
    } catch {
      return
    }
  }
  editando.value = false
  limpiar(cambios)
  limpiar(errores)
}

async function guardar() {
  const lista = pendientes.value
  if (!lista.length) {
    ElMessage.warning('Escribe la nueva ubicación en al menos una fila.')
    return
  }
  limpiar(errores)
  guardando.value = true
  try {
    const r = await actualizarUbicaciones(lista.map((f) => ({
      almacen_id: f.almacen_id,
      material_id: f.material_id,
      descripcion: f.descripcion,
      unidad_medida_id: f.unidad_medida_id,
      area_id: f.area_id,
      codigo_inventario: f.codigo_inventario,
      ubicacion: f.ubicacion,
      hasta: cambios[clave(f)].hasta,
      cantidad: cambios[clave(f)].cantidad,
    })))
    ElMessage.success(r.message)
    editando.value = false
    limpiar(cambios)
    await cargar()
  } catch (e) {
    const errs = e?.response?.data?.errors
    if (errs) {
      // cambios.N.campo → la fila N de lo enviado
      Object.entries(errs).forEach(([k, msgs]) => {
        const m = k.match(/^cambios\.(\d+)\.(\w+)$/)
        if (m && lista[m[1]]) (errores[clave(lista[m[1]])] ||= {})[m[2]] = msgs[0]
      })
    }
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

// Historial de cambios de ubicación de una fila
const historial = ref({ visible: false, fila: null, datos: [], cargando: false })
async function verHistorial(f) {
  historial.value = { visible: true, fila: f, datos: [], cargando: true }
  try {
    historial.value.datos = (await historialStock(props.actor, props.vista, {
      almacen_id: f.almacen_id,
      material_id: f.material_id || undefined,
      descripcion: f.material_id ? undefined : f.descripcion,
      unidad_medida_id: f.unidad_medida_id,
      area_id: f.area_id || undefined,
      codigo_inventario: f.codigo_inventario || undefined,
    })).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el historial.')
  } finally {
    historial.value.cargando = false
  }
}

onMounted(async () => {
  try {
    op.value = await opcionesStock(props.actor, props.vista)
    const pedido = Number(route.query.almacen)
    const lista = op.value.almacenes
    // Un solo almacén: ese. Varios: el pedido en la dirección o «todos».
    almacenId.value = lista.length === 1 ? lista[0].id : lista.some((a) => a.id === pedido) ? pedido : null
    if (almacenId.value === null) cargar()
  } catch (e) {
    cargando.value = false
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  }
})
defineExpose({ cargar })
</script>

<template>
  <div>
    <el-alert v-if="op && !op.almacenes.length" type="info" show-icon :closable="false" class="!mb-3" data-sin-almacenes :title="sinAlmacenes" />

    <template v-else>
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <el-select v-if="op && op.almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos los almacenes" class="!w-80" :disabled="editando" data-almacen>
          <el-option v-for="a in op.almacenes" :key="a.id" :label="`${a.nombre} (${a.codigo})`" :value="a.id">
            <span>{{ a.nombre }} ({{ a.codigo }})</span>
            <span class="ml-2 text-xs text-gray-400">{{ a.tipo_texto }}<template v-if="a.proyecto"> · {{ a.proyecto.codigo }}</template></span>
          </el-option>
        </el-select>
        <span v-else-if="op?.almacenes?.length === 1" class="text-sm text-gray-600 dark:text-gray-300" data-almacen-unico>
          <b>{{ op.almacenes[0].nombre }}</b> ({{ op.almacenes[0].codigo }})
        </span>
        <div class="flex items-center gap-2">
          <span class="text-xs font-semibold text-gray-500 dark:text-gray-400 whitespace-nowrap">BUSCAR MATERIAL POR NOMBRE</span>
          <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Ej.: PALANAS" class="!w-64" :disabled="editando" data-buscar @input="buscarLuego" @clear="cargar" />
        </div>
        <div class="flex-1" />
        <template v-if="puedeMover">
          <el-button v-if="!editando" type="primary" :icon="Position" :disabled="!filas.length" class="boton-ubicacion" data-activar-ubicacion @click="activar">
            ACTUALIZAR UBICACIÓN DE MATERIAL
          </el-button>
          <template v-else>
            <el-button :icon="Close" data-cancelar @click="cancelar">Cancelar</el-button>
            <el-button type="success" :icon="Check" :loading="guardando" data-guardar-ubicaciones @click="guardar">
              Guardar ({{ pendientes.length }})
            </el-button>
          </template>
        </template>
      </div>
      <el-alert v-if="editando" type="info" :closable="false" show-icon class="!mb-3" data-ayuda-ubicacion
        title="Escribe la nueva ubicación en las filas que quieras mover. Por defecto se mueve toda la cantidad: si mueves solo una parte, cámbiala. Luego presiona «Guardar»." />

      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table v-loading="cargando" :data="filas" border class="tabla-stock" size="small" empty-text=" " :row-key="clave" data-tabla-stock>
          <el-table-column label="ÍTEM" type="index" width="55" align="center" />
          <el-table-column v-if="verAlmacen" label="ALMACÉN" width="95" align="center">
            <template #default="{ row }"><span class="font-mono text-xs">{{ row.almacen }}</span></template>
          </el-table-column>
          <el-table-column label="CÓDIGO DE MATERIAL" width="120">
            <template #default="{ row }"><span class="font-mono">{{ row.codigo || '—' }}</span></template>
          </el-table-column>
          <el-table-column label="DESCRIPCIÓN" min-width="220" prop="descripcion" />
          <el-table-column label="CANTIDAD EN STOCK" width="105" align="center" class-name="col-stock">
            <template #default="{ row }"><b :data-stock="row.descripcion">{{ cantidad(row.stock) }}</b></template>
          </el-table-column>
          <el-table-column label="UNIDAD MEDIDA" width="85" align="center" prop="unidad" />
          <el-table-column label="ÁREA REQUERIDA" min-width="150">
            <template #default="{ row }">{{ row.area ? row.area.toUpperCase() : '—' }}</template>
          </el-table-column>
          <el-table-column label="UBICACIÓN DE MATERIAL PARA ALMACÉN" width="130" align="center" class-name="col-ubicacion">
            <template #default="{ row }">
              <span v-if="row.ubicacion" class="font-semibold" :data-ubicacion="row.descripcion">{{ row.ubicacion }}</span>
              <span v-else class="text-xs text-gray-400 italic">Sin ubicación</span>
            </template>
          </el-table-column>
          <el-table-column label="NÚMERO DE GUÍA" width="120" class-name="col-guia">
            <template #default="{ row }">
              <div v-for="g in row.guias" :key="g" class="font-mono text-xs">{{ g }}</div>
              <span v-if="!row.guias.length" class="text-gray-400">—</span>
            </template>
          </el-table-column>
          <el-table-column v-if="puedeMover" label="ACTUALIZAR UBICACIÓN DE MATERIAL" width="235" class-name="col-actualizar">
            <template #default="{ row }">
              <div v-if="editando && cambios[clave(row)]" class="flex flex-col gap-1 py-1" :data-editar="row.descripcion">
                <el-input v-model="cambios[clave(row)].hasta" size="small" maxlength="50" placeholder="Nueva ubicación (ej. R9)"
                  class="mayus" :class="{ 'con-error': errores[clave(row)]?.hasta }" data-hasta />
                <div v-if="errores[clave(row)]?.hasta" class="msg-error">{{ errores[clave(row)].hasta }}</div>
                <div class="flex items-center gap-1 text-xs text-gray-500">
                  <span>Mover</span>
                  <el-input-number v-model="cambios[clave(row)].cantidad" size="small" :min="0.001" :max="Number(row.stock)" :precision="3" :step="1" controls-position="right"
                    class="!w-28" :class="{ 'con-error': errores[clave(row)]?.cantidad }" data-cantidad />
                  <span>de {{ cantidad(row.stock) }}</span>
                </div>
                <div v-if="errores[clave(row)]?.cantidad" class="msg-error">{{ errores[clave(row)].cantidad }}</div>
              </div>
              <span v-else class="text-xs text-gray-400">—</span>
            </template>
          </el-table-column>
          <el-table-column label="" width="56" align="center" fixed="right">
            <template #default="{ row }">
              <el-tooltip content="Historial de ubicaciones" placement="left">
                <el-button :icon="Clock" circle size="small" :data-historial="row.descripcion" @click="verHistorial(row)" />
              </el-tooltip>
            </template>
          </el-table-column>
        </el-table>
        <div v-if="!cargando && !filas.length" class="p-8 text-center text-sm text-gray-500" data-vacio>
          {{ buscar ? 'Nada con esa búsqueda.' : vacio }}
        </div>
      </section>
      <div v-if="filas.length" class="mt-2 text-sm text-gray-500" data-total>{{ filas.length }} fila(s)</div>
    </template>

    <el-dialog v-model="historial.visible" width="720px" :title="historial.fila ? `Historial de ubicaciones — ${historial.fila.descripcion}` : ''" data-dialogo-historial>
      <p v-if="historial.fila" class="text-sm text-gray-500 mb-2">
        Área: <b>{{ historial.fila.area || '—' }}</b> · Almacén: <b>{{ historial.fila.almacen }}</b>
      </p>
      <el-table v-loading="historial.cargando" :data="historial.datos" border size="small" class="tabla-stock" empty-text="Todavía no se cambió la ubicación de este material." data-tabla-historial>
        <el-table-column label="FECHA" width="165">
          <template #default="{ row }">{{ fechaHora(row.fecha).texto }}</template>
        </el-table-column>
        <el-table-column label="DE" width="110" align="center">
          <template #default="{ row }">{{ row.desde || 'Sin ubicación' }}</template>
        </el-table-column>
        <el-table-column label="A" width="90" align="center">
          <template #default="{ row }"><b>{{ row.hasta }}</b></template>
        </el-table-column>
        <el-table-column label="CANTIDAD" width="95" align="center">
          <template #default="{ row }">{{ cantidad(row.cantidad) }}</template>
        </el-table-column>
        <el-table-column label="QUIÉN LO HIZO" min-width="160" prop="quien" />
      </el-table>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-stock :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
}
/* Colores de la hoja del usuario */
.tabla-stock :deep(.el-table__header th.col-stock.el-table__cell) {
  background-color: #00b0f0 !important;
}
.tabla-stock :deep(td.col-stock.el-table__cell) {
  background-color: rgb(0 176 240 / 0.12);
}
.tabla-stock :deep(.el-table__header th.col-ubicacion.el-table__cell) {
  background-color: #a6a6a6 !important;
}
.tabla-stock :deep(td.col-ubicacion.el-table__cell) {
  background-color: rgb(166 166 166 / 0.15);
}
.tabla-stock :deep(.el-table__header th.col-guia.el-table__cell),
.tabla-stock :deep(.el-table__header th.col-actualizar.el-table__cell) {
  background-color: #0070c0 !important;
}
.tabla-stock :deep(td.col-actualizar.el-table__cell) {
  background-color: rgb(0 112 192 / 0.08);
}
.boton-ubicacion {
  background-color: #0070c0;
  border-color: #0070c0;
}
.mayus :deep(input) {
  text-transform: uppercase;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 11px;
  line-height: 1.2;
}
.con-error :deep(.el-input__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
</style>
