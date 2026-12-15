<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Close, Delete, Search, Download, Upload } from '@element-plus/icons-vue'
import { listarMateriales, guardarLoteMateriales, eliminarMaterial, descargarExcelMateriales } from '@/api/materiales'
import { descargarArchivo } from '@/utils/descargarArchivo'
import SubirMaterialesExcel from '@/components/SubirMaterialesExcel.vue'

/**
 * Tabla tipo Excel del catálogo de materiales (hoja «1.1 Crear catálogo»):
 * Código, Descripción principal, Subcódigo, Descripción específica,
 * Unidad de medida, Marca, Grupo de material y Estado.
 * - Con `editable` (Logística): Agregar ítem, Eliminar ítem (las filas
 *   marcadas; solo si el material no se usó), Editar y Guardar (todo o
 *   nada).
 * - Sin `editable` (gerente, Administración): solo ver y descargar Excel.
 * Puede tener cientos de materiales: buscador, filtros y páginas.
 */
const props = defineProps({
  actor: { type: String, default: 'empleado' },
  editable: { type: Boolean, default: false },
})

const filas = ref([])
const meta = ref({ pagina: 1, por_pagina: 50, total: 0, ultima_pagina: 1 })
const unidades = ref([])
const grupos = ref([])
const marcas = ref([])
const filtros = reactive({ buscar: '', grupo_material_id: null, estado: 'todos', page: 1, por_pagina: 50 })
const cargando = ref(true)
const guardando = ref(false)
const eliminando = ref(false)
const descargando = ref(false)
const editando = ref(false)
const errores = ref({}) // { [_key]: { campo: 'mensaje' } }
const seleccion = ref([])
const subirVisible = ref(false)
const ESTADOS = [
  { valor: true, texto: 'Activo' },
  { valor: false, texto: 'Inactivo' },
]
const FILTRO_ESTADO = [
  { valor: 'todos', texto: 'Todos' },
  { valor: 'activos', texto: 'Solo activos' },
  { valor: 'inactivos', texto: 'Solo inactivos' },
]
let siguienteClave = 1
let firmasGuardadas = {} // id → cómo estaba la fila al cargarla
let ultimaCarga = 0 // solo vale la respuesta del último pedido

// ---------- Filas ----------
function desdeApi(m) {
  return {
    _key: `m${m.id}`,
    id: m.id,
    codigo: m.codigo,
    descripcion: m.descripcion,
    subcodigo: m.subcodigo || '',
    descripcion_especifica: m.descripcion_especifica || '',
    unidad_medida_id: m.unidad_medida_id,
    unidad_medida: m.unidad_medida,
    marca: m.marca || '',
    grupo_material_id: m.grupo_material_id,
    grupo_material: m.grupo_material,
    activo: m.activo,
    // Puede seguir con su unidad o grupo aunque se hayan desactivado.
    _unidadOriginal: m.unidad_medida_id,
    _grupoOriginal: m.grupo_material_id,
  }
}

function filaNueva() {
  return {
    _key: `n${siguienteClave++}`,
    id: null,
    codigo: '',
    descripcion: '',
    subcodigo: '',
    descripcion_especifica: '',
    unidad_medida_id: null,
    marca: '',
    grupo_material_id: null,
    activo: true,
  }
}

/** Lo que viaja al backend. */
function paraApi(f) {
  return {
    ...(f.id ? { id: f.id } : {}),
    codigo: f.codigo.trim(),
    descripcion: f.descripcion.trim(),
    subcodigo: f.subcodigo.trim() || null,
    descripcion_especifica: f.descripcion_especifica.trim() || null,
    unidad_medida_id: f.unidad_medida_id,
    marca: f.marca.trim() || null,
    grupo_material_id: f.grupo_material_id,
    activo: f.activo,
  }
}

const firma = (f) => JSON.stringify(paraApi(f))
const esEditable = (f) => props.editable && (!f.id || editando.value)
const filaCambiada = (f) => !f.id || firmasGuardadas[f.id] !== firma(f)
const hayCambios = computed(() => props.editable && filas.value.some(filaCambiada))
const hayGuardadas = computed(() => filas.value.some((f) => f.id))
const numeroItem = (index) => (meta.value.pagina - 1) * meta.value.por_pagina + index + 1

/** Las activas, más la que la fila ya tenía (aunque esté inactiva). */
const opcionesUnidad = (fila) => unidades.value.filter((u) => u.activo || (fila.id && u.id === fila._unidadOriginal))
const opcionesGrupo = (fila) => grupos.value.filter((g) => g.activo || (fila.id && g.id === fila._grupoOriginal))
const grupoFiltro = computed(() => grupos.value)

function sugerirMarcas(texto, responder) {
  const t = (texto || '').toUpperCase()
  responder(marcas.value.filter((m) => m.includes(t)).slice(0, 20).map((value) => ({ value })))
}

function ponerFilas(lista) {
  filas.value = lista.map(desdeApi)
  firmasGuardadas = Object.fromEntries(filas.value.map((f) => [f.id, firma(f)]))
}

function parametros(conPagina = true) {
  const p = { estado: filtros.estado }
  if (filtros.buscar.trim()) p.buscar = filtros.buscar.trim()
  if (filtros.grupo_material_id) p.grupo_material_id = filtros.grupo_material_id
  if (conPagina) {
    p.page = filtros.page
    p.por_pagina = filtros.por_pagina
  }
  return p
}

async function cargar(conListas = false) {
  const pedido = ++ultimaCarga
  cargando.value = true
  errores.value = {}
  editando.value = false
  seleccion.value = []
  try {
    const respuesta = await listarMateriales(props.actor, { ...parametros(), ...(conListas ? { listas: 1 } : {}) })
    if (pedido !== ultimaCarga) return
    // Si la página quedó vacía (se borró lo último), ir a la anterior.
    if (!respuesta.data.length && respuesta.meta.pagina > 1 && respuesta.meta.total > 0) {
      filtros.page = respuesta.meta.ultima_pagina
      return cargar(conListas)
    }
    ponerFilas(respuesta.data)
    meta.value = respuesta.meta
    if (conListas) {
      unidades.value = respuesta.unidades || []
      grupos.value = respuesta.grupos || []
      marcas.value = respuesta.marcas || []
    }
  } catch (e) {
    if (pedido !== ultimaCarga) return
    filas.value = []
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el catálogo.')
  } finally {
    if (pedido === ultimaCarga) cargando.value = false
  }
}

/** Antes de cambiar de página o de filtro: si hay cambios, preguntar. */
async function puedeDescartar() {
  if (!hayCambios.value) return true
  try {
    await ElMessageBox.confirm('Tienes cambios sin guardar en esta página. Si sigues, se pierden. ¿Continuar?', 'Cambios sin guardar', {
      confirmButtonText: 'Sí, descartar',
      cancelButtonText: 'Volver',
      type: 'warning',
    })
    return true
  } catch {
    return false
  }
}

// ---------- Buscador, filtros y páginas ----------
let esperaBusqueda = null
let filtrosAplicados = { buscar: '', grupo_material_id: null, estado: 'todos' }

async function aplicarFiltros() {
  if (!(await puedeDescartar())) {
    Object.assign(filtros, filtrosAplicados) // vuelve a los filtros de la lista que se ve
    return
  }
  filtrosAplicados = { buscar: filtros.buscar, grupo_material_id: filtros.grupo_material_id, estado: filtros.estado }
  filtros.page = 1
  cargar()
}

watch(() => filtros.buscar, (nuevo) => {
  if (nuevo === filtrosAplicados.buscar) return
  clearTimeout(esperaBusqueda)
  esperaBusqueda = setTimeout(aplicarFiltros, 400)
})
watch(() => [filtros.grupo_material_id, filtros.estado], ([g, e]) => {
  if (g === filtrosAplicados.grupo_material_id && e === filtrosAplicados.estado) return
  aplicarFiltros()
})

async function cambiarPagina(pagina) {
  if (pagina === meta.value.pagina) return
  if (!(await puedeDescartar())) return
  filtros.page = pagina
  cargar()
}

async function cambiarPorPagina(cantidad) {
  if (!(await puedeDescartar())) return
  filtros.por_pagina = cantidad
  filtros.page = 1
  cargar()
}

// ---------- Botones ----------
function agregarItem() {
  filas.value.push(filaNueva())
}

function editar() {
  editando.value = true
}

async function cancelar() {
  if (!(await puedeDescartar())) return
  await cargar()
}

async function eliminarSeleccion() {
  const nuevas = seleccion.value.filter((f) => !f.id)
  const guardadas = seleccion.value.filter((f) => f.id)
  if (!seleccion.value.length) {
    ElMessage.info('Marca primero (con la casilla de la izquierda) los ítems que quieres eliminar.')
    return
  }

  if (guardadas.length) {
    // El mensaje lleva HTML (saltos de línea): los textos escritos por el usuario se escapan.
    const html = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c])
    const nombres = guardadas
      .slice(0, 5)
      .map((f) => html(`• ${f.codigo}${f.subcodigo ? ' / ' + f.subcodigo : ''} — ${f.descripcion}${f.descripcion_especifica ? ' · ' + f.descripcion_especifica : ''}`))
      .join('<br>')
    try {
      await ElMessageBox.confirm(
        `Se eliminará${guardadas.length === 1 ? '' : 'n'} del catálogo:<br>${nombres}${guardadas.length > 5 ? `<br>… y ${guardadas.length - 5} más` : ''}<br><br>No se puede deshacer.`,
        'Eliminar ítems',
        { confirmButtonText: 'Sí, eliminar', cancelButtonText: 'Volver', type: 'warning', dangerouslyUseHTMLString: true },
      )
    } catch {
      return
    }
  }

  // Las filas nuevas (sin guardar) solo se quitan de la tabla.
  const quitar = new Set(nuevas.map((f) => f._key))
  filas.value = filas.value.filter((f) => !quitar.has(f._key))
  nuevas.forEach((f) => delete errores.value[f._key])
  if (!guardadas.length) {
    seleccion.value = []
    return
  }

  eliminando.value = true
  const fallidos = []
  for (const f of guardadas) {
    try {
      await eliminarMaterial(f.id)
    } catch (e) {
      fallidos.push(`${f.codigo}${f.subcodigo ? ' / ' + f.subcodigo : ''}: ${e?.response?.data?.errors?.material?.[0] || e?.response?.data?.message || 'no se pudo eliminar'}`)
    }
  }
  eliminando.value = false
  const hechos = guardadas.length - fallidos.length
  if (hechos) ElMessage.success(hechos === 1 ? 'Se eliminó 1 ítem.' : `Se eliminaron ${hechos} ítems.`)
  if (fallidos.length) ElMessage({ type: 'error', message: fallidos.join(' · '), duration: 8000 })
  await cargar(true)
}

async function guardar() {
  const aEnviar = filas.value.filter(filaCambiada)
  if (!aEnviar.length) {
    editando.value = false
    ElMessage.info('No hay cambios por guardar.')
    return
  }

  guardando.value = true
  errores.value = {}
  try {
    await guardarLoteMateriales(aEnviar.map(paraApi))
    ElMessage.success(aEnviar.length === 1 ? 'Se guardó 1 ítem.' : `Se guardaron ${aEnviar.length} ítems.`)
    await cargar(true) // la lista vuelve ordenada por código (y con las marcas nuevas)
  } catch (e) {
    if (e?.response?.status === 422) {
      mostrarErrores(e.response.data.errors || {}, aEnviar)
      ElMessage.error('Hay datos por corregir (marcados en rojo). No se guardó nada.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
    }
  } finally {
    guardando.value = false
  }
}

/** `filas.3.codigo` → error en la celda «codigo» de la 4.ª fila enviada. */
function mostrarErrores(lista, enviadas) {
  const porFila = {}
  for (const [clave, mensajes] of Object.entries(lista)) {
    const m = clave.match(/^filas\.(\d+)\.(\w+)$/)
    if (!m) {
      ElMessage.error(mensajes[0])
      continue
    }
    const fila = enviadas[Number(m[1])]
    if (!fila) continue
    porFila[fila._key] ??= {}
    porFila[fila._key][m[2]] = mensajes[0]
  }
  errores.value = porFila
}

const errorDe = (fila, campo) => errores.value[fila._key]?.[campo]

async function descargarExcel() {
  descargando.value = true
  try {
    const blob = await descargarExcelMateriales(props.actor, parametros(false))
    descargarArchivo(blob, 'catalogo-materiales.xlsx')
  } catch (e) {
    let mensaje = 'No se pudo descargar el Excel.'
    try {
      mensaje = JSON.parse(await e?.response?.data?.text?.())?.message || mensaje
    } catch {
      /* respuesta sin mensaje */
    }
    ElMessage.error(mensaje)
  } finally {
    descargando.value = false
  }
}

/** «Subir desde Excel»: al terminar se recarga el catálogo (se pierden los cambios sin guardar). */
async function abrirSubir() {
  if (!(await puedeDescartar())) return
  subirVisible.value = true
}

// ---------- Aviso al salir con cambios sin guardar ----------
onBeforeRouteLeave(async () => {
  if (!hayCambios.value) return true
  try {
    await ElMessageBox.confirm('Tienes cambios sin guardar. ¿Salir de todas formas?', 'Cambios sin guardar', {
      confirmButtonText: 'Salir sin guardar',
      cancelButtonText: 'Quedarme',
      type: 'warning',
    })
    return true
  } catch {
    return false
  }
})

function avisarAlCerrar(evento) {
  if (hayCambios.value) evento.preventDefault()
}

onMounted(() => {
  window.addEventListener('beforeunload', avisarAlCerrar)
  cargar(true)
})

onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', avisarAlCerrar)
  clearTimeout(esperaBusqueda)
})

defineExpose({ hayCambios })
</script>

<template>
  <div>
    <!-- Buscador y filtros -->
    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-input
        v-model="filtros.buscar"
        :prefix-icon="Search"
        clearable
        placeholder="Buscar por código, descripción o marca"
        class="buscador"
      />
      <el-select v-model="filtros.grupo_material_id" clearable placeholder="Todos los grupos" class="filtro-grupo">
        <el-option v-for="g in grupoFiltro" :key="g.id" :label="g.nombre + (g.activo ? '' : ' — inactivo')" :value="g.id" />
      </el-select>
      <el-select v-model="filtros.estado" class="filtro-estado">
        <el-option v-for="e in FILTRO_ESTADO" :key="e.valor" :label="e.texto" :value="e.valor" />
      </el-select>
      <el-button :icon="Download" :loading="descargando" :disabled="cargando || !meta.total" class="ml-auto" @click="descargarExcel">
        Descargar Excel
      </el-button>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="filas"
        row-key="_key"
        v-loading="cargando || eliminando"
        border
        class="tabla-excel"
        :row-class-name="({ row }) => (row.id && !row.activo && !editando ? 'fila-inactiva' : '')"
        :empty-text="filtros.buscar || filtros.grupo_material_id || filtros.estado !== 'todos' ? 'Ningún material coincide con la búsqueda.' : editable ? 'Todavía no hay materiales. Usa «Agregar ítem».' : 'Todavía no hay materiales en el catálogo.'"
        @selection-change="(s) => (seleccion = s)"
      >
        <el-table-column v-if="editable" type="selection" width="42" align="center" />

        <el-table-column label="Ítem" width="64" align="center">
          <template #default="{ $index }">{{ numeroItem($index) }}</template>
        </el-table-column>

        <el-table-column label="Código" width="120">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.codigo"
                maxlength="20"
                placeholder="Ej.: CE001"
                :class="{ 'con-error': errorDe(row, 'codigo') }"
                @input="row.codigo = row.codigo.toUpperCase().replace(/\s/g, '')"
              />
              <div v-if="errorDe(row, 'codigo')" class="msg-error">{{ errorDe(row, 'codigo') }}</div>
            </template>
            <span v-else class="font-mono">{{ row.codigo }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Descripción principal" min-width="200">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.descripcion"
                maxlength="200"
                placeholder="Ej.: CEMENTO"
                :class="{ 'con-error': errorDe(row, 'descripcion') }"
                @input="row.descripcion = row.descripcion.toUpperCase()"
              />
              <div v-if="errorDe(row, 'descripcion')" class="msg-error">{{ errorDe(row, 'descripcion') }}</div>
            </template>
            <span v-else class="font-medium">{{ row.descripcion }}</span>
          </template>
        </el-table-column>

        <el-table-column width="120">
          <template #header>
            <el-tooltip content="Opcional: para una pieza o variante del material (ej.: ME1 de AN). Va junto con la descripción específica." placement="top">
              <span class="cursor-help">Subcódigo</span>
            </el-tooltip>
          </template>
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.subcodigo"
                maxlength="20"
                placeholder="Ej.: ME1"
                :class="{ 'con-error': errorDe(row, 'subcodigo') }"
                @input="row.subcodigo = row.subcodigo.toUpperCase().replace(/\s/g, '')"
              />
              <div v-if="errorDe(row, 'subcodigo')" class="msg-error">{{ errorDe(row, 'subcodigo') }}</div>
            </template>
            <span v-else class="font-mono">{{ row.subcodigo }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Descripción específica" min-width="200">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.descripcion_especifica"
                maxlength="200"
                placeholder="Ej.: MESA DE ANDAMIO"
                :class="{ 'con-error': errorDe(row, 'descripcion_especifica') }"
                @input="row.descripcion_especifica = row.descripcion_especifica.toUpperCase()"
              />
              <div v-if="errorDe(row, 'descripcion_especifica')" class="msg-error">{{ errorDe(row, 'descripcion_especifica') }}</div>
            </template>
            <span v-else>{{ row.descripcion_especifica }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Unidad de medida" width="160">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-select
                v-model="row.unidad_medida_id"
                filterable
                placeholder="Elige"
                :class="{ 'con-error': errorDe(row, 'unidad_medida_id') }"
              >
                <el-option
                  v-for="u in opcionesUnidad(row)"
                  :key="u.id"
                  :label="u.nombre + (u.activo ? '' : ' — inactiva')"
                  :value="u.id"
                />
              </el-select>
              <div v-if="errorDe(row, 'unidad_medida_id')" class="msg-error">{{ errorDe(row, 'unidad_medida_id') }}</div>
            </template>
            <span v-else>{{ row.unidad_medida?.nombre }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Marca" width="160">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-autocomplete
                :model-value="row.marca"
                :fetch-suggestions="sugerirMarcas"
                :maxlength="100"
                placeholder="Ej.: PACASMAYO"
                :class="{ 'con-error': errorDe(row, 'marca') }"
                @update:model-value="(v) => (row.marca = (v || '').toUpperCase())"
                @select="(s) => (row.marca = s.value)"
              />
              <div v-if="errorDe(row, 'marca')" class="msg-error">{{ errorDe(row, 'marca') }}</div>
            </template>
            <span v-else>{{ row.marca }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Grupo de material" width="190">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-select
                v-model="row.grupo_material_id"
                filterable
                placeholder="Elige"
                :class="{ 'con-error': errorDe(row, 'grupo_material_id') }"
              >
                <el-option
                  v-for="g in opcionesGrupo(row)"
                  :key="g.id"
                  :label="g.nombre + (g.activo ? '' : ' — inactivo')"
                  :value="g.id"
                />
              </el-select>
              <div v-if="errorDe(row, 'grupo_material_id')" class="msg-error">{{ errorDe(row, 'grupo_material_id') }}</div>
            </template>
            <span v-else>{{ row.grupo_material?.nombre }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Estado" width="120">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-select v-model="row.activo">
                <el-option v-for="e in ESTADOS" :key="e.texto" :label="e.texto" :value="e.valor" />
              </el-select>
            </template>
            <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Activo' : 'Inactivo' }}</el-tag>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <!-- Páginas -->
    <div class="mt-3 flex flex-wrap items-center gap-3">
      <el-pagination
        :current-page="meta.pagina"
        :page-size="meta.por_pagina"
        :page-sizes="[20, 50, 100, 200]"
        :total="meta.total"
        layout="total, sizes, prev, pager, next"
        background
        @current-change="cambiarPagina"
        @size-change="cambiarPorPagina"
      />
    </div>

    <!-- Botones, como en la hoja de Excel -->
    <div v-if="editable" class="mt-4 flex flex-wrap items-center gap-2 botonera">
      <el-button type="primary" :icon="Plus" :disabled="cargando" @click="agregarItem">Agregar ítem</el-button>
      <el-button class="boton-eliminar" :icon="Delete" :loading="eliminando" :disabled="cargando || !seleccion.length" @click="eliminarSeleccion">
        Eliminar ítem{{ seleccion.length > 1 ? `s (${seleccion.length})` : '' }}
      </el-button>
      <el-button type="success" :icon="Edit" :disabled="editando || !hayGuardadas" @click="editar">Editar</el-button>
      <el-button type="warning" :icon="Check" :loading="guardando" :disabled="!hayCambios && !editando" @click="guardar">Guardar</el-button>
      <el-button v-if="hayCambios || editando" :icon="Close" @click="cancelar">Cancelar</el-button>
      <span v-if="hayCambios" class="text-sm text-amber-600 dark:text-amber-400 ml-1">Hay cambios sin guardar.</span>
      <el-button class="ml-auto" :icon="Upload" :disabled="cargando || editando" @click="abrirSubir">Subir desde Excel</el-button>
    </div>

    <SubirMaterialesExcel v-if="editable" v-model="subirVisible" @guardado="cargar(true)" />
  </div>
</template>

<style scoped>
/* Encabezados en el azul de su hoja de Excel. */
.tabla-excel {
  --el-table-header-bg-color: #002060;
  --el-table-header-text-color: #fff;
}
.tabla-excel :deep(.el-table__cell) {
  vertical-align: top;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  vertical-align: middle;
}
.tabla-excel :deep(.fila-inactiva) {
  color: var(--el-text-color-secondary);
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
.buscador {
  width: 22rem;
  max-width: 100%;
}
.filtro-grupo {
  width: 14rem;
}
.filtro-estado {
  width: 10rem;
}
/* «Eliminar ítem» en amarillo, como en la hoja. */
.boton-eliminar {
  --el-button-bg-color: #ffc000;
  --el-button-border-color: #ffc000;
  --el-button-text-color: #fff;
  --el-button-hover-bg-color: #e6ad00;
  --el-button-hover-border-color: #e6ad00;
  --el-button-hover-text-color: #fff;
  --el-button-disabled-bg-color: #ffe699;
  --el-button-disabled-border-color: #ffe699;
  --el-button-disabled-text-color: #fff;
}
</style>
