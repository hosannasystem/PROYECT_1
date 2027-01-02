<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Search } from '@element-plus/icons-vue'
import { listarPedidos, anularPedido, pdfPedido } from '@/api/pedidosHospedaje'
import { fechaCorta } from '@/utils/requerimiento'
import { abrirPdf } from '@/utils/abrirPdf'
import { ESTADO_CUADRO } from '@/utils/hospedaje'
import FormPedidoHospedaje from './FormPedidoHospedaje.vue'
import VerCuadro from './VerCuadro.vue'
import Conformidad from './Conformidad.vue'
import { estadoConformidad } from '@/utils/rolComidas'
import { useAuthStore } from '@/stores/AuthStore'

/** «Pedidos de hospedaje»: las habitaciones que se piden al hotel para el personal de cada obra. */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'

const datos = ref(null)
const cargando = ref(true)
const sinFiltros = () => ({ buscar: '', proyecto_id: null, fechas: null, sin_conformidad: false, anulados: false })
const filtro = ref(sinFiltros())
const hayFiltros = computed(() => !!(filtro.value.buscar || filtro.value.proyecto_id || filtro.value.fechas || filtro.value.sin_conformidad))
const pide = computed(() => props.quien === 'empleado' && !!datos.value?.pide)
const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro
const cuantas = (row) => row.habitaciones.reduce((s, h) => s + h.cantidad, 0)
const personas = (row) => row.habitaciones.reduce((s, h) => s + h.personas.length, 0)

let pedido = 0
let espera = null
async function cargar(pagina = 1) {
  clearTimeout(espera)
  const n = ++pedido
  cargando.value = true
  const { buscar, proyecto_id, fechas, sin_conformidad, anulados } = filtro.value
  try {
    const r = await listarPedidos(props.quien, { buscar: buscar || undefined, proyecto_id: proyecto_id || undefined, desde: fechas?.[0], hasta: fechas?.[1], sin_conformidad: sin_conformidad ? 1 : undefined, anulados: anulados ? 1 : undefined, pagina })
    if (n === pedido) datos.value = r
  } catch (e) {
    if (n === pedido) ElMessage.error(primerError(e, 'No se pudieron cargar los pedidos.'))
  } finally {
    if (n === pedido) cargando.value = false
  }
}
function buscar() {
  clearTimeout(espera)
  espera = setTimeout(() => cargar(), 400)
}
onBeforeUnmount(() => clearTimeout(espera))
function limpiar() {
  filtro.value = { ...sinFiltros(), anulados: filtro.value.anulados }
  cargar()
}

const elegido = ref(null)
const formVisible = ref(false)
function abrir(row) {
  elegido.value = row
  formVisible.value = true
}
const conCuadro = ref(null)
const cuadroVisible = ref(false)
function verCuadro(row) {
  conCuadro.value = row
  cuadroVisible.value = true
}
const confVisible = ref(false)
function verConformidad(row) {
  conCuadro.value = row
  confVisible.value = true
}
const authStore = useAuthStore()
const numeroDelMenu = () => { if (props.quien === 'empleado') authStore.fetchUser().catch(() => {}) }
function alDarConformidad() {
  cargar(datos.value.pagina)
  numeroDelMenu()
}
async function anular(row) {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(`Pedido ${row.numero} de ${row.proyecto}, del ${fechaCorta(row.desde)} al ${fechaCorta(row.hasta)}. ¿Por qué lo anulas?`, 'Anular pedido', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => ((v || '').trim().length < 3 ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value.trim()
  } catch { return }
  try {
    ElMessage.success((await anularPedido(row.id, motivo)).message)
    await cargar(datos.value.pagina)
  } catch (e) {
    ElMessage.error(primerError(e, 'No se pudo anular.'))
  }
}
async function verPdf(row) {
  try {
    await abrirPdf(() => pdfPedido(props.quien, row.id), `pedido-hospedaje-${row.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF. Inténtalo otra vez.')
  }
}

onMounted(() => {
  cargar()
  numeroDelMenu()
})
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Pedidos de hospedaje</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Las habitaciones para el personal de la obra. Las pide la persona que designó el gerente.</p>
      </div>
      <el-button v-if="pide" type="primary" :icon="Plus" data-nuevo @click="abrir(null)">Nuevo pedido</el-button>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-input v-model="filtro.buscar" clearable :prefix-icon="Search" placeholder="Buscar número, hotel, solicitante o persona hospedada" class="!w-96 max-w-full" data-buscar @input="buscar" />
      <el-select v-if="(datos?.proyectos.length || 0) > 1" v-model="filtro.proyecto_id" clearable placeholder="Todas las obras" class="!w-52" data-filtro="proyecto" @change="cargar()"><el-option v-for="p in datos.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" /></el-select>
      <div><el-date-picker v-model="filtro.fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" start-placeholder="Desde" end-placeholder="Hasta" class="!w-64" @change="cargar()" /></div>
      <el-checkbox v-model="filtro.sin_conformidad" data-sin-conformidad @change="cargar()">Falta conformidad</el-checkbox>
      <el-checkbox v-model="filtro.anulados" data-anulados @change="cargar()">Ver anulados</el-checkbox>
      <el-button v-if="hayFiltros" link type="primary" @click="limpiar">Quitar filtros</el-button>
      <span v-if="datos" class="text-sm text-gray-500" data-cantidad>{{ datos.total }} {{ datos.total === 1 ? 'pedido' : 'pedidos' }}</span>
    </div>

    <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="datos?.data || []" row-key="id" class="tabla-excel" size="small" border
        :empty-text="cargando ? ' ' : hayFiltros ? 'Ningún pedido con esa búsqueda.' : filtro.anulados ? 'No hay pedidos anulados.' : 'Todavía no hay pedidos de hospedaje.'" data-tabla>
        <el-table-column type="expand" width="36">
          <template #default="{ row }">
            <div class="px-4 py-2 text-xs" :data-detalle="row.numero">
              <div v-for="h in row.habitaciones" :key="h.tipo"><b>{{ h.cantidad }} {{ h.nombre }}:</b> {{ h.personas.map((x) => x.nombre).join(', ') || 'sin nombres todavía' }}</div>
              <div v-if="row.hora_salida || row.hora_entrada" class="mt-1"><b>HORARIO:</b> sale {{ row.hora_salida || '—' }} · entra {{ row.hora_entrada || '—' }}</div>
              <div v-if="row.condiciones" class="mt-1 whitespace-pre-line"><b>CONDICIONES:</b> {{ row.condiciones }}</div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="N.º Y OBRA" width="104"><template #default="{ row }"><b>{{ row.numero }}</b><div class="text-[11px] leading-tight text-gray-500" :title="row.proyecto_nombre">{{ row.proyecto }}</div></template></el-table-column>
        <el-table-column label="SOLICITADO POR" min-width="128"><template #default="{ row }"><div class="leading-tight">{{ row.solicitante }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.area }}</div></template></el-table-column>
        <el-table-column label="HOTEL" min-width="128"><template #default="{ row }"><div class="leading-tight">{{ row.proveedor }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.ruc }}</div></template></el-table-column>
        <el-table-column label="PERIODO" width="130"><template #default="{ row }"><div class="leading-tight">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.noches }} {{ row.noches === 1 ? 'noche' : 'noches' }} · semana {{ row.semana }} de {{ row.mes.toLowerCase() }}</div></template></el-table-column>
        <el-table-column label="HABITACIONES" width="130"><template #default="{ row }"><div v-for="h in row.habitaciones" :key="h.tipo" class="flex justify-between text-[11px] leading-tight"><span>{{ h.nombre[0] + h.nombre.slice(1).toLowerCase() }}</span><b>{{ h.cantidad }}</b></div><div v-if="row.habitaciones.length > 1" class="flex justify-between text-[11px] leading-tight text-gray-500"><span>Total</span><b>{{ cuantas(row) }}</b></div></template></el-table-column>
        <el-table-column label="PERSONAL" width="96" align="center"><template #default="{ row }"><span v-if="personas(row)">{{ personas(row) }} {{ personas(row) === 1 ? 'persona' : 'personas' }}</span><el-tag v-else size="small" type="warning">Sin nombres</el-tag></template></el-table-column>
        <el-table-column v-if="!filtro.anulados" label="CUADRO DEL HOTEL" width="118" align="center">
          <template #default="{ row }"><el-tag size="small" class="cursor-pointer" :type="row.cuadro.repetidas.length ? 'danger' : ESTADO_CUADRO[row.cuadro.estado][1]" :data-cuadro-de="row.numero" @click="verCuadro(row)">{{ row.cuadro.repetidas.length ? 'Repetidas' : ESTADO_CUADRO[row.cuadro.estado][0] }}</el-tag><div><el-link type="primary" class="!text-[11px]" @click="verCuadro(row)">Ver cuadro</el-link></div></template>
        </el-table-column>
        <el-table-column v-if="!filtro.anulados" label="CONFORMIDAD" width="118" align="center">
          <template #default="{ row }"><el-tag size="small" class="cursor-pointer" :type="estadoConformidad(row.conformidad)[1]" :data-conformidad-de="row.numero" @click="verConformidad(row)">{{ estadoConformidad(row.conformidad)[0] }}</el-tag><div><el-link type="primary" class="!text-[11px]" @click="verConformidad(row)">{{ row.da_conformidad && row.conformidad.atrasadas ? 'Dar conformidad' : 'Ver' }}</el-link></div></template>
        </el-table-column>
        <el-table-column v-if="filtro.anulados" label="MOTIVO" min-width="130"><template #default="{ row }"><div class="leading-tight">{{ row.anulado_motivo }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.anulado_nombre }}</div></template></el-table-column>
        <el-table-column label="" :width="pide && !filtro.anulados ? 84 : 52" align="center">
          <template #default="{ row }">
            <div class="flex flex-col items-center gap-0.5">
              <el-link type="primary" class="!text-xs" :data-pdf="row.numero" @click="verPdf(row)">PDF</el-link>
              <el-link v-if="row.modifica" type="primary" class="!text-xs" :data-modificar="row.numero" @click="abrir(row)">Modificar</el-link>
              <el-link v-if="row.anula" type="danger" class="!text-xs" :data-anular="row.numero" @click="anular(row)">Anular</el-link>
            </div>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="(datos?.total || 0) > (datos?.por_pagina || 50)" class="flex justify-end px-4 py-3"><el-pagination :current-page="datos.pagina" :page-size="datos.por_pagina" :total="datos.total" layout="total, prev, pager, next" @current-change="cargar" /></div>
    </section>

    <VerCuadro v-model="cuadroVisible" :pedido="conCuadro" />
    <Conformidad v-model="confVisible" :pedido="conCuadro" :editar="!!conCuadro?.da_conformidad" @guardado="alDarConformidad" />
    <FormPedidoHospedaje v-if="datos" v-model="formVisible" :pedido="elegido" :tipos="datos.tipos" :limite="datos.limite" :max-noches="datos.max_noches" @guardado="cargar(elegido ? datos.pagina : 1), numeroDelMenu()" />
  </div>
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
