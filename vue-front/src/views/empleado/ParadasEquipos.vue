<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import AbrirParada from '@/components/equipos/AbrirParada.vue'
import { opcionesParadasObra, paradasPorAprobar, listaParadasObra, equiposPorParar, empezarParadaObra } from '@/api/paradasEquipos'
import { COLOR_SITUACION } from '@/utils/partesEquipos'
import { duracion } from '@/utils/paradasEquipos'
import { fechaHora } from '@/utils/estadoPersonal'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Paradas de equipos»: las que le toca aprobar y todas las del proyecto (con
 * los equipos que siguen parados). El controlador abre la hoja por el operador.
 */
const router = useRouter()
const cargando = ref(true)
const op = ref(null)
const proyectoId = ref(null)
const proyecto = computed(() => op.value?.proyectos.find((p) => p.id === proyectoId.value))
const pestana = ref('todas')
const pendientes = ref([])
const paradas = ref([])
const rango = ref([])
const filtro = ref('')
const FILTROS = [['abiertas', 'Siguen parados'], ['sin_solucion', 'Con soluciones pendientes'], ['sin_terminar', 'Sin terminar'], ['por_aceptar', 'Por aceptar'], ['observado', 'Observadas'], ['por_aprobar', 'Por aprobar'], ['aprobado', 'Aprobadas']]
const vistas = computed(() => paradas.value.filter((p) => {
  if (!filtro.value) return true
  if (filtro.value === 'abiertas') return !p.fin
  if (filtro.value === 'sin_solucion') return p.items_solucionados < p.items_total
  return p.situacion === filtro.value
}))
const abiertas = computed(() => paradas.value.filter((p) => !p.fin).length)

const dias = (iso, n) => new Date(Date.parse(`${iso}T12:00:00Z`) + n * 864e5).toISOString().slice(0, 10)
const fallo = (e, t) => ElMessage.error(errorDe(e, t))
async function conCarga(f, texto) {
  cargando.value = true
  try {
    await f()
  } catch (e) {
    fallo(e, texto)
  } finally {
    cargando.value = false
  }
}
const cargarLista = () => conCarga(async () => { paradas.value = (await listaParadasObra(proyectoId.value, { desde: rango.value[0], hasta: rango.value[1] })).paradas }, 'No se pudieron cargar las paradas.')
onMounted(() => conCarga(async () => {
  op.value = await opcionesParadasObra()
  pendientes.value = (await paradasPorAprobar()).paradas
  rango.value = [dias(op.value.hoy, -30), op.value.hoy]
  proyectoId.value = op.value.proyectos[0]?.id ?? null
  if (pendientes.value.length) pestana.value = 'aprobar'
  await cargarLista()
}, 'No se pudieron cargar las paradas.'))
watch(rango, (n, a) => a?.length && n?.length && cargarLista())
const ver = (id) => router.push({ name: 'empleado-parada-equipo', params: { id } })

// ── El controlador abre la hoja por el operador ──
const abriendo = ref(false)
const guardando = ref(false)
const errores = ref({})
const fecha = ref('')
const equipos = ref([])
const cargarEquipos = async () => { equipos.value = (await equiposPorParar(proyectoId.value, fecha.value)).equipos }
const realizar = () => conCarga(async () => {
  op.value = await opcionesParadasObra() // la hora de ahora
  errores.value = {}
  fecha.value = op.value.hoy
  await cargarEquipos()
  abriendo.value = true
}, 'No se pudieron cargar los equipos.')
const cambiarFecha = () => cargarEquipos().catch((e) => fallo(e, 'No se pudieron cargar los equipos.'))
const fueraDeRango = (d) => { const f = d.toLocaleDateString('sv-SE'); return f > op.value?.hoy || f < dias(op.value?.hoy, -op.value?.dias_controlador) }
async function abrir(datos) {
  guardando.value = true
  errores.value = {}
  try {
    const r = await empezarParadaObra(proyectoId.value, datos)
    ElMessage.success(r.message)
    ver(r.parada.id)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    fallo(e, 'No se pudo registrar la parada.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Paradas de equipos</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Hojas de parada de los operadores y conductores, y sus soluciones.</p>
      </div>
      <el-button v-if="proyecto?.llena" type="primary" color="#833c0b" data-boton="realizar-parada" @click="realizar">Llenar por el operador</el-button>
    </div>

    <div v-loading="cargando" class="min-h-40">
      <el-tabs v-if="op" v-model="pestana">
        <el-tab-pane name="aprobar" :label="`Por aprobar (${pendientes.length})`">
          <el-table :data="pendientes" border size="small" empty-text="No tienes paradas por aprobar." header-cell-class-name="cab-azul" data-tabla="por-aprobar">
            <el-table-column label="PROYECTO" min-width="110"><template #default="{ row }">{{ row.proyecto.codigo }}</template></el-table-column>
            <el-table-column label="N.º" prop="numero" width="70" />
            <el-table-column label="EQUIPO" min-width="170"><template #default="{ row }"><b>{{ row.codigo }}</b> {{ row.equipo }}</template></el-table-column>
            <el-table-column label="OPERADOR" prop="operador" min-width="160" />
            <el-table-column label="INICIO" min-width="160"><template #default="{ row }">{{ fechaHora(row.inicio) }}</template></el-table-column>
            <el-table-column label="TOTAL" min-width="120"><template #default="{ row }">{{ duracion(row.minutos) }}</template></el-table-column>
            <el-table-column label="MOTIVO" prop="motivos" min-width="140" />
            <el-table-column width="110" align="center"><template #default="{ row }"><el-button size="small" type="success" :data-revisar="row.numero" @click="ver(row.id)">Revisar</el-button></template></el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane name="todas" label="Todas">
          <div class="flex flex-wrap gap-2 mb-3">
            <el-select v-model="proyectoId" class="!w-full sm:!w-80" data-proyecto @change="cargarLista"><el-option v-for="p in op.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" /></el-select>
            <el-date-picker v-model="rango" type="daterange" single-panel format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" start-placeholder="Desde" end-placeholder="Hasta" class="!w-full sm:!w-72" />
            <el-select v-model="filtro" clearable placeholder="Todas" class="!w-full sm:!w-56" data-filtro><el-option v-for="[v, t] in FILTROS" :key="v" :value="v" :label="t" /></el-select>
          </div>
          <p v-if="proyecto" class="text-xs text-gray-500 mb-1" data-aprueban>{{ proyecto.aprueban.length ? `Aprueba: ${proyecto.aprueban.join(' y luego ')}.` : 'El gerente todavía no eligió quién aprueba las paradas de este proyecto.' }}</p>
          <p class="text-xs mb-2" :class="abiertas ? 'text-red-600 font-medium' : 'text-gray-500'" data-abiertas>{{ abiertas === 0 ? 'Ningún equipo sigue parado.' : abiertas === 1 ? '1 equipo sigue parado.' : `${abiertas} equipos siguen parados.` }}</p>
          <el-table :data="vistas" border size="small" empty-text="No hay paradas en esas fechas." header-cell-class-name="cab-azul" data-tabla="todas">
            <el-table-column label="N.º" prop="numero" width="70" />
            <el-table-column label="EQUIPO" min-width="170"><template #default="{ row }"><b>{{ row.codigo }}</b> {{ row.equipo }}</template></el-table-column>
            <el-table-column label="OPERADOR" prop="operador" min-width="150" />
            <el-table-column label="INICIO" min-width="160"><template #default="{ row }">{{ fechaHora(row.inicio) }}</template></el-table-column>
            <el-table-column label="TOTAL" min-width="120"><template #default="{ row }"><span :class="{ 'text-red-600 font-medium': !row.fin }">{{ duracion(row.minutos) }}</span></template></el-table-column>
            <el-table-column label="MOTIVO" prop="motivos" min-width="140" />
            <el-table-column label="SOLUCIONES" width="110" align="center"><template #default="{ row }"><span :data-soluciones-de="row.numero">{{ row.items_solucionados }} de {{ row.items_total }}</span></template></el-table-column>
            <el-table-column label="SITUACIÓN" min-width="190"><template #default="{ row }"><el-tag size="small" :type="COLOR_SITUACION[row.situacion]" :data-situacion-de="row.numero">{{ row.situacion_texto }}{{ row.espera_a ? `: ${row.espera_a}` : '' }}</el-tag></template></el-table-column>
            <el-table-column width="80" align="center"><template #default="{ row }"><el-button size="small" :data-ver="row.numero" @click="ver(row.id)">Ver</el-button></template></el-table-column>
          </el-table>
        </el-tab-pane>
      </el-tabs>
    </div>

    <AbrirParada v-if="op" v-model="abriendo" :equipos="equipos" :ahora="op.ahora" :errores="errores" :guardando="guardando" con-operador @abrir="abrir">
      <p class="text-sm text-gray-500">Cuando el operador no tiene internet. Al terminarla, él la acepta desde su celular.</p>
      <div>
        <span class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">EQUIPOS CON OPERADOR EL DÍA</span>
        <el-date-picker v-model="fecha" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" :disabled-date="fueraDeRango" class="!w-full" @change="cambiarFecha" />
      </div>
    </AbrirParada>
  </EmpleadoLayout>
</template>

<style scoped>
:deep(.cab-azul.el-table__cell) { background: #0070c0 !important; color: #fff; }
</style>
