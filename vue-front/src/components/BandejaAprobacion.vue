<script setup>
import { ref, watch, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { View, Check, Close, Document } from '@element-plus/icons-vue'
import VerRequerimiento from '@/components/VerRequerimiento.vue'
import { listarPorAprobar, verPorAprobar, aprobarRequerimiento, rechazarRequerimiento } from '@/api/porAprobar'
import { usePorAprobar } from '@/composables/usePorAprobar'
import { pdfRequerimiento } from '@/api/requerimientos'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora, ESTADO_TIPO, ESTADO_TEXTO, ESTADO_CLASE } from '@/utils/requerimiento'

/**
 * Bandeja «Por aprobar» (gerente o empleado). Pestaña «Pendientes»: los
 * requerimientos cuyo nivel actual le toca decidir. «Ya decididos»: los
 * que aprobó o rechazó. Se abren con el formato y se aprueban o rechazan
 * (con motivo).
 */
const props = defineProps({ actor: { type: String, required: true } })
const { refrescar } = usePorAprobar()

const vista = ref('pendientes')
const filas = ref([])
const total = ref(0)
const pagina = ref(1)
const porPagina = ref(20)
const cargando = ref(false)
const abierto = ref(null)
const viendo = ref(false)
const decidiendo = ref(false)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarPorAprobar(props.actor, { vista: vista.value, page: pagina.value, por_pagina: porPagina.value })
    filas.value = r.data
    total.value = r.total
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la bandeja.')
  } finally {
    cargando.value = false
  }
}
watch([vista, porPagina], () => {
  pagina.value = 1
  cargar()
})

async function ver(id) {
  try {
    abierto.value = (await verPorAprobar(props.actor, id)).data
    viendo.value = true
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el requerimiento.')
  }
}

async function despues(r, texto) {
  abierto.value = r.data
  ElMessage.success(texto)
  await Promise.all([cargar(), refrescar(props.actor)])
}

async function aprobar() {
  const ultimo = !(abierto.value.aprobaciones || []).some((a) => a.nivel > abierto.value.nivel_actual)
  try {
    await ElMessageBox.confirm(
      `¿Aprobar el requerimiento ${abierto.value.numero}?${ultimo ? ' Quedará aprobado y pasará a Logística.' : ' Pasará al siguiente nivel de aprobación.'}`,
      'Aprobar',
      { confirmButtonText: 'Aprobar', cancelButtonText: 'Volver', type: 'success' }
    )
  } catch {
    return
  }
  decidiendo.value = true
  try {
    await despues(await aprobarRequerimiento(props.actor, abierto.value.id), `Requerimiento ${abierto.value.numero} aprobado.`)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo aprobar.')
    cargar()
  } finally {
    decidiendo.value = false
  }
}

async function rechazar() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Rechazar el requerimiento ${abierto.value.numero}? Escribe el motivo: el solicitante lo verá.`, 'Rechazar', {
      confirmButtonText: 'Rechazar',
      cancelButtonText: 'Volver',
      inputPattern: /\S/,
      inputErrorMessage: 'Escribe el motivo.',
      type: 'warning',
    }))
  } catch {
    return
  }
  decidiendo.value = true
  try {
    await despues(await rechazarRequerimiento(props.actor, abierto.value.id, motivo), `Requerimiento ${abierto.value.numero} rechazado.`)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.motivo?.[0] || e?.response?.data?.message || 'No se pudo rechazar.')
    cargar()
  } finally {
    decidiendo.value = false
  }
}

async function pdf() {
  try {
    await abrirPdf(() => pdfRequerimiento(props.actor === 'staff' ? 'aprobar-staff' : 'aprobar-empleado', abierto.value.id), `requerimiento-${abierto.value.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  }
}

/** «Nivel 1 de 2 · Residente de obra» */
function nivelTexto(r) {
  const niveles = r.aprobaciones || []
  const actual = niveles.find((a) => a.nivel === r.nivel_actual)
  return actual ? `Nivel ${actual.nivel} de ${niveles.length} · ${actual.area?.nombre}` : ''
}

onMounted(() => {
  cargar()
  refrescar(props.actor)
})
</script>

<template>
  <div>
    <el-radio-group v-model="vista" class="mb-3">
      <el-radio-button value="pendientes">Pendientes</el-radio-button>
      <el-radio-button value="decididos">Ya decididos</el-radio-button>
    </el-radio-group>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="filas"
        v-loading="cargando"
        border
        class="tabla-excel"
        :empty-text="vista === 'pendientes' ? 'No tienes requerimientos por aprobar.' : 'Todavía no decidiste ningún requerimiento.'"
        @row-dblclick="(r) => ver(r.id)"
      >
        <el-table-column label="Número" width="150">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span></template>
        </el-table-column>
        <el-table-column label="Fecha" width="105"><template #default="{ row }">{{ fechaCorta(row.fecha) }}</template></el-table-column>
        <el-table-column label="Solicitante" prop="solicitante_nombre" min-width="170" />
        <el-table-column label="Área" prop="area_nombre" min-width="140" />
        <el-table-column label="Proyecto" width="120">
          <template #default="{ row }">{{ row.proyecto ? row.proyecto.codigo : 'CORPORATIVO' }}</template>
        </el-table-column>
        <el-table-column label="Tipo" width="120"><template #default="{ row }">{{ row.tipo_requerimiento?.nombre }}</template></el-table-column>
        <el-table-column label="Ítems" prop="items_count" width="70" align="center" />
        <el-table-column :label="vista === 'pendientes' ? 'Te toca' : 'Estado'" min-width="200">
          <template #default="{ row }">
            <span v-if="vista === 'pendientes'" class="text-sm">{{ nivelTexto(row) }}</span>
            <el-tag v-else :type="ESTADO_TIPO[row.estado]" :class="ESTADO_CLASE[row.estado]" size="small">{{ ESTADO_TEXTO[row.estado] }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Enviado" width="195">
          <template #default="{ row }">{{ fechaHora(row.created_at).texto }}</template>
        </el-table-column>
        <el-table-column width="60" align="center">
          <template #default="{ row }">
            <el-tooltip content="Ver" placement="left"><el-button :icon="View" circle size="small" @click="ver(row.id)" /></el-tooltip>
          </template>
        </el-table-column>
      </el-table>
    </div>
    <div class="mt-3 flex items-center gap-3">
      <span class="text-sm text-gray-500">Total {{ total }}</span>
      <el-pagination v-model:current-page="pagina" v-model:page-size="porPagina" :page-sizes="[20, 50, 100]" :total="total" layout="sizes, prev, pager, next" background @current-change="cargar" />
    </div>

    <el-dialog v-model="viendo" width="1000px" top="4vh" :title="abierto ? `Requerimiento ${abierto.numero}` : ''">
      <el-alert
        v-if="abierto?.puedo_decidir && abierto?.decido_en_reemplazo"
        type="info"
        :closable="false"
        show-icon
        class="mb-3"
        title="Apruebas en reemplazo: en el requerimiento quedará «en reemplazo de» el área de este nivel."
      />
      <VerRequerimiento v-if="abierto" :req="abierto" />
      <template #footer>
        <el-button :icon="Document" @click="pdf">PDF</el-button>
        <template v-if="abierto?.puedo_decidir">
          <el-button type="danger" plain :icon="Close" :loading="decidiendo" @click="rechazar">Rechazar</el-button>
          <el-button type="success" :icon="Check" :loading="decidiendo" @click="aprobar">Aprobar</el-button>
        </template>
        <el-button @click="viendo = false">Cerrar</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
</style>
