<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Select } from '@element-plus/icons-vue'
import { proveedoresConListas, listasDeProveedor, preciosDeProveedor, decidirPrecios } from '@/api/preciosProveedor'
import { fechaHora } from '@/utils/requerimiento'

/**
 * Hoja «Precios de proveedor»: seleccionar proveedor (y su lista) y ver la
 * misma tabla del proveedor + la columna APROBAR (APROBADO / NO ACEPTADO)
 * en los precios que le toca decidir a quien entró.
 */
const props = defineProps({
  actor: { type: String, required: true },
  proveedorInicial: { type: Number, default: null },
  listaInicial: { type: Number, default: null },
})
const emit = defineEmits(['decidido'])

const proveedores = ref([])
const proveedorId = ref(null)
const listas = ref([])
const listaId = ref(null)
const detalle = ref(null)
const decisiones = ref({})
const errores = ref({})
const cargando = ref(false)
const guardando = ref(false)

const ESTADO = { enviado: 'ENVIADO', aprobado: 'APROBADO', no_aceptado: 'NO ACEPTADO' }
const TIPO = { enviado: 'warning', aprobado: 'success', no_aceptado: 'danger' }
const QUIEN = { gerente: 'el gerente', administrador: 'el administrador corporativo' }
const simbolo = computed(() => detalle.value?.moneda?.simbolo || '')
const igv = computed(() => Number(detalle.value?.igv ?? 0.18))
const dinero = (n) => (n == null ? '' : `${simbolo.value} ${Number(n).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 4 })}`)
const anulada = computed(() => detalle.value?.estado === 'anulada')
const decidibles = computed(() => (detalle.value?.items || []).filter((i) => i.puedo_decidir))
const marcadas = computed(() => Object.entries(decisiones.value).filter(([, v]) => v !== null && v !== undefined && v !== ''))

function totales(i) {
  const u = i.ultimo
  if (!u) return null
  const p = Number(u.precio)
  const sin = u.incluye_igv ? p / (1 + igv.value) : p
  const cant = Number(i.cantidad)
  return { sin: sin * cant, con: sin * (1 + igv.value) * cant }
}
const sumas = computed(() => (detalle.value?.items || []).reduce((a, i) => {
  const t = totales(i)
  return t ? { sin: a.sin + t.sin, con: a.con + t.con } : a
}, { sin: 0, con: 0 }))
const fecha = (e) => (e ? fechaHora(e.editado_en || e.enviado_en).fecha : '')

async function cargarProveedores() {
  proveedores.value = (await proveedoresConListas(props.actor)).data
  if (!proveedorId.value) {
    const inicial = proveedores.value.find((p) => p.id === props.proveedorInicial) || proveedores.value.find((p) => p.pendientes) || proveedores.value[0]
    proveedorId.value = inicial?.id ?? null
  }
}

async function cargarListas(mantener = false) {
  listas.value = proveedorId.value ? (await listasDeProveedor(props.actor, proveedorId.value)).data : []
  if (!mantener || !listas.value.some((l) => l.id === listaId.value)) {
    const inicial = listas.value.find((l) => l.id === props.listaInicial) || listas.value.find((l) => l.pendientes) || listas.value[0]
    listaId.value = inicial?.id ?? null
  }
}

// Una sola carga por proveedor + lista (los dos selectores avisan).
let cargado = ''
async function cargarDetalle(forzar = false) {
  const clave = `${proveedorId.value}-${listaId.value}`
  if (!forzar && clave === cargado) return
  cargado = clave
  decisiones.value = {}
  errores.value = {}
  if (!listaId.value || !proveedorId.value) {
    detalle.value = null
    return
  }
  cargando.value = true
  try {
    detalle.value = (await preciosDeProveedor(props.actor, listaId.value, proveedorId.value)).data
  } catch (e) {
    detalle.value = null
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}

watch(proveedorId, async () => {
  await cargarListas()
  await cargarDetalle()
})
watch(listaId, () => cargarDetalle())

function aprobarTodos() {
  for (const i of decidibles.value) decisiones.value[i.ultimo.id] = true
}

async function guardar() {
  errores.value = {}
  const lista = marcadas.value.map(([id, v]) => ({ envio_id: Number(id), aprueba: v === true }))
  if (!lista.length) return ElMessage.warning('Marca al menos un precio como APROBADO o NO ACEPTADO.')
  const no = lista.filter((d) => !d.aprueba).length
  try {
    await ElMessageBox.confirm(
      `Vas a guardar ${lista.length} decisión(es): ${lista.length - no} APROBADO y ${no} NO ACEPTADO. Después no se puede cambiar.`,
      'Guardar decisiones', { confirmButtonText: 'Guardar', cancelButtonText: 'Revisar', type: 'warning' },
    )
  } catch {
    return
  }
  guardando.value = true
  try {
    const r = await decidirPrecios(props.actor, lista)
    ElMessage.success(r.message)
    emit('decidido')
    await Promise.all([cargarProveedores(), cargarListas(true)])
    await cargarDetalle(true)
  } catch (e) {
    if (e?.response?.status === 422 && e.response.data.errors) {
      const mapa = {}
      for (const [k, v] of Object.entries(e.response.data.errors)) mapa[k.replace('decisiones.', '')] = v[0]
      errores.value = mapa
      ElMessage.error('Algunos precios no se pudieron decidir (marcados en rojo). No se guardó nada.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
    }
  } finally {
    guardando.value = false
  }
}

const etiquetaProveedor = (p) => `${p.codigo} · ${p.ruc} · ${p.razon_social}`
const etiquetaLista = (l) => `Lista ${l.numero}${l.estado === 'anulada' ? ' (ANULADA)' : ''} · ${l.avance.cotizados} de ${l.items} con precio${l.pendientes ? ` · ${l.pendientes} por aprobar` : ''}`

onMounted(async () => {
  try {
    await cargarProveedores()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  }
})
defineExpose({ recargar: async () => { await cargarProveedores(); await cargarListas(true); await cargarDetalle(true) } })
</script>

<template>
  <div>
    <div class="flex flex-wrap items-end gap-3 mb-3">
      <div class="campo">
        <label>Seleccionar proveedor</label>
        <el-select v-model="proveedorId" filterable placeholder="RUC, nombre o código" style="width: 440px; max-width: 100%" data-proveedor>
          <el-option v-for="p in proveedores" :key="p.id" :value="p.id" :label="etiquetaProveedor(p)">
            <span>{{ etiquetaProveedor(p) }}</span>
            <el-tag v-if="p.pendientes" size="small" type="warning" class="ml-2">{{ p.pendientes }} por aprobar</el-tag>
          </el-option>
        </el-select>
      </div>
      <div class="campo">
        <label>Lista</label>
        <el-select v-model="listaId" :disabled="!listas.length" placeholder="Elige la lista" style="width: 440px; max-width: 100%" data-lista>
          <el-option v-for="l in listas" :key="l.id" :value="l.id" :label="etiquetaLista(l)" />
        </el-select>
      </div>
      <div v-if="detalle && !anulada && detalle.quien" class="flex gap-2 ml-auto">
        <el-button :icon="Select" :disabled="!decidibles.length" @click="aprobarTodos">Aprobar todos</el-button>
        <el-button type="primary" :icon="Check" :loading="guardando" :disabled="!marcadas.length" @click="guardar">Guardar decisiones{{ marcadas.length ? ` (${marcadas.length})` : '' }}</el-button>
      </div>
    </div>

    <el-empty v-if="!proveedores.length" description="Todavía no se ha enviado ninguna lista a proveedores." />

    <template v-if="detalle">
      <el-alert v-if="anulada" type="error" :closable="false" show-icon class="mb-3" title="Logística anuló esta lista: sus precios ya no se aprueban." :description="`Motivo: ${detalle.motivo_anulacion}`" />
      <div class="flex flex-wrap items-center gap-2 mb-2 text-sm">
        <span class="moneda">MONEDA</span><span class="moneda-valor">{{ detalle.moneda?.codigo }}</span>
        <span class="text-gray-500">{{ detalle.proveedor.razon_social }} · lista {{ detalle.numero }} · {{ detalle.resumen.cotizados }} de {{ detalle.resumen.items }} ítems con precio</span>
        <span v-if="detalle.quien && !anulada" class="ml-auto text-xs" data-por-decidir>
          <strong>{{ decidibles.length }}</strong> {{ decidibles.length === 1 ? 'precio te toca' : 'precios te tocan' }} decidir
        </span>
        <span v-else-if="!detalle.quien" class="ml-auto text-xs text-gray-500">Solo consulta: aquí no apruebas precios.</span>
      </div>

      <section v-loading="cargando" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table :data="detalle.items" row-key="id" border size="small" class="tabla-excel" data-aprobar-tabla>
          <el-table-column type="expand" width="32" fixed>
            <template #default="{ row }">
              <div class="px-6 py-2">
                <p class="text-xs font-semibold mb-1">Historial de envíos del ítem {{ row.item }}</p>
                <p v-if="!row.historial.length" class="text-xs text-gray-500">Este proveedor aún no puso precio.</p>
                <table v-else class="historial">
                  <tr><th>Envío</th><th>Precio</th><th>Motivo</th><th>Enviado</th><th>Estado</th><th>Decisión</th></tr>
                  <tr v-for="e in row.historial" :key="e.id">
                    <td>{{ e.envio === 1 ? 'Primero' : `Actualización ${e.envio - 1}` }}</td>
                    <td>{{ dinero(e.precio) }} {{ e.incluye_igv ? 'incl. IGV' : '+ IGV' }}</td>
                    <td>{{ e.motivo }}</td>
                    <td>{{ fechaHora(e.editado_en || e.enviado_en).texto }}</td>
                    <td><el-tag size="small" :type="TIPO[e.estado]">{{ ESTADO[e.estado] }}</el-tag></td>
                    <td>
                      <span v-if="e.admin_estado">Adm.: {{ e.admin_nombre }} ({{ ESTADO[e.admin_estado] }}) </span>
                      <span v-if="e.gerente_estado">Gerente: {{ e.gerente_nombre }} ({{ ESTADO[e.gerente_estado] }})</span>
                      <span v-if="e.pendiente_de" class="text-amber-600">Falta {{ QUIEN[e.pendiente_de] }}</span>
                    </td>
                  </tr>
                </table>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="Ítem" prop="item" width="52" align="center" fixed />
          <el-table-column label="Descripción" prop="descripcion" min-width="190" fixed />
          <el-table-column label="Unidad de medida" prop="unidad" width="95" />
          <el-table-column label="Cantidad" width="78" align="right">
            <template #default="{ row }">{{ Number(row.cantidad) }}</template>
          </el-table-column>
          <el-table-column label="Precio incluido IGV" width="110" align="right">
            <template #default="{ row }">{{ row.primero?.incluye_igv ? dinero(row.primero.precio) : '' }}</template>
          </el-table-column>
          <el-table-column label="Precio más IGV" width="110" align="right">
            <template #default="{ row }">{{ row.primero && !row.primero.incluye_igv ? dinero(row.primero.precio) : '' }}</template>
          </el-table-column>
          <el-table-column label="Total sin IGV" width="105" align="right">
            <template #default="{ row }">{{ totales(row) ? dinero(totales(row).sin.toFixed(2)) : '' }}</template>
          </el-table-column>
          <el-table-column label="Total con IGV" width="105" align="right">
            <template #default="{ row }">{{ totales(row) ? dinero(totales(row).con.toFixed(2)) : '' }}</template>
          </el-table-column>
          <el-table-column label="Comentario" prop="comentario" min-width="110" />
          <el-table-column label="Sugerencia" min-width="120">
            <template #default="{ row }">{{ row.ultimo?.sugerencia }}</template>
          </el-table-column>
          <el-table-column label="Status de primer envío" width="115" align="center" class-name="col-status">
            <template #default="{ row }">
              <el-tag v-if="row.primero" size="small" :type="TIPO[row.primero.estado]">{{ ESTADO[row.primero.estado] }}</el-tag>
            </template>
          </el-table-column>
          <el-table-column label="Actualización de precio" width="115" align="right" class-name="col-act">
            <template #default="{ row }">
              <template v-if="row.ultimo?.envio > 1">{{ dinero(row.ultimo.precio) }} <span class="text-[10px] text-gray-500">{{ row.ultimo.incluye_igv ? 'incl.' : '+ IGV' }}</span></template>
            </template>
          </el-table-column>
          <el-table-column label="Motivo" min-width="130" class-name="col-act">
            <template #default="{ row }">{{ row.ultimo?.envio > 1 ? row.ultimo.motivo : '' }}</template>
          </el-table-column>
          <el-table-column label="Fecha de actualización" width="100" align="center" class-name="col-act">
            <template #default="{ row }">{{ fecha(row.ultimo) }}</template>
          </el-table-column>
          <el-table-column label="Modificado" width="85" align="center" class-name="col-mod">
            <template #default="{ row }">{{ row.ultimo ? (row.ultimo.envio > 1 ? 'SÍ' : 'NO') : '' }}</template>
          </el-table-column>
          <el-table-column label="Resultado de segundo envío" width="120" align="center" class-name="col-res">
            <template #default="{ row }">
              <el-tag v-if="row.ultimo?.envio > 1" size="small" :type="TIPO[row.ultimo.estado]">{{ ESTADO[row.ultimo.estado] }}</el-tag>
            </template>
          </el-table-column>
          <el-table-column label="Aprobar" width="150" align="center" fixed="right" class-name="col-aprobar">
            <template #default="{ row }">
              <template v-if="row.puedo_decidir">
                <el-select v-model="decisiones[row.ultimo.id]" size="small" placeholder="Elegir" clearable :class="['decision', decisiones[row.ultimo.id] === true ? 'si' : decisiones[row.ultimo.id] === false ? 'no' : '']" :data-aprobar="row.item">
                  <el-option :value="true" label="APROBADO" />
                  <el-option :value="false" label="NO ACEPTADO" />
                </el-select>
                <div v-if="row.ultimo.admin_estado" class="text-[10px] text-gray-500 mt-0.5">Adm. {{ row.ultimo.admin_nombre }} aprobó</div>
                <div v-if="errores[row.ultimo.id]" class="msg-error">{{ errores[row.ultimo.id] }}</div>
              </template>
              <template v-else-if="row.ultimo">
                <el-tag v-if="row.ultimo.estado !== 'enviado'" size="small" :type="TIPO[row.ultimo.estado]">{{ ESTADO[row.ultimo.estado] }}</el-tag>
                <span v-else class="text-[11px] text-amber-600">Falta {{ QUIEN[row.ultimo.pendiente_de] }}</span>
              </template>
              <span v-else class="text-[11px] text-gray-400">Sin precio</span>
            </template>
          </el-table-column>
        </el-table>
        <div class="flex justify-end gap-6 px-4 py-2 text-sm border-t border-gray-200 dark:border-gray-800">
          <span>Total sin IGV: <strong>{{ dinero(sumas.sin.toFixed(2)) }}</strong></span>
          <span>Total con IGV: <strong>{{ dinero(sumas.con.toFixed(2)) }}</strong></span>
        </div>
      </section>
      <p class="mt-2 text-xs text-gray-500">
        Los totales usan el último precio enviado. La flecha de la izquierda muestra el historial de cada ítem. Una decisión guardada ya no se cambia:
        si un precio queda NO ACEPTADO, el proveedor puede mandar otro con su motivo.
      </p>
    </template>
  </div>
</template>

<style scoped>
.campo label {
  display: block;
  font-size: 12px;
  color: #6b7280;
  margin-bottom: 2px;
}
.moneda {
  background: #0070c0;
  color: #fff;
  font-weight: 700;
  font-size: 12px;
  padding: 3px 10px;
}
.moneda-valor {
  background: #c55a11;
  color: #fff;
  font-weight: 700;
  font-size: 12px;
  padding: 3px 14px;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th.col-status) {
  background-color: #ffc000 !important;
  color: #000;
}
.tabla-excel :deep(.el-table__header th.col-act) {
  background-color: #ff0000 !important;
}
.tabla-excel :deep(.el-table__header th.col-mod) {
  background-color: #a6a6a6 !important;
}
.tabla-excel :deep(.el-table__header th.col-res) {
  background-color: #00b0f0 !important;
}
.tabla-excel :deep(.el-table__header th.col-aprobar) {
  background-color: #00b050 !important;
}
.decision.si :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-success) inset;
  background: #f0f9eb;
}
.decision.no :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
  background: #fef0f0;
}
.historial {
  font-size: 12px;
  border-collapse: collapse;
}
.historial th,
.historial td {
  border: 1px solid #e5e7eb;
  padding: 3px 8px;
  text-align: left;
}
.historial th {
  background: #f3f4f6;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 11px;
  line-height: 1.3;
  white-space: normal;
}
</style>
