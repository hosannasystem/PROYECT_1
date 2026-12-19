<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Check, Edit, CircleClose, InfoFilled } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import {
  opcionesCodificacion, requerimientosCodificacion, pendientesCodificacion, guardarCodigos, listarCodigos, corregirCodigo, quitarCodigo,
} from '@/api/codificacionAlmacen'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaHora } from '@/utils/requerimiento'

/**
 * Hoja «2.3 Botón de crear codificación para inventario - digitar»
 * (Almacén, paso 4).
 * - El responsable del almacén elige el ÁREA y el NÚMERO DE REQUERIMIENTO
 *   (ya recibido): sale una fila por cada unidad que se puede codificar y
 *   escribe a mano el código de las que quiera (las que deje vacías quedan
 *   sin código). Luego corrige o quita un código mientras no haya salido.
 * - Los demás solo ven lo codificado.
 */
const props = defineProps({
  actor: { type: String, default: 'empleado' }, // 'empleado' | 'staff'
  vista: { type: String, default: 'almacen' }, // 'almacen' | 'consulta'
  sinAlmacenes: { type: String, default: 'No hay almacenes para mostrar.' },
})

const op = ref(null)
const almacenId = ref(null)
const puedeCodificar = computed(() => !!op.value?.puede_codificar)
const almacenes = computed(() => op.value?.almacenes || [])

// ---------- Crear codificación (solo el responsable) ----------
const areas = ref([]) // [{ area_id, area, requerimientos: [{ id, numero, codificados }] }]
const areaId = ref(null)
const requerimientoId = ref(null)
const reqsDelArea = computed(() => areas.value.find((a) => a.area_id === areaId.value)?.requerimientos || [])
const pendientes = ref(null) // respuesta de /pendientes
const cargandoPendientes = ref(false)
const unidades = ref([]) // una fila por unidad: { material_id, descripcion, unidad, unidad_medida_id, area_id, codigo }
const errores = reactive({}) // índice de fila → mensaje
const guardando = ref(false)
const conCodigo = computed(() => unidades.value.filter((u) => u.codigo.trim() !== ''))
const yaCodificados = computed(() => (pendientes.value?.data || []).filter((m) => m.codificados > 0))
const conDecimales = computed(() => (pendientes.value?.data || []).filter((m) => m.decimales))

async function cargarAreas() {
  areas.value = []
  areaId.value = null
  if (!almacenId.value || !puedeCodificar.value) return
  try {
    areas.value = (await requerimientosCodificacion(almacenId.value)).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los requerimientos.')
  }
}

watch(areaId, () => {
  requerimientoId.value = reqsDelArea.value.length === 1 ? reqsDelArea.value[0].id : null
})
watch(requerimientoId, () => cargarPendientes())

function limpiar(obj) {
  Object.keys(obj).forEach((k) => delete obj[k])
}

async function cargarPendientes() {
  pendientes.value = null
  unidades.value = []
  limpiar(errores)
  if (!requerimientoId.value) return
  cargandoPendientes.value = true
  try {
    pendientes.value = await pendientesCodificacion(almacenId.value, requerimientoId.value)
    // Una fila por unidad que falta codificar (2 PALANAS → 2 filas).
    unidades.value = pendientes.value.data.flatMap((m) => Array.from({ length: m.por_codificar }, () => ({
      material_id: m.material_id, descripcion: m.descripcion, unidad: m.unidad, unidad_medida_id: m.unidad_medida_id, area_id: m.area_id, codigo: '',
    })))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el requerimiento.')
  } finally {
    cargandoPendientes.value = false
  }
}

async function guardar() {
  const filas = unidades.value.map((u, i) => ({ ...u, i })).filter((u) => u.codigo.trim() !== '')
  if (!filas.length) {
    ElMessage.warning('Escribe el código de al menos una unidad.')
    return
  }
  limpiar(errores)
  guardando.value = true
  try {
    const r = await guardarCodigos(almacenId.value, requerimientoId.value, filas.map((u) => ({
      material_id: u.material_id, descripcion: u.descripcion, unidad_medida_id: u.unidad_medida_id, area_id: u.area_id, codigo: u.codigo,
    })))
    ElMessage.success(r.message)
    const req = reqsDelArea.value.find((x) => x.id === requerimientoId.value)
    if (req) req.codificados += r.data.length
    await Promise.all([cargarPendientes(), cargarLista()])
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    Object.entries(errs).forEach(([k, msgs]) => {
      const m = k.match(/^items\.(\d+)\.codigo$/)
      if (m && filas[m[1]]) errores[filas[m[1]].i] = msgs[0]
    })
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

// ---------- Lo codificado ----------
const lista = ref([])
const cargandoLista = ref(false)
const buscar = ref('')
const soloEsteReq = ref(false)
const verQuitados = ref(false)
async function cargarLista() {
  cargandoLista.value = true
  try {
    lista.value = (await listarCodigos(props.actor, props.vista, {
      almacen_id: almacenId.value || undefined,
      requerimiento_id: soloEsteReq.value && requerimientoId.value ? requerimientoId.value : undefined,
      buscar: buscar.value.trim() || undefined,
      quitados: verQuitados.value ? 1 : undefined,
    })).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar lo codificado.')
  } finally {
    cargandoLista.value = false
  }
}
const buscarLuego = useDebounceFn(cargarLista, 400)
watch([soloEsteReq, verQuitados], () => cargarLista())
watch(requerimientoId, () => { if (soloEsteReq.value) cargarLista() })
watch(almacenId, () => {
  cargarAreas()
  cargarLista()
})

async function corregir(c) {
  let nuevo
  try {
    ({ value: nuevo } = await ElMessageBox.prompt(`Nuevo código para ${c.descripcion} (ahora ${c.codigo_inventario}):`, 'Corregir código', {
      confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar', inputValue: c.codigo_inventario, inputPlaceholder: 'Ej.: P003',
    }))
  } catch {
    return
  }
  try {
    const r = await corregirCodigo(c.id, nuevo)
    ElMessage.success(r.message)
    await cargarLista()
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.codigo?.[0] || e?.response?.data?.message || 'No se pudo corregir.')
  }
}

async function quitar(c) {
  try {
    await ElMessageBox.confirm(`${c.descripcion} vuelve al stock sin código (${c.codigo_inventario} queda libre).`, `Quitar código ${c.codigo_inventario}`, {
      confirmButtonText: 'Quitar', cancelButtonText: 'No', type: 'warning',
    })
  } catch {
    return
  }
  try {
    const r = await quitarCodigo(c.id)
    ElMessage.success(r.message)
    await Promise.all([cargarLista(), requerimientoId.value ? cargarPendientes() : null])
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.codigo?.[0] || e?.response?.data?.message || 'No se pudo quitar.')
  }
}

onMounted(async () => {
  try {
    op.value = await opcionesCodificacion(props.actor, props.vista)
    if (almacenes.value.length === 1 || (puedeCodificar.value && almacenes.value.length)) almacenId.value = almacenes.value[0].id
    else cargarLista()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  }
})
</script>

<template>
  <div>
    <el-alert v-if="op && !almacenes.length" type="info" show-icon :closable="false" data-sin-almacenes :title="sinAlmacenes" />

    <template v-else-if="op">
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <el-select v-if="almacenes.length > 1" v-model="almacenId" :clearable="!puedeCodificar" placeholder="Todos los almacenes" class="!w-80" data-almacen>
          <el-option v-for="a in almacenes" :key="a.id" :label="`${a.nombre} (${a.codigo})`" :value="a.id" />
        </el-select>
        <span v-else class="text-sm text-gray-600 dark:text-gray-300" data-almacen-unico>
          <b>{{ almacenes[0].nombre }}</b> ({{ almacenes[0].codigo }})
        </span>
      </div>

      <!-- Crear codificación -->
      <section v-if="puedeCodificar" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden mb-6" data-crear>
        <div class="cabecera-hoja grid grid-cols-1 md:grid-cols-2 gap-3 p-4">
          <label class="block">
            <span class="block text-xs font-semibold text-white/90 mb-1">ÁREA</span>
            <el-select v-model="areaId" placeholder="Elige el área" filterable class="w-full" :no-data-text="'No hay requerimientos recibidos en este almacén.'" data-area>
              <el-option v-for="a in areas" :key="a.area_id" :label="a.area.toUpperCase()" :value="a.area_id" />
            </el-select>
          </label>
          <label class="block">
            <span class="block text-xs font-semibold text-white/90 mb-1">NÚMERO DE REQUERIMIENTO</span>
            <el-select v-model="requerimientoId" placeholder="Elige el requerimiento" filterable class="w-full" :disabled="!areaId" data-requerimiento>
              <el-option v-for="r in reqsDelArea" :key="r.id" :label="r.numero" :value="r.id">
                <span>{{ r.numero }}</span>
                <span v-if="r.codificados" class="ml-2 text-xs text-gray-400">{{ r.codificados }} con código</span>
              </el-option>
            </el-select>
          </label>
        </div>

        <div class="p-4">
          <p v-if="!requerimientoId" class="text-sm text-gray-500" data-elige>
            Elige el área y el número de requerimiento: saldrá una fila por cada unidad recibida. Escribe el código de las que quieras codificar
            (por ejemplo P001, P002); las que dejes vacías quedan sin código.
          </p>
          <div v-else v-loading="cargandoPendientes">
            <div v-if="yaCodificados.length || conDecimales.length" class="mb-3 space-y-1 text-xs text-gray-500" data-resumen>
              <div v-if="yaCodificados.length">
                <el-icon class="align-middle"><InfoFilled /></el-icon>
                Ya tienen código: <span v-for="(m, k) in yaCodificados" :key="k"><b>{{ m.descripcion }}</b> {{ m.codificados }} de {{ cantidad(m.recibido) }}<template v-if="k < yaCodificados.length - 1">, </template></span>
              </div>
              <div v-if="conDecimales.length">
                <el-icon class="align-middle"><InfoFilled /></el-icon>
                No se codifican (cantidad con decimales): <span v-for="(m, k) in conDecimales" :key="k"><b>{{ m.descripcion }}</b> {{ cantidad(m.recibido) }} {{ m.unidad }}<template v-if="k < conDecimales.length - 1">, </template></span>
              </div>
            </div>

            <el-table v-if="unidades.length" :data="unidades" border size="small" class="tabla-codigos" max-height="55vh" data-tabla-unidades>
              <el-table-column label="ÍTEM" type="index" width="60" align="center" />
              <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="240" />
              <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="130" align="center" />
              <el-table-column label="CÓDIGO DE INVENTARIO" width="240">
                <template #default="{ row, $index }">
                  <el-input v-model="row.codigo" size="small" maxlength="50" placeholder="Ej.: P001" class="mayus" :class="{ 'con-error': errores[$index] }" :data-codigo="$index" />
                  <div v-if="errores[$index]" class="msg-error">{{ errores[$index] }}</div>
                </template>
              </el-table-column>
            </el-table>
            <el-alert v-else-if="pendientes" type="success" show-icon :closable="false" data-todo-codificado
              title="No quedan unidades por codificar en este requerimiento." />

            <div v-if="unidades.length" class="mt-3 flex items-center gap-3">
              <el-button type="primary" class="boton-guardar" :icon="Check" :loading="guardando" :disabled="!conCodigo.length" data-guardar @click="guardar">
                Guardar códigos ({{ conCodigo.length }})
              </el-button>
              <span class="text-xs text-gray-400">{{ unidades.length }} unidad(es) por codificar</span>
            </div>
          </div>
        </div>
      </section>

      <!-- Lo codificado -->
      <h3 class="text-base font-semibold text-brand-primary dark:text-white mb-2">Materiales codificados</h3>
      <div class="flex flex-wrap items-center gap-3 mb-2">
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar por código o descripción" class="!w-72" data-buscar @input="buscarLuego" @clear="cargarLista" />
        <el-checkbox v-if="puedeCodificar && requerimientoId" v-model="soloEsteReq" data-solo-req>Solo este requerimiento</el-checkbox>
        <el-checkbox v-model="verQuitados" data-ver-quitados>Ver también los quitados</el-checkbox>
      </div>
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table v-loading="cargandoLista" :data="lista" border size="small" class="tabla-codigos" empty-text="Todavía no hay materiales codificados." data-tabla-codigos>
          <el-table-column label="CÓDIGO DE INVENTARIO" width="140">
            <template #default="{ row }"><b class="font-mono" :class="{ 'line-through text-gray-400': row.estado === 'quitado' }">{{ row.codigo_inventario }}</b></template>
          </el-table-column>
          <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="200" />
          <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="100" align="center" />
          <el-table-column v-if="!almacenId && almacenes.length > 1" label="ALMACÉN" width="90" align="center">
            <template #default="{ row }"><span class="font-mono text-xs">{{ row.almacen }}</span></template>
          </el-table-column>
          <el-table-column label="ÁREA" min-width="150">
            <template #default="{ row }">{{ row.area ? row.area.toUpperCase() : '—' }}</template>
          </el-table-column>
          <el-table-column label="NÚMERO DE REQUERIMIENTO" width="150" align="center">
            <template #default="{ row }"><span class="font-mono text-xs">{{ row.requerimiento }}</span></template>
          </el-table-column>
          <el-table-column label="CODIFICADO POR" min-width="160">
            <template #default="{ row }">
              {{ row.empleado }}
              <div class="text-xs text-gray-400">{{ fechaHora(row.creado_en).texto }}</div>
            </template>
          </el-table-column>
          <el-table-column v-if="verQuitados" label="ESTADO" width="170">
            <template #default="{ row }">
              <el-tag v-if="row.estado === 'vigente'" type="success" size="small">Vigente</el-tag>
              <template v-else>
                <el-tag type="info" size="small">Quitado</el-tag>
                <div class="text-xs text-gray-400">{{ row.quitado_por }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column v-if="puedeCodificar" label="" width="190" align="center">
            <template #default="{ row }">
              <template v-if="row.puede_cambiar">
                <el-button size="small" :icon="Edit" :data-corregir="row.codigo_inventario" @click="corregir(row)">Corregir</el-button>
                <el-button size="small" type="danger" plain :icon="CircleClose" :data-quitar="row.codigo_inventario" @click="quitar(row)">Quitar</el-button>
              </template>
            </template>
          </el-table-column>
        </el-table>
      </section>
      <div v-if="lista.length" class="mt-2 text-sm text-gray-500" data-total>{{ lista.length }} código(s)</div>
    </template>
  </div>
</template>

<style scoped>
/* Colores de la hoja: cabecera azul oscuro, títulos celestes. */
.cabecera-hoja {
  background-color: #002060;
}
.tabla-codigos :deep(.el-table__header th.el-table__cell) {
  background-color: #8dd3f0 !important;
  color: #000;
  font-weight: 600;
  font-size: 11px;
}
.tabla-codigos :deep(.el-table__cell) {
  vertical-align: top;
}
.mayus :deep(input) {
  text-transform: uppercase;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 11px;
  line-height: 1.25;
  margin-top: 2px;
}
.con-error :deep(.el-input__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.boton-guardar {
  background-color: #002060;
  border-color: #002060;
}
</style>
