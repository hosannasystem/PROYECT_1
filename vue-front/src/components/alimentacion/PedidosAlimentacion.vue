<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Search } from '@element-plus/icons-vue'
import { listarPedidos, anularPedido, pdfPedido } from '@/api/pedidosAlimentacion'
import { fechaCorta } from '@/utils/requerimiento'
import { abrirPdf } from '@/utils/abrirPdf'
import { ESTADO_ROL, estadoConformidad } from '@/utils/rolComidas'
import { useRolesPendientes } from '@/composables/useRolesPendientes'
import { useAuthStore } from '@/stores/AuthStore'
import FormPedidoAlimentacion from './FormPedidoAlimentacion.vue'
import VerRol from './VerRol.vue'
import Conformidad from './Conformidad.vue'

/** «Pedidos de alimentación»: los platos que se piden al proveedor para el personal de cada obra. */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'

const COMIDAS = { desayuno: 'DESAYUNO', almuerzo: 'ALMUERZO', cena: 'CENA' }
const datos = ref(null)
const cargando = ref(true)
const sinFiltros = () => ({ buscar: '', proyecto_id: null, fechas: null, rol: null, sin_conformidad: false, anulados: false })
const filtro = ref(sinFiltros())
const hayFiltros = computed(() => !!(filtro.value.buscar || filtro.value.proyecto_id || filtro.value.fechas || filtro.value.rol || filtro.value.sin_conformidad))
const pide = computed(() => props.quien === 'empleado' && !!datos.value?.pide)
const primerError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro

let pedido = 0
let espera = null
async function cargar(pagina = 1) {
  clearTimeout(espera)
  const n = ++pedido
  cargando.value = true
  const { buscar, proyecto_id, fechas, rol, sin_conformidad, anulados } = filtro.value
  try {
    const r = await listarPedidos(props.quien, { buscar: buscar || undefined, proyecto_id: proyecto_id || undefined, desde: fechas?.[0], hasta: fechas?.[1], rol: rol || undefined, sin_conformidad: sin_conformidad ? 1 : undefined, anulados: anulados ? 1 : undefined, pagina })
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
const conRol = ref(null)
const rolVisible = ref(false)
function verRol(row) {
  conRol.value = row
  rolVisible.value = true
}
const confVisible = ref(false)
function verConformidad(row) {
  conRol.value = row
  confVisible.value = true
}
const authStore = useAuthStore()
const { refrescar: refrescarRoles } = useRolesPendientes()
function alDecidir() {
  cargar(datos.value.pagina)
  if (props.quien === 'staff') refrescarRoles()
  else authStore.fetchUser().catch(() => {}) // el número del menú
}
async function verPdf(row) {
  try {
    await abrirPdf(() => pdfPedido(props.quien, row.id), `pedido-alimentacion-${row.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF. Inténtalo otra vez.')
  }
}

onMounted(() => {
  cargar()
  if (props.quien === 'empleado') authStore.fetchUser().catch(() => {}) // el número del menú
})
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Pedidos de alimentación</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Los desayunos, almuerzos y cenas para todo el personal de la obra. Los pide la persona que designó el gerente.</p>
      </div>
      <el-button v-if="pide" type="primary" :icon="Plus" data-nuevo @click="abrir(null)">Nuevo pedido</el-button>
    </div>

    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-input v-model="filtro.buscar" clearable :prefix-icon="Search" placeholder="Buscar número, proveedor, área o persona" class="!w-96 max-w-full" data-buscar @input="buscar" />
      <el-select v-if="(datos?.proyectos.length || 0) > 1" v-model="filtro.proyecto_id" clearable placeholder="Todas las obras" class="!w-52" data-filtro="proyecto" @change="cargar()"><el-option v-for="p in datos.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" /></el-select>
      <div><el-date-picker v-model="filtro.fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" start-placeholder="Desde" end-placeholder="Hasta" class="!w-64" @change="cargar()" /></div>
      <el-select v-model="filtro.rol" clearable placeholder="Todos los roles" class="!w-40" data-filtro="rol" @change="cargar()"><el-option v-for="(x, k) in ESTADO_ROL" :key="k" :value="k" :label="x[0]" /></el-select>
      <el-checkbox v-model="filtro.sin_conformidad" data-sin-conformidad @change="cargar()">Falta conformidad</el-checkbox>
      <el-checkbox v-model="filtro.anulados" data-anulados @change="cargar()">Ver anulados</el-checkbox>
      <el-button v-if="hayFiltros" link type="primary" @click="limpiar">Quitar filtros</el-button>
      <span v-if="datos" class="text-sm text-gray-500" data-cantidad>{{ datos.total }} {{ datos.total === 1 ? 'pedido' : 'pedidos' }}</span>
    </div>

    <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="datos?.data || []" row-key="id" class="tabla-excel" size="small" border
        :empty-text="cargando ? ' ' : hayFiltros ? 'Ningún pedido con esa búsqueda.' : filtro.anulados ? 'No hay pedidos anulados.' : 'Todavía no hay pedidos de alimentación.'" data-tabla>
        <el-table-column type="expand" width="36">
          <template #default="{ row }">
            <div class="px-4 py-2" :data-detalle="row.numero">
              <table class="detalle text-xs">
                <thead><tr><th>FECHA</th><th v-for="(t, c) in COMIDAS" :key="c">{{ t }}</th></tr></thead>
                <tbody><tr v-for="d in row.dias" :key="d.fecha"><td>{{ fechaCorta(d.fecha) }}</td><td v-for="(t, c) in COMIDAS" :key="c" class="text-center">{{ d[c] || '—' }}</td></tr></tbody>
              </table>
              <div v-for="(t, c) in COMIDAS" v-show="row.observaciones[c]" :key="c" class="mt-1 text-xs"><b>{{ t }}:</b> {{ row.observaciones[c] }}</div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="N.º Y OBRA" width="88"><template #default="{ row }"><b>{{ row.numero }}</b><div class="text-[11px] leading-tight text-gray-500" :title="row.proyecto_nombre">{{ row.proyecto }}</div></template></el-table-column>
        <el-table-column label="SOLICITADO POR" min-width="130"><template #default="{ row }"><div class="leading-tight">{{ row.solicitante }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.area }}</div></template></el-table-column>
        <el-table-column label="PROVEEDOR" min-width="130"><template #default="{ row }"><div class="leading-tight">{{ row.proveedor }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.ruc }}</div></template></el-table-column>
        <el-table-column label="PERIODO" width="104"><template #default="{ row }"><div class="leading-tight">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</div><div class="text-[11px] leading-tight text-gray-500">Semana {{ row.semana }} de {{ row.mes.toLowerCase() }}</div></template></el-table-column>
        <el-table-column label="PLATOS PEDIDOS" width="112"><template #default="{ row }"><div v-for="(t, c) in COMIDAS" v-show="row.totales[c]" :key="c" class="flex justify-between text-[11px] leading-tight"><span>{{ t[0] + t.slice(1).toLowerCase() }}</span><b>{{ row.totales[c] }}</b></div></template></el-table-column>
        <el-table-column v-if="!filtro.anulados" label="ROL DE ALIMENTACIÓN" width="112" align="center">
          <template #default="{ row }"><el-tag size="small" class="cursor-pointer" :type="ESTADO_ROL[row.rol.estado][2]" :data-rol-de="row.numero" @click="verRol(row)">{{ ESTADO_ROL[row.rol.estado][0] }}</el-tag><div><el-link type="primary" class="!text-[11px]" @click="verRol(row)">{{ row.rol.decide && row.rol.estado === 'enviado' ? 'Revisar' : 'Ver rol' }}</el-link></div></template>
        </el-table-column>
        <el-table-column v-if="!filtro.anulados" label="CONFORMIDAD" width="118" align="center">
          <template #default="{ row }"><el-tag size="small" class="cursor-pointer" :type="estadoConformidad(row.conformidad)[1]" :data-conformidad-de="row.numero" @click="verConformidad(row)">{{ estadoConformidad(row.conformidad)[0] }}</el-tag><div><el-link type="primary" class="!text-[11px]" @click="verConformidad(row)">{{ row.da_conformidad && row.conformidad.dadas < row.conformidad.total ? 'Dar conformidad' : 'Ver' }}</el-link></div></template>
        </el-table-column>
        <el-table-column v-if="filtro.anulados" label="MOTIVO" min-width="130"><template #default="{ row }"><div class="leading-tight">{{ row.anulado_motivo }}</div><div class="text-[11px] leading-tight text-gray-500">{{ row.anulado_nombre }}</div></template></el-table-column>
        <el-table-column label="" :width="pide && !filtro.anulados ? 158 : 52" align="center">
          <template #default="{ row }">
            <div class="flex justify-center gap-2">
              <el-link type="primary" class="!text-xs" :data-pdf="row.numero" @click="verPdf(row)">PDF</el-link>
              <el-link v-if="row.modifica" type="primary" class="!text-xs" :data-modificar="row.numero" @click="abrir(row)">Modificar</el-link>
              <el-link v-if="row.anula" type="danger" class="!text-xs" :data-anular="row.numero" @click="anular(row)">Anular</el-link>
            </div>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="(datos?.total || 0) > (datos?.por_pagina || 50)" class="flex justify-end px-4 py-3"><el-pagination :current-page="datos.pagina" :page-size="datos.por_pagina" :total="datos.total" layout="total, prev, pager, next" @current-change="cargar" /></div>
    </section>

    <VerRol v-model="rolVisible" :quien="quien" :pedido="conRol" @decidido="alDecidir" />
    <Conformidad v-model="confVisible" :pedido="conRol" :editar="!!conRol?.da_conformidad" @guardado="alDecidir" />
    <FormPedidoAlimentacion v-if="datos" v-model="formVisible" :pedido="elegido" :hoy="datos.hoy" :limite="datos.limite" :max-dias="datos.max_dias" @guardado="cargar(elegido ? datos.pagina : 1)" />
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
.detalle { border-collapse: collapse; }
.detalle th, .detalle td { border: 1px solid #cbd5e1; padding: 2px 12px; }
.detalle th { background: #e8edf5; color: #002060; }
</style>
