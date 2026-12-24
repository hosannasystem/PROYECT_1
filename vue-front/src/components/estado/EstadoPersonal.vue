<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { View, Download, EditPen, Clock, CircleClose, Search } from '@element-plus/icons-vue'
import FechaHora from '@/components/estado/FechaHora.vue'
import { opcionesEstadoPersonal, verEstadoPersonal, excelEstadoPersonal, cambiosParada, corregirParada, anularParada } from '@/api/estadoPersonal'
import { tiempo, diasTexto, fechaHora } from '@/utils/estadoPersonal'
import { errorDe } from '@/utils/trasladoAlmacen'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * «Ver estado de personal» (hoja modelo): cómo está ahora cada operador y
 * conductor, los totales entre DESDE y HASTA y cada parada (INICIA, FIN,
 * motivo, total y día). Todos miran; solo Recursos Humanos de la obra
 * corrige o anula, y queda quién. quien: 'empleado' | 'staff'.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })

const cargando = ref(true)
const buscando = ref(false)
const opciones = ref(null)
const proyectoId = ref(null)
const desde = ref('')
const hasta = ref('')
const datos = ref(null)

onMounted(async () => {
  try {
    opciones.value = await opcionesEstadoPersonal(props.quien)
    proyectoId.value = opciones.value.proyectos[0]?.id ?? null
    desde.value = opciones.value.desde
    hasta.value = opciones.value.hasta
    await buscar()
  } catch (e) {
    if (e?.response?.status !== 403) ElMessage.error(errorDe(e, 'No se pudo cargar el estado de personal.'))
  } finally {
    cargando.value = false
  }
})

async function buscar() {
  if (!proyectoId.value) return
  if (!desde.value || !hasta.value) return ElMessage.warning('Elige las fechas DESDE y HASTA.')
  buscando.value = true
  try {
    datos.value = await verEstadoPersonal(props.quien, proyectoId.value, desde.value, hasta.value)
    if (!datos.value.personal.some((p) => p.trabajador_id === persona.value)) persona.value = null
    if (!datos.value.leyenda.some((l) => l.id === estado.value)) estado.value = null
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el estado de personal.'))
  } finally {
    buscando.value = false
  }
}

// ── Filtros de la lista de paradas ──
const texto = ref('')
const estado = ref(null)
const persona = ref(null) // al pulsar a alguien, solo sus paradas
const verAnuladas = ref(false)
const personaElegida = computed(() => datos.value?.personal.find((p) => p.trabajador_id === persona.value))
const anuladas = computed(() => (datos.value?.paradas || []).filter((p) => p.anulado_en).length)
const paradas = computed(() => {
  const t = texto.value.trim().toUpperCase()
  return (datos.value?.paradas || []).filter((p) => (verAnuladas.value || !p.anulado_en) && (!estado.value || p.estado.id === estado.value) && (!persona.value || p.trabajador_id === persona.value)
    && (!t || [p.codigo, p.nombre_completo, p.dni, p.motivo].some((x) => (x || '').toUpperCase().includes(t))))
})
// Si la parada empezó antes o sigue después de las fechas elegidas, se dice cuánto cae dentro.
const cortada = (p) => !p.anulado_en && p.dias_rango !== p.dias

const bajando = ref(false)
async function bajar() {
  bajando.value = true
  try {
    const d = datos.value
    descargarArchivo(await excelEstadoPersonal(props.quien, d.proyecto.id, d.desde, d.hasta), `estado-personal-${d.proyecto.codigo}-${d.desde}-al-${d.hasta}.xlsx`.toLowerCase())
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo descargar el Excel.'))
  } finally {
    bajando.value = false
  }
}

// ── Recursos Humanos: corregir y anular ──
const corrige = ref(null)
const form = ref({})
const errores = ref({})
const guardando = ref(false)
const err = (k) => errores.value[k]?.[0] || ''
const opcionesEstado = computed(() => (datos.value?.leyenda || []).filter((l) => !l.trabajando && (l.activo || l.id === corrige.value?.estado.id)))
function abrir(p) {
  corrige.value = p
  errores.value = {}
  form.value = { rrhh_leyenda_estado_id: p.estado.id, inicio: p.inicio, fin: p.fin || '', motivo: p.motivo }
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await corregirParada(corrige.value.id, { ...form.value, inicio: form.value.inicio.trim(), fin: form.value.fin.trim() })
    ElMessage.success(r.message)
    corrige.value = null
    await buscar()
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo corregir.'))
  } finally {
    guardando.value = false
  }
}
async function anular(p) {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(`${p.nombre_completo}: ${p.estado.nombre}, desde el ${fechaHora(p.inicio)}. Ya no contará en los totales. Escribe por qué la anulas:`, 'Anular parada', {
      confirmButtonText: 'Anular', cancelButtonText: 'Volver', type: 'warning', inputPattern: /\S/, inputErrorMessage: 'Escribe el motivo.' })).value
  } catch {
    return
  }
  try {
    ElMessage.success((await anularParada(p.id, motivo)).message)
    await buscar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo anular.'))
  }
}

// ── Historial de cambios ──
const historial = ref(null)
async function verCambios(p) {
  try {
    historial.value = { parada: p, cambios: (await cambiosParada(props.quien, p.id)).data }
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el historial.'))
  }
}
const cuando = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' }) : '')
const TARJETA = 'rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 px-4 py-3'
</script>

<template>
  <div class="space-y-4" data-estado-personal>
    <div>
      <h1 class="text-xl font-semibold text-gray-800 dark:text-gray-100">Ver estado de personal</h1>
      <p class="text-sm text-gray-500">
        Operadores de maquinaria pesada y conductores de equipo liviano: cómo están ahora y cuánto tiempo estuvieron parados.
        <span v-if="datos && !datos.puede_corregir" data-solo-ver>Solo para ver: lo corrige Recursos Humanos de la obra.</span>
      </p>
    </div>

    <div v-if="cargando" class="text-gray-500">Cargando…</div>
    <el-empty v-else-if="!opciones?.proyectos?.length" description="No tienes acceso al estado de personal de ningún proyecto." />
    <template v-else>
      <div class="flex flex-wrap items-end gap-3">
        <label class="text-sm">Proyecto<br />
          <el-select v-model="proyectoId" style="width: 300px" data-proyecto @change="buscar">
            <el-option v-for="p in opciones.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
          </el-select>
        </label>
        <div class="text-sm" data-campo="desde">Desde<br /><el-date-picker v-model="desde" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" class="!w-40" /></div>
        <div class="text-sm" data-campo="hasta">Hasta<br /><el-date-picker v-model="hasta" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" class="!w-40" /></div>
        <el-button type="primary" :icon="View" :loading="buscando" data-boton="ver" @click="buscar">Ver estado de personal</el-button>
        <el-button type="success" :icon="Download" :loading="bajando" :disabled="!datos" data-boton="excel" @click="bajar">Descargar Excel</el-button>
      </div>

      <template v-if="datos">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3" data-resumen>
          <div :class="TARJETA"><div class="text-xs text-gray-500">Operadores y conductores</div><div class="text-2xl font-semibold" data-total="operadores">{{ datos.resumen.operadores }}</div></div>
          <div :class="TARJETA"><div class="text-xs text-gray-500">Trabajando ahora</div><div class="text-2xl font-semibold text-green-600" data-total="trabajando">{{ datos.resumen.trabajando }}</div></div>
          <div :class="TARJETA"><div class="text-xs text-gray-500">Parados ahora</div><div class="text-2xl font-semibold text-red-600" data-total="parados">{{ datos.resumen.parados }}</div></div>
          <div :class="TARJETA"><div class="text-xs text-gray-500">Tiempo parado en estas fechas</div><div class="text-2xl font-semibold" data-total="tiempo">{{ tiempo(datos.resumen.minutos) }}</div><div class="text-xs text-gray-500">{{ datos.resumen.paradas }} parada(s)</div></div>
        </div>

        <!-- Cómo está cada uno -->
        <section>
          <h2 class="font-semibold mb-2">Cómo está cada uno</h2>
          <el-table v-loading="buscando" :data="datos.personal" border size="small" header-cell-class-name="cab-azul" empty-text="Este proyecto no tiene operadores ni conductores. Recursos Humanos los marca en «Trabajadores de obra»." data-tabla="personal">
            <el-table-column label="CÓDIGO" prop="codigo" width="85" />
            <el-table-column label="NOMBRES Y APELLIDOS" min-width="220">
              <template #default="{ row }">{{ row.nombre_completo }}<div class="text-xs text-gray-500">{{ row.operador || 'Ya no es operador ni conductor' }}<span v-if="row.operador && !row.vigente"> · inactivo</span></div></template>
            </el-table-column>
            <el-table-column label="ESTADO AHORA" min-width="260">
              <template #default="{ row }">
                <div :data-ahora="row.codigo">
                  <template v-if="row.actual">
                    <el-tag type="danger" effect="dark" size="small">{{ row.actual.estado.codigo }}</el-tag> {{ row.actual.estado.nombre }}
                    <div class="text-xs text-gray-500">Desde {{ fechaHora(row.actual.inicio) }} · {{ row.actual.motivo }}</div>
                  </template>
                  <template v-else-if="row.vigente"><el-tag type="success" effect="dark" size="small">{{ datos.leyenda.find((l) => l.trabajando)?.codigo }}</el-tag> {{ datos.leyenda.find((l) => l.trabajando)?.nombre }}</template>
                  <span v-else class="text-gray-400">—</span>
                </div>
              </template>
            </el-table-column>
            <el-table-column label="TIEMPO PARADO" width="130" align="center"><template #default="{ row }">{{ row.paradas ? tiempo(row.minutos) : '—' }}</template></el-table-column>
            <el-table-column label="DÍAS" width="70" align="center"><template #default="{ row }">{{ row.dias || '—' }}</template></el-table-column>
            <el-table-column label="PARADAS" width="110" align="center">
              <template #default="{ row }">
                <el-button v-if="row.paradas" size="small" :type="persona === row.trabajador_id ? 'primary' : ''" :data-ver-persona="row.codigo" @click="persona = persona === row.trabajador_id ? null : row.trabajador_id">Ver {{ row.paradas }}</el-button>
                <span v-else>—</span>
              </template>
            </el-table-column>
          </el-table>
        </section>

        <!-- Total por estado -->
        <section class="max-w-2xl">
          <h2 class="font-semibold mb-2">Total por estado</h2>
          <el-table :data="datos.por_estado" border size="small" header-cell-class-name="cab-verde" data-tabla="por-estado">
            <el-table-column label="CÓDIGO" prop="codigo" width="85" />
            <el-table-column label="NOMBRE" prop="nombre" />
            <el-table-column label="PARADAS" prop="paradas" width="90" align="center" />
            <el-table-column label="TIEMPO" width="120" align="center"><template #default="{ row }">{{ tiempo(row.minutos) }}</template></el-table-column>
            <el-table-column label="DÍAS" prop="dias" width="70" align="center" />
          </el-table>
          <p class="text-xs text-gray-400 mt-1">Los días se cuentan por persona: dos paradas de la misma persona en el mismo día son 1 día.</p>
        </section>

        <!-- Paradas -->
        <section>
          <div class="flex flex-wrap items-center gap-3 mb-2">
            <h2 class="font-semibold">Paradas ({{ paradas.length }})</h2>
            <el-tag v-if="personaElegida" closable data-filtro-persona @close="persona = null">{{ personaElegida.nombre_completo }}</el-tag>
            <div class="flex-1" />
            <el-select v-model="estado" clearable placeholder="Todos los estados" style="width: 210px" data-filtro="estado">
              <el-option v-for="l in datos.leyenda.filter((x) => !x.trabajando)" :key="l.id" :value="l.id" :label="`${l.codigo} — ${l.nombre}`" />
            </el-select>
            <el-input v-model="texto" clearable :prefix-icon="Search" placeholder="Buscar nombre, DNI, motivo…" style="width: 240px" data-filtro="texto" />
            <el-checkbox v-if="anuladas" v-model="verAnuladas" data-filtro="anuladas">Ver anuladas ({{ anuladas }})</el-checkbox>
          </div>
          <el-table v-loading="buscando" :data="paradas" border size="small" header-cell-class-name="cab-azul" :row-class-name="({ row }) => (row.anulado_en ? 'anulada' : '')" empty-text="No hay paradas en estas fechas." data-tabla="paradas">
            <el-table-column label="PERSONAL" min-width="190"><template #default="{ row }"><b>{{ row.codigo }}</b> {{ row.nombre_completo }}</template></el-table-column>
            <el-table-column label="ESTADO" min-width="170"><template #default="{ row }"><b>{{ row.estado.codigo }}</b> {{ row.estado.nombre }}</template></el-table-column>
            <el-table-column label="INICIA" width="150"><template #default="{ row }">{{ fechaHora(row.inicio) }}</template></el-table-column>
            <el-table-column label="FIN" width="150">
              <template #default="{ row }">{{ row.fin ? fechaHora(row.fin) : '' }}<el-tag v-if="row.abierta" type="danger" size="small">Sigue parado</el-tag></template>
            </el-table-column>
            <el-table-column label="MOTIVO" min-width="180">
              <template #default="{ row }">
                {{ row.motivo }}
                <div v-if="row.cerrado_por_sistema" class="text-xs text-amber-600">Se cerró sola al final del turno</div>
                <div v-if="row.anulado_en" class="text-xs text-red-500">Anulada por {{ row.anulado_nombre }}</div>
              </template>
            </el-table-column>
            <el-table-column label="TOTAL" width="115" align="center">
              <template #default="{ row }">{{ tiempo(row.minutos) }}<div v-if="cortada(row)" class="text-xs text-gray-500">{{ tiempo(row.minutos_rango) }} en estas fechas</div></template>
            </el-table-column>
            <el-table-column label="DÍA" width="95" align="center">
              <template #default="{ row }">{{ row.dias }}<div v-if="cortada(row)" class="text-xs text-gray-500">{{ diasTexto(row.dias_rango) }} en estas fechas</div></template>
            </el-table-column>
            <el-table-column width="150" align="center">
              <template #default="{ row }">
                <el-button v-if="datos.puede_corregir && !row.anulado_en" size="small" :icon="EditPen" title="Corregir" :data-corregir="row.id" @click="abrir(row)" />
                <el-button v-if="datos.puede_corregir && !row.anulado_en" size="small" type="danger" plain :icon="CircleClose" title="Anular" :data-anular="row.id" @click="anular(row)" />
                <el-button v-if="row.corregido_nombre || row.anulado_en" size="small" :icon="Clock" title="Ver qué se cambió" :data-cambios="row.id" @click="verCambios(row)" />
              </template>
            </el-table-column>
          </el-table>
        </section>
      </template>
    </template>

    <!-- Corregir -->
    <el-dialog :model-value="!!corrige" :title="`Corregir parada de ${corrige?.nombre_completo || ''}`" width="480px" data-dialogo="corregir" @close="corrige = null">
      <form v-if="corrige" class="space-y-4" @submit.prevent="guardar">
        <div>
          <div class="text-sm font-semibold mb-1">Estado</div>
          <el-select v-model="form.rrhh_leyenda_estado_id" class="!w-full" data-campo="estado">
            <el-option v-for="l in opcionesEstado" :key="l.id" :value="l.id" :label="`${l.codigo} — ${l.nombre}`" />
          </el-select>
          <div v-if="err('rrhh_leyenda_estado_id')" class="text-xs text-red-500 mt-1">{{ err('rrhh_leyenda_estado_id') }}</div>
        </div>
        <FechaHora v-model="form.inicio" etiqueta="INICIA" :error="err('inicio')" data-campo="inicio" />
        <FechaHora v-model="form.fin" :etiqueta="corrige.fin ? 'FIN' : 'FIN (vacío = sigue parado)'" :error="err('fin')" data-campo="fin" />
        <div>
          <div class="text-sm font-semibold mb-1">Motivo</div>
          <el-input v-model="form.motivo" type="textarea" :rows="2" maxlength="300" data-campo="motivo" />
          <div v-if="err('motivo')" class="text-xs text-red-500 mt-1">{{ err('motivo') }}</div>
        </div>
        <p class="text-xs text-gray-500">Quedará registrado tu nombre, y el trabajador verá que Recursos Humanos la corrigió.</p>
        <div class="text-right">
          <el-button :disabled="guardando" @click="corrige = null">Cancelar</el-button>
          <el-button native-type="submit" type="primary" :loading="guardando" data-boton="guardar-correccion">Guardar</el-button>
        </div>
      </form>
    </el-dialog>

    <!-- Qué se cambió -->
    <el-dialog :model-value="!!historial" title="Qué se cambió" width="560px" data-dialogo="cambios" @close="historial = null">
      <div v-for="(c, i) in historial?.cambios || []" :key="i" class="py-2 border-b last:border-0 border-gray-100 dark:border-gray-800 text-sm">
        <b>{{ c.campo }}</b><span v-if="c.antes || c.despues">: <template v-if="c.antes">«{{ c.antes }}» → </template>«{{ c.despues || 'sin fin' }}»</span>
        <div class="text-xs text-gray-500">{{ c.nombre }} · {{ cuando(c.fecha) }}</div>
      </div>
    </el-dialog>
  </div>
</template>

<style scoped>
:deep(.cab-azul.el-table__cell) { background: #002060 !important; color: #fff; }
:deep(.cab-verde.el-table__cell) { background: #00b050 !important; color: #fff; }
:deep(.anulada .cell) { color: #9ca3af; }
</style>
