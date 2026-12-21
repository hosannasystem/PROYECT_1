<script setup>
import { ref, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { View, Check, CircleClose } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { bandejaAutorizar, verParaAutorizar, autorizarVale, rechazarVale } from '@/api/valesSalida'
import { fechaCorta } from '@/utils/requerimiento'
import { ESTADO_TIPO, cantidadTexto } from '@/utils/vale'

/**
 * «Autorizar vales»: el área que el administrador eligió en «Flujo de
 * vales» revisa los vales de salida de su obra antes de que vayan al
 * almacén. Autoriza, o rechaza con un motivo (el área lo verá).
 */
const vista = ref('pendientes')
const filas = ref([])
const pendientes = ref(0)
const cargando = ref(false)
const abierto = ref(null)
const trabajando = ref(false)

async function cargar() {
  cargando.value = true
  try {
    const r = await bandejaAutorizar(vista.value)
    filas.value = r.data
    pendientes.value = r.pendientes
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}
watch(vista, cargar)

async function ver(f) {
  try {
    abierto.value = (await verParaAutorizar(f.id)).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el vale.')
  }
}

async function autorizar() {
  try {
    await ElMessageBox.confirm(`¿Autorizar el vale ${abierto.value.numero}? Pasará al almacén para que lo entregue.`, 'Autorizar vale', { confirmButtonText: 'Autorizar', cancelButtonText: 'Volver', type: 'success' })
  } catch {
    return
  }
  await decidir(() => autorizarVale(abierto.value.id))
}

async function rechazar() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Rechazar el vale ${abierto.value.numero}? Escribe el motivo (el área lo verá).`, 'Rechazar vale', {
      confirmButtonText: 'Rechazar', cancelButtonText: 'Volver', inputValidator: (v) => !!v?.trim() || 'Escribe el motivo.',
    }))
  } catch {
    return
  }
  await decidir(() => rechazarVale(abierto.value.id, motivo))
}

async function decidir(accion) {
  trabajando.value = true
  try {
    const r = await accion()
    ElMessage.success(r.message)
    abierto.value = null
    cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.vale?.[0] || e?.response?.data?.errors?.motivo?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
    cargar()
  } finally {
    trabajando.value = false
  }
}

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="flex flex-wrap items-center gap-3 mb-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Autorizar vales</h2>
        <p class="text-sm text-gray-500">Vales de salida de tu obra que esperan tu autorización antes de ir al almacén.</p>
      </div>
      <div class="flex-1" />
      <el-radio-group v-model="vista" size="small">
        <el-radio-button value="pendientes" data-vista="pendientes">Por autorizar ({{ pendientes }})</el-radio-button>
        <el-radio-button value="todos" data-vista="todos">Todos</el-radio-button>
      </el-radio-group>
    </div>

    <el-table v-loading="cargando" :data="filas" border stripe size="small" :empty-text="vista === 'pendientes' ? 'No hay vales por autorizar.' : 'Todavía no hay vales.'" data-tabla="autorizar">
      <el-table-column label="Número" width="110">
        <template #default="{ row }">
          <strong>{{ row.numero }}</strong>
          <div v-if="row.tipo === 'retornable'"><el-tag size="small" type="warning" effect="plain">Retornable</el-tag></div>
        </template>
      </el-table-column>
      <el-table-column label="Solicitado" width="100">
        <template #default="{ row }">{{ fechaCorta(row.solicitado_en) }}</template>
      </el-table-column>
      <el-table-column label="Área · obra" min-width="150">
        <template #default="{ row }">{{ row.area }} · {{ row.proyecto }}</template>
      </el-table-column>
      <el-table-column label="Solicitante" min-width="170">
        <template #default="{ row }">
          {{ row.solicitante_nombre }}
          <div v-if="row.digitado_por_nombre" class="text-xs text-gray-500">Digitado por: {{ row.digitado_por_nombre }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Ítems" prop="items_count" width="70" align="center" />
      <el-table-column label="Estado" min-width="170">
        <template #default="{ row }">
          <el-tag :type="ESTADO_TIPO[row.estado]" size="small">{{ row.estado_texto }}</el-tag>
          <div v-if="row.autorizado_nombre" class="text-xs text-gray-500">Autorizó: {{ row.autorizado_nombre }}</div>
          <div v-if="row.rechazado_nombre" class="text-xs text-gray-500">Rechazó: {{ row.rechazado_nombre }}</div>
        </template>
      </el-table-column>
      <el-table-column label="" width="110" align="center">
        <template #default="{ row }">
          <el-button size="small" :type="row.estado === 'por_autorizar' ? 'primary' : 'default'" :icon="View" :data-revisar="row.numero" @click="ver(row)">{{ row.estado === 'por_autorizar' ? 'Revisar' : 'Ver' }}</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-dialog :model-value="!!abierto" :title="abierto ? `Vale de salida N.° ${abierto.numero}` : ''" width="980px" data-dialogo="vale" @close="abierto = null">
      <template v-if="abierto">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 text-sm mb-3">
          <div><span class="text-gray-500">Área:</span> {{ abierto.area }}</div>
          <div><span class="text-gray-500">Obra:</span> {{ abierto.proyecto.codigo }}</div>
          <div><span class="text-gray-500">Almacén:</span> {{ abierto.almacen.codigo }}</div>
          <div><el-tag :type="ESTADO_TIPO[abierto.estado]" size="small" data-estado-abierto>{{ abierto.estado_texto }}</el-tag></div>
          <div><span class="text-gray-500">Solicitante:</span> {{ abierto.solicitante_nombre }}</div>
          <div v-if="abierto.digitado_por_nombre"><span class="text-gray-500">Digitado por:</span> {{ abierto.digitado_por_nombre }}</div>
          <div><span class="text-gray-500">Solicitado:</span> {{ fechaCorta(abierto.solicitado_en) }}</div>
          <div v-if="abierto.tipo === 'retornable'" data-retornable><el-tag size="small" type="warning">Retornable</el-tag> <span class="text-gray-500">devolver el</span> <strong>{{ fechaCorta(abierto.fecha_devolucion) }}</strong></div>
          <div class="md:col-span-4" v-if="abierto.observaciones"><span class="text-gray-500">Observaciones:</span> {{ abierto.observaciones }}</div>
        </div>
        <el-alert v-if="abierto.estado === 'rechazado'" type="error" show-icon :closable="false" class="mb-2" :title="`Rechazado por ${abierto.rechazado_nombre}: ${abierto.motivo_rechazo}`" />
        <el-alert v-if="abierto.autorizado_nombre" type="success" show-icon :closable="false" class="mb-2" :title="`Autorizado por ${abierto.autorizado_nombre}.`" />
        <el-table :data="abierto.items" border size="small" data-tabla="items-autorizar">
          <el-table-column label="Ítem" prop="item" width="55" align="center" />
          <el-table-column label="Material" min-width="220">
            <template #default="{ row }">
              <div>{{ row.descripcion }}</div>
              <div class="text-xs text-gray-500"><span v-if="row.codigo">{{ row.codigo }} · </span><span v-if="row.codigo_inventario">Cód. inv. {{ row.codigo_inventario }} · </span>Ubic. {{ row.ubicacion || '—' }}</div>
            </template>
          </el-table-column>
          <el-table-column label="U.M." prop="unidad" width="60" />
          <el-table-column label="Requerimiento" min-width="150">
            <template #default="{ row }">{{ row.requerimiento || 'Inventario inicial' }}</template>
          </el-table-column>
          <el-table-column label="Partida" min-width="190">
            <template #default="{ row }">
              <span v-if="row.partida_item">{{ row.centro_costo ? row.centro_costo + ' · ' : '' }}{{ row.partida_item }} {{ row.partida_descripcion }}</span>
              <span v-else class="text-gray-400">—</span>
            </template>
          </el-table-column>
          <el-table-column v-if="abierto.tipo === 'retornable'" label="Responsables" min-width="170">
            <template #default="{ row }">
              <div v-for="r in row.responsables" :key="r.id" class="text-xs"><strong>{{ r.codigo }}</strong> {{ r.nombre }}: {{ cantidadTexto(r.cantidad) }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Pide" width="75" align="right">
            <template #default="{ row }"><strong>{{ cantidadTexto(row.cantidad) }}</strong></template>
          </el-table-column>
          <el-table-column label="En stock" width="80" align="right">
            <template #default="{ row }">{{ cantidadTexto(row.stock) }}</template>
          </el-table-column>
        </el-table>
      </template>
      <template #footer>
        <el-button @click="abierto = null">Cerrar</el-button>
        <template v-if="abierto?.puede?.autorizar">
          <el-button type="danger" plain :icon="CircleClose" :loading="trabajando" data-boton="rechazar" @click="rechazar">Rechazar</el-button>
          <el-button type="success" :icon="Check" :loading="trabajando" data-boton="autorizar" @click="autorizar">Autorizar</el-button>
        </template>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>
