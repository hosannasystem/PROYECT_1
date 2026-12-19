<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Close, Delete, WarningFilled, Clock } from '@element-plus/icons-vue'
import {
  listarEstadosAlmacen,
  listarProyectosParaAlmacen,
  listarResponsablesAlmacen,
  listarAlmacenes,
  guardarLoteAlmacenes,
  historialResponsablesAlmacen,
} from '@/api/almacenes'
import { fechaCorta } from '@/utils/requerimiento'
import { listarDepartamentos, listarProvincias, listarDistritos } from '@/api/ubigeo'

/**
 * Tabla tipo Excel de almacenes de un tipo:
 * - «Agregar ítem» suma filas nuevas, ya listas para escribir.
 * - «Guardar» guarda todo junto (todo o nada) y bloquea las filas.
 * - «Editar» habilita corregir las filas ya guardadas.
 * Solo el almacén de proyecto (obra) tiene la columna «Asignar proyecto».
 * «Responsable» (opcional): en obra, personal de SU proyecto; en sede
 * central y tránsito, personal corporativo. Solo aparecen empleados
 * activos cuya área tiene el módulo Almacén.
 * Al cambiar o quitar al responsable de un almacén guardado, o al cerrarlo,
 * se pide el motivo (RENUNCIA…), que queda en su historial de responsables.
 */
const props = defineProps({
  tipo: { type: String, required: true }, // 'proyecto' | 'sede_central' | 'transito'
})

const esDeObra = computed(() => props.tipo === 'proyecto')
// Ejemplo de código según la hoja de Excel de cada tipo.
const EJEMPLO_CODIGO = { proyecto: 'ALM001', sede_central: 'PRI001', transito: 'TRA01' }

const filas = ref([])
const cargando = ref(true) // true desde el inicio: no se agregan filas hasta tener la lista
const guardando = ref(false)
const editando = ref(false) // «Editar»: las filas guardadas se pueden corregir
const errores = ref({}) // { [_key]: { campo: 'mensaje' } }
const estados = ref([])
const proyectos = ref([]) // para «Asignar proyecto»
const candidatos = ref([]) // para «Responsable»: [{ id, nombre_completo, dni, proyecto_id, area, tiene_acceso }]
const listasCargadas = ref(false) // ya llegaron las listas (para no avisar «sin proyectos» antes de tiempo)
const ESTADO_INICIAL = 'activo'
// Color de la etiqueta de cada estado.
const TIPO_ETIQUETA_ESTADO = { activo: 'success', suspendido: 'warning', cerrado: 'info' }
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
function desdeApi(a) {
  const prov = a.distrito?.provincia
  return {
    _key: `a${a.id}`,
    id: a.id,
    proyecto_id: a.proyecto_id ?? null,
    proyecto: a.proyecto || null,
    responsable_id: a.responsable_id ?? null,
    responsable: a.responsable || null, // como está guardado (puede estar inactivo)
    motivo_responsable: '',
    _responsable_original: a.responsable_id ?? null,
    _estado_original: a.estado,
    correo_guias: a.correo_guias || '',
    nombre: a.nombre,
    codigo: a.codigo,
    direccion: a.direccion || '',
    departamento_id: prov?.departamento?.id || '',
    provincia_id: prov?.id || '',
    distrito_id: a.distrito_id || '',
    nombres_ubigeo: {
      departamento: prov?.departamento?.nombre || '',
      provincia: prov?.nombre || '',
      distrito: a.distrito?.nombre || '',
    },
    referencia: a.referencia || '',
    codigo_establecimiento: a.codigo_establecimiento || '',
    tipo_establecimiento: a.tipo_establecimiento || '',
    actividad_economica: a.actividad_economica || '',
    estado: a.estado,
    estado_texto: a.estado_texto,
  }
}

function filaNueva() {
  return {
    _key: `n${siguienteClave++}`,
    id: null,
    proyecto_id: null,
    proyecto: null,
    responsable_id: null,
    responsable: null,
    motivo_responsable: '',
    _responsable_original: null,
    _estado_original: null,
    correo_guias: '',
    nombre: '',
    codigo: '',
    direccion: '',
    departamento_id: '',
    provincia_id: '',
    distrito_id: '',
    referencia: '',
    codigo_establecimiento: '',
    tipo_establecimiento: '',
    actividad_economica: '',
    estado: ESTADO_INICIAL,
  }
}

/** Lo que viaja al backend (los vacíos van como null). */
function paraApi(f) {
  const v = (x) => (typeof x === 'string' ? x.trim() : x) || null
  return {
    ...(f.id ? { id: f.id } : {}),
    ...(esDeObra.value ? { proyecto_id: f.proyecto_id || null } : {}),
    responsable_id: f.responsable_id || null,
    ...(pideMotivo(f) ? { motivo_responsable: v(f.motivo_responsable) } : {}),
    correo_guias: v(f.correo_guias)?.toLowerCase() || null,
    nombre: v(f.nombre),
    codigo: v(f.codigo),
    direccion: v(f.direccion),
    distrito_id: v(f.distrito_id),
    referencia: v(f.referencia),
    codigo_establecimiento: v(f.codigo_establecimiento),
    tipo_establecimiento: v(f.tipo_establecimiento),
    actividad_economica: v(f.actividad_economica),
    estado: f.estado || ESTADO_INICIAL,
  }
}

/** ¿El responsable que tenía deja el almacén? (lo cambian, lo quitan o se cierra): se pide el motivo. */
function pideMotivo(f) {
  if (!f.id || !f._responsable_original || f._estado_original === 'cerrado') return false
  return (f.responsable_id || null) !== f._responsable_original || f.estado === 'cerrado'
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
  cargando.value = true
  errores.value = {}
  editando.value = false
  try {
    const { data } = await listarAlmacenes(props.tipo)
    ponerFilas(data)
  } catch {
    filas.value = []
    ElMessage.error('No se pudo cargar la lista.')
  } finally {
    cargando.value = false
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
    const { data } = await guardarLoteAlmacenes(props.tipo, aEnviar.map(paraApi))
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
function textoEstado(fila) {
  return estados.value.find((x) => x.valor === fila.estado)?.texto || fila.estado_texto || ''
}

/** Proyecto asignado, desde la lista (o, si no está, desde lo que trajo la fila). */
function proyectoDe(fila) {
  const p = proyectos.value.find((x) => x.id === fila.proyecto_id)
  if (p) return p
  if (!fila.proyecto) return null
  return {
    codigo: fila.proyecto.codigo,
    nombre: fila.proyecto.nombre,
    es_adicional: !!fila.proyecto.padre,
    padre_codigo: fila.proyecto.padre?.codigo,
  }
}

function descripcionProyecto(p) {
  if (!p) return ''
  return p.es_adicional ? `${p.nombre} (adicional de ${p.padre_codigo})` : p.nombre
}

// ---------- Responsable ----------
/**
 * Personas que se pueden elegir en una fila: en obra, las de SU proyecto
 * (sin proyecto elegido, nadie). Si la fila ya tenía a alguien que dejó de
 * cumplir (p. ej. pasó a Inactivo), se muestra también, para verlo.
 */
function opcionesResponsable(fila) {
  const lista = esDeObra.value
    ? candidatos.value.filter((c) => fila.proyecto_id && c.proyecto_id === fila.proyecto_id)
    : candidatos.value
  const guardado = fila.responsable
  if (guardado && guardado.id === fila.responsable_id && !lista.some((c) => c.id === guardado.id)) {
    return [{ id: guardado.id, nombre_completo: guardado.nombre_completo, area: guardado.area?.nombre, tiene_acceso: !!guardado.cuenta_empleado_id, no_valido: true }, ...lista]
  }
  return lista
}

/** Responsable para mostrar: el elegido de la lista o el que trajo la fila. */
function responsableDe(fila) {
  if (!fila.responsable_id) return null
  const c = candidatos.value.find((x) => x.id === fila.responsable_id)
  if (c) return { ...c, activo: true }
  const r = fila.responsable
  if (r && r.id === fila.responsable_id) {
    return { nombre_completo: r.nombre_completo, area: r.area?.nombre, tiene_acceso: !!r.cuenta_empleado_id, activo: r.activo }
  }
  return null
}

/** Al cambiar el proyecto de un almacén de obra, su responsable ya no corresponde. */
function alCambiarProyecto(fila) {
  if (fila.responsable_id && !opcionesResponsable(fila).some((c) => c.id === fila.responsable_id && !c.no_valido)) {
    fila.responsable_id = null
  }
}

function sinCandidatosTexto(fila) {
  if (esDeObra.value && !fila.proyecto_id) return 'Primero elige el proyecto.'
  return esDeObra.value
    ? 'Nadie de este proyecto puede ser responsable: registra su personal con un área que tenga el módulo Almacén.'
    : 'Ningún empleado corporativo puede ser responsable: su área debe tener el módulo Almacén.'
}

// ---------- Historial de responsables ----------
const historial = reactive({ visible: false, cargando: false, almacen: null, filas: [] })

async function verHistorial(fila) {
  Object.assign(historial, { visible: true, cargando: true, almacen: fila, filas: [] })
  try {
    historial.filas = (await historialResponsablesAlmacen(fila.id)).data
  } catch {
    ElMessage.error('No se pudo cargar el historial.')
  } finally {
    historial.cargando = false
  }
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

async function cargarListas() {
  try {
    const [e, d, p, r] = await Promise.all([
      listarEstadosAlmacen(),
      listarDepartamentos(),
      esDeObra.value ? listarProyectosParaAlmacen() : Promise.resolve({ data: [] }),
      listarResponsablesAlmacen(props.tipo),
    ])
    estados.value = e.data
    departamentos.value = d.data
    proyectos.value = p.data
    candidatos.value = r.data
  } catch {
    /* las listas quedan vacías; cargar() avisa si falla la conexión */
  } finally {
    listasCargadas.value = true
  }
}

onMounted(async () => {
  window.addEventListener('beforeunload', avisarAlCerrar)
  await Promise.all([cargarListas(), cargar()])
})

onBeforeUnmount(() => window.removeEventListener('beforeunload', avisarAlCerrar))

defineExpose({ hayCambios })
</script>

<template>
  <div>
    <el-alert
      v-if="esDeObra && listasCargadas && !proyectos.length"
      type="info"
      show-icon
      :closable="false"
      class="!mb-3"
      title="Todavía no tienes proyectos registrados. Créalos en «Proyectos» para poder asignarlos a un almacén."
    />

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="filas"
        row-key="_key"
        v-loading="cargando"
        border
        class="tabla-excel"
        empty-text="Todavía no hay almacenes. Usa «Agregar ítem»."
      >
        <el-table-column label="Ítem" width="60" align="center" fixed="left">
          <template #default="{ $index }">{{ $index + 1 }}</template>
        </el-table-column>

        <el-table-column label="Nombre del almacén" min-width="230" fixed="left">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input v-model="row.nombre" type="textarea" autosize maxlength="200" :class="{ 'con-error': errorDe(row, 'nombre') }" />
              <div v-if="errorDe(row, 'nombre')" class="msg-error">{{ errorDe(row, 'nombre') }}</div>
            </template>
            <span v-else>{{ row.nombre }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Código de almacén" width="140">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.codigo"
                maxlength="30"
                :placeholder="`Ej.: ${EJEMPLO_CODIGO[tipo] || 'ALM001'}`"
                :class="{ 'con-error': errorDe(row, 'codigo') }"
                @input="row.codigo = row.codigo.toUpperCase()"
              />
              <div v-if="errorDe(row, 'codigo')" class="msg-error">{{ errorDe(row, 'codigo') }}</div>
            </template>
            <span v-else class="font-medium">{{ row.codigo }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Dirección según SUNAT" align="center">
          <el-table-column label="Ubicación" min-width="190">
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
          <el-table-column label="Referencia" min-width="170">
            <template #default="{ row }">
              <template v-if="esEditable(row)">
                <el-input v-model="row.referencia" type="textarea" autosize maxlength="200" placeholder="Ej.: Al frente del colegio" />
                <div v-if="errorDe(row, 'referencia')" class="msg-error">{{ errorDe(row, 'referencia') }}</div>
              </template>
              <span v-else>{{ row.referencia }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Código" width="110">
            <template #default="{ row }">
              <template v-if="esEditable(row)">
                <el-input v-model="row.codigo_establecimiento" maxlength="30" />
                <div v-if="errorDe(row, 'codigo_establecimiento')" class="msg-error">{{ errorDe(row, 'codigo_establecimiento') }}</div>
              </template>
              <span v-else>{{ row.codigo_establecimiento }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Tipo de establecimiento" width="170">
            <template #default="{ row }">
              <template v-if="esEditable(row)">
                <el-input v-model="row.tipo_establecimiento" maxlength="100" placeholder="Ej.: Almacén" />
                <div v-if="errorDe(row, 'tipo_establecimiento')" class="msg-error">{{ errorDe(row, 'tipo_establecimiento') }}</div>
              </template>
              <span v-else>{{ row.tipo_establecimiento }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Actividad económica" width="180">
            <template #default="{ row }">
              <template v-if="esEditable(row)">
                <el-input v-model="row.actividad_economica" maxlength="150" />
                <div v-if="errorDe(row, 'actividad_economica')" class="msg-error">{{ errorDe(row, 'actividad_economica') }}</div>
              </template>
              <span v-else>{{ row.actividad_economica }}</span>
            </template>
          </el-table-column>
        </el-table-column>

        <el-table-column v-if="esDeObra" label="Asignar proyecto" width="170">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-select
                v-model="row.proyecto_id"
                filterable
                placeholder="Elegir código"
                popper-class="opciones-proyecto"
                :class="{ 'con-error': errorDe(row, 'proyecto_id') }"
                @change="alCambiarProyecto(row)"
              >
                <el-option v-for="p in proyectos" :key="p.id" :label="p.codigo" :value="p.id">
                  <div class="flex items-baseline gap-2" :class="{ 'pl-4': p.es_adicional }">
                    <span class="font-medium">{{ p.codigo }}</span>
                    <span class="text-xs text-gray-500 truncate">{{ descripcionProyecto(p) }}</span>
                    <span v-if="p.estado !== 'en_ejecucion'" class="text-xs text-amber-600 ml-auto">{{ p.estado_texto }}</span>
                  </div>
                </el-option>
              </el-select>
              <div v-if="errorDe(row, 'proyecto_id')" class="msg-error">{{ errorDe(row, 'proyecto_id') }}</div>
              <div v-else-if="proyectoDe(row)" class="text-xs text-gray-500 mt-1 leading-tight">{{ descripcionProyecto(proyectoDe(row)) }}</div>
            </template>
            <el-tooltip v-else-if="proyectoDe(row)" :content="descripcionProyecto(proyectoDe(row))" placement="top">
              <span class="font-medium cursor-help underline decoration-dotted">{{ proyectoDe(row).codigo }}</span>
            </el-tooltip>
          </template>
        </el-table-column>

        <el-table-column label="Responsable" width="220">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-select
                v-model="row.responsable_id"
                filterable
                clearable
                placeholder="Sin responsable"
                popper-class="opciones-proyecto"
                :disabled="esDeObra && !row.proyecto_id"
                :no-data-text="sinCandidatosTexto(row)"
                :class="{ 'con-error': errorDe(row, 'responsable_id') }"
              >
                <el-option
                  v-for="c in opcionesResponsable(row)"
                  :key="c.id"
                  :label="c.nombre_completo"
                  :value="c.id"
                  :disabled="c.no_valido"
                >
                  <div class="flex items-baseline gap-2">
                    <span class="font-medium">{{ c.nombre_completo }}</span>
                    <span class="text-xs text-gray-500 truncate">{{ c.area }}</span>
                    <span v-if="c.no_valido" class="text-xs text-red-500 ml-auto">Ya no puede</span>
                    <span v-else-if="!c.tiene_acceso" class="text-xs text-amber-600 ml-auto">Sin acceso al sistema</span>
                  </div>
                </el-option>
              </el-select>
              <div v-if="errorDe(row, 'responsable_id')" class="msg-error">{{ errorDe(row, 'responsable_id') }}</div>
              <template v-if="pideMotivo(row)">
                <div class="text-xs text-gray-600 dark:text-gray-300 mt-2 leading-tight">
                  Motivo de salida de {{ row.responsable?.nombre_completo || 'el responsable' }}:
                </div>
                <el-input
                  v-model="row.motivo_responsable"
                  data-motivo-responsable
                  maxlength="200"
                  placeholder="Ej.: RENUNCIA"
                  class="mt-1"
                  :class="{ 'con-error': errorDe(row, 'motivo_responsable') }"
                  @input="row.motivo_responsable = row.motivo_responsable.toUpperCase()"
                />
                <div v-if="errorDe(row, 'motivo_responsable')" class="msg-error">{{ errorDe(row, 'motivo_responsable') }}</div>
              </template>
              <div v-else-if="esDeObra && !row.proyecto_id" class="text-xs text-gray-400 mt-1">Primero elige el proyecto.</div>
              <div v-else-if="responsableDe(row) && !responsableDe(row).activo" class="msg-error">Está inactivo: elige a otra persona.</div>
              <div v-else-if="responsableDe(row) && !responsableDe(row).tiene_acceso" class="text-xs text-amber-600 mt-1 leading-tight">
                Sin acceso al sistema: dáselo en la lista de empleados para que vea este almacén.
              </div>
            </template>
            <template v-else-if="responsableDe(row)">
              <div class="font-medium leading-tight" :class="{ 'text-red-500 line-through': !responsableDe(row).activo }">
                {{ responsableDe(row).nombre_completo }}
              </div>
              <div class="text-xs text-gray-500">{{ responsableDe(row).area }}</div>
              <el-tag v-if="!responsableDe(row).activo" type="danger" size="small" class="mt-1">
                <el-icon class="mr-1 align-middle"><WarningFilled /></el-icon>Inactivo: elige a otro
              </el-tag>
              <el-tooltip v-else-if="!responsableDe(row).tiene_acceso" content="Dale acceso en la lista de empleados para que pueda entrar y ver este almacén." placement="top">
                <el-tag type="warning" size="small" class="mt-1 cursor-help">Sin acceso al sistema</el-tag>
              </el-tooltip>
            </template>
            <span v-else class="text-xs text-gray-400">Sin responsable</span>
            <div v-if="row.id && !esEditable(row)">
              <el-button link type="primary" size="small" :icon="Clock" data-ver-historial class="!mt-1" @click="verHistorial(row)">Historial</el-button>
            </div>
          </template>
        </el-table-column>

        <el-table-column label="Correo de guías" width="210">
          <template #header>
            <el-tooltip content="El logístico manda aquí el PDF de la guía cuando envía material a este almacén." placement="top">
              <span class="cursor-help">Correo de guías</span>
            </el-tooltip>
          </template>
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input v-model="row.correo_guias" maxlength="150" placeholder="Ej.: guias@gmail.com" :class="{ 'con-error': errorDe(row, 'correo_guias') }" />
              <div v-if="errorDe(row, 'correo_guias')" class="msg-error">{{ errorDe(row, 'correo_guias') }}</div>
            </template>
            <span v-else-if="row.correo_guias" class="text-sm break-all">{{ row.correo_guias }}</span>
            <span v-else class="text-xs text-gray-400">Sin correo</span>
          </template>
        </el-table-column>

        <el-table-column label="Estado de almacén" width="150">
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

        <el-table-column label="" width="56" align="center" fixed="right">
          <template #default="{ row }">
            <el-tooltip v-if="!row.id" content="Quitar esta fila (aún no está guardada)" placement="left">
              <el-button :icon="Delete" circle size="small" type="danger" plain @click="quitarFilaNueva(row)" />
            </el-tooltip>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <el-dialog v-model="historial.visible" :title="`Historial de responsables — ${historial.almacen?.codigo || ''}`" width="640px" append-to-body>
      <el-table :data="historial.filas" v-loading="historial.cargando" border size="small" empty-text="Este almacén todavía no ha tenido responsable." data-historial>
        <el-table-column label="N.º" width="55" align="center">
          <template #default="{ $index }">{{ $index + 1 }}</template>
        </el-table-column>
        <el-table-column label="Responsable" prop="empleado_nombre" min-width="170" />
        <el-table-column label="Desde" width="105">
          <template #default="{ row }">{{ fechaCorta(row.fecha_inicio) }}</template>
        </el-table-column>
        <el-table-column label="Hasta" width="105">
          <template #default="{ row }">
            <span v-if="row.fecha_fin">{{ fechaCorta(row.fecha_fin) }}</span>
            <el-tag v-else type="success" size="small">A cargo</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Motivo" min-width="160">
          <template #default="{ row }">{{ row.motivo || '' }}</template>
        </el-table-column>
      </el-table>
    </el-dialog>

    <!-- Botones, como en la hoja de Excel -->
    <div class="mt-4 flex flex-wrap items-center gap-2">
      <el-button type="primary" :icon="Plus" :disabled="cargando" @click="agregarItem">Agregar ítem</el-button>
      <el-button type="success" :icon="Edit" :disabled="editando || !filas.some((f) => f.id)" @click="editar">Editar</el-button>
      <el-button type="warning" :icon="Check" :loading="guardando" :disabled="!hayCambios && !editando" @click="guardar">Guardar</el-button>
      <el-button v-if="hayCambios || editando" :icon="Close" @click="cancelar">Cancelar</el-button>
      <span v-if="hayCambios" class="text-sm text-amber-600 dark:text-amber-400 ml-1">Hay cambios sin guardar.</span>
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

<style>
/* La lista desplegable de proyectos necesita más ancho que la columna. */
.opciones-proyecto {
  min-width: 380px !important;
}
.opciones-proyecto .el-select-dropdown__item {
  max-width: 460px;
}
</style>
