<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Back, Search, Plus, Delete, Promotion } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesTraslados, stockParaTraslado, requerimientosParaTraslado, solicitarTraslado } from '@/api/trasladosAlmacen'
import { cantidad } from '@/utils/envioAlmacen'
import { nombreAlmacen, errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Movimiento entre almacenes», hoja «Parte de logístico»:
 * Paso 1 «Selección de almacén» (origen). Paso 2 «Consultar material»:
 * buscar en su stock y agregar; por cada material la cantidad, el
 * requerimiento de referencia (con su ítem; el área sale de él) y, para
 * todos, el almacén de destino. Paso 3 «Solicitar autorización al
 * responsable»: queda esperando su aprobación.
 * Desde «Enviar a proveedor» llega con ?item=ID (Atender desde almacén):
 * ese ítem del requerimiento queda como referencia.
 */
const route = useRoute()
const router = useRouter()
const almacenes = ref([])
const origenId = ref(null)
const destinoId = ref(null)
const buscar = ref('')
const stock = ref([])
const buscando = ref(false)
const filas = ref([]) // materiales a pedir
const errores = ref({})
const enviando = ref(false)
const enviado = ref(false)

// Requerimientos para elegir la referencia (los ya vistos se guardan por id).
const reqs = ref({})
const opcionesReq = ref([])
const buscandoReq = ref(false)
const atender = ref(null) // { req, item } si vino de «Atender desde almacén»

const origen = computed(() => almacenes.value.find((a) => a.id === origenId.value))
const destinos = computed(() => almacenes.value.filter((a) => a.id !== origenId.value))

async function cargarOpciones() {
  try {
    almacenes.value = (await opcionesTraslados()).almacenes
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los almacenes.'))
  }
  const item = Number(route.query.item)
  if (item) {
    try {
      const [r] = (await requerimientosParaTraslado({ item })).data
      if (r) {
        guardarReq(r)
        atender.value = { req: r, item: r.items.find((i) => i.id === item) }
        buscar.value = atender.value.item?.descripcion || ''
        // Destino sugerido: el almacén del proyecto del requerimiento.
        destinoId.value = almacenes.value.find((a) => a.proyecto_id && a.proyecto_id === r.proyecto_id)?.id ?? null
      }
    } catch {
      /* sin referencia sugerida */
    }
  }
}

async function cargarStock() {
  if (!origenId.value) return
  buscando.value = true
  try {
    stock.value = (await stockParaTraslado({ almacen_id: origenId.value, buscar: buscar.value.trim() || undefined })).data
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el stock.'))
  } finally {
    buscando.value = false
  }
}
const buscarLuego = useDebounceFn(cargarStock, 350)
watch(buscar, buscarLuego)
watch(origenId, (nuevo, viejo) => {
  if (viejo && filas.value.length) ElMessage.info('Cambiaste el almacén de origen: se quitaron los materiales agregados.')
  filas.value = []
  errores.value = {}
  if (destinoId.value === nuevo) destinoId.value = null
  cargarStock()
})

const llave = (m) => `${m.material_id || 'd:' + m.descripcion}|${m.unidad_medida_id}`
const yaPedido = (m) => filas.value.filter((f) => llave(f) === llave(m)).reduce((s, f) => s + (Number(f.cantidad) || 0), 0)

function agregar(m) {
  const ref0 = atender.value && !filas.value.length ? atender.value : null
  filas.value.push({
    material_id: m.material_id,
    descripcion: m.descripcion,
    codigo: m.codigo,
    unidad_medida_id: m.unidad_medida_id,
    unidad: m.unidad,
    libre: m.libre,
    cantidad: ref0 ? Math.min(ref0.item?.cantidad || 1, Math.max(m.libre - yaPedido(m), 0)) || 1 : 1,
    requerimiento_id: ref0?.req.id ?? null,
    requerimiento_item_id: ref0?.item?.id ?? null,
  })
}
function quitar(i) {
  filas.value.splice(i, 1)
  errores.value = {}
}

function guardarReq(r) {
  reqs.value = { ...reqs.value, [r.id]: r }
}
async function buscarReq(texto) {
  buscandoReq.value = true
  try {
    const lista = (await requerimientosParaTraslado({ buscar: texto?.trim() || undefined })).data
    lista.forEach(guardarReq)
    opcionesReq.value = lista
  } finally {
    buscandoReq.value = false
  }
}
const opcionesDe = (f) => {
  const elegido = reqs.value[f.requerimiento_id]
  return elegido && !opcionesReq.value.some((r) => r.id === elegido.id) ? [elegido, ...opcionesReq.value] : opcionesReq.value
}
function cambioReq(f) {
  const r = reqs.value[f.requerimiento_id]
  // Sugiere el ítem del mismo material.
  f.requerimiento_item_id = r?.items.find((i) => f.material_id && i.material_id === f.material_id)?.id ?? (r?.items.length === 1 ? r.items[0].id : null)
}

async function solicitar() {
  errores.value = {}
  if (!destinoId.value) return ElMessage.warning('Elige el almacén de destino.')
  if (!filas.value.length) return ElMessage.warning('Agrega al menos un material.')
  try {
    await ElMessageBox.confirm(
      `Se pedirá al responsable del almacén ${origen.value.codigo} (${origen.value.responsable || 'sin responsable'}) que autorice llevar ${filas.value.length === 1 ? '1 material' : filas.value.length + ' materiales'} al almacén ${almacenes.value.find((a) => a.id === destinoId.value)?.codigo}.`,
      'Solicitar autorización',
      { confirmButtonText: 'Solicitar', cancelButtonText: 'Volver', type: 'info' }
    )
  } catch {
    return
  }
  enviando.value = true
  try {
    const r = await solicitarTraslado({
      almacen_origen_id: origenId.value,
      almacen_destino_id: destinoId.value,
      items: filas.value.map((f) => ({
        requerimiento_item_id: f.requerimiento_item_id,
        material_id: f.material_id,
        descripcion: f.descripcion,
        unidad_medida_id: f.unidad_medida_id,
        cantidad: f.cantidad,
      })),
    })
    enviado.value = true
    ElMessage.success(r.message)
    router.push({ name: 'empleado-traslados-almacen' })
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo enviar la solicitud.'))
  } finally {
    enviando.value = false
  }
}
const error = (i, campo) => errores.value[`items.${i}.${campo}`]?.[0]

onBeforeRouteLeave(async () => {
  if (!filas.value.length || enviado.value) return true
  try {
    await ElMessageBox.confirm('Agregaste materiales que aún no solicitaste. Si sales, se pierden.', 'Sin solicitar', {
      confirmButtonText: 'Salir sin solicitar',
      cancelButtonText: 'Quedarme',
      type: 'warning',
    })
    return true
  } catch {
    return false
  }
})
onMounted(() => {
  cargarOpciones()
  buscarReq('')
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-button :icon="Back" @click="router.push({ name: 'empleado-traslados-almacen' })">Movimientos</el-button>
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Nueva solicitud de movimiento entre almacenes</h2>
    </div>

    <el-alert v-if="atender" type="info" :closable="false" show-icon class="mb-3" data-atender-desde>
      Atender desde almacén el ítem <strong>{{ atender.item?.item }}</strong> del requerimiento <strong>{{ atender.req.numero }}</strong>:
      {{ atender.item?.descripcion }} ({{ cantidad(atender.item?.cantidad) }} {{ atender.item?.unidad }}). Elige el almacén de origen y agrega el material.
    </el-alert>

    <!-- Paso 1 -->
    <div class="mb-3 rounded-2xl bg-white dark:bg-gray-900 ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-3">
      <div class="text-xs font-semibold text-gray-500 mb-1">PASO 1</div>
      <div class="flex flex-wrap items-center gap-3">
        <span class="paso-titulo">SELECCIÓN DE ALMACÉN</span>
        <el-select v-model="origenId" filterable placeholder="Elige el almacén de origen" class="!w-96" data-origen>
          <el-option v-for="a in almacenes" :key="a.id" :label="nombreAlmacen(a)" :value="a.id" />
        </el-select>
        <span v-if="origen" class="text-xs text-gray-500">Responsable: {{ origen.responsable || 'sin responsable (no podrá aprobar)' }}</span>
      </div>
    </div>

    <!-- Paso 2 -->
    <div v-if="origenId" class="mb-3 rounded-2xl bg-white dark:bg-gray-900 ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-3">
      <div class="text-xs font-semibold text-gray-500 mb-1">PASO 2</div>
      <div class="flex flex-wrap items-center gap-3 mb-2">
        <span class="paso-titulo">CONSULTAR MATERIAL</span>
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar por descripción o código (ej. TROMPO)" class="!w-96" data-buscar-material />
      </div>
      <el-table :data="stock" v-loading="buscando" border max-height="300" class="tabla-excel" empty-text="Ese almacén no tiene stock con ese dato.">
        <el-table-column label="ITEM" type="index" width="58" align="center" />
        <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="200" />
        <el-table-column label="CÓDIGO" width="110"><template #default="{ row }">{{ row.codigo || '—' }}</template></el-table-column>
        <el-table-column label="U.M." prop="unidad" width="100" />
        <el-table-column label="STOCK" width="85" align="right"><template #default="{ row }">{{ cantidad(row.stock) }}</template></el-table-column>
        <el-table-column label="LIBRE" width="85" align="right">
          <template #default="{ row }"><span :class="row.libre <= 0 ? 'text-red-500' : 'font-semibold'">{{ cantidad(row.libre) }}</span></template>
        </el-table-column>
        <el-table-column width="110" align="center">
          <template #default="{ row }">
            <el-button size="small" type="primary" plain :icon="Plus" :disabled="row.libre - yaPedido(row) <= 0" :data-agregar="row.descripcion" @click="agregar(row)">Agregar</el-button>
          </template>
        </el-table-column>
      </el-table>
      <p class="mt-1 text-xs text-gray-400">LIBRE = stock menos lo que ya pidieron otras solicitudes que todavía no salen.</p>
    </div>

    <!-- Materiales a solicitar -->
    <div v-if="filas.length" class="rounded-2xl bg-white dark:bg-gray-900 ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-3">
      <div class="flex flex-wrap items-center gap-3 mb-2">
        <span class="paso-titulo">DESTINO</span>
        <el-select v-model="destinoId" filterable placeholder="Elige el almacén de destino" class="!w-96" data-destino>
          <el-option v-for="a in destinos" :key="a.id" :label="nombreAlmacen(a)" :value="a.id" />
        </el-select>
      </div>
      <el-table :data="filas" border class="tabla-excel">
        <el-table-column label="ITEM" type="index" width="58" align="center" />
        <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="170" />
        <el-table-column label="CÓDIGO" width="95"><template #default="{ row }">{{ row.codigo || '—' }}</template></el-table-column>
        <el-table-column label="CANTIDAD" width="140">
          <template #default="{ row, $index }">
            <el-input-number v-model="row.cantidad" :min="0.001" :max="row.libre" :precision="3" :step="1" controls-position="right" size="small" class="!w-full" :data-cantidad="$index" />
            <div class="text-xs text-gray-400">{{ row.unidad }} · libre {{ cantidad(row.libre) }}</div>
            <div v-if="error($index, 'cantidad')" class="text-xs text-red-500">{{ error($index, 'cantidad') }}</div>
          </template>
        </el-table-column>
        <el-table-column label="REQUERIMIENTO DE REFERENCIA" min-width="300" class-name="col-amarilla">
          <template #default="{ row, $index }">
            <div class="flex gap-1">
              <el-select v-model="row.requerimiento_id" filterable remote :remote-method="buscarReq" :loading="buscandoReq" placeholder="N.º de requerimiento" size="small" class="!w-44" :data-req="$index" @change="cambioReq(row)">
                <el-option v-for="r in opcionesDe(row)" :key="r.id" :label="r.numero" :value="r.id">
                  <span class="font-mono">{{ r.numero }}</span> <span class="text-xs text-gray-400">{{ r.area }}</span>
                </el-option>
              </el-select>
              <el-select v-model="row.requerimiento_item_id" :disabled="!row.requerimiento_id" placeholder="Ítem" size="small" class="flex-1" :data-req-item="$index">
                <el-option v-for="i in reqs[row.requerimiento_id]?.items || []" :key="i.id" :label="`${i.item}. ${i.descripcion}`" :value="i.id" />
              </el-select>
            </div>
            <div v-if="error($index, 'requerimiento_item_id')" class="text-xs text-red-500">{{ error($index, 'requerimiento_item_id') }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ÁREA" width="160" class-name="col-amarilla">
          <template #default="{ row }">{{ reqs[row.requerimiento_id]?.area || '' }}</template>
        </el-table-column>
        <el-table-column width="60" align="center">
          <template #default="{ $index }"><el-button :icon="Delete" link type="danger" title="Quitar" @click="quitar($index)" /></template>
        </el-table-column>
      </el-table>
      <div class="mt-3 flex items-center gap-3">
        <span class="text-xs text-gray-500">PASO 3: el responsable del almacén de origen aprueba o rechaza y escribe la guía.</span>
        <div class="flex-1" />
        <el-button type="primary" :icon="Promotion" :loading="enviando" data-solicitar @click="solicitar">Solicitar autorización al responsable</el-button>
      </div>
    </div>
  </EmpleadoLayout>
</template>

<style scoped>
.paso-titulo {
  background-color: #002060;
  color: #fff;
  font-weight: 600;
  font-size: 0.8rem;
  padding: 0.3rem 0.7rem;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #0070c0 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-excel :deep(th.col-amarilla.el-table__cell) {
  background-color: #ffc000 !important;
  color: #000;
}
</style>
