<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Close, Delete } from '@element-plus/icons-vue'
import { listarTiposCompra, guardarLoteTiposCompra } from '@/api/tiposCompra'

/**
 * Tabla tipo Excel de los tipos de compra (hoja «Crear tipo de compras»):
 * - «Agregar ítem» suma filas nuevas, con el siguiente código sugerido.
 * - «Guardar» guarda todo junto (todo o nada) y bloquea las filas; la
 *   lista vuelve ordenada por código.
 * - «Editar» habilita corregir las filas ya guardadas.
 * No se borran: un tipo que ya no se usa se pasa a «Inactivo».
 * La usan el gerente (actor 'staff') y los empleados con el módulo
 * Administración (actor 'empleado').
 */

const props = defineProps({
  actor: { type: String, default: 'staff' },
})

const filas = ref([])
const cargando = ref(true) // true desde el inicio: no se agregan filas hasta tener la lista
const guardando = ref(false)
const editando = ref(false)
const errores = ref({}) // { [_key]: { campo: 'mensaje' } }
const ESTADOS = [
  { valor: true, texto: 'Activo' },
  { valor: false, texto: 'Inactivo' },
]
let siguienteClave = 1
let firmasGuardadas = {} // id → cómo estaba la fila al cargarla
let ultimaCarga = 0 // solo vale la respuesta del último pedido

// ---------- Filas ----------
// El código se edita como texto (solo dígitos) y viaja como número.
function desdeApi(f) {
  return { _key: `f${f.id}`, id: f.id, nombre: f.nombre, codigo: String(f.codigo), activo: f.activo }
}

/** Siguiente código libre: uno más que el mayor de la tabla (1 si no hay). */
function siguienteCodigo() {
  const usados = filas.value.map((f) => parseInt(f.codigo, 10)).filter((n) => !Number.isNaN(n))
  return String(usados.length ? Math.max(...usados) + 1 : 1)
}

function filaNueva() {
  return { _key: `n${siguienteClave++}`, id: null, nombre: '', codigo: siguienteCodigo(), activo: true }
}

/** Lo que viaja al backend. */
function paraApi(f) {
  const codigo = String(f.codigo).trim()
  return {
    ...(f.id ? { id: f.id } : {}),
    nombre: f.nombre.trim(),
    codigo: codigo === '' ? '' : Number(codigo),
    activo: f.activo,
  }
}

const firma = (f) => JSON.stringify(paraApi(f))
const esEditable = (f) => !f.id || editando.value
const filaCambiada = (f) => !f.id || firmasGuardadas[f.id] !== firma(f)
const hayCambios = computed(() => filas.value.some(filaCambiada))
const activos = computed(() => filas.value.filter((f) => f.id && f.activo).length)

function ponerFilas(lista) {
  filas.value = lista.map(desdeApi)
  firmasGuardadas = Object.fromEntries(filas.value.map((f) => [f.id, firma(f)]))
}

async function cargar() {
  const pedido = ++ultimaCarga
  cargando.value = true
  errores.value = {}
  editando.value = false
  try {
    const { data } = await listarTiposCompra(props.actor)
    if (pedido !== ultimaCarga) return
    ponerFilas(data)
  } catch (e) {
    if (pedido !== ultimaCarga) return
    filas.value = []
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    if (pedido === ultimaCarga) cargando.value = false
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

function editar() {
  editando.value = true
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
    const { data } = await guardarLoteTiposCompra(aEnviar.map(paraApi), props.actor)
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

/** `filas.3.nombre` → error en la celda «nombre» de la 4.ª fila enviada. */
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
  cargar()
})

onBeforeUnmount(() => window.removeEventListener('beforeunload', avisarAlCerrar))

defineExpose({ hayCambios })
</script>

<template>
  <div class="max-w-3xl">
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="filas"
        row-key="_key"
        v-loading="cargando"
        border
        class="tabla-excel"
        :row-class-name="({ row }) => (row.id && !row.activo && !editando ? 'fila-inactiva' : '')"
        empty-text="Todavía no hay tipos de compra. Usa «Agregar ítem»."
      >
        <el-table-column label="Ítem" width="64" align="center">
          <template #default="{ $index }">{{ $index + 1 }}</template>
        </el-table-column>

        <el-table-column label="Tipo de compra" min-width="280">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.nombre"
                maxlength="100"
                placeholder="Ej.: ACTIVOS FIJOS"
                :class="{ 'con-error': errorDe(row, 'nombre') }"
                @input="row.nombre = row.nombre.toUpperCase()"
              />
              <div v-if="errorDe(row, 'nombre')" class="msg-error">{{ errorDe(row, 'nombre') }}</div>
            </template>
            <span v-else class="font-medium">{{ row.nombre }}</span>
          </template>
        </el-table-column>

        <el-table-column width="130" align="center">
          <template #header>
            <el-tooltip content="Número entero, sin repetir. La lista se ordena por este código." placement="top">
              <span class="cursor-help">Código</span>
            </el-tooltip>
          </template>
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.codigo"
                maxlength="5"
                inputmode="numeric"
                placeholder="Ej.: 4"
                class="text-center"
                :class="{ 'con-error': errorDe(row, 'codigo') }"
                @input="row.codigo = row.codigo.replace(/\D/g, '')"
              />
              <div v-if="errorDe(row, 'codigo')" class="msg-error">{{ errorDe(row, 'codigo') }}</div>
            </template>
            <span v-else>{{ row.codigo }}</span>
          </template>
        </el-table-column>

        <el-table-column label="Estado" width="140">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-select v-model="row.activo" :class="{ 'con-error': errorDe(row, 'activo') }">
                <el-option v-for="e in ESTADOS" :key="e.texto" :label="e.texto" :value="e.valor" />
              </el-select>
              <div v-if="errorDe(row, 'activo')" class="msg-error">{{ errorDe(row, 'activo') }}</div>
            </template>
            <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Activo' : 'Inactivo' }}</el-tag>
          </template>
        </el-table-column>

        <el-table-column label="" width="56" align="center">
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
      <span v-else-if="!cargando && filas.length" class="text-sm text-gray-500 ml-1">
        {{ activos }} {{ activos === 1 ? 'tipo activo' : 'tipos activos' }}
      </span>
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
.tabla-excel :deep(.fila-inactiva) {
  color: var(--el-text-color-secondary);
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.text-center :deep(input) {
  text-align: center;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
</style>
