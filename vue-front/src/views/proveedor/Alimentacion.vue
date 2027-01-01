<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import CuadroRol from '@/components/alimentacion/CuadroRol.vue'
import Conformidad from '@/components/alimentacion/Conformidad.vue'
import { listarAlimentacionProveedor, guardarRol, pdfAlimentacionProveedor } from '@/api/pedidosAlimentacion'
import { misValorizacionesAlimentacion } from '@/api/valorizacionAlimentacion'
import MisValorizaciones from '@/components/alimentacion/MisValorizaciones.vue'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { ESTADO_ROL, estadoConformidad } from '@/utils/rolComidas'

/** «Pedidos de alimentación» del proveedor: ve cuántos platos le piden, escribe el rol de alimentación y lo envía para aprobación. */
const COMIDAS = { desayuno: 'DESAYUNO', almuerzo: 'ALMUERZO', cena: 'CENA' }
const vista = ref('todos')
const datos = ref(null)
const cargando = ref(true)

let ultimo = 0
async function cargar(pagina = 1) {
  const n = ++ultimo
  cargando.value = true
  try {
    const r = await listarAlimentacionProveedor({ vista: vista.value, pagina })
    if (n === ultimo) datos.value = r
  } catch (e) {
    if (n === ultimo) ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    if (n === ultimo) cargando.value = false
  }
}

const visible = ref(false)
const abierto = ref(null)
const platos = ref([])
const guardando = ref(null) // 'guardar' | 'enviar'
const faltan = computed(() => platos.value.reduce((s, d) => s + Object.keys(COMIDAS).filter((c) => d[c] !== null && !d[c].trim()).length, 0))
const cambio = computed(() => !!abierto.value && JSON.stringify(platos.value) !== JSON.stringify(abierto.value.rol.platos))
function abrir(p) {
  abierto.value = p
  platos.value = p.rol.platos.map((d) => ({ ...d }))
  visible.value = true
}
async function guardar(enviar) {
  guardando.value = enviar ? 'enviar' : 'guardar'
  try {
    ElMessage.success((await guardarRol(abierto.value.id, platos.value, enviar)).message)
    visible.value = false
    await cargar(datos.value.pagina)
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = null
  }
}
async function cerrar(listo) {
  if (abierto.value?.escribe && cambio.value) {
    try {
      await ElMessageBox.confirm('Lo que escribiste no se guardó.', '¿Salir sin guardar?', { confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Seguir escribiendo', type: 'warning' })
    } catch { return }
  }
  listo()
}
const confVisible = ref(false)
const conConformidad = ref(null)
function verConformidad(p) {
  conConformidad.value = p
  confVisible.value = true
}
async function verPdf(p) {
  try {
    await abrirPdf(() => pdfAlimentacionProveedor(p.id), `pedido-alimentacion-${p.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF. Inténtalo otra vez.')
  }
}
const valorizaciones = ref({ data: [], por_responder: 0 })
const cargandoVal = ref(false)
async function cargarValorizaciones() {
  cargandoVal.value = true
  try {
    valorizaciones.value = await misValorizacionesAlimentacion()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las valorizaciones.')
  } finally {
    cargandoVal.value = false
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
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Pedidos de alimentación</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Los platos que te piden para cada obra. Escribe qué darás cada día y envíalo para aprobación. En «Valorizaciones» revisas lo que te pagarán cada mes.</p>
    </div>

    <el-radio-group v-model="vista" size="small" class="mb-3" @change="vista === 'valorizaciones' ? cargarValorizaciones() : cargar()">
      <el-radio-button value="todos">Todos ({{ datos?.resumen.todos ?? 0 }})</el-radio-button>
      <el-radio-button value="por_llenar" data-por-llenar>Por escribir ({{ datos?.resumen.por_llenar ?? 0 }})</el-radio-button>
      <el-radio-button value="valorizaciones" data-valorizaciones>Valorizaciones ({{ valorizaciones.por_responder }} por responder)</el-radio-button>
    </el-radio-group>

    <MisValorizaciones v-if="vista === 'valorizaciones'" :filas="valorizaciones.data" :cargando="cargandoVal" @respondida="cargarValorizaciones" />
    <section v-else v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="datos?.data || []" row-key="id" class="tabla-excel" size="small" border :empty-text="cargando ? ' ' : vista === 'por_llenar' ? 'No tienes roles por escribir.' : 'Aún no tienes pedidos de alimentación.'" data-tabla>
        <el-table-column label="N.º" width="88"><template #default="{ row }"><b>{{ row.numero }}</b></template></el-table-column>
        <el-table-column label="OBRA" min-width="140" prop="obra" />
        <el-table-column label="PERIODO" width="104"><template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}<div class="text-[11px] leading-tight text-gray-500">Semana {{ row.semana }} de {{ row.mes.toLowerCase() }}</div></template></el-table-column>
        <el-table-column v-for="(t, c) in COMIDAS" :key="c" :label="t" width="82" align="center"><template #default="{ row }">{{ row.totales[c] || '—' }}</template></el-table-column>
        <el-table-column label="ROL DE ALIMENTACIÓN" min-width="150">
          <template #default="{ row }">
            <el-tag v-if="row.anulado_motivo" size="small" type="info">Pedido anulado</el-tag>
            <el-tag v-else size="small" :type="ESTADO_ROL[row.rol.estado][2]" :data-estado="row.numero">{{ ESTADO_ROL[row.rol.estado][1] }}</el-tag>
            <div v-if="row.anulado_motivo || row.rol.motivo" class="mt-0.5 text-xs leading-tight text-gray-500">{{ row.anulado_motivo || row.rol.motivo }}</div>
          </template>
        </el-table-column>
        <el-table-column label="CONFORMIDAD" width="118" align="center">
          <template #default="{ row }"><template v-if="!row.anulado_motivo"><el-tag size="small" :type="estadoConformidad(row.conformidad)[1]">{{ estadoConformidad(row.conformidad)[0] }}</el-tag><div v-if="row.conformidad.dadas"><el-link type="primary" class="!text-[11px]" :data-ver-conformidad="row.numero" @click="verConformidad(row)">Ver</el-link></div></template><span v-else>—</span></template>
        </el-table-column>
        <el-table-column label="" width="180" align="center">
          <template #default="{ row }">
            <el-button size="small" type="primary" :plain="!row.escribe" :data-abrir="row.numero" @click="abrir(row)">{{ !row.escribe ? 'Ver rol' : row.rol.estado === 'observado' ? 'Corregir' : 'Escribir rol' }}</el-button>
            <el-button size="small" :data-pdf="row.numero" @click="verPdf(row)">PDF</el-button>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="(datos?.total || 0) > (datos?.por_pagina || 30)" class="flex justify-end px-4 py-3"><el-pagination :current-page="datos.pagina" :page-size="datos.por_pagina" :total="datos.total" layout="total, prev, pager, next" @current-change="cargar" /></div>
    </section>

    <Conformidad v-model="confVisible" :pedido="conConformidad" />
    <el-dialog v-model="visible" :title="abierto ? `Rol de alimentación · pedido ${abierto.numero}` : ''" width="min(900px, 96vw)" top="5vh" :close-on-click-modal="false" :before-close="cerrar">
      <template v-if="abierto">
        <p class="mb-2 text-sm">{{ abierto.obra }}</p>
        <el-alert v-if="abierto.rol.estado === 'observado'" class="mb-3" type="error" show-icon :closable="false" :title="`Te lo observaron: ${abierto.rol.motivo}`" data-motivo />
        <p v-if="abierto.rol.estado === 'aprobado'" class="mb-2 text-sm text-green-700">Aprobado por {{ abierto.rol.revisado_nombre }}, {{ fechaHora(abierto.rol.revisado_en).texto }}.</p>
        <div v-for="(t, c) in COMIDAS" v-show="abierto.observaciones[c]" :key="c" class="mb-1 text-sm"><b>Te piden en {{ t.toLowerCase() }}:</b> {{ abierto.observaciones[c] }}</div>
        <CuadroRol :platos="platos" :dias="abierto.dias" :editar="abierto.escribe" :pedido="abierto" />
      </template>
      <template #footer>
        <span v-if="abierto?.escribe && faltan" class="mr-3 text-sm text-amber-600" data-faltan>{{ faltan === 1 ? 'Falta escribir 1 comida' : `Falta escribir ${faltan} comidas` }}</span>
        <el-button @click="cerrar(() => (visible = false))">Cerrar</el-button>
        <template v-if="abierto?.escribe">
          <el-button :loading="guardando === 'guardar'" :disabled="!!guardando" data-guardar @click="guardar(false)">Guardar sin enviar</el-button>
          <el-button type="primary" :loading="guardando === 'enviar'" :disabled="!!faltan || !!guardando" data-enviar @click="guardar(true)">Enviar para aprobación</el-button>
        </template>
      </template>
    </el-dialog>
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
