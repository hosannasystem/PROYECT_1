<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Delete, Clock, ChatLineSquare, Checked, Search } from '@element-plus/icons-vue'
import { opcionesAcciones, listarAcciones, borrarAccion, cambiosAccion } from '@/api/accionesTrabajador'
import { errorDe } from '@/utils/trasladoAlmacen'
import FormAccion from '@/components/acciones/FormAccion.vue'
import FormConciliacion from '@/components/acciones/FormConciliacion.vue'

/**
 * «Realizar acciones de trabajador» (hoja modelo): cada área de la obra
 * registra la conducta de su personal (indicador, puntaje, observación) y
 * luego la concilia (acción tomada, respuesta y comentario), con lo que queda
 * cerrada. Solo el área que registró corrige, borra o concilia.
 * quien: 'empleado' | 'staff' (gerente).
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
// Para registrar, solo los activos; para filtrar, todos.
const activos = computed(() => op.value.indicadores.filter((i) => i.activo))
const hora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' }) : '')

onMounted(async () => {
  try {
    op.value = await opcionesAcciones(props.quien)
    proyectoId.value = op.value.proyectos[0]?.id ?? null
    if (proyectoId.value) await cargar()
  } catch (e) {
    if (e?.response?.status === 403) sinAcceso.value = errorDe(e, 'No tienes acceso a esta pantalla.')
    else ElMessage.error(errorDe(e, 'No se pudieron cargar las acciones.'))
  } finally {
    cargando.value = false
  }
})

// ───────── Filtros ─────────
const enBlanco = () => ({ buscar: '', fechas: null, indicador_id: null, tipo: null, estado: null })
const filtros = ref(enBlanco())
const parametros = () => {
  const { buscar, fechas, indicador_id, tipo, estado } = filtros.value
  const p = { buscar: buscar.trim(), desde: fechas?.[0], hasta: fechas?.[1], indicador_id, tipo, estado }
  return Object.fromEntries(Object.entries(p).filter(([, v]) => v))
}
const filtrando = computed(() => Object.keys(parametros()).length > 0)
let reloj = null
watch(() => JSON.stringify(parametros()), () => {
  clearTimeout(reloj)
  reloj = setTimeout(cargar, 350)
})
onBeforeUnmount(() => clearTimeout(reloj))
/** Tras agregar se quitan los filtros, para que la nueva se vea. */
function alAgregar() {
  if (filtrando.value) filtros.value = enBlanco()
  else cargar()
}

let turno = 0
async function cargar(p = 1) {
  const mio = ++turno
  cargandoLista.value = true
  try {
    const r = await listarAcciones(props.quien, proyectoId.value, p, parametros())
    if (mio !== turno) return // ya se pidió otra obra o página
    if (!r.data.length && p > 1) return cargar(p - 1) // se borró la última de la página
    filas.value = r.data
    total.value = r.total
    pagina.value = r.pagina
    porPagina.value = r.por_pagina
  } catch (e) {
    if (mio === turno) ElMessage.error(errorDe(e, 'No se pudieron cargar las acciones.'))
  } finally {
    if (mio === turno) cargandoLista.value = false
  }
}
function cambiarObra() {
  filas.value = []
  total.value = 0
  cargar()
}

// ───────── Agregar, editar y conciliar ─────────
const form = ref({ abierto: false, accion: null })
const conciliacion = ref({ abierto: false, accion: null })

async function borrar(a) {
  try {
    await ElMessageBox.confirm(`¿Borrar la acción de ${a.nombre_completo} del ${fecha(a.fecha)} (${a.indicador})?`, 'Borrar acción', { confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  try {
    const r = await borrarAccion(props.quien, a.id, a.version)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo borrar.'))
  }
  cargar(pagina.value)
}

// ───────── Correcciones ─────────
const historial = ref({ abierto: false, accion: null, data: [] })
async function verCambios(a) {
  try {
    historial.value = { abierto: true, accion: a, data: (await cambiosAccion(props.quien, a.id)).data }
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar las correcciones.'))
  }
}
</script>

<template>
  <div v-loading="cargando">
    <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
      <el-icon :size="20"><ChatLineSquare /></el-icon>
      <h2 class="text-lg font-semibold">Acciones del trabajador</h2>
    </div>

    <el-alert v-if="sinAcceso" type="info" :closable="false" show-icon :title="sinAcceso" data-sin-acceso />
    <el-empty v-else-if="op && !op.proyectos.length" description="Todavía no hay proyectos." :image-size="70" data-sin-proyectos />

    <template v-else-if="op">
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-4" data-ayuda>
        Registra la conducta de los trabajadores y del staff de la obra. Cuando converses con la persona, llena la conciliación: ahí la acción queda cerrada.
        <span v-if="!obra.ve_todo">Ves solo lo que registra tu área<template v-if="obra.areas.some((a) => a.produccion)"> y todo lo de operarios, oficiales y peones</template>.</span>
      </p>
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <el-select v-if="op.proyectos.length > 1" v-model="proyectoId" filterable class="!w-72" data-campo="proyecto" @change="cambiarObra">
          <el-option v-for="p in op.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
        </el-select>
        <span v-else class="text-sm font-semibold" data-obra>{{ obra.codigo }} — {{ obra.nombre }}</span>
        <el-button type="success" :icon="Plus" data-boton="agregar" @click="form = { abierto: true, accion: null }">Agregar</el-button>
      </div>
      <el-alert v-if="obra.sin_dni" type="warning" :closable="false" show-icon class="!mb-3" data-sin-dni
        :title="`${obra.sin_dni} trabajador(es) activo(s) de esta obra no tienen DNI y no se pueden evaluar: Recursos Humanos debe registrarlo.`" />

      <div class="flex flex-wrap items-center gap-2 mb-3" data-filtros>
        <el-input v-model="filtros.buscar" clearable maxlength="200" :prefix-icon="Search" placeholder="Nombre o DNI" class="!w-56" data-filtro="buscar" />
        <div class="w-64"><el-date-picker v-model="filtros.fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" range-separator="a" start-placeholder="Desde" end-placeholder="Hasta" style="width: 100%" data-filtro="fechas" /></div>
        <el-select v-model="filtros.indicador_id" clearable placeholder="Indicador" class="!w-48" data-filtro="indicador">
          <el-option v-for="i in op.indicadores" :key="i.id" :value="i.id" :label="i.activo ? i.nombre : `${i.nombre} (inactivo)`" />
        </el-select>
        <el-select v-model="filtros.tipo" clearable placeholder="Tipo" class="!w-32" data-filtro="tipo">
          <el-option value="positivo" label="Positivo" />
          <el-option value="negativo" label="Negativo" />
        </el-select>
        <el-select v-model="filtros.estado" clearable placeholder="Conciliación" class="!w-40" data-filtro="estado">
          <el-option value="por_conciliar" label="Por conciliar" />
          <el-option value="cerrada" label="Cerrada" />
        </el-select>
        <el-button v-if="filtrando" data-boton="limpiar" @click="filtros = enBlanco()">Quitar filtros</el-button>
        <span class="text-xs text-gray-500" data-total>{{ total }} {{ total === 1 ? 'acción' : 'acciones' }}</span>
      </div>

      <el-table v-loading="cargandoLista" :data="filas" border size="small" header-cell-class-name="cab-azul" :empty-text="filtrando ? 'Ninguna acción coincide con los filtros.' : 'Todavía no hay acciones registradas.'" data-tabla="acciones">
        <el-table-column label="ÍTEM" width="58" align="center" fixed><template #default="{ $index }">{{ (pagina - 1) * porPagina + $index + 1 }}</template></el-table-column>
        <el-table-column label="TRABAJADOR" width="190" fixed>
          <template #default="{ row }">
            <div class="font-medium">{{ row.nombre_completo }}</div>
            <div class="text-xs text-gray-400">Registró {{ row.registrado_nombre }} ({{ row.registrado_area }})</div>
          </template>
        </el-table-column>
        <el-table-column label="DNI" prop="dni" width="95" />
        <el-table-column label="CARGO" width="130"><template #default="{ row }">{{ row.cargo || '—' }}</template></el-table-column>
        <el-table-column label="FECHA" width="95" align="center"><template #default="{ row }">{{ fecha(row.fecha) }}</template></el-table-column>
        <el-table-column label="INDICADOR" prop="indicador" width="140" />
        <el-table-column label="PUNTAJE" width="95" align="center">
          <template #default="{ row }"><b>{{ row.puntaje }}</b><div class="text-xs text-gray-500">{{ row.puntaje_texto }}</div></template>
        </el-table-column>
        <el-table-column label="TIPO" width="95" align="center">
          <template #default="{ row }"><el-tag :type="row.tipo === 'positivo' ? 'success' : 'danger'" size="small">{{ row.tipo_texto }}</el-tag></template>
        </el-table-column>
        <el-table-column label="OBSERVACIÓN" min-width="220"><template #default="{ row }"><div class="texto">{{ row.observacion }}</div></template></el-table-column>
        <el-table-column label="DOC. REFERENCIA" width="150"><template #default="{ row }"><div class="texto">{{ row.documento || '—' }}</div></template></el-table-column>
        <el-table-column label="CONCILIACIONES" align="center">
          <el-table-column label="ACCIÓN TOMADA" width="200">
            <template #default="{ row }">
              <div v-if="row.conciliada" class="texto">{{ row.accion_tomada }}</div>
              <el-tag v-else type="warning" size="small">Por conciliar</el-tag>
            </template>
          </el-table-column>
          <el-table-column label="RESPUESTA DE TRABAJADOR" width="200"><template #default="{ row }"><div class="texto">{{ row.respuesta || '—' }}</div></template></el-table-column>
        </el-table-column>
        <el-table-column label="COMENTARIO" width="190">
          <template #default="{ row }">
            <div class="texto">{{ row.comentario || '—' }}</div>
            <div v-if="row.conciliada" class="text-xs text-gray-400">Concilió {{ row.conciliado_nombre }} · {{ hora(row.conciliado_en) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="" width="150" align="center" fixed="right">
          <template #default="{ row }">
            <div class="acciones-fila">
              <template v-if="row.puede_cambiar">
                <el-button size="small" type="primary" :icon="Checked" data-boton="conciliar" @click="conciliacion = { abierto: true, accion: row }">Conciliar</el-button>
                <div class="flex justify-center gap-1">
                  <el-button size="small" type="warning" :icon="Edit" title="Editar" data-boton="editar" @click="form = { abierto: true, accion: row }">Editar</el-button>
                  <el-button size="small" type="danger" plain :icon="Delete" title="Borrar" data-boton="borrar" @click="borrar(row)" />
                </div>
              </template>
              <el-tag v-else-if="row.conciliada" type="info" size="small">Cerrada</el-tag>
              <el-button v-if="row.cambios" size="small" link :icon="Clock" data-boton="cambios" @click="verCambios(row)">Correcciones ({{ row.cambios }})</el-button>
            </div>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination v-if="total > porPagina" class="mt-3" layout="total, prev, pager, next" :total="total" :page-size="porPagina" :current-page="pagina" @current-change="cargar" />

      <FormAccion v-model="form.abierto" :quien="quien" :obra="obra" :accion="form.accion" :indicadores="activos" :puntajes="op.puntajes" :hoy="op.hoy" @guardado="form.accion ? cargar(pagina) : alAgregar()" @cambio-ajeno="cargar(pagina)" />
      <FormConciliacion v-model="conciliacion.abierto" :quien="quien" :accion="conciliacion.accion" @guardado="cargar(pagina)" @cambio-ajeno="cargar(pagina)" />

      <el-dialog v-model="historial.abierto" :title="`Correcciones · ${historial.accion?.nombre_completo ?? ''}`" width="min(760px, 95vw)">
        <el-table :data="historial.data" border size="small" max-height="60vh" data-tabla="cambios">
          <el-table-column label="Cuándo" width="130"><template #default="{ row }">{{ hora(row.en) }}</template></el-table-column>
          <el-table-column label="Quién" prop="nombre" min-width="130" />
          <el-table-column label="Qué corrigió" prop="campo" width="130" />
          <el-table-column label="Antes" min-width="150"><template #default="{ row }"><div class="texto">{{ row.antes || '—' }}</div></template></el-table-column>
          <el-table-column label="Después" min-width="150"><template #default="{ row }"><div class="texto">{{ row.despues || '—' }}</div></template></el-table-column>
        </el-table>
      </el-dialog>
    </template>
  </div>
</template>

<style scoped>
:deep(.cab-azul.el-table__cell) { background: #002060 !important; color: #fff; }
.texto { white-space: pre-line; overflow-wrap: anywhere; word-break: normal; }
.acciones-fila { display: flex; flex-direction: column; align-items: center; gap: 4px; }
.acciones-fila :deep(.el-button + .el-button) { margin-left: 0; }
</style>
