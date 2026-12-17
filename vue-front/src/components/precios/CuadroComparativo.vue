<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { listasEnviadas, cuadroComparativo } from '@/api/preciosProveedor'

/**
 * Cuadro comparativo de una lista: cada ítem con el último precio de cada
 * proveedor. En verde, el más barato (sin IGV) entre los que no fueron
 * rechazados.
 */
const props = defineProps({
  actor: { type: String, required: true },
  listaInicial: { type: Number, default: null },
})
const emit = defineEmits(['lista'])

const listas = ref([])
const listaId = ref(null)
const datos = ref(null)
const cargando = ref(false)
const verConIgv = ref(false)

const ESTADO = { enviado: 'ENVIADO', aprobado: 'APROBADO', no_aceptado: 'NO ACEPTADO' }
const simbolo = computed(() => datos.value?.moneda?.simbolo || '')
const dinero = (n, dec = 2) => (n == null ? '' : `${simbolo.value} ${Number(n).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: dec })}`)
const unitario = (c) => (verConIgv.value ? c.unitario_con_igv : c.unitario_sin_igv)
const total = (c) => (verConIgv.value ? c.total_con_igv : c.total_sin_igv)
const totalProveedor = (p) => (verConIgv.value ? p.totales.con_igv : p.totales.sin_igv)
// Total si se compra cada ítem al mejor precio.
const totalMejor = computed(() => (datos.value?.items || []).reduce((s, i) => {
  const mejor = Object.values(i.precios).find((c) => c.mejor)
  return s + (mejor ? Number(total(mejor)) : 0)
}, 0))

async function cargarListas() {
  listas.value = (await listasEnviadas(props.actor)).data
  if (!listaId.value) listaId.value = (listas.value.find((l) => l.id === props.listaInicial) || listas.value[0])?.id ?? null
}
async function cargar() {
  if (!listaId.value) {
    datos.value = null
    return
  }
  cargando.value = true
  try {
    datos.value = (await cuadroComparativo(props.actor, listaId.value)).data
  } catch (e) {
    datos.value = null
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
watch(listaId, (id) => {
  emit('lista', id)
  cargar()
})
onMounted(() => cargarListas().catch((e) => ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')))
defineExpose({ recargar: cargar })
</script>

<template>
  <div>
    <div class="flex flex-wrap items-end gap-3 mb-3">
      <div class="campo">
        <label>Lista</label>
        <el-select v-model="listaId" filterable placeholder="Elige la lista" style="width: 380px; max-width: 100%" data-comparar-lista>
          <el-option v-for="l in listas" :key="l.id" :value="l.id" :label="`Lista ${l.numero}${l.estado === 'anulada' ? ' (ANULADA)' : ''} · ${l.items} ítems · ${l.proveedores} proveedor(es)`" />
        </el-select>
      </div>
      <el-radio-group v-model="verConIgv" size="small" class="mb-1">
        <el-radio-button :value="false">Precios sin IGV</el-radio-button>
        <el-radio-button :value="true">Precios con IGV</el-radio-button>
      </el-radio-group>
    </div>
    <el-empty v-if="!listas.length" description="Todavía no hay listas enviadas a proveedores." />

    <template v-if="datos">
      <el-alert v-if="datos.estado === 'anulada'" type="error" :closable="false" show-icon class="mb-3" :title="`Lista anulada. Motivo: ${datos.motivo_anulacion}`" />
      <el-empty v-if="!datos.proveedores.length" description="Esta lista no se envió a ningún proveedor." />
      <div v-else v-loading="cargando" class="overflow-x-auto bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70">
        <table class="comparativo" data-comparativo>
          <thead>
            <tr>
              <th rowspan="2" class="fijo">Ítem</th>
              <th rowspan="2" class="fijo desc">Descripción</th>
              <th rowspan="2">Unidad</th>
              <th rowspan="2">Cantidad</th>
              <th v-for="p in datos.proveedores" :key="p.id" colspan="2" class="prov" :title="`RUC ${p.ruc}`">
                {{ p.codigo }} · {{ p.razon_social }}
              </th>
            </tr>
            <tr>
              <template v-for="p in datos.proveedores" :key="p.id">
                <th class="sub">P. unitario</th>
                <th class="sub">Total</th>
              </template>
            </tr>
          </thead>
          <tbody>
            <tr v-for="i in datos.items" :key="i.id">
              <td class="fijo text-center">{{ i.item }}</td>
              <td class="fijo desc">{{ i.descripcion }}<div v-if="i.comentario" class="text-[10px] text-gray-500">{{ i.comentario }}</div></td>
              <td>{{ i.unidad }}</td>
              <td class="num">{{ Number(i.cantidad) }}</td>
              <template v-for="p in datos.proveedores" :key="p.id">
                <template v-if="i.precios[p.id]">
                  <td class="num" :class="{ mejor: i.precios[p.id].mejor, rechazado: i.precios[p.id].estado === 'no_aceptado' }" :data-celda="`${i.item}-${p.codigo}`">
                    {{ dinero(unitario(i.precios[p.id]), 4) }}
                    <div class="estado">{{ ESTADO[i.precios[p.id].estado] }}{{ i.precios[p.id].modificado ? ' · MODIF.' : '' }}</div>
                    <div v-if="i.precios[p.id].sugerencia" class="estado">{{ i.precios[p.id].sugerencia }}</div>
                  </td>
                  <td class="num" :class="{ mejor: i.precios[p.id].mejor, rechazado: i.precios[p.id].estado === 'no_aceptado' }">{{ dinero(total(i.precios[p.id])) }}</td>
                </template>
                <td v-else colspan="2" class="vacio">Sin precio</td>
              </template>
            </tr>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="4" class="text-right fijo-pie">Total {{ verConIgv ? 'con' : 'sin' }} IGV</td>
              <td v-for="p in datos.proveedores" :key="p.id" colspan="2" class="num" :data-total="p.codigo">
                <strong>{{ dinero(totalProveedor(p)) }}</strong>
                <div class="estado">{{ p.totales.cotizados }} de {{ datos.items.length }} ítems · {{ p.totales.mejores }} mejor precio</div>
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
      <p class="mt-2 text-sm" data-total-mejor>
        Comprando cada ítem al mejor precio: <strong>{{ dinero(totalMejor) }}</strong> ({{ verConIgv ? 'con' : 'sin' }} IGV).
      </p>
      <p class="text-xs text-gray-500">
        Se compara el último precio que envió cada proveedor (aprobado o por aprobar). En verde, el más barato de cada ítem; los NO ACEPTADO (en rojo) no cuentan ni suman al total del proveedor.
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
.comparativo {
  border-collapse: collapse;
  font-size: 12px;
  min-width: 100%;
}
.comparativo th,
.comparativo td {
  border: 1px solid #e5e7eb;
  padding: 4px 8px;
  vertical-align: top;
}
.comparativo thead th {
  background: #002060;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  white-space: nowrap;
}
.comparativo thead th.prov {
  background: #0070c0;
  text-align: center;
}
.comparativo thead th.sub {
  background: #dbeafe;
  color: #1e3a8a;
}
.comparativo .desc {
  min-width: 180px;
}
.comparativo .num {
  text-align: right;
  white-space: nowrap;
}
.comparativo .mejor {
  background: #e2f0d9;
  color: #166534;
  font-weight: 600;
}
.comparativo .rechazado {
  background: #fef0f0;
  color: #b91c1c;
  text-decoration: line-through;
}
.comparativo .vacio {
  text-align: center;
  color: #9ca3af;
}
.comparativo .estado {
  font-size: 10px;
  font-weight: 400;
  color: #6b7280;
  text-decoration: none;
}
.comparativo tfoot td {
  background: #f3f4f6;
}
</style>
