<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Close, Delete, Printer } from '@element-plus/icons-vue'
import {
  listarModalidades,
  listarEstados,
  listarProyectos,
  listarAdicionales,
  guardarLoteProyectos,
  imprimirProyectos,
  imprimirAdicionales,
} from '@/api/proyectos'
import { abrirPdf } from '@/utils/abrirPdf'
import { listarDepartamentos, listarProvincias, listarDistritos } from '@/api/ubigeo'

/**
 * Tabla tipo Excel de proyectos (o de los adicionales de un proyecto):
 * - «Agregar ítem» suma filas nuevas, ya listas para escribir.
 * - «Guardar» guarda todo junto (todo o nada) y bloquea las filas.
 * - «Editar» habilita corregir las filas ya guardadas.
 * La usan la pantalla Proyectos (padreId = null) y la de Adicionales.
 */
const props = defineProps({
  padreId: { type: Number, default: null },
})

const esAdicional = computed(() => props.padreId !== null)
const nombreItem = computed(() => (esAdicional.value ? 'adicional' : 'proyecto'))

const filas = ref([])
const cargando = ref(true) // true desde el inicio: no se agregan filas hasta tener la lista
let ultimaCarga = 0 // si llegan dos respuestas, solo vale la del último pedido
const guardando = ref(false)
const editando = ref(false) // «Editar»: las filas guardadas se pueden corregir
const errores = ref({}) // { [_key]: { campo: 'mensaje' } }
const modalidades = ref([])
const estados = ref([])
const ESTADO_INICIAL = 'en_ejecucion'
// Color de la etiqueta de cada estado.
const TIPO_ETIQUETA_ESTADO = { en_ejecucion: 'success', paralizado: 'warning', terminado: 'info' }
let siguienteClave = 1
let firmasGuardadas = {} // id → cómo estaba la fila al cargarla (para saber si cambió)

// ---------- Ubigeo: listas compartidas por todas las filas ----------
const departamentos = ref([])
const provinciasDe = reactive({}) // departamento_id → provincias
const distritosDe = reactive({}) // provincia_id → distritos

async function asegurarProvincias(depId) {
  if (depId && !provinciasDe[depId]) provinciasDe[depId] = (await listarProvincias(depId)).data
}
async function asegurarDistritos(provId) {
  if (provId && !distritosDe[provId]) distritosDe[provId] = (await listarDistritos(provId)).data
}

async function alCambiarDepartamento(fila) {
  fila.provincia_id = ''
  fila.distrito_id = ''
  await asegurarProvincias(fila.departamento_id)
}
async function alCambiarProvincia(fila) {
  fila.distrito_id = ''
  await asegurarDistritos(fila.provincia_id)
}

// ---------- Filas ----------
function desdeApi(p) {
  const prov = p.distrito?.provincia
  return {
    _key: `p${p.id}`,
    id: p.id,
    nombre: p.nombre,
    codigo: p.codigo,
    numero_contrato: p.numero_contrato || '',
    modalidad: p.modalidad,
    modalidad_otro: p.modalidad_otro || '',
    modalidad_texto: p.modalidad_texto,
    estado: p.estado,
    estado_texto: p.estado_texto,
    fecha_inicio: p.fecha_inicio || null,
    fecha_fin: p.fecha_fin || null,
    direccion: p.direccion || '',
    departamento_id: prov?.departamento?.id || '',
    provincia_id: prov?.id || '',
    distrito_id: p.distrito_id || '',
    nombres_ubigeo: {
      departamento: prov?.departamento?.nombre || '',
      provincia: prov?.nombre || '',
      distrito: p.distrito?.nombre || '',
    },
    tipo_establecimiento: p.tipo_establecimiento || '',
    actividad_economica: p.actividad_economica || '',
    adicionales_count: p.adicionales_count ?? 0,
  }
}

function filaNueva() {
  return {
    _key: `n${siguienteClave++}`,
    id: null,
    nombre: '',
    codigo: '',
    numero_contrato: '',
    modalidad: '',
    modalidad_otro: '',
    estado: ESTADO_INICIAL,
    fecha_inicio: null,
    fecha_fin: null,
    direccion: '',
    departamento_id: '',
    provincia_id: '',
    distrito_id: '',
    tipo_establecimiento: '',
    actividad_economica: '',
    adicionales_count: 0,
  }
}

/** Lo que viaja al backend (los vacíos van como null). */
function paraApi(f) {
  const v = (x) => (typeof x === 'string' ? x.trim() : x) || null
  return {
    ...(f.id ? { id: f.id } : {}),
    nombre: v(f.nombre),
    codigo: v(f.codigo),
    numero_contrato: v(f.numero_contrato),
    modalidad: v(f.modalidad),
    modalidad_otro: f.modalidad === 'otros' ? v(f.modalidad_otro) : null,
    estado: f.estado || ESTADO_INICIAL,
    fecha_inicio: v(f.fecha_inicio),
    fecha_fin: v(f.fecha_fin),
    direccion: v(f.direccion),
    distrito_id: v(f.distrito_id),
    tipo_establecimiento: v(f.tipo_establecimiento),
    actividad_economica: v(f.actividad_economica),
  }
}

const firma = (f) => JSON.stringify(paraApi(f))
const esEditable = (f) => !f.id || editando.value
const filaCambiada = (f) => !f.id || firmasGuardadas[f.id] !== firma(f)

const hayCambios = computed(() => filas.value.some(filaCambiada))

function ponerFilas(lista) {
  filas.value = lista.map(desdeApi)
  firmasGuardadas = Object.fromEntries(filas.value.map((f) => [f.id, firma(f)]))
}

async function cargar() {
  const esta = ++ultimaCarga
  cargando.value = true
  errores.value = {}
  editando.value = false
  try {
    const { data } = props.padreId === null ? await listarProyectos() : await listarAdicionales(props.padreId)
    if (esta !== ultimaCarga) return // ya se pidió otra lista (cambió el proyecto)
    ponerFilas(data)
  } catch {
    if (esta !== ultimaCarga) return
    filas.value = []
    ElMessage.error('No se pudo cargar la lista.')
  } finally {
    if (esta === ultimaCarga) cargando.value = false
  }
}

// ---------- Botones ----------
function agregarItem() {
  filas.value.push(filaNueva())
}

function quitarFilaNueva(fila) {
  filas.value = filas.value.filter((f) => f._key !== fila._key)
  delete errores.value[fila._key]
}

async function editar() {
  editando.value = true
  // Que los desplegables de ubicación de cada fila ya tengan sus opciones.
  await Promise.all([
    ...new Set(filas.value.map((f) => f.departamento_id).filter(Boolean)),
  ].map(asegurarProvincias))
  await Promise.all([
    ...new Set(filas.value.map((f) => f.provincia_id).filter(Boolean)),
  ].map(asegurarDistritos))
}

async function cancelar() {
  if (hayCambios.value) {
    try {
      await ElMessageBox.confirm('Se perderán los cambios que no guardaste. ¿Continuar?', 'Cancelar cambios', {
        confirmButtonText: 'Sí, descartar',
        cancelButtonText: 'Volver',
        type: 'warning',
      })
    } catch {
      return
    }
  }
  await cargar()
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
    const { data } = await guardarLoteProyectos(props.padreId, aEnviar.map(paraApi))
    ponerFilas(data)
    editando.value = false
    ElMessage.success(aEnviar.length === 1 ? 'Se guardó 1 ítem.' : `Se guardaron ${aEnviar.length} ítems.`)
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

// ---------- Imprimir (PDF de lo guardado) ----------
const imprimiendo = ref(false)

async function imprimir() {
  if (hayCambios.value) {
    try {
      await ElMessageBox.confirm('Tienes cambios sin guardar: el PDF mostrará solo lo que ya está guardado. ¿Imprimir igual?', 'Imprimir', {
        confirmButtonText: 'Imprimir',
        cancelButtonText: 'Volver',
        type: 'info',
      })
    } catch {
      return
    }
  }
  imprimiendo.value = true
  try {
    await abrirPdf(() => (props.padreId === null ? imprimirProyectos() : imprimirAdicionales(props.padreId)), `${nombreItem.value}s.pdf`)
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  } finally {
    imprimiendo.value = false
  }
}

/** `filas.3.codigo` → error en la celda «código» de la 4.ª fila enviada. */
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

// ---------- Mostrar ----------
function fecha(valor) {
  if (!valor) return ''
  const [a, m, d] = valor.split('-')
  return `${d}/${m}/${a}`
}

function textoEstado(fila) {
  return estados.value.find((x) => x.valor === fila.estado)?.texto || fila.estado_texto || ''
}

function textoModalidad(fila) {
  if (fila.modalidad_texto) return fila.modalidad_texto
  return modalidades.value.find((x) => x.valor === fila.modalidad)?.texto || ''
}

// ---------- Avisos antes de salir con cambios sin guardar ----------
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

onMounted(async () => {
  window.addEventListener('beforeunload', avisarAlCerrar)
  await Promise.all([cargarListas(), cargar()])
})

async function cargarListas() {
  try {
    const [m, d, e] = await Promise.all([listarModalidades(), listarDepartamentos(), listarEstados()])
    modalidades.value = m.data
    estados.value = e.data
    departamentos.value = d.data
  } catch {
    /* las listas quedan vacías; cargar() avisa si falla la conexión */
  }
}

onBeforeUnmount(() => window.removeEventListener('beforeunload', avisarAlCerrar))

// Pantalla de adicionales: al elegir otro proyecto, se carga su lista.
watch(() => props.padreId, cargar)

defineExpose({ hayCambios })
</script>

<template>
  <div>
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="filas"
        row-key="_key"
        v-loading="cargando"
        border
        class="tabla-excel"
        :empty-text="`Todavía no hay ${nombreItem === 'adicional' ? 'adicionales' : 'proyectos'}. Usa «Agregar ítem».`"
      >
        <el-table-column label="Ítem" width="60" align="center" fixed="left">
          <template #default="{ $index }">{{ $index + 1 }}</template>
        </el-table-column>

        <el-table-column :label="esAdicional ? 'Nombre del adicional' : 'Nombre del proyecto'" min-width="260" fixed="left">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input v-model="row.nombre" type="textarea" autosize maxlength="300" :class="{ 'con-error': errorDe(row, 'nombre') }" />
              <div v-if="errorDe(row, 'nombre')" class="msg-error">{{ errorDe(row, 'nombre') }}</div>
            </template>
            <span v-else>{{ row.nombre }}</span>
          </template>
        </el-table-column>

        <el-table-column :label="esAdicional ? 'Código de adicional' : 'Código de proyecto'" width="140">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.codigo"
                maxlength="30"
                placeholder="Ej.: CON001"
                :class="{ 'con-error': errorDe(row, 'codigo') }"
                @input="row.codigo = row.codigo.toUpperCase()"
              />
              <div v-if="errorDe(row, 'codigo')" class="msg-error">{{ errorDe(row, 'codigo') }}</div>
            </template>
            <span v-else class="font-medium">{{ row.codigo }}</span>
          </template>
        </el-table-column>

        <el-table-column label="N.º de contrato y/u orden de compra" width="170">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input v-model="row.numero_contrato" maxlength="100" placeholder="Ej.: SHA-01-2026" :class="{ 'con-error': errorDe(row, 'numero_contrato') }" />
              <div v-if="errorDe(row, 'numero_contrato')" class="msg-error">{{ errorDe(row, 'numero_contrato') }}</div>
            </template>
            <span v-else>{{ row.numero_contrato }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Modalidad" width="200">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-select v-model="row.modalidad" placeholder="Elegir" :class="{ 'con-error': errorDe(row, 'modalidad') }">
                <el-option v-for="m in modalidades" :key="m.valor" :label="m.texto" :value="m.valor" />
              </el-select>
              <div v-if="errorDe(row, 'modalidad')" class="msg-error">{{ errorDe(row, 'modalidad') }}</div>
              <template v-if="row.modalidad === 'otros'">
                <el-input v-model="row.modalidad_otro" maxlength="100" placeholder="¿Cuál?" class="mt-1" :class="{ 'con-error': errorDe(row, 'modalidad_otro') }" />
                <div v-if="errorDe(row, 'modalidad_otro')" class="msg-error">{{ errorDe(row, 'modalidad_otro') }}</div>
              </template>
            </template>
            <span v-else>{{ textoModalidad(row) }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Fecha de inicio" width="150">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-date-picker v-model="row.fecha_inicio" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="dd/mm/aaaa" class="!w-full" />
              <div v-if="errorDe(row, 'fecha_inicio')" class="msg-error">{{ errorDe(row, 'fecha_inicio') }}</div>
            </template>
            <span v-else>{{ fecha(row.fecha_inicio) }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Fecha de fin" width="150">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-date-picker
                v-model="row.fecha_fin"
                type="date"
                value-format="YYYY-MM-DD"
                format="DD/MM/YYYY"
                placeholder="dd/mm/aaaa"
                class="!w-full"
                :class="{ 'con-error': errorDe(row, 'fecha_fin') }"
              />
              <div v-if="errorDe(row, 'fecha_fin')" class="msg-error">{{ errorDe(row, 'fecha_fin') }}</div>
            </template>
            <span v-else>{{ fecha(row.fecha_fin) }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Estado" width="150">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-select v-model="row.estado" :class="{ 'con-error': errorDe(row, 'estado') }">
                <el-option v-for="e in estados" :key="e.valor" :label="e.texto" :value="e.valor" />
              </el-select>
              <div v-if="errorDe(row, 'estado')" class="msg-error">{{ errorDe(row, 'estado') }}</div>
            </template>
            <el-tag v-else :type="TIPO_ETIQUETA_ESTADO[row.estado] || 'info'" size="small">{{ textoEstado(row) }}</el-tag>
          </template>
        </el-table-column>

        <el-table-column :label="esAdicional ? 'Dirección de adicional de proyecto' : 'Dirección de proyecto'" align="center">
          <el-table-column label="Dirección" min-width="200">
            <template #default="{ row }">
              <template v-if="esEditable(row)">
                <el-input v-model="row.direccion" type="textarea" autosize maxlength="200" />
                <div v-if="errorDe(row, 'direccion')" class="msg-error">{{ errorDe(row, 'direccion') }}</div>
              </template>
              <span v-else>{{ row.direccion }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Departamento" width="160">
            <template #default="{ row }">
              <el-select v-if="esEditable(row)" v-model="row.departamento_id" filterable clearable placeholder="Elegir" @change="alCambiarDepartamento(row)">
                <el-option v-for="d in departamentos" :key="d.id" :label="d.nombre" :value="d.id" />
              </el-select>
              <span v-else>{{ row.nombres_ubigeo?.departamento }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Provincia" width="160">
            <template #default="{ row }">
              <el-select
                v-if="esEditable(row)"
                v-model="row.provincia_id"
                filterable
                clearable
                placeholder="Elegir"
                :disabled="!row.departamento_id"
                @change="alCambiarProvincia(row)"
              >
                <el-option v-for="p in provinciasDe[row.departamento_id] || []" :key="p.id" :label="p.nombre" :value="p.id" />
              </el-select>
              <span v-else>{{ row.nombres_ubigeo?.provincia }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Distrito" width="170">
            <template #default="{ row }">
              <template v-if="esEditable(row)">
                <el-select v-model="row.distrito_id" filterable clearable placeholder="Elegir" :disabled="!row.provincia_id" :class="{ 'con-error': errorDe(row, 'distrito_id') }">
                  <el-option v-for="d in distritosDe[row.provincia_id] || []" :key="d.id" :label="d.nombre" :value="d.id" />
                </el-select>
                <div v-if="errorDe(row, 'distrito_id')" class="msg-error">{{ errorDe(row, 'distrito_id') }}</div>
              </template>
              <span v-else>{{ row.nombres_ubigeo?.distrito }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Tipo de establecimiento" width="170">
            <template #default="{ row }">
              <template v-if="esEditable(row)">
                <el-input v-model="row.tipo_establecimiento" maxlength="100" placeholder="Ej.: Obra" />
                <div v-if="errorDe(row, 'tipo_establecimiento')" class="msg-error">{{ errorDe(row, 'tipo_establecimiento') }}</div>
              </template>
              <span v-else>{{ row.tipo_establecimiento }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Actividad económica" width="190">
            <template #default="{ row }">
              <template v-if="esEditable(row)">
                <el-input v-model="row.actividad_economica" maxlength="150" />
                <div v-if="errorDe(row, 'actividad_economica')" class="msg-error">{{ errorDe(row, 'actividad_economica') }}</div>
              </template>
              <span v-else>{{ row.actividad_economica }}</span>
            </template>
          </el-table-column>
        </el-table-column>

        <el-table-column v-if="!esAdicional" label="Adicionales" width="105" align="center">
          <template #default="{ row }">
            <el-tooltip v-if="row.id" content="Ver y registrar sus adicionales" placement="left">
              <router-link
                :to="{ name: 'staff-adicionales', query: { proyecto: row.id } }"
                class="inline-flex items-center justify-center min-w-8 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-200 font-medium hover:underline"
              >
                {{ row.adicionales_count }}
              </router-link>
            </el-tooltip>
          </template>
        </el-table-column>

        <el-table-column label="" width="56" align="center" fixed="right">
          <template #default="{ row }">
            <el-tooltip v-if="!row.id" content="Quitar esta fila (aún no está guardada)" placement="left">
              <el-button :icon="Delete" circle size="small" type="danger" plain @click="quitarFilaNueva(row)" />
            </el-tooltip>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <!-- Botones, como en la hoja de Excel -->
    <div class="mt-4 flex flex-wrap items-center gap-2">
      <el-button type="primary" :icon="Plus" :disabled="cargando" @click="agregarItem">Agregar ítem</el-button>
      <el-button type="success" :icon="Edit" :disabled="editando || !filas.some((f) => f.id)" @click="editar">Editar</el-button>
      <el-button type="warning" :icon="Check" :loading="guardando" :disabled="!hayCambios && !editando" @click="guardar">Guardar</el-button>
      <el-button v-if="hayCambios || editando" :icon="Close" @click="cancelar">Cancelar</el-button>
      <span v-if="hayCambios" class="text-sm text-amber-600 dark:text-amber-400 ml-1">Hay cambios sin guardar.</span>
      <el-button class="!ml-auto" :icon="Printer" :loading="imprimiendo" :disabled="!filas.some((f) => f.id)" @click="imprimir">Imprimir</el-button>
    </div>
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
.tabla-excel :deep(.cell) {
  word-break: break-word;
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper),
.con-error :deep(.el-textarea__inner) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
</style>
