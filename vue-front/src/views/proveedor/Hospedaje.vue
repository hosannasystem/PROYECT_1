<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import CuadroHabitaciones from '@/components/hospedaje/CuadroHabitaciones.vue'
import LlenarCuadro from '@/components/hospedaje/LlenarCuadro.vue'
import VerCuadro from '@/components/hospedaje/VerCuadro.vue'
import Conformidad from '@/components/hospedaje/Conformidad.vue'
import { estadoConformidad } from '@/utils/rolComidas'
import { misValorizacionesHospedaje } from '@/api/valorizacionHospedaje'
import MisValorizaciones from '@/components/hospedaje/MisValorizaciones.vue'
import { listarHospedajeProveedor, cuadroPeriodo, pdfHospedajeProveedor } from '@/api/pedidosHospedaje'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta } from '@/utils/requerimiento'
import { ESTADO_CUADRO, faltaEnCuadro } from '@/utils/hospedaje'

/** «Pedidos de hospedaje» del hotel: ve las habitaciones que le piden, escribe sus números y ve su cuadro por semana o por mes. */
const vista = ref('todos') // 'todos' | 'por_llenar' | 'cuadro' | 'valorizaciones'
const datos = ref(null)
const cargando = ref(true)

let ultimo = 0
async function cargar(pagina = 1) {
  const n = ++ultimo
  cargando.value = true
  try {
    const r = await listarHospedajeProveedor({ vista: vista.value === 'por_llenar' ? 'por_llenar' : 'todos', pagina })
    if (n === ultimo) datos.value = r
  } catch (e) {
    if (n === ultimo) ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    if (n === ultimo) cargando.value = false
  }
}

// ---------- Cuadro por semana o por mes ----------
const por = ref('mes')
const dia = ref(null) // un día del periodo elegido
const cuartos = ref([])
const iso = (d) => d.toISOString().slice(0, 10)
const rango = computed(() => {
  if (!dia.value) return null
  const d = new Date(`${dia.value}T00:00:00Z`)
  if (por.value === 'mes') return [iso(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1))), iso(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)))]
  const lunes = new Date(d.getTime() - ((d.getUTCDay() + 6) % 7) * 86400000)
  return [iso(lunes), iso(new Date(lunes.getTime() + 6 * 86400000))]
})
async function verCuadro() {
  dia.value ??= datos.value?.hoy
  if (!rango.value) return
  const n = ++ultimo
  cargando.value = true
  try {
    const r = await cuadroPeriodo(...rango.value)
    if (n === ultimo) cuartos.value = r.data
  } catch (e) {
    if (n === ultimo) ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el cuadro.')
  } finally {
    if (n === ultimo) cargando.value = false
  }
}
// ---------- Valorizaciones ----------
const valorizaciones = ref({ data: [], por_responder: 0 })
const cargandoVal = ref(false)
async function cargarValorizaciones() {
  cargandoVal.value = true
  try {
    valorizaciones.value = await misValorizacionesHospedaje()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las valorizaciones.')
  } finally {
    cargandoVal.value = false
  }
}
const cambiarVista = () => ({ cuadro: verCuadro, valorizaciones: cargarValorizaciones }[vista.value] || cargar)()

const elegido = ref(null)
const llenar = ref(false)
const ver = ref(false)
const confVisible = ref(false)
function verConformidad(p) {
  elegido.value = p
  confVisible.value = true
}
function abrir(p) {
  elegido.value = p
  if (p.escribe) llenar.value = true
  else ver.value = true
}
async function verPdf(p) {
  try {
    await abrirPdf(() => pdfHospedajeProveedor(p.id), `pedido-hospedaje-${p.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF. Inténtalo otra vez.')
  }
}
onMounted(() => {
  cargar()
  cargarValorizaciones()
})
</script>

<template>
  <ProveedorLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Pedidos de hospedaje</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Las habitaciones que te piden para cada obra. Escribe el número de cada habitación y quién duerme en ella. En «Cuadro» las ves todas, por semana o por mes. En «Valorizaciones» revisas lo que te pagarán.</p>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-radio-group v-model="vista" size="small" @change="cambiarVista">
        <el-radio-button value="todos">Todos ({{ datos?.resumen.todos ?? 0 }})</el-radio-button>
        <el-radio-button value="por_llenar" data-por-llenar>Por llenar ({{ datos?.resumen.por_llenar ?? 0 }})</el-radio-button>
        <el-radio-button value="cuadro" data-cuadro>Cuadro</el-radio-button>
        <el-radio-button value="valorizaciones" data-valorizaciones>Valorizaciones ({{ valorizaciones.por_responder }} por responder)</el-radio-button>
      </el-radio-group>
      <template v-if="vista === 'cuadro'">
        <el-radio-group v-model="por" size="small" @change="verCuadro"><el-radio-button value="mes">Por mes</el-radio-button><el-radio-button value="semana" data-semana>Por semana</el-radio-button></el-radio-group>
        <div><el-date-picker v-model="dia" type="date" size="small" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" class="!w-36" data-dia @change="verCuadro" /></div>
        <span v-if="rango" class="text-sm" data-rango>Del <b>{{ fechaCorta(rango[0]) }}</b> al <b>{{ fechaCorta(rango[1]) }}</b></span>
      </template>
    </div>

    <MisValorizaciones v-if="vista === 'valorizaciones'" :filas="valorizaciones.data" :cargando="cargandoVal" @respondida="cargarValorizaciones" />
    <section v-else-if="vista === 'cuadro'" v-loading="cargando" class="min-h-24 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <CuadroHabitaciones v-if="!cargando || cuartos.length" :cuartos="cuartos" vacio="No tienes habitaciones asignadas en esos días." />
    </section>
    <section v-else v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="datos?.data || []" row-key="id" class="tabla-excel" size="small" border :empty-text="cargando ? ' ' : vista === 'por_llenar' ? 'No tienes habitaciones por llenar.' : 'Aún no tienes pedidos de hospedaje.'" data-tabla>
        <el-table-column label="N.º" width="104"><template #default="{ row }"><b>{{ row.numero }}</b></template></el-table-column>
        <el-table-column label="OBRA" min-width="150"><template #default="{ row }"><div class="leading-tight">{{ row.obra }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.solicitante }}</div></template></el-table-column>
        <el-table-column label="PERIODO" width="120"><template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}<div class="text-[11px] leading-tight text-gray-500">{{ row.noches }} {{ row.noches === 1 ? 'noche' : 'noches' }}</div></template></el-table-column>
        <el-table-column label="HABITACIONES" width="130"><template #default="{ row }"><div v-for="h in row.habitaciones" :key="h.tipo" class="flex justify-between text-[11px] leading-tight"><span>{{ h.nombre[0] + h.nombre.slice(1).toLowerCase() }}</span><b>{{ h.cantidad }}</b></div></template></el-table-column>
        <el-table-column label="CUADRO" min-width="150">
          <template #default="{ row }">
            <template v-if="row.anulado_motivo"><el-tag size="small" type="info">Pedido anulado</el-tag><div class="mt-0.5 text-xs leading-tight text-gray-500">{{ row.anulado_motivo }}</div></template>
            <template v-else><el-tag size="small" :type="ESTADO_CUADRO[row.cuadro.estado][1]" :data-estado="row.numero">{{ ESTADO_CUADRO[row.cuadro.estado][0] }}</el-tag><div v-if="row.cuadro.estado === 'incompleto'" class="mt-0.5 text-xs leading-tight text-gray-500">{{ faltaEnCuadro(row.cuadro) }}</div><div v-if="row.cuadro.repetidas.length" class="mt-0.5 text-xs leading-tight text-red-500">Repetidas: {{ row.cuadro.repetidas.join(', ') }}</div></template>
          </template>
        </el-table-column>
        <el-table-column label="CONFORMIDAD" width="112" align="center">
          <template #default="{ row }"><template v-if="!row.anulado_motivo"><el-tag size="small" :type="estadoConformidad(row.conformidad)[1]">{{ estadoConformidad(row.conformidad)[0] }}</el-tag><div v-if="row.conformidad.dadas"><el-link type="primary" class="!text-[11px]" :data-ver-conformidad="row.numero" @click="verConformidad(row)">Ver</el-link></div></template><span v-else>—</span></template>
        </el-table-column>
        <el-table-column label="" width="210" align="center">
          <template #default="{ row }">
            <el-button size="small" type="primary" :plain="!row.escribe || row.cuadro.estado === 'completo'" :data-abrir="row.numero" @click="abrir(row)">{{ !row.escribe ? 'Ver' : row.cuadro.estado === 'completo' ? 'Corregir' : 'Poner habitaciones' }}</el-button>
            <el-button size="small" :data-pdf="row.numero" @click="verPdf(row)">PDF</el-button>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="(datos?.total || 0) > (datos?.por_pagina || 30)" class="flex justify-end px-4 py-3"><el-pagination :current-page="datos.pagina" :page-size="datos.por_pagina" :total="datos.total" layout="total, prev, pager, next" @current-change="cargar" /></div>
    </section>

    <LlenarCuadro v-model="llenar" :pedido="elegido" :tipos="datos?.tipos || []" @guardado="cargar(datos.pagina)" />
    <Conformidad v-model="confVisible" :pedido="elegido" />
    <VerCuadro v-model="ver" :pedido="elegido" />
  </ProveedorLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
</style>
