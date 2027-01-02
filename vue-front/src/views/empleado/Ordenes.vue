<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { listarOrdenes, porGenerarOrdenes, enviarOrdenAprobacion } from '@/api/ordenes'
import { fechaCorta } from '@/utils/requerimiento'
import { ESTADO_TIPO, ESTADO_TEXTO, APROBACION_TEXTO, APROBACION_TIPO, dinero } from '@/utils/orden'

/**
 * «8. ÓRDENES — ELABORAR ORDEN» (Logística), según la hoja del usuario:
 * pestaña «Por generar» (requerimientos con productos que el proveedor ya
 * atendió o guías ya recibidas conformes: «Clic para generar») y las órdenes por estado, con su aprobación
 * (administrador y gerente) y el envío al proveedor.
 */
const router = useRouter()
const route = useRoute()
const PESTANAS = [
  { valor: 'por_generar', texto: 'Por generar' },
  { valor: 'borrador', texto: 'Borrador' },
  { valor: 'por_aprobar', texto: 'Por aprobar' },
  { valor: 'rechazada', texto: 'Rechazada' },
  { valor: 'aprobada', texto: 'Aprobada' },
  { valor: 'enviada', texto: 'Enviada' },
  { valor: 'anulada', texto: 'Anulada' },
  { valor: '', texto: 'Todas' },
]
const tabInicial = route.query.tab === 'todas' ? '' : PESTANAS.some((p) => p.valor && p.valor === route.query.tab) ? route.query.tab : 'por_generar'
const pestana = ref(tabInicial)
const buscar = ref('')
const pendientes = ref([])
const ordenes = ref([])
const conteo = ref({})
const porGenerar = ref(0)
const total = ref(0)
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)
const enviando = ref(null)

const cuenta = (v) => {
  if (v === 'por_generar') return porGenerar.value
  if (!v) return Object.values(conteo.value).reduce((a, b) => a + Number(b), 0)
  return conteo.value[v] || 0
}

async function cargar() {
  cargando.value = true
  try {
    const texto = buscar.value.trim() || undefined
    if (pestana.value === 'por_generar') {
      const [p, l] = await Promise.all([porGenerarOrdenes({ buscar: texto }), listarOrdenes({ por_pagina: 5 })])
      pendientes.value = p.data
      conteo.value = l.conteo || {}
      porGenerar.value = texto ? l.por_generar : p.data.length
    } else {
      const r = await listarOrdenes({ page: pagina.value, por_pagina: porPagina, estado: pestana.value || undefined, buscar: texto })
      ordenes.value = r.data
      total.value = r.total
      conteo.value = r.conteo || {}
      porGenerar.value = r.por_generar
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargar()
}, 400)
watch(pestana, (v) => {
  pagina.value = 1
  router.replace({ query: { ...route.query, tab: v || 'todas' } })
  cargar()
})

const generar = (fila) => router.push(fila.valorizacion ? { name: `empleado-orden-${fila.valorizacion.de || 'valorizacion'}`, params: { valorizacion: fila.valorizacion.id } } : fila.recepcion ? { name: 'empleado-orden-recibida', params: { recibido: fila.recepcion.envio_almacen_id } } : { name: 'empleado-orden-nueva', params: { envio: fila.envio_id } })
const abrir = (fila) => router.push({ name: 'empleado-orden', params: { id: fila.id } })

async function mandarAprobar(fila) {
  try {
    await ElMessageBox.confirm(`¿Enviar la orden ${fila.numero} a aprobación?`, 'Enviar a aprobación', {
      confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar', type: 'info',
    })
  } catch {
    return
  }
  enviando.value = fila.id
  try {
    const r = await enviarOrdenAprobacion(fila.id)
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    await cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo enviar.')
  } finally {
    enviando.value = null
  }
}

const ambito = (f) => (f.ambito === 'proyecto' ? `PROYECTO ${f.proyecto || ''}`.trim() : 'CORPORATIVO')
// Lo recibido no se puede facturar hasta tener orden: que no se quede esperando.
const DIAS_ALERTA = 3
const esperaTexto = (d) => (d === 0 ? 'Listo desde hoy' : `Espera hace ${d} ${d === 1 ? 'día' : 'días'}`)
const recibidas = computed(() => pendientes.value.filter((f) => f.recepcion))
const atrasadas = computed(() => recibidas.value.filter((f) => f.recepcion.dias >= DIAS_ALERTA).length)
const vacio = computed(() => !cargando.value && (pestana.value === 'por_generar' ? !pendientes.value.length : !ordenes.value.length))

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Órdenes</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Genera la orden de compra o de servicio con los productos que el proveedor ya atendió o, si el requerimiento lleva la
        orden después, con lo que el almacén recibió conforme en cada guía. También la orden de servicio de los equipos alquilados, la alimentación y el hospedaje, cuando el proveedor aprueba su valorización. El número y la fecha salen solos; luego la envías a aprobación.
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="pestana" size="small" data-pestanas>
        <el-radio-button v-for="p in PESTANAS" :key="p.valor" :value="p.valor" :data-tab="p.valor || 'todas'">
          {{ p.texto }} ({{ cuenta(p.valor) }})
        </el-radio-button>
      </el-radio-group>
      <el-input
        v-model="buscar"
        :prefix-icon="Search"
        clearable
        :placeholder="pestana === 'por_generar' ? 'N.º de requerimiento, guía, valorización, proveedor o RUC' : 'N.º de orden o requerimiento, proveedor o RUC'"
        class="!w-80"
        data-buscar
        @input="buscarLuego"
        @clear="buscarLuego"
      />
    </div>

    <el-alert v-if="pestana === 'por_generar' && recibidas.length" class="!mb-3" :type="atrasadas ? 'error' : 'warning'" show-icon :closable="false" data-recibido-sin-orden
      :title="`Recibido sin orden: ${recibidas.length} ${recibidas.length === 1 ? 'guía' : 'guías'}${atrasadas ? `, ${atrasadas} con ${DIAS_ALERTA} días o más de espera` : ''}. El proveedor no puede facturar hasta que la orden esté aprobada y enviada.`" />

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <!-- Por generar -->
      <el-table v-if="pestana === 'por_generar'" v-loading="cargando" :data="pendientes" class="tabla-excel" size="small" empty-text=" " data-tabla-por-generar>
        <el-table-column label="ÍTEM" type="index" width="55" align="center" />
        <el-table-column label="N.º DE REQUERIMIENTO" width="140">
          <template #default="{ row }"><span class="font-mono">{{ row.requerimiento_numero }}</span></template>
        </el-table-column>
        <el-table-column label="FECHA DE REQUERIMIENTO" width="120">
          <template #default="{ row }">{{ fechaCorta(row.requerimiento_fecha) }}</template>
        </el-table-column>
        <el-table-column label="REQUERIMIENTO DE" width="140">
          <template #default="{ row }">{{ ambito(row) }}</template>
        </el-table-column>
        <el-table-column label="TIPO DE ORDEN" width="110">
          <template #default="{ row }">{{ row.tipo_orden }}</template>
        </el-table-column>
        <el-table-column label="PROVEEDOR" min-width="180">
          <template #default="{ row }">
            <div class="font-medium">{{ row.proveedor.razon_social }}</div>
            <div class="text-xs text-gray-500">{{ row.proveedor.codigo }} · RUC {{ row.proveedor.ruc }}</div>
          </template>
        </el-table-column>
        <el-table-column label="LA ORDEN SALE DE" width="165">
          <template #default="{ row }">
            <template v-if="row.recepcion">
              <el-tag size="small" type="warning" :data-recibido="row.recepcion.guia">Recibido en almacén</el-tag>
              <div class="text-xs">Guía <span class="font-mono">{{ row.recepcion.guia }}</span></div>
              <div class="text-xs" :class="row.recepcion.dias >= DIAS_ALERTA ? 'font-semibold text-red-600' : 'text-gray-500'" :data-espera="row.recepcion.guia">{{ esperaTexto(row.recepcion.dias) }}</div>
              <div v-if="row.recepcion.por_regularizar.length" class="text-xs text-amber-600">Falta quedar conforme: {{ row.recepcion.por_regularizar.length }}</div>
            </template>
            <template v-else-if="row.valorizacion">
              <el-tag size="small" type="success" :data-valorizacion="row.valorizacion.id">{{ { alimentacion: 'Alimentación', hospedaje: 'Hospedaje' }[row.valorizacion.de] || 'Alquiler de equipos' }}</el-tag>
              <div class="text-xs">{{ fechaCorta(row.valorizacion.desde) }} al {{ fechaCorta(row.valorizacion.hasta) }}</div>
              <div class="text-xs font-semibold">{{ row.valorizacion.simbolo }} {{ dinero(row.valorizacion.pagar) }}</div>
            </template>
            <span v-else class="text-xs text-gray-500">Lo que atendió el proveedor</span>
          </template>
        </el-table-column>
        <el-table-column label="PRODUCTOS PARA LA ORDEN" width="110" align="center" prop="productos" />
        <el-table-column label="GENERAR ORDEN" width="150" align="center">
          <template #default="{ row }">
            <el-button type="primary" size="small" :data-generar="row.valorizacion ? `${row.valorizacion.de || 'valorizacion'}-${row.valorizacion.id}` : row.recepcion ? `guia-${row.recepcion.guia}` : row.envio_id" @click="generar(row)">Clic para generar</el-button>
          </template>
        </el-table-column>
      </el-table>

      <!-- Órdenes -->
      <el-table v-else v-loading="cargando" :data="ordenes" class="tabla-excel" size="small" empty-text=" " data-tabla-ordenes>
        <el-table-column label="ÍTEM" type="index" width="50" align="center" :index="(i) => (pagina - 1) * porPagina + i + 1" />
        <el-table-column label="N.º DE REQUERIMIENTO" width="130">
          <template #default="{ row }">
            <div class="font-mono">{{ row.requerimiento_numero }}</div>
            <div class="text-xs text-gray-500">{{ ambito(row) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="TIPO DE ORDEN" width="95">
          <template #default="{ row }">{{ row.tipo_orden }}</template>
        </el-table-column>
        <el-table-column label="N.º DE ORDEN" width="135">
          <template #default="{ row }">
            <el-link type="primary" class="font-mono !whitespace-nowrap" :data-abrir="row.numero" @click="abrir(row)">{{ row.tipo_orden_abreviatura }} {{ row.numero }}</el-link>
            <div class="text-xs text-gray-500">{{ fechaCorta(row.fecha) }}</div>
            <div v-if="row.guia_recibida" class="text-xs text-amber-600">Guía {{ row.guia_recibida }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PROVEEDOR" min-width="150">
          <template #default="{ row }">{{ row.proveedor?.razon_social }}</template>
        </el-table-column>
        <el-table-column label="TOTAL" width="105" align="right">
          <template #default="{ row }">{{ row.moneda?.simbolo }} {{ dinero(row.total) }}</template>
        </el-table-column>
        <el-table-column label="ENVIAR A APROBACIÓN" width="100" align="center">
          <template #default="{ row }">
            <el-button
              v-if="row.estado === 'borrador' || row.estado === 'rechazada'"
              size="small"
              type="warning"
              :loading="enviando === row.id"
              :data-enviar-aprobacion="row.numero"
              @click="mandarAprobar(row)"
            >Enviar</el-button>
            <span v-else-if="row.estado !== 'anulada'" class="font-semibold text-green-600">OK</span>
          </template>
        </el-table-column>
        <el-table-column label="APROBACIÓN ADMINISTRADOR" width="115" align="center">
          <template #default="{ row }">
            <el-tag v-if="row.aprobacion.administrador" size="small" :type="APROBACION_TIPO[row.aprobacion.administrador]">{{ APROBACION_TEXTO[row.aprobacion.administrador] }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="APROBACIÓN GERENTE" width="105" align="center">
          <template #default="{ row }">
            <el-tag v-if="row.aprobacion.gerente" size="small" :type="APROBACION_TIPO[row.aprobacion.gerente]">{{ APROBACION_TEXTO[row.aprobacion.gerente] }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="FECHA DE APROBACIÓN" width="100" align="center">
          <template #default="{ row }">{{ fechaCorta(row.aprobacion.fecha) }}</template>
        </el-table-column>
        <el-table-column label="ESTADO" width="110">
          <template #default="{ row }">
            <el-tag size="small" :type="ESTADO_TIPO[row.estado]" :data-estado-fila="row.numero">{{ ESTADO_TEXTO[row.estado] }}</el-tag>
            <div v-if="row.motivo_rechazo" class="text-xs text-red-500 mt-0.5 leading-tight">{{ row.motivo_rechazo }}</div>
            <el-link v-if="row.estado === 'aprobada'" type="primary" class="!text-xs" :data-ir-enviar="row.numero" @click="abrir(row)">Enviar a proveedor</el-link>
            <div v-if="row.estado === 'enviada'" class="text-xs mt-0.5" :class="row.vista_proveedor_en ? 'text-green-600' : 'text-gray-400'" :data-vista-fila="row.numero">
              {{ row.vista_proveedor_en ? 'La vio el proveedor' : 'Aún no la abre' }}
            </div>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="vacio" class="p-8 text-center text-sm text-gray-500" data-vacio>
        <template v-if="pestana === 'por_generar'">
          {{ buscar ? 'Nada con esa búsqueda.' : 'No hay productos atendidos esperando orden. Aparecen cuando un proveedor da OK en «Requerimientos por atender» o cuando el almacén recibe conforme una guía sin orden, y cuando un proveedor de equipos aprueba su valorización.' }}
        </template>
        <template v-else>No hay órdenes{{ buscar ? ' con esa búsqueda' : ' en esta pestaña' }}.</template>
      </div>
    </section>

    <div v-if="pestana !== 'por_generar' && total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>
  </EmpleadoLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
</style>
