<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage } from 'element-plus'
import { Download, Notebook, Search } from '@element-plus/icons-vue'
import { opcionesHistorial, listarHistorial, excelHistorial } from '@/api/historialTrabajador'
import { errorDe } from '@/utils/trasladoAlmacen'
import { descargarArchivo } from '@/utils/descargarArchivo'
import HojaDeVida from '@/components/historial/HojaDeVida.vue'

/**
 * «Historial del trabajador»: la gente de la obra con el resumen de su
 * conducta, asistencia, EPP, herramientas y la marca «Recomendado», contando
 * todas sus obras. Al pulsar a una persona se abre su hoja de vida. quien: 'empleado' | 'staff' (gerente).
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const cargando = ref(true)
const sinAcceso = ref('')
const op = ref(null)
const proyectoId = ref(null)
const filas = ref([])
const total = ref(0)
const pagina = ref(1)
const porPagina = ref(50)
const cargandoLista = ref(false)

const obra = computed(() => op.value?.proyectos.find((p) => p.id === proyectoId.value))
const fecha = (f) => f.split('-').reverse().join('/')
const num = (n) => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 3 })
const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`

// ───────── Filtros y orden ─────────
const enBlanco = () => ({ buscar: '', clase: null, estado: null, conducta: null, marca: null, deben: false })
const filtros = ref(enBlanco())
const orden = ref({})
const parametros = () => {
  const f = filtros.value
  return Object.fromEntries(Object.entries({ ...f, buscar: f.buscar.trim(), deben: f.deben ? 1 : null }).filter(([, v]) => v))
}
const filtrando = computed(() => Object.keys(parametros()).length > 0)
let reloj = null
watch(() => JSON.stringify(parametros()), () => {
  clearTimeout(reloj)
  reloj = setTimeout(cargar, 350)
})
onBeforeUnmount(() => clearTimeout(reloj))
function ordenar({ prop, order }) {
  orden.value = order ? { orden: prop, sentido: order === 'descending' ? 'desc' : 'asc' } : {}
  cargar()
}

onMounted(async () => {
  try {
    op.value = await opcionesHistorial(props.quien)
    proyectoId.value = op.value.proyectos[0]?.id ?? null
    if (proyectoId.value) await cargar()
  } catch (e) {
    if (e?.response?.status === 403) sinAcceso.value = errorDe(e, 'No tienes acceso a esta pantalla.')
    else ElMessage.error(errorDe(e, 'No se pudo cargar el historial.'))
  } finally {
    cargando.value = false
  }
})

let turno = 0
async function cargar(p = 1) {
  const mio = ++turno
  cargandoLista.value = true
  try {
    const r = await listarHistorial(props.quien, proyectoId.value, p, { ...parametros(), ...orden.value })
    if (mio !== turno) return // ya se pidió otra obra, filtro o página
    filas.value = r.data
    total.value = r.total
    pagina.value = r.pagina
    porPagina.value = r.por_pagina
  } catch (e) {
    if (mio === turno) ElMessage.error(errorDe(e, 'No se pudo cargar el historial.'))
  } finally {
    if (mio === turno) cargandoLista.value = false
  }
}

// ───────── Excel ─────────
const bajando = ref(false)
async function bajarExcel() {
  bajando.value = true
  const { id, codigo } = obra.value
  const hoy = new Date().toLocaleDateString('en-CA', { timeZone: 'America/Lima' })
  try {
    descargarArchivo(await excelHistorial(props.quien, id, { ...parametros(), ...orden.value }), `historial-${codigo}-${hoy}.xlsx`.toLowerCase())
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo descargar el Excel.'))
  } finally {
    bajando.value = false
  }
}

// ───────── Hoja de vida ─────────
const abierta = ref(null) // DNI
function volver() {
  abierta.value = null
  cargar(pagina.value) // la marca pudo cambiar
}

function cambiarObra() {
  filas.value = []
  total.value = 0
  if (!obra.value.ve_retirados) filtros.value.estado = null
  cargar()
}
</script>

<template>
  <div v-loading="cargando">
    <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
      <el-icon :size="20"><Notebook /></el-icon>
      <h2 class="text-lg font-semibold">Historial del trabajador</h2>
    </div>

    <el-alert v-if="sinAcceso" type="info" :closable="false" show-icon :title="sinAcceso" data-sin-acceso />
    <el-empty v-else-if="op && !op.proyectos.length" description="Todavía no hay proyectos." :image-size="70" data-sin-proyectos />

    <HojaDeVida v-else-if="op && abierta" :quien="quien" :proyecto-id="proyectoId" :dni="abierta" @volver="volver" />

    <template v-else-if="op">
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
        El resumen de cada trabajador y del staff de la obra, contando todas las obras donde estuvo. Pulsa a una persona para ver su hoja de vida, o el título de una columna para ordenar.
      </p>
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <el-select v-if="op.proyectos.length > 1" v-model="proyectoId" filterable class="!w-72" data-campo="proyecto" @change="cambiarObra">
          <el-option v-for="p in op.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
        </el-select>
        <span v-else class="text-sm font-semibold" data-obra>{{ obra.codigo }} — {{ obra.nombre }}</span>
        <el-button type="success" plain :icon="Download" :loading="bajando" :disabled="!total" class="!ml-auto" data-boton="excel" @click="bajarExcel">Descargar Excel</el-button>
      </div>
      <el-alert v-if="obra.sin_dni" type="warning" :closable="false" show-icon class="!mb-3" data-sin-dni
        :title="`${plural(obra.sin_dni, 'trabajador activo', 'trabajadores activos')} de esta obra sin DNI: no se puede armar su historial hasta que Recursos Humanos lo registre.`" />

      <div class="flex flex-wrap items-center gap-2 mb-3" data-filtros>
        <el-input v-model="filtros.buscar" clearable maxlength="200" :prefix-icon="Search" placeholder="Nombre o DNI" class="!w-56" data-filtro="buscar" />
        <el-select v-model="filtros.clase" clearable placeholder="Trabajador o staff" class="!w-44" data-filtro="clase">
          <el-option value="trabajador" label="Trabajadores" />
          <el-option value="staff" label="Staff" />
        </el-select>
        <el-select v-if="obra.ve_retirados" v-model="filtros.estado" clearable placeholder="Estado" class="!w-32" data-filtro="estado">
          <el-option value="activo" label="Activos" />
          <el-option value="retirado" label="Retirados" />
        </el-select>
        <el-select v-model="filtros.conducta" clearable placeholder="Conducta" class="!w-40" data-filtro="conducta">
          <el-option value="positivo" label="Positiva" />
          <el-option value="negativo" label="Negativa" />
          <el-option value="sin_acciones" label="Sin acciones" />
        </el-select>
        <el-select v-model="filtros.marca" clearable placeholder="Recomendación" class="!w-44" data-filtro="marca">
          <el-option value="recomendado" label="Recomendado" />
          <el-option value="no_recomendado" label="No recomendado" />
          <el-option value="sin_marca" label="Sin marca" />
        </el-select>
        <el-checkbox v-model="filtros.deben" label="Deben herramientas" data-filtro="deben" />
        <el-button v-if="filtrando" data-boton="limpiar" @click="filtros = enBlanco()">Quitar filtros</el-button>
        <span class="text-xs text-gray-500" data-total>{{ plural(total, 'persona', 'personas') }}</span>
      </div>

      <el-table v-loading="cargandoLista" :data="filas" border size="small" header-cell-class-name="cab-azul" :empty-text="filtrando ? 'Nadie coincide con los filtros.' : 'Esta obra todavía no tiene personas con DNI.'" data-tabla="historial" row-class-name="cursor-pointer" @sort-change="ordenar" @row-click="(p) => (abierta = p.dni)">
        <el-table-column label="ÍTEM" width="58" align="center"><template #default="{ $index }">{{ (pagina - 1) * porPagina + $index + 1 }}</template></el-table-column>
        <el-table-column label="TRABAJADOR" prop="nombre" min-width="190" sortable="custom">
          <template #default="{ row }">
            <div class="font-medium"><button type="button" class="text-left text-brand-primary dark:text-white hover:underline" :data-abrir="row.dni" @click.stop="abierta = row.dni">{{ row.nombre_completo }}</button> <el-tag v-if="!row.activo" size="small" type="info" class="ml-1">Retirado</el-tag></div>
            <div class="text-xs text-gray-400">DNI {{ row.dni }}{{ row.tipo === 'staff' ? ' · Staff' : '' }}</div>
          </template>
        </el-table-column>
        <el-table-column label="CARGO" min-width="115"><template #default="{ row }">{{ row.cargo || '—' }}</template></el-table-column>
        <el-table-column label="CONDUCTA" prop="conducta" width="160" align="center" sortable="custom">
          <template #default="{ row }">
            <template v-if="row.conducta.acciones">
              <el-tag :type="row.conducta.tipo === 'positivo' ? 'success' : 'danger'" size="small">{{ row.conducta.promedio.toFixed(1) }} {{ row.conducta.texto }}</el-tag>
              <div class="text-xs text-gray-500">{{ plural(row.conducta.acciones, 'acción', 'acciones') }}<template v-if="row.conducta.por_conciliar"> · {{ row.conducta.por_conciliar }} por conciliar</template></div>
            </template>
            <span v-else class="text-xs text-gray-400">Sin acciones</span>
          </template>
        </el-table-column>
        <el-table-column label="ASISTENCIA" prop="asistencia" width="120" align="center" sortable="custom">
          <template #default="{ row }">
            <template v-if="row.asistencia.porcentaje !== null">
              <b>{{ num(row.asistencia.porcentaje) }} %</b>
              <div class="text-xs text-gray-500">{{ plural(row.asistencia.asistio, 'día', 'días') }}</div>
            </template>
            <span v-else class="text-xs text-gray-400">Sin tareo</span>
          </template>
        </el-table-column>
        <el-table-column label="FALTAS" prop="faltas" width="95" align="center" sortable="custom">
          <template #default="{ row }">
            <span :class="{ 'text-red-600 font-semibold': row.asistencia.faltas }">{{ row.asistencia.faltas }}</span>
            <div v-if="row.asistencia.justificadas" class="text-xs text-gray-500">{{ plural(row.asistencia.justificadas, 'justificada', 'justificadas') }}</div>
          </template>
        </el-table-column>
        <el-table-column label="EPP" prop="epp" width="125" align="center" sortable="custom">
          <template #default="{ row }">
            <template v-if="row.epp.entregas">{{ plural(row.epp.entregas, 'entrega', 'entregas') }}<div class="text-xs text-gray-500">última {{ fecha(row.epp.ultima) }}</div></template>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="HERRAMIENTAS" prop="herramientas" width="140" align="center" sortable="custom">
          <template #default="{ row }">
            <template v-if="row.herramientas.pendientes">
              {{ num(row.herramientas.por_devolver) }} por devolver
              <div v-if="row.herramientas.vencidas" class="text-xs text-red-600">{{ plural(row.herramientas.vencidas, 'vencida', 'vencidas') }}</div>
            </template>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="RECOMENDACIÓN" width="140" align="center">
          <template #default="{ row }">
            <el-tooltip v-if="row.marca && row.marca.valor !== 'sin_marca'" :content="`${row.marca.motivo} — ${row.marca.nombre}`" placement="top">
              <el-tag :type="row.marca.valor === 'recomendado' ? 'success' : 'danger'" size="small" effect="dark">{{ row.marca.texto }}</el-tag>
            </el-tooltip>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination v-if="total > porPagina" class="mt-3" layout="total, prev, pager, next" :total="total" :page-size="porPagina" :current-page="pagina" @current-change="cargar" />
      <p class="text-xs text-gray-400 mt-3">Asistencia: días que asistió entre esos días más las faltas sin justificar. Los días libres, permisos y descansos médicos no cuentan.</p>
    </template>
  </div>
</template>

<style scoped>
:deep(.cab-azul.el-table__cell) { background: #002060 !important; color: #fff; }
</style>
