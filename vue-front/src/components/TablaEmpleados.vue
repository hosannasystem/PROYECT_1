<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Close, Delete, Lock, Printer, Key, ArrowDown } from '@element-plus/icons-vue'
import {
  listarEmpleados,
  guardarLoteEmpleados,
  imprimirEmpleados,
  darAccesoEmpleado,
  restablecerClaveEmpleado,
  quitarAccesoEmpleado,
} from '@/api/empleados'
import VentanaClaveTemporal from '@/components/VentanaClaveTemporal.vue'
import { abrirPdf } from '@/utils/abrirPdf'
import { listarAreas } from '@/api/areas'

/**
 * Tabla tipo Excel de empleados de un lugar:
 * - proyectoId = null → corporativos (oficina central), con el gerente
 *   como primera fila («Gerente general»);
 * - proyectoId = ID → personal de ese proyecto o adicional.
 * «Agregar ítem» → «Guardar» (todo junto, bloquea filas) → «Editar».
 * No se borran: quien sale se marca Inactivo; si vuelve, se agrega un
 * ítem nuevo con su nueva fecha de ingreso (el anterior queda de historia).
 */
const props = defineProps({
  proyectoId: { type: Number, default: null },
})

const esCorporativo = computed(() => props.proyectoId === null)
const tipoArea = computed(() => (esCorporativo.value ? 'corporativo' : 'proyecto'))

const filas = ref([])
const cargando = ref(true) // true desde el inicio: no se agregan filas hasta tener la lista
let ultimaCarga = 0 // si llegan dos respuestas, solo vale la del último pedido
const guardando = ref(false)
const editando = ref(false)
const errores = ref({}) // { [_key]: { campo: 'mensaje' } }
const areas = ref([])
const gerente = ref(null) // { nombre, email, registrado } (solo corporativo)
let siguienteClave = 1
let firmasGuardadas = {}

// ---------- Áreas ----------
const areaGerente = computed(() => areas.value.find((a) => a.del_sistema))

/** Áreas que se pueden elegir en una fila: las activas de su lista (más la que ya tenía). */
function opcionesArea(fila) {
  if (fila.es_gerente) return areaGerente.value ? [areaGerente.value] : []
  return areas.value.filter(
    (a) => a.tipo === tipoArea.value && !a.del_sistema && (a.activo || a.id === fila.area_id_guardada)
  )
}

const nombreArea = (fila) => areas.value.find((a) => a.id === fila.area_id)?.nombre || fila.area_nombre || ''

// ---------- Filas ----------
function desdeApi(e) {
  return {
    _key: `e${e.id}`,
    id: e.id,
    es_gerente: e.user_id !== null,
    area_id: e.area_id,
    area_id_guardada: e.area_id,
    area_nombre: e.area?.nombre,
    dni: e.dni,
    nombre_completo: e.nombre_completo,
    profesion: e.profesion || '',
    fecha_ingreso: e.fecha_ingreso || null,
    fecha_salida: e.fecha_salida || null,
    activo: e.activo,
    digitador: !!e.digitador,
    email: e.email || '',
    cuenta: e.cuenta || null, // acceso al sistema: { id, email, debe_cambiar_password }
  }
}

function filaNueva(extra = {}) {
  return {
    _key: `n${siguienteClave++}`,
    id: null,
    es_gerente: false,
    area_id: null,
    area_id_guardada: null,
    dni: '',
    nombre_completo: '',
    profesion: '',
    fecha_ingreso: null,
    fecha_salida: null,
    activo: true,
    digitador: false,
    email: '',
    ...extra,
  }
}

/** Fila del gerente sin registrar: llega con su nombre y correo, falta completar el resto. */
function filaGerente() {
  return filaNueva({
    es_gerente: true,
    area_id: areaGerente.value?.id ?? null,
    nombre_completo: gerente.value.nombre,
    email: gerente.value.email,
    _sugerida: true,
  })
}

function paraApi(f) {
  const v = (x) => (typeof x === 'string' ? x.trim() : x) || null
  return {
    ...(f.id ? { id: f.id } : {}),
    ...(f.es_gerente && !f.id ? { es_gerente: true } : {}),
    area_id: f.area_id || null,
    dni: v(f.dni),
    nombre_completo: v(f.nombre_completo),
    profesion: v(f.profesion),
    fecha_ingreso: v(f.fecha_ingreso),
    fecha_salida: v(f.fecha_salida),
    activo: !!f.activo,
    digitador: !f.es_gerente && !!f.digitador,
    email: v(f.email),
  }
}

const firma = (f) => JSON.stringify(paraApi(f))
const esEditable = (f) => !f.id || editando.value

/** La fila sugerida del gerente solo cuenta como cambio si se empezó a completar. */
function filaCambiada(f) {
  if (f._sugerida) return !!(f.dni || f.profesion || f.fecha_ingreso)
  return !f.id || firmasGuardadas[f.id] !== firma(f)
}

const hayCambios = computed(() => filas.value.some(filaCambiada))

function ponerFilas(lista) {
  filas.value = lista.map(desdeApi)
  firmasGuardadas = Object.fromEntries(filas.value.map((f) => [f.id, firma(f)]))
  if (gerente.value && !gerente.value.registrado && !filas.value.some((f) => f.es_gerente)) {
    filas.value.unshift(filaGerente())
  }
}

async function cargar() {
  const esta = ++ultimaCarga
  cargando.value = true
  errores.value = {}
  editando.value = false
  try {
    const respuesta = await listarEmpleados(props.proyectoId)
    if (esta !== ultimaCarga) return // ya se pidió otra lista (cambió el proyecto)
    gerente.value = respuesta.gerente ?? null
    ponerFilas(respuesta.data)
  } catch {
    if (esta !== ultimaCarga) return
    filas.value = []
    ElMessage.error('No se pudo cargar la lista de empleados.')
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
    const { data } = await guardarLoteEmpleados(props.proyectoId, aEnviar.map(paraApi))
    if (gerente.value && aEnviar.some((f) => f.es_gerente && !f.id)) gerente.value.registrado = true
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
    await abrirPdf(() => imprimirEmpleados(props.proyectoId), 'empleados.pdf')
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  } finally {
    imprimiendo.value = false
  }
}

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

function fecha(valor) {
  if (!valor) return ''
  const [a, m, d] = valor.split('-')
  return `${d}/${m}/${a}`
}

const claseFila = ({ row }) => (row.activo ? '' : 'fila-inactiva')

// ---------- Acceso al sistema ----------
const accesoVisible = ref(false)
const datosAcceso = ref(null)
const trabajandoAcceso = ref(null) // id de la fila mientras se procesa

/** Por qué no se puede dar acceso a una fila (o null si se puede). */
function motivoSinAcceso(fila) {
  if (editando.value || hayCambios.value) return 'Guarda o cancela los cambios de la tabla primero.'
  if (!fila.activo) return 'Solo un empleado activo puede tener acceso.'
  if (!fila.email) return 'Registra primero su correo (con «Editar» y «Guardar»): con él entrará al sistema.'
  return null
}

function actualizarFila(empleado) {
  const nueva = desdeApi(empleado)
  const i = filas.value.findIndex((f) => f.id === empleado.id)
  if (i >= 0) filas.value[i] = nueva
  firmasGuardadas[empleado.id] = firma(nueva)
}

const mensajeError = (e, porDefecto) =>
  e?.response?.data?.errors?.acceso?.[0] || e?.response?.data?.message || porDefecto

async function darAcceso(fila) {
  try {
    await ElMessageBox.confirm(
      `${fila.nombre_completo} podrá entrar al sistema con su correo ${fila.email}. Si trabaja en otros lugares de la empresa con ese mismo correo (oficina central, proyectos o adicionales), el acceso valdrá también para ellos. ¿Continuar?`,
      'Dar acceso al sistema',
      { confirmButtonText: 'Dar acceso', cancelButtonText: 'Cancelar', type: 'info' }
    )
  } catch {
    return
  }
  trabajandoAcceso.value = fila.id
  try {
    const respuesta = await darAccesoEmpleado(fila.id)
    actualizarFila(respuesta.data)
    const lugares = respuesta.lugares || []
    if (respuesta.acceso) {
      datosAcceso.value = { titulo: 'Acceso al sistema creado', ...respuesta.acceso, lugares }
      accesoVisible.value = true
    } else {
      ElMessageBox.alert(
        `${fila.nombre_completo} ya tenía usuario porque trabaja en otro lugar de la empresa. Entra con su mismo correo y su misma contraseña, y ahora también verá este lugar. Sus lugares: ${lugares.join(', ')}.`,
        'Acceso al sistema',
        { confirmButtonText: 'Entendido', type: 'success' }
      )
    }
  } catch (e) {
    ElMessage.error(mensajeError(e, 'No se pudo dar el acceso.'))
  } finally {
    trabajandoAcceso.value = null
  }
}

async function restablecerClave(fila) {
  try {
    await ElMessageBox.confirm(
      `Se generará una nueva contraseña temporal para ${fila.nombre_completo}. La anterior dejará de funcionar y se cerrarán sus sesiones abiertas. ¿Continuar?`,
      'Restablecer contraseña',
      { confirmButtonText: 'Restablecer', cancelButtonText: 'Cancelar', type: 'warning' }
    )
  } catch {
    return
  }
  trabajandoAcceso.value = fila.id
  try {
    const respuesta = await restablecerClaveEmpleado(fila.id)
    actualizarFila(respuesta.data)
    datosAcceso.value = { titulo: 'Contraseña restablecida', ...respuesta.acceso }
    accesoVisible.value = true
  } catch (e) {
    ElMessage.error(mensajeError(e, 'No se pudo restablecer la contraseña.'))
  } finally {
    trabajandoAcceso.value = null
  }
}

async function quitarAcceso(fila) {
  try {
    await ElMessageBox.confirm(
      `${fila.nombre_completo} ya no podrá entrar al sistema en NINGÚN lugar de la empresa (si trabaja en varios, se le quita en todos). Sus datos y su historia se conservan. Si solo dejó de trabajar aquí, mejor pásalo a Inactivo en esta lista. ¿Quitar el acceso?`,
      'Quitar acceso',
      { confirmButtonText: 'Quitar acceso', cancelButtonText: 'Cancelar', type: 'warning' }
    )
  } catch {
    return
  }
  trabajandoAcceso.value = fila.id
  try {
    const respuesta = await quitarAccesoEmpleado(fila.id)
    actualizarFila(respuesta.data)
    const lugares = respuesta.lugares || []
    ElMessage.success(lugares.length > 1 ? `Acceso quitado en todos sus lugares: ${lugares.join(', ')}.` : 'Acceso quitado.')
  } catch (e) {
    ElMessage.error(mensajeError(e, 'No se pudo quitar el acceso.'))
  } finally {
    trabajandoAcceso.value = null
  }
}

function alElegirAccion(accion, fila) {
  if (accion === 'restablecer') restablecerClave(fila)
  else if (accion === 'quitar') quitarAcceso(fila)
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

onMounted(async () => {
  window.addEventListener('beforeunload', avisarAlCerrar)
  // Primero las áreas: la fila sugerida del gerente toma de ahí «Gerente general».
  await cargarAreas()
  await cargar()
})

async function cargarAreas() {
  try {
    areas.value = (await listarAreas()).data
  } catch {
    /* cargar() avisa si falla la conexión */
  }
}

onBeforeUnmount(() => window.removeEventListener('beforeunload', avisarAlCerrar))

watch(() => props.proyectoId, cargar)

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
        :row-class-name="claseFila"
        empty-text="Todavía no hay empleados. Usa «Agregar ítem»."
      >
        <el-table-column label="Ítem" width="60" align="center" fixed="left">
          <template #default="{ $index }">{{ $index + 1 }}</template>
        </el-table-column>

        <el-table-column label="Área" width="200" fixed="left">
          <template #default="{ row }">
            <template v-if="esEditable(row) && !row.es_gerente">
              <el-select v-model="row.area_id" filterable placeholder="Elegir" :class="{ 'con-error': errorDe(row, 'area_id') }">
                <el-option v-for="a in opcionesArea(row)" :key="a.id" :label="a.activo ? a.nombre : `${a.nombre} (desactivada)`" :value="a.id" />
              </el-select>
              <div v-if="errorDe(row, 'area_id')" class="msg-error">{{ errorDe(row, 'area_id') }}</div>
            </template>
            <span v-else class="inline-flex items-center gap-1">
              <el-icon v-if="row.es_gerente" class="text-gray-400"><Lock /></el-icon>
              {{ nombreArea(row) }}
            </span>
          </template>
        </el-table-column>

        <el-table-column label="Código" width="110">
          <template #default="{ row }">
            <span class="font-medium text-gray-600 dark:text-gray-300">{{ row.dni }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Nombres y apellidos" min-width="240">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input v-model="row.nombre_completo" maxlength="200" :class="{ 'con-error': errorDe(row, 'nombre_completo') }" />
              <div v-if="errorDe(row, 'nombre_completo')" class="msg-error">{{ errorDe(row, 'nombre_completo') }}</div>
            </template>
            <span v-else>{{ row.nombre_completo }}</span>
          </template>
        </el-table-column>

        <el-table-column label="DNI" width="140">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.dni"
                maxlength="12"
                placeholder="8 dígitos"
                :class="{ 'con-error': errorDe(row, 'dni') }"
                @input="row.dni = row.dni.toUpperCase().replace(/\s/g, '')"
              />
              <div v-if="errorDe(row, 'dni')" class="msg-error">{{ errorDe(row, 'dni') }}</div>
            </template>
            <span v-else>{{ row.dni }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Profesión" width="180">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input v-model="row.profesion" maxlength="150" />
              <div v-if="errorDe(row, 'profesion')" class="msg-error">{{ errorDe(row, 'profesion') }}</div>
            </template>
            <span v-else>{{ row.profesion }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Fecha de ingreso" width="150">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-date-picker
                v-model="row.fecha_ingreso"
                type="date"
                value-format="YYYY-MM-DD"
                format="DD/MM/YYYY"
                placeholder="dd/mm/aaaa"
                class="!w-full"
                :class="{ 'con-error': errorDe(row, 'fecha_ingreso') }"
              />
              <div v-if="errorDe(row, 'fecha_ingreso')" class="msg-error">{{ errorDe(row, 'fecha_ingreso') }}</div>
            </template>
            <span v-else>{{ fecha(row.fecha_ingreso) }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Fecha de salida" width="150">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-date-picker
                v-model="row.fecha_salida"
                type="date"
                value-format="YYYY-MM-DD"
                format="DD/MM/YYYY"
                placeholder="dd/mm/aaaa"
                class="!w-full"
                :class="{ 'con-error': errorDe(row, 'fecha_salida') }"
              />
              <div v-if="errorDe(row, 'fecha_salida')" class="msg-error">{{ errorDe(row, 'fecha_salida') }}</div>
            </template>
            <span v-else>{{ fecha(row.fecha_salida) }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Estado" width="130">
          <template #default="{ row }">
            <template v-if="esEditable(row) && !row.es_gerente">
              <el-select v-model="row.activo" :class="{ 'con-error': errorDe(row, 'activo') }">
                <el-option label="Activo" :value="true" />
                <el-option label="Inactivo" :value="false" />
              </el-select>
              <div v-if="errorDe(row, 'activo')" class="msg-error">{{ errorDe(row, 'activo') }}</div>
            </template>
            <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Activo' : 'Inactivo' }}</el-tag>
          </template>
        </el-table-column>

        <el-table-column width="110" align="center">
          <template #header>
            <el-tooltip content="El DIGITADOR solo guarda requerimientos y vales; los envía el jefe de su área (otro empleado de la misma área que no es digitador)." placement="top">
              <span>DIGITADOR</span>
            </el-tooltip>
          </template>
          <template #default="{ row }">
            <template v-if="!row.es_gerente">
              <el-checkbox v-if="esEditable(row)" v-model="row.digitador" :data-digitador="row.dni" />
              <el-tag v-else-if="row.digitador" type="warning" size="small">Digitador</el-tag>
              <span v-else class="text-gray-300">—</span>
            </template>
            <div v-if="errorDe(row, 'digitador')" class="msg-error">{{ errorDe(row, 'digitador') }}</div>
          </template>
        </el-table-column>

        <el-table-column label="Correo" min-width="200">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-tooltip :disabled="!row.cuenta" content="Entra al sistema con este correo: para cambiarlo, primero quítale el acceso." placement="top">
                <el-input v-model="row.email" maxlength="150" type="email" :disabled="!!row.cuenta" :class="{ 'con-error': errorDe(row, 'email') }" />
              </el-tooltip>
              <div v-if="errorDe(row, 'email')" class="msg-error">{{ errorDe(row, 'email') }}</div>
            </template>
            <span v-else class="break-all">{{ row.email }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Acceso al sistema" width="190">
          <template #default="{ row }">
            <span v-if="row.es_gerente" class="text-xs text-gray-500">Entra como gerente</span>
            <span v-else-if="!row.id" class="text-xs text-gray-400">Guarda primero</span>
            <div v-else-if="row.cuenta" class="flex items-center gap-1 flex-wrap">
              <el-tooltip
                :content="row.cuenta.debe_cambiar_password ? 'Tiene una contraseña temporal: todavía no entró a cambiarla.' : 'Ya entró y creó su propia contraseña.'"
                placement="top"
              >
                <el-tag :type="row.cuenta.debe_cambiar_password ? 'warning' : 'success'" size="small">
                  {{ row.cuenta.debe_cambiar_password ? 'Clave temporal' : 'Con acceso' }}
                </el-tag>
              </el-tooltip>
              <el-dropdown trigger="click" :disabled="trabajandoAcceso === row.id" @command="(accion) => alElegirAccion(accion, row)">
                <el-button size="small" text :loading="trabajandoAcceso === row.id">
                  Opciones<el-icon class="el-icon--right"><ArrowDown /></el-icon>
                </el-button>
                <template #dropdown>
                  <el-dropdown-menu>
                    <el-dropdown-item command="restablecer">Restablecer contraseña</el-dropdown-item>
                    <el-dropdown-item command="quitar" divided>Quitar acceso</el-dropdown-item>
                  </el-dropdown-menu>
                </template>
              </el-dropdown>
            </div>
            <el-tooltip v-else :disabled="!motivoSinAcceso(row)" :content="motivoSinAcceso(row) || ''" placement="left">
              <span>
                <el-button
                  size="small"
                  type="primary"
                  plain
                  :icon="Key"
                  :disabled="!!motivoSinAcceso(row)"
                  :loading="trabajandoAcceso === row.id"
                  @click="darAcceso(row)"
                >
                  Dar acceso
                </el-button>
              </span>
            </el-tooltip>
          </template>
        </el-table-column>

        <el-table-column label="" width="56" align="center" fixed="right">
          <template #default="{ row }">
            <el-tooltip v-if="!row.id && !row.es_gerente" content="Quitar esta fila (aún no está guardada)" placement="left">
              <el-button :icon="Delete" circle size="small" type="danger" plain @click="quitarFilaNueva(row)" />
            </el-tooltip>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <p v-if="filas.some((f) => f._sugerida)" class="mt-2 text-xs text-amber-600 dark:text-amber-400">
      La fila del gerente ya tiene su nombre y correo: completa su DNI, profesión y fecha de ingreso, y pulsa «Guardar».
    </p>

    <div class="mt-4 flex flex-wrap items-center gap-2">
      <el-button type="primary" :icon="Plus" :disabled="cargando" @click="agregarItem">Agregar ítem</el-button>
      <el-button type="success" :icon="Edit" :disabled="editando || !filas.some((f) => f.id)" @click="editando = true">Editar</el-button>
      <el-button type="warning" :icon="Check" :loading="guardando" :disabled="!hayCambios && !editando" @click="guardar">Guardar</el-button>
      <el-button v-if="hayCambios || editando" :icon="Close" @click="cancelar">Cancelar</el-button>
      <span v-if="hayCambios" class="text-sm text-amber-600 dark:text-amber-400 ml-1">Hay cambios sin guardar.</span>
      <el-button class="!ml-auto" :icon="Printer" :loading="imprimiendo" :disabled="!filas.some((f) => f.id)" @click="imprimir">Imprimir</el-button>
    </div>

    <!-- Correo y contraseña temporal del empleado (se muestran una sola vez) -->
    <VentanaClaveTemporal v-model="accesoVisible" :datos="datosAcceso" />
  </div>
</template>

<style scoped>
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
.tabla-excel :deep(.fila-inactiva td.el-table__cell) {
  color: var(--el-text-color-placeholder);
  background-color: var(--el-fill-color-lighter);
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
</style>
