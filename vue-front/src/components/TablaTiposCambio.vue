<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Close, Delete, WarningFilled } from '@element-plus/icons-vue'
import { listarTiposCambio, guardarLoteTiposCambio } from '@/api/tiposCambio'

/**
 * Tabla tipo Excel del tipo de cambio (hoja 3.10): soles por 1 dólar,
 * uno por día. Se ve un mes a la vez (selector arriba).
 * - «Agregar ítem» suma una fila con el día siguiente al último y copia
 *   su valor.
 * - «Guardar» guarda todo junto (todo o nada) y bloquea las filas.
 * - «Editar» habilita corregir las filas ya guardadas (no se borran).
 * Avisa (sin impedir guardar) si un valor cambia mucho respecto del día
 * anterior. La usan el gerente (actor 'staff') y los empleados con
 * Logística o Contabilidad (actor 'empleado').
 */
const props = defineProps({
  actor: { type: String, default: 'staff' },
})

/** Desde qué cambio (en %) respecto del día anterior se avisa. */
const UMBRAL_AVISO = 3

const hoy = new Date()
const aDosDigitos = (n) => String(n).padStart(2, '0')
const mes = ref(`${hoy.getFullYear()}-${aDosDigitos(hoy.getMonth() + 1)}`)
const filas = ref([])
const anterior = ref(null) // último tipo de cambio antes del mes
const ultimo = ref(null) // último registrado de todos
const cargando = ref(true) // true desde el inicio: no se agregan filas hasta tener la lista
const guardando = ref(false)
const editando = ref(false)
const errores = ref({}) // { [_key]: { campo: 'mensaje' } }
let siguienteClave = 1
let firmasGuardadas = {} // id → cómo estaba la fila al cargarla
let ultimaCarga = 0 // solo vale la respuesta del último pedido

// ---------- Fechas (texto 'AAAA-MM-DD', sin husos horarios) ----------
function sumarDia(fecha) {
  const [a, m, d] = fecha.split('-').map(Number)
  const f = new Date(Date.UTC(a, m - 1, d + 1))
  return `${f.getUTCFullYear()}-${aDosDigitos(f.getUTCMonth() + 1)}-${aDosDigitos(f.getUTCDate())}`
}
const deMes = (fecha) => fecha?.slice(0, 7)
const verFecha = (fecha) => (fecha ? fecha.split('-').reverse().join('/') : '')
const nombreMes = computed(() => {
  const [a, m] = mes.value.split('-').map(Number)
  return new Date(a, m - 1, 1).toLocaleDateString('es-PE', { month: 'long', year: 'numeric' })
})

// ---------- Filas ----------
function desdeApi(t) {
  return { _key: `t${t.id}`, id: t.id, fecha: t.fecha, valor: t.valor }
}

/** Lo que viaja al backend. */
function paraApi(f) {
  return {
    ...(f.id ? { id: f.id } : {}),
    fecha: f.fecha || '',
    valor: String(f.valor ?? '').trim(),
  }
}

// Comparación por valor numérico: «3.27» y «3.270» son lo mismo.
const firma = (f) => JSON.stringify({ ...paraApi(f), valor: Number(paraApi(f).valor) || paraApi(f).valor })
const esEditable = (f) => !f.id || editando.value
const filaCambiada = (f) => !f.id || firmasGuardadas[f.id] !== firma(f)
const hayCambios = computed(() => filas.value.some(filaCambiada))

function ponerRespuesta(r) {
  mes.value = r.mes
  anterior.value = r.anterior
  ultimo.value = r.ultimo
  filas.value = r.data.map(desdeApi)
  firmasGuardadas = Object.fromEntries(filas.value.map((f) => [f.id, firma(f)]))
}

/**
 * Fila nueva: el día siguiente al último que se ve en el mes (o al último
 * antes del mes; si eso cae antes del mes, el día 1), con el mismo valor.
 */
function filaNueva() {
  const conFecha = filas.value.filter((f) => f.fecha).sort((a, b) => a.fecha.localeCompare(b.fecha))
  const base = conFecha.at(-1) || anterior.value
  let fecha = base ? sumarDia(base.fecha) : `${mes.value}-01`
  if (fecha < `${mes.value}-01`) fecha = `${mes.value}-01`
  const valor = base?.valor ?? ultimo.value?.valor ?? ''
  return { _key: `n${siguienteClave++}`, id: null, fecha, valor: valor === '' ? '' : String(Number(valor)) }
}

// ---------- Aviso de cambio grande (no impide guardar) ----------
/** Para cada fila: el día con tipo de cambio inmediatamente anterior (en la tabla o antes del mes). */
const avisos = computed(() => {
  const validas = filas.value
    .filter((f) => f.fecha && Number(f.valor) > 0)
    .sort((a, b) => a.fecha.localeCompare(b.fecha))
  const resultado = {}
  validas.forEach((f, i) => {
    const previa = i > 0 ? validas[i - 1] : anterior.value && anterior.value.fecha < f.fecha ? anterior.value : null
    if (!previa) return
    const cambio = ((Number(f.valor) - Number(previa.valor)) / Number(previa.valor)) * 100
    if (Math.abs(cambio) >= UMBRAL_AVISO) {
      resultado[f._key] = `${cambio > 0 ? 'Sube' : 'Baja'} ${Math.abs(cambio).toFixed(1)} % respecto del ${verFecha(previa.fecha).slice(0, 5)} (${Number(previa.valor).toFixed(3)}). Revísalo.`
    }
  })
  return resultado
})

// ---------- Carga ----------
async function cargar() {
  const pedido = ++ultimaCarga
  cargando.value = true
  errores.value = {}
  editando.value = false
  try {
    const r = await listarTiposCambio(mes.value, props.actor)
    if (pedido !== ultimaCarga) return
    ponerRespuesta(r)
  } catch (e) {
    if (pedido !== ultimaCarga) return
    filas.value = []
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    if (pedido === ultimaCarga) cargando.value = false
  }
}

/** Cambiar de mes: si hay cambios sin guardar, pregunta antes. */
async function cambiarMes(nuevo) {
  if (!nuevo || nuevo === mes.value) return
  if (hayCambios.value && !(await confirmarDescartar('Tienes cambios sin guardar en este mes. ¿Cambiar de mes de todas formas?'))) return
  mes.value = nuevo
  await cargar()
}

async function confirmarDescartar(texto) {
  try {
    await ElMessageBox.confirm(texto, 'Cambios sin guardar', {
      confirmButtonText: 'Sí, descartar',
      cancelButtonText: 'Volver',
      type: 'warning',
    })
    return true
  } catch {
    return false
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
  if (hayCambios.value && !(await confirmarDescartar('Se perderán los cambios que no guardaste. ¿Continuar?'))) return
  await cargar()
}

/** Solo dígitos y un punto, con 3 decimales como máximo (la coma se toma como punto). */
function limpiarValor(fila) {
  let v = String(fila.valor).replace(',', '.').replace(/[^\d.]/g, '')
  const [entero, ...resto] = v.split('.')
  v = resto.length ? `${entero}.${resto.join('').slice(0, 3)}` : entero
  fila.valor = v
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
    const r = await guardarLoteTiposCambio(aEnviar.map(paraApi), mes.value, props.actor)
    ponerRespuesta(r)
    editando.value = false
    ElMessage.success(aEnviar.length === 1 ? 'Se guardó 1 ítem.' : `Se guardaron ${aEnviar.length} ítems.`)
    const fuera = aEnviar.filter((f) => deMes(f.fecha) !== mes.value).length
    if (fuera) {
      ElMessage.info(`${fuera === 1 ? '1 fecha quedó' : `${fuera} fechas quedaron`} en otro mes: cámbialo arriba para ${fuera === 1 ? 'verla' : 'verlas'}.`)
    }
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

/** `filas.3.fecha` → error en la celda «fecha» de la 4.ª fila enviada. */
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
  <div class="max-w-2xl">
    <!-- Mes que se ve -->
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <span class="text-sm font-medium text-gray-600 dark:text-gray-300">Mes:</span>
      <el-date-picker
        :model-value="mes"
        type="month"
        value-format="YYYY-MM"
        format="MMMM YYYY"
        :clearable="false"
        :disabled="cargando || guardando"
        class="selector-mes"
        @update:model-value="cambiarMes"
      />
      <span v-if="anterior && !cargando" class="text-xs text-gray-500">
        Último antes de este mes: {{ verFecha(anterior.fecha) }} → {{ Number(anterior.valor).toFixed(3) }}
      </span>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="filas"
        row-key="_key"
        v-loading="cargando"
        border
        class="tabla-excel"
        :empty-text="`Sin tipo de cambio en ${nombreMes}. Usa «Agregar ítem».`"
      >
        <el-table-column label="Ítem" width="64" align="center">
          <template #default="{ $index }">{{ $index + 1 }}</template>
        </el-table-column>

        <el-table-column label="Fecha" width="190">
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-date-picker
                v-model="row.fecha"
                type="date"
                value-format="YYYY-MM-DD"
                format="DD/MM/YYYY"
                placeholder="dd/mm/aaaa"
                :clearable="false"
                class="!w-full"
                :class="{ 'con-error': errorDe(row, 'fecha') }"
              />
              <div v-if="errorDe(row, 'fecha')" class="msg-error">{{ errorDe(row, 'fecha') }}</div>
            </template>
            <span v-else>{{ verFecha(row.fecha) }}</span>
          </template>
        </el-table-column>

        <el-table-column min-width="220">
          <template #header>
            <el-tooltip content="Soles por 1 dólar, con punto decimal y hasta 3 decimales (ej.: 3.745)." placement="top">
              <span class="cursor-help">Tipo de cambio</span>
            </el-tooltip>
          </template>
          <template #default="{ row }">
            <template v-if="esEditable(row)">
              <el-input
                v-model="row.valor"
                inputmode="decimal"
                maxlength="12"
                placeholder="Ej.: 3.270"
                class="valor"
                :class="{ 'con-error': errorDe(row, 'valor') }"
                @input="limpiarValor(row)"
              />
              <div v-if="errorDe(row, 'valor')" class="msg-error">{{ errorDe(row, 'valor') }}</div>
            </template>
            <span v-else class="valor-fijo">{{ Number(row.valor).toFixed(3) }}</span>
            <div v-if="avisos[row._key] && !errorDe(row, 'valor')" class="msg-aviso">
              <el-icon><WarningFilled /></el-icon> {{ avisos[row._key] }}
            </div>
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
    <div class="botones mt-4 flex flex-wrap items-center gap-2">
      <el-button type="primary" :icon="Plus" :disabled="cargando" @click="agregarItem">Agregar ítem</el-button>
      <el-button type="success" :icon="Edit" :disabled="editando || !filas.some((f) => f.id)" @click="editar">Editar</el-button>
      <el-button type="warning" :icon="Check" :loading="guardando" :disabled="!hayCambios && !editando" @click="guardar">Guardar</el-button>
      <el-button v-if="hayCambios || editando" :icon="Close" @click="cancelar">Cancelar</el-button>
      <span v-if="hayCambios" class="text-sm text-amber-600 dark:text-amber-400 ml-1">Hay cambios sin guardar.</span>
      <span v-else-if="!cargando && filas.length" class="text-sm text-gray-500 ml-1">
        {{ filas.length }} {{ filas.length === 1 ? 'día registrado' : 'días registrados' }} en {{ nombreMes }}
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
.tabla-excel :deep(.el-table__empty-text) {
  line-height: 1.5;
  padding: 16px 0;
}
.selector-mes {
  width: 190px;
}
.selector-mes :deep(input) {
  text-transform: capitalize;
}
.valor {
  max-width: 140px;
}
.valor :deep(input),
.valor-fijo {
  font-variant-numeric: tabular-nums;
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
.msg-aviso {
  color: var(--el-color-warning-dark-2, #b88230);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
  display: flex;
  gap: 4px;
  align-items: flex-start;
}
</style>
