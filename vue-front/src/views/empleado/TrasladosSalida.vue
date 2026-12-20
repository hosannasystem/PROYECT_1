<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Check, Close, Promotion } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesSalida, listarSalidas, aprobarTraslado, rechazarTraslado, filasParaEnviar, enviarTraslado } from '@/api/trasladosAlmacen'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { TRASLADO_TEXTO, TRASLADO_TIPO, errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Movimiento entre almacenes», responsable del almacén de ORIGEN (sede
 * principal o de obra), según sus hojas:
 * - «Ver solicitudes de logístico»: APROBAR (OK) o rechazar con motivo, y
 *   el TIEMPO DE USO según el chat. Ya aprobado se puede DIGITAR LA GUÍA:
 *   «Enviar» pide la guía y de qué filas del stock sale (ubicación, código
 *   de inventario) con su estado y condición.
 * - «Pantalla de envío»: lo enviado, una fila por lo que salió de cada
 *   ubicación o código; cuando el almacén de destino recibe, se ven la
 *   FECHA DE RECEPCIÓN y CONFORME.
 */
const route = useRoute()
const router = useRouter()
const vista = ref(route.query.vista === 'envios' ? 'envios' : 'solicitudes')
const almacenes = ref([])
const estadosMaterial = ref([])
const condiciones = ref([])
const almacenId = ref(null)
const buscar = ref('')
const filas = ref([])
const total = ref(0)
const porEstado = ref({})
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)
const trabajando = ref(null)
const tiempos = ref({}) // id → tiempo de uso escrito antes de aprobar

async function cargarOpciones() {
  try {
    const r = await opcionesSalida()
    almacenes.value = r.almacenes
    estadosMaterial.value = r.estados_material
    condiciones.value = r.condiciones
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar las opciones.'))
  }
}
async function cargar() {
  cargando.value = true
  try {
    const r = await listarSalidas({ vista: vista.value, almacen_id: almacenId.value || undefined, buscar: buscar.value.trim() || undefined, page: pagina.value, por_pagina: porPagina })
    filas.value = r.data
    total.value = r.total
    porEstado.value = r.por_estado || {}
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargar()
}, 400)
watch(buscar, buscarLuego)
watch([vista, almacenId], () => {
  pagina.value = 1
  router.replace({ query: { ...route.query, vista: vista.value } })
  cargar()
})
const n = (...estados) => estados.reduce((s, e) => s + (porEstado.value[e] || 0), 0)

// Pantalla de envío: una fila por cada salida (ubicación o código de inventario).
const envios = computed(() =>
  filas.value.flatMap((f) => (f.salidas.length ? f.salidas : [{}]).map((s, k) => ({ ...f, salida: s, primera: k === 0 })))
)

// ─── Aprobar / rechazar ───
async function aprobar(f) {
  trabajando.value = f.id
  try {
    const r = await aprobarTraslado(f.id, tiempos.value[f.id] || null)
    ElMessage.success(r.message)
    cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo aprobar.'))
  } finally {
    trabajando.value = null
  }
}
async function rechazar(f) {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`Rechazar ${f.descripcion} (${cantidad(f.cantidad)} ${f.unidad || ''}) de la solicitud ${f.numero}. Escribe el motivo:`, 'Rechazar', {
      confirmButtonText: 'Rechazar',
      cancelButtonText: 'Volver',
      inputValidator: (v) => (v && v.trim() ? true : 'Escribe el motivo.'),
    }))
  } catch {
    return
  }
  trabajando.value = f.id
  try {
    const r = await rechazarTraslado(f.id, motivo, tiempos.value[f.id] || null)
    ElMessage.success(r.message)
    cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo rechazar.'))
  } finally {
    trabajando.value = null
  }
}

// ─── Enviar con guía ───
const dlg = ref(false)
const enviandoItem = ref(null)
const stockFilas = ref([])
const guia = ref('')
const ultimaGuia = ref('')
const cargandoFilas = ref(false)
const enviando = ref(false)
const erroresEnvio = ref({})
const suma = computed(() => Number(stockFilas.value.reduce((s, f) => s + (Number(f.cantidad) || 0), 0).toFixed(3)))

async function abrirEnvio(f) {
  enviandoItem.value = f
  guia.value = ultimaGuia.value
  erroresEnvio.value = {}
  stockFilas.value = []
  dlg.value = true
  cargandoFilas.value = true
  try {
    const r = await filasParaEnviar(f.id)
    // Reparte la cantidad aprobada en orden: primero lo que no tiene código.
    let resta = f.cantidad
    stockFilas.value = r.data
      .sort((a, b) => (a.codigo_inventario ? 1 : 0) - (b.codigo_inventario ? 1 : 0))
      .map((s) => {
        const toma = Math.min(s.stock, resta)
        resta = Number((resta - toma).toFixed(3))
        return { ...s, cantidad: toma }
      })
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el stock.'))
    dlg.value = false
  } finally {
    cargandoFilas.value = false
  }
}
async function enviar() {
  erroresEnvio.value = {}
  if (!guia.value.trim()) return ElMessage.warning('Escribe el número de guía.')
  const elegidas = stockFilas.value.filter((s) => Number(s.cantidad) > 0)
  enviando.value = true
  try {
    const r = await enviarTraslado(enviandoItem.value.id, {
      guia: guia.value,
      salidas: elegidas.map((s) => ({
        area_id: s.area_id,
        ubicacion: s.ubicacion,
        codigo_inventario: s.codigo_inventario,
        cantidad: s.cantidad,
        estado_material: s.estado_material,
        condicion: s.condicion,
      })),
    })
    ultimaGuia.value = guia.value.trim().toUpperCase()
    ElMessage.success(r.message)
    dlg.value = false
    cargar()
  } catch (e) {
    // Los errores de cada salida vienen con el índice de las elegidas.
    const errs = e?.response?.data?.errors || {}
    const porFila = {}
    for (const [k, v] of Object.entries(errs)) {
      const m = k.match(/^salidas\.(\d+)\./)
      if (m) porFila[stockFilas.value.indexOf(elegidas[Number(m[1])])] = v[0]
    }
    erroresEnvio.value = porFila
    ElMessage.error(errorDe(e, 'No se pudo enviar.'))
  } finally {
    enviando.value = false
  }
}

onMounted(() => {
  cargarOpciones()
  cargar()
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Movimiento entre almacenes: salidas</h2>
      <div class="flex-1" />
      <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos mis almacenes" class="!w-56">
        <el-option v-for="a in almacenes" :key="a.id" :label="`${a.codigo} — ${a.nombre}`" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, N.º de solicitud o guía" class="!w-72" />
    </div>

    <el-alert v-if="!almacenes.length && !cargando" type="warning" :closable="false" show-icon class="mb-3" title="No estás a cargo de ningún almacén." />

    <el-tabs v-model="vista">
      <el-tab-pane name="solicitudes">
        <template #label><span data-tab="solicitudes">Ver solicitudes de logístico ({{ n('solicitado') }} por aprobar · {{ n('aprobado') }} por enviar)</span></template>
      </el-tab-pane>
      <el-tab-pane name="envios">
        <template #label><span data-tab="envios">Pantalla de envío ({{ n('en_ruta') }} en ruta)</span></template>
      </el-tab-pane>
    </el-tabs>

    <!-- Ver solicitudes de logístico -->
    <div v-if="vista === 'solicitudes'" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargando">
      <el-table :data="filas" border size="small" class="tabla-excel" empty-text="No hay solicitudes del logístico para tus almacenes.">
        <el-table-column label="ITEM" width="92">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span><div class="text-xs text-gray-400">ítem {{ row.item }} · {{ row.origen?.codigo }}</div></template>
        </el-table-column>
        <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="150" />
        <el-table-column label="CÓDIGO" width="75"><template #default="{ row }">{{ row.codigo || '—' }}</template></el-table-column>
        <el-table-column label="CANT." width="70" align="right">
          <template #default="{ row }">{{ cantidad(row.cantidad) }}<div class="text-xs text-gray-400">{{ row.unidad }}</div></template>
        </el-table-column>
        <el-table-column label="REQUERIMIENTO DE REFERENCIA" width="122" class-name="col-amarilla">
          <template #default="{ row }"><span class="font-mono text-xs">{{ row.requerimiento }}</span><div class="text-xs">ítem {{ row.requerimiento_item }}</div></template>
        </el-table-column>
        <el-table-column label="ÁREA" prop="area" width="115" class-name="col-amarilla" />
        <el-table-column label="DESTINO" width="125" class-name="col-amarilla">
          <template #default="{ row }">{{ row.destino?.codigo }}<div class="text-xs">{{ row.destino?.nombre }}</div><div class="text-xs text-gray-600">Pide: {{ row.logistico }}</div></template>
        </el-table-column>
        <el-table-column label="APROBAR" width="130" class-name="col-azul">
          <template #default="{ row }">
            <div v-if="row.estado === 'solicitado'" class="flex gap-1">
              <el-button size="small" type="success" :icon="Check" :loading="trabajando === row.id" :data-aprobar="`${row.numero}-${row.item}`" @click="aprobar(row)">OK</el-button>
              <el-button size="small" type="danger" plain :icon="Close" :disabled="trabajando === row.id" :data-rechazar="`${row.numero}-${row.item}`" @click="rechazar(row)" />
            </div>
            <template v-else>
              <span class="font-bold" :data-estado="`${row.numero}-${row.item}`">{{ row.estado === 'aprobado' ? 'OK' : TRASLADO_TEXTO[row.estado].toUpperCase() }}</span>
              <div v-if="row.motivo_rechazo" class="text-xs">{{ row.motivo_rechazo }}</div>
            </template>
          </template>
        </el-table-column>
        <el-table-column label="DIGITAR GUÍA" width="105" class-name="col-azul">
          <template #default="{ row }">
            <el-button v-if="row.estado === 'aprobado'" size="small" :icon="Promotion" :data-enviar="`${row.numero}-${row.item}`" @click="abrirEnvio(row)">Enviar</el-button>
          </template>
        </el-table-column>
        <el-table-column label="TIEMPO DE USO SEGÚN CHAT DE ALMACENERO" min-width="170">
          <template #default="{ row }">
            <el-input v-if="row.estado === 'solicitado'" v-model="tiempos[row.id]" type="textarea" :rows="2" maxlength="300" size="small" placeholder="Ej. se usará por 15 días" :data-tiempo="`${row.numero}-${row.item}`" />
            <span v-else>{{ row.tiempo_uso }}</span>
          </template>
        </el-table-column>
      </el-table>
      <p class="px-3 py-2 text-xs text-gray-500">Al estar aprobado se puede digitar el número de guía. El stock baja cuando presionas «Enviar».</p>
    </div>

    <!-- Pantalla de envío -->
    <div v-else class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargando">
      <el-table :data="envios" border size="small" class="tabla-excel tabla-envio" empty-text="Todavía no enviaste nada a otros almacenes.">
        <el-table-column label="ITEM" width="88">
          <template #default="{ row }"><template v-if="row.primera"><span class="font-mono">{{ row.numero }}</span><div class="text-xs text-gray-400">ítem {{ row.item }}</div></template></template>
        </el-table-column>
        <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="140" />
        <el-table-column label="CANTIDAD" width="78" align="right"><template #default="{ row }">{{ cantidad(row.salida.cantidad) }}</template></el-table-column>
        <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="85" />
        <el-table-column label="ESTADO DE MATERIAL" width="90"><template #default="{ row }">{{ row.salida.estado_material_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CONDICIÓN DE MATERIAL" width="100"><template #default="{ row }">{{ row.salida.condicion_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CÓDIGO DE INVENTARIO" width="95"><template #default="{ row }">{{ row.salida.codigo_inventario }}</template></el-table-column>
        <el-table-column label="REFERENCIA DE REQUERIMIENTO" width="118" class-name="col-amarilla"><template #default="{ row }"><span class="font-mono text-xs">{{ row.requerimiento }}</span></template></el-table-column>
        <el-table-column label="ITEM DE REQ." width="62" align="center"><template #default="{ row }">{{ row.requerimiento_item }}</template></el-table-column>
        <el-table-column label="ÁREA SOLICITADA" prop="area" width="110" />
        <el-table-column label="N.º DE GUÍA DE LA COMPRA" width="100"><template #default="{ row }">{{ row.salida.guias }}</template></el-table-column>
        <el-table-column label="N.º DE GUÍA DE MOVIMIENTO ENTRE ALMACENES" width="120"><template #default="{ row }"><span :data-guia="`${row.numero}-${row.item}`">{{ row.guia }}</span></template></el-table-column>
        <el-table-column label="REFERENCIA" width="120"><template #default="{ row }">{{ row.origen?.nombre }}<div class="text-xs text-gray-500">→ {{ row.destino?.codigo }}</div></template></el-table-column>
        <el-table-column label="UBICACIÓN EN ALMACÉN DE DESTINO" width="105"><template #default="{ row }">{{ row.ubicacion }}</template></el-table-column>
        <el-table-column label="FECHA SALIDA" width="88" class-name="col-amarilla-clara"><template #default="{ row }">{{ fechaCorta(row.fecha_salida) }}</template></el-table-column>
        <el-table-column label="FECHA DE RECEPCIÓN" width="90" class-name="col-amarilla-clara"><template #default="{ row }">{{ fechaCorta(row.fecha_recepcion) }}</template></el-table-column>
        <el-table-column label="CONFORME" width="100" class-name="col-azul">
          <template #default="{ row }">
            <span v-if="row.estado === 'conforme'" class="font-bold">OK</span>
            <span v-else-if="row.estado === 'observado'" class="font-bold">OBSERVADO</span>
            <el-tag v-else :type="TRASLADO_TIPO[row.estado]" size="small">{{ TRASLADO_TEXTO[row.estado] }}</el-tag>
            <div v-if="row.comentario" class="text-xs">{{ row.comentario }}</div>
          </template>
        </el-table-column>
      </el-table>
    </div>
    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next" @current-change="cargar" />
    </div>

    <!-- Enviar: guía y de qué filas del stock sale -->
    <el-dialog v-model="dlg" width="900px" :title="enviandoItem ? `Enviar ${enviandoItem.descripcion} (${cantidad(enviandoItem.cantidad)} ${enviandoItem.unidad || ''}) a ${enviandoItem.destino?.codigo}` : ''">
      <div class="mb-3 flex items-center gap-3">
        <span class="text-sm font-semibold">N.º de guía:</span>
        <el-input v-model="guia" maxlength="30" placeholder="Ej. EG01-7" class="!w-48" data-guia-envio />
        <span class="text-xs text-gray-500">Puedes usar la misma guía para varios materiales.</span>
      </div>
      <p class="mb-2 text-sm text-gray-600 dark:text-gray-300">¿De dónde sale? Escribe cuánto tomas de cada ubicación o código de inventario, con su estado y condición.</p>
      <el-table :data="stockFilas" v-loading="cargandoFilas" border size="small" class="tabla-excel" empty-text="Ese material ya no tiene stock en el almacén.">
        <el-table-column label="ÁREA" prop="area" min-width="120" />
        <el-table-column label="UBICACIÓN" width="90"><template #default="{ row }">{{ row.ubicacion || '—' }}</template></el-table-column>
        <el-table-column label="CÓDIGO DE INVENTARIO" width="105"><template #default="{ row }">{{ row.codigo_inventario || '—' }}</template></el-table-column>
        <el-table-column label="STOCK" width="70" align="right"><template #default="{ row }">{{ cantidad(row.stock) }}</template></el-table-column>
        <el-table-column label="SALE" width="130">
          <template #default="{ row, $index }">
            <el-input-number v-model="row.cantidad" :min="0" :max="row.stock" :precision="3" :step="1" controls-position="right" size="small" class="!w-full" :data-sale="$index" />
            <div v-if="erroresEnvio[$index]" class="text-xs text-red-500">{{ erroresEnvio[$index] }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ESTADO" width="120">
          <template #default="{ row }">
            <el-select v-model="row.estado_material" size="small"><el-option v-for="e in estadosMaterial" :key="e.valor" :label="e.texto" :value="e.valor" /></el-select>
          </template>
        </el-table-column>
        <el-table-column label="CONDICIÓN" width="125">
          <template #default="{ row }">
            <el-select v-model="row.condicion" size="small"><el-option v-for="c in condiciones" :key="c.valor" :label="c.texto" :value="c.valor" /></el-select>
          </template>
        </el-table-column>
        <el-table-column label="GUÍA DE LA COMPRA" min-width="100"><template #default="{ row }">{{ row.guias }}</template></el-table-column>
      </el-table>
      <div class="mt-2 text-sm" data-suma>
        Sale en total <strong :class="suma === enviandoItem?.cantidad ? 'text-green-700' : 'text-red-600'">{{ cantidad(suma) }}</strong> de {{ cantidad(enviandoItem?.cantidad) }} aprobados.
      </div>
      <template #footer>
        <el-button @click="dlg = false">Volver</el-button>
        <el-button type="primary" :icon="Promotion" :loading="enviando" :disabled="suma !== enviandoItem?.cantidad" data-confirmar-envio @click="enviar">Enviar</el-button>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #0070c0 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-envio :deep(.el-table__header th.el-table__cell) {
  background-color: #5bc0eb !important;
  color: #000;
}
.tabla-excel :deep(th.col-amarilla.el-table__cell),
.tabla-excel :deep(td.col-amarilla) {
  background-color: #ffc000 !important;
  color: #000;
}
.tabla-excel :deep(th.col-azul.el-table__cell),
.tabla-excel :deep(td.col-azul) {
  background-color: #0070c0 !important;
  color: #fff;
}
.tabla-excel :deep(th.col-amarilla-clara.el-table__cell),
.tabla-excel :deep(td.col-amarilla-clara) {
  background-color: #ffff00 !important;
  color: #000;
}
</style>
