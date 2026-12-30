<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import DecidirFuera from '@/components/presupuesto/DecidirFuera.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { listarFuera } from '@/api/fueraPresupuesto'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/**
 * «Fuera de presupuesto» (administrador corporativo): lo que se compra para una
 * obra sin estar en su presupuesto. Aquí decide si sale de la utilidad, del
 * saldo de una partida o de un gasto general. Mientras tanto su orden espera.
 */
const authStore = useAuthStore()
const datos = ref({ pendientes: [], decididas: [] })
const cargando = ref(true)
const vista = ref('pendientes')
const tabla = ref(null)
const marcados = ref([])
const deciden = ref([]) // las compras que se están decidiendo
const decidiendo = ref(false)
const filas = computed(() => datos.value[vista.value])
const variasObras = computed(() => new Set(marcados.value.map((f) => f.presupuesto_id)).size > 1)
const dinero = (f) => `${simboloMoneda(f.moneda)} ${numeroS10(f.monto)}`

async function cargar() {
  cargando.value = true
  try {
    datos.value = await listarFuera()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)
watch(vista, () => (marcados.value = []))
function decidir(lista) {
  deciden.value = lista
  decidiendo.value = true
}
function decidido(r) {
  datos.value = r
  marcados.value = []
  tabla.value?.clearSelection()
  authStore.fetchUser().catch(() => {}) // el número del menú
}
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Fuera de presupuesto</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Compras que no están en ninguna partida ni gasto general. Decide de dónde sale el dinero: mientras tanto, su orden no se puede aprobar.</p>
    </div>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-radio-group v-model="vista" data-vista-fuera>
        <el-radio-button value="pendientes">Por decidir ({{ datos.pendientes.length }})</el-radio-button>
        <el-radio-button value="decididas">Decididas ({{ datos.decididas.length }})</el-radio-button>
      </el-radio-group>
      <template v-if="vista === 'pendientes' && marcados.length">
        <el-button type="primary" :disabled="variasObras" data-decidir-marcadas @click="decidir(marcados)">Decidir las marcadas ({{ marcados.length }})</el-button>
        <span v-if="variasObras" class="text-sm text-amber-700 dark:text-amber-400">Marca solo las de una misma obra.</span>
      </template>
    </div>
    <el-table ref="tabla" :key="vista" v-loading="cargando" :data="filas" row-key="id" border size="small" :empty-text="cargando ? 'Cargando…' : vista === 'pendientes' ? 'No hay compras por decidir' : 'Todavía no hay compras decididas'" data-tabla-fuera @selection-change="(s) => (marcados = s)">
      <el-table-column v-if="vista === 'pendientes'" type="selection" width="42" />
      <el-table-column label="Obra" width="90"><template #default="{ row }"><span :title="row.proyecto_nombre">{{ row.proyecto }}</span></template></el-table-column>
      <el-table-column label="Requerimiento" width="160"><template #default="{ row }">{{ row.requerimiento }}<div class="text-gray-500">{{ fechaCorta(row.fecha) }} · {{ row.area }}</div></template></el-table-column>
      <el-table-column label="Qué se compra" min-width="210">
        <template #default="{ row }">{{ numeroS10(row.cantidad, 4) }} {{ row.unidad }} · <b>{{ row.descripcion }}</b><div class="text-gray-500">{{ row.centro ? `Centro ${row.centro}` : 'Se pidió sin decir a qué se carga' }}</div></template>
      </el-table-column>
      <el-table-column label="Orden" min-width="180">
        <template #default="{ row }">
          <div v-for="o in row.ordenes" :key="o.numero">{{ o.numero }} · {{ o.estado_texto }}<div class="text-gray-500">{{ o.proveedor }}</div></div>
          <el-tag v-if="row.detenida" size="small" type="warning" data-detenida>Espera tu decisión</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="Monto sin IGV" width="125" align="right"><template #default="{ row }"><b v-if="row.monto !== null">{{ dinero(row) }}</b><span v-else class="text-red-600">Falta tipo de cambio</span></template></el-table-column>
      <el-table-column v-if="vista === 'decididas'" label="Sale de" min-width="220">
        <template #default="{ row }"><b>{{ row.decision.texto }}</b><div v-if="row.decision.nota" class="text-gray-500">{{ row.decision.nota }}</div><div v-if="row.decision.por_centro" class="text-gray-500" data-por-centro>Por lo decidido en su centro</div><div class="text-gray-500">{{ row.decision.nombre }} · {{ fechaHora(row.decision.en).texto }}</div></template>
      </el-table-column>
      <el-table-column width="110" align="center"><template #default="{ row }"><el-button size="small" :type="row.decision ? '' : 'primary'" plain :data-decidir="row.descripcion" @click="decidir([row])">{{ row.decision ? 'Cambiar' : 'Decidir' }}</el-button></template></el-table-column>
    </el-table>
    <DecidirFuera v-model="decidiendo" :compras="deciden" @guardado="decidido" />
  </EmpleadoLayout>
</template>
