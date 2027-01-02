<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesPartesObra, partesPorAprobar, listaPartesObra, partesPorLlenar, empezarParteObra } from '@/api/partesEquipos'
import { medida, COLOR_SITUACION } from '@/utils/partesEquipos'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Partes de equipos»: los que le toca aprobar, los que el controlador llena
 * por el operador y la lista de todos los del proyecto.
 */
const router = useRouter()
const cargando = ref(true)
const op = ref(null)
const proyectoId = ref(null)
const proyecto = computed(() => op.value?.proyectos.find((p) => p.id === proyectoId.value))
const pestana = ref('todos')

const pendientes = ref([])
const partes = ref([])
const rango = ref([])
const situacion = ref('')
const vistos = computed(() => (situacion.value ? partes.value.filter((p) => p.situacion === situacion.value) : partes.value))

const fecha = ref('')
const porLlenar = ref([])
const empezando = ref(null)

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
const cargarLista = () => conCarga(async () => { partes.value = (await listaPartesObra(proyectoId.value, { desde: rango.value[0], hasta: rango.value[1] })).partes }, 'No se pudieron cargar los partes.')
const cargarPorLlenar = () => conCarga(async () => { porLlenar.value = proyecto.value?.llena ? (await partesPorLlenar(proyectoId.value, fecha.value)).equipos : [] }, 'No se pudieron cargar los equipos.')
async function cargarProyecto() {
  await cargarLista()
  await cargarPorLlenar()
  if (pestana.value === 'llenar' && !proyecto.value?.llena) pestana.value = 'todos'
}
onMounted(() => conCarga(async () => {
  op.value = await opcionesPartesObra()
  pendientes.value = (await partesPorAprobar()).partes
  rango.value = [dias(op.value.hoy, -30), op.value.hoy]
  fecha.value = op.value.hoy
  proyectoId.value = op.value.proyectos[0]?.id ?? null
  pestana.value = pendientes.value.length ? 'aprobar' : proyecto.value?.llena ? 'llenar' : 'todos'
  await cargarProyecto()
}, 'No se pudieron cargar los partes.'))
watch(rango, (n, a) => a?.length && n?.length && cargarLista())
watch(fecha, (n, a) => a && n && cargarPorLlenar())
const fueraDeRango = (d) => { const f = d.toLocaleDateString('sv-SE'); return f > op.value?.hoy || f < dias(op.value?.hoy, -op.value?.dias_controlador) }

const abrir = (id) => router.push({ name: 'empleado-parte-equipo', params: { id } })
async function empezar(e) {
  empezando.value = e.asignacion_id
  try {
    abrir((await empezarParteObra(proyectoId.value, e.asignacion_id, e.fecha)).parte.id)
  } catch (er) {
    fallo(er, 'No se pudo empezar el parte.')
    cargarPorLlenar()
  } finally {
    empezando.value = null
  }
}
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Partes de equipos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Partes diarios de los operadores y conductores.</p>
    </div>

    <div v-loading="cargando" class="min-h-40">
      <el-tabs v-if="op" v-model="pestana">
        <el-tab-pane name="aprobar" :label="`Por aprobar (${pendientes.length})`">
          <el-table :data="pendientes" border size="small" empty-text="No tienes partes por aprobar." header-cell-class-name="cab-azul" data-tabla="por-aprobar">
            <el-table-column label="PROYECTO" min-width="110"><template #default="{ row }">{{ row.proyecto.codigo }}</template></el-table-column>
            <el-table-column label="N.º" prop="numero" width="70" />
            <el-table-column label="FECHA" width="130"><template #default="{ row }">{{ fechaCorta(row.fecha) }} {{ row.turno }}</template></el-table-column>
            <el-table-column label="EQUIPO" min-width="170"><template #default="{ row }"><b>{{ row.codigo }}</b> {{ row.equipo }}</template></el-table-column>
            <el-table-column label="OPERADOR" prop="operador" min-width="170" />
            <el-table-column label="TOTAL" width="110"><template #default="{ row }">{{ row.total }} {{ medida(row.tipo).unidad }}</template></el-table-column>
            <el-table-column label="ESTADO" prop="estado" width="80" />
            <el-table-column width="110" align="center"><template #default="{ row }"><el-button size="small" type="success" :data-revisar="row.numero" @click="abrir(row.id)">Revisar</el-button></template></el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane v-if="proyecto?.llena || pestana === 'llenar'" name="llenar" label="Llenar por el operador">
          <p class="text-sm text-gray-500 mb-3">Cuando el operador no tiene internet. Al terminar, él lo acepta desde su celular.</p>
          <div class="flex flex-wrap gap-2 mb-3">
            <el-select v-model="proyectoId" class="!w-full sm:!w-80" @change="cargarProyecto"><el-option v-for="p in op.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" /></el-select>
            <el-date-picker v-model="fecha" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" :disabled-date="fueraDeRango" class="!w-44" data-campo="fecha-llenar" />
          </div>
          <el-table :data="porLlenar" border size="small" empty-text="Todos los equipos con operador de ese día ya tienen su parte." header-cell-class-name="cab-azul" data-tabla="por-llenar">
            <el-table-column label="EQUIPO" min-width="180"><template #default="{ row }"><b>{{ row.codigo }}</b> {{ row.equipo }}</template></el-table-column>
            <el-table-column label="OPERADOR" prop="operador" min-width="180" />
            <el-table-column label="TURNO" prop="turno" width="90" />
            <el-table-column width="130" align="center"><template #default="{ row }"><el-button size="small" type="success" :loading="empezando === row.asignacion_id" :disabled="!!empezando" :data-llenar="row.codigo" @click="empezar(row)">Llenar parte</el-button></template></el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane name="todos" label="Todos">
          <div class="flex flex-wrap gap-2 mb-3">
            <el-select v-model="proyectoId" class="!w-full sm:!w-80" data-proyecto @change="cargarProyecto"><el-option v-for="p in op.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" /></el-select>
            <el-date-picker v-model="rango" type="daterange" single-panel format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" start-placeholder="Desde" end-placeholder="Hasta" class="!w-full sm:!w-72" />
            <el-select v-model="situacion" clearable placeholder="Todas las situaciones" class="!w-full sm:!w-52" data-filtro="situacion">
              <el-option v-for="[v, t] in [['sin_terminar', 'Sin terminar'], ['por_aceptar', 'Por aceptar'], ['observado', 'Observado'], ['por_aprobar', 'Por aprobar'], ['aprobado', 'Aprobado']]" :key="v" :value="v" :label="t" />
            </el-select>
          </div>
          <p v-if="proyecto" class="text-xs text-gray-500 mb-2" data-aprueban>{{ proyecto.aprueban.length ? `Aprueba: ${proyecto.aprueban.join(' y luego ')}.` : 'El gerente todavía no eligió quién aprueba los partes de este proyecto.' }}</p>
          <el-table :data="vistos" border size="small" empty-text="No hay partes en esas fechas." header-cell-class-name="cab-azul" data-tabla="todos">
            <el-table-column label="N.º" prop="numero" width="70" />
            <el-table-column label="FECHA" width="130"><template #default="{ row }">{{ fechaCorta(row.fecha) }} {{ row.turno }}</template></el-table-column>
            <el-table-column label="EQUIPO" min-width="170"><template #default="{ row }"><b>{{ row.codigo }}</b> {{ row.equipo }}</template></el-table-column>
            <el-table-column label="OPERADOR" prop="operador" min-width="160" />
            <el-table-column label="TOTAL" width="110"><template #default="{ row }">{{ row.total === null ? '—' : `${row.total} ${medida(row.tipo).unidad}` }}</template></el-table-column>
            <el-table-column label="ESTADO" prop="estado" width="80" />
            <el-table-column label="SITUACIÓN" min-width="190"><template #default="{ row }"><el-tag size="small" :type="COLOR_SITUACION[row.situacion]" :data-situacion-de="row.numero">{{ row.situacion_texto }}{{ row.espera_a ? `: ${row.espera_a}` : '' }}</el-tag></template></el-table-column>
            <el-table-column width="80" align="center"><template #default="{ row }"><el-button size="small" :data-ver="row.numero" @click="abrir(row.id)">Ver</el-button></template></el-table-column>
          </el-table>
        </el-tab-pane>
      </el-tabs>
    </div>
  </EmpleadoLayout>
</template>

<style scoped>
:deep(.cab-azul.el-table__cell) { background: #0070c0 !important; color: #fff; }
</style>
