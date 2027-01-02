<script setup>
import { ref, onMounted } from 'vue'
import { controlCorporativo } from '@/api/presupuestosCorporativos'
import { fechaCorta } from '@/utils/requerimiento'
import { soles } from '@/utils/presupuestoCorporativo'

/** Lo presupuestado contra lo gastado, por partida; al tocar una, sus compras. */
const props = defineProps({ id: { type: Number, required: true } })
const datos = ref(null)
const error = ref('')
const abiertas = ref(new Set())
const COLUMNAS = ['presupuestado', 'gastado', 'en_tramite', 'saldo']
const TIPO = { aprobada: 'success', enviada: 'success', rechazada: 'danger', sin_orden: 'info' }

function tocar(x) {
  if (!x.compras.length) return
  if (!abiertas.value.delete(x.id)) abiertas.value.add(x.id)
}
const falta = (x) => [x.sin_orden && `${x.sin_orden} ${x.sin_orden === 1 ? 'pedido' : 'pedidos'} sin orden todavía`, x.sin_cambio && `${x.sin_cambio} sin tipo de cambio`].filter(Boolean).join(' · ')

onMounted(async () => {
  try {
    datos.value = await controlCorporativo(props.id)
  } catch (e) {
    error.value = e?.response?.data?.message || 'No se pudo cargar el control del gasto.'
  }
})
</script>

<template>
  <div v-loading="!datos && !error" class="min-h-32" data-control>
    <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
    <template v-if="datos">
      <div class="max-h-[54vh] overflow-auto rounded border border-gray-300 dark:border-gray-700">
        <table class="tabla w-full min-w-[760px] text-sm">
          <thead>
            <tr><th class="w-14">ÍTEM</th><th>PARTIDA</th><th class="w-32 !text-right">PRESUPUESTADO</th><th class="w-32 !text-right">GASTADO</th><th class="w-32 !text-right">EN TRÁMITE</th><th class="w-32 !text-right">SALDO</th></tr>
          </thead>
          <tbody>
            <template v-for="g in datos.grupos" :key="g.id">
              <tr class="grupo">
                <td>{{ g.item }}</td><td>{{ g.nombre }}</td>
                <td v-for="c in COLUMNAS" :key="c" class="text-right">{{ soles(g[c]) }}</td>
              </tr>
              <template v-for="x in g.partidas" :key="x.id">
                <tr :data-control-partida="x.item">
                  <td>{{ x.item }}</td>
                  <td>
                    {{ x.nombre }}
                    <el-link v-if="x.compras.length" type="primary" class="ml-1 !text-xs" :data-compras="x.item" @click="tocar(x)">{{ abiertas.has(x.id) ? 'Ocultar' : `Ver compras (${x.compras.length})` }}</el-link>
                    <div v-if="falta(x)" class="text-[11px] leading-tight text-gray-500">{{ falta(x) }}</div>
                  </td>
                  <td v-for="c in COLUMNAS" :key="c" class="text-right" :class="{ 'font-semibold text-red-600': c === 'saldo' && x.saldo < 0 }" :data-celda="c">{{ soles(x[c]) }}</td>
                </tr>
                <tr v-if="abiertas.has(x.id)" :data-detalle="x.item">
                  <td></td>
                  <td colspan="5" class="!p-0">
                    <table class="w-full text-xs">
                      <tr v-for="(c, i) in x.compras" :key="i">
                        <td class="w-32"><div class="whitespace-nowrap font-mono">{{ c.requerimiento }}</div><div class="text-gray-500">{{ fechaCorta(c.fecha) }}</div></td>
                        <td>{{ c.descripcion }}<div class="text-gray-500">{{ c.cantidad.toLocaleString('en-US', { maximumFractionDigits: 3 }) }} {{ c.unidad }} · {{ c.area }}</div></td>
                        <td class="w-52">{{ c.orden || (c.guia ? `Guía ${c.guia}` : '') }}<div class="text-gray-500">{{ c.proveedor }}</div></td>
                        <td class="w-32"><el-tag size="small" effect="plain" :type="TIPO[c.estado] || 'warning'">{{ c.estado_texto }}</el-tag><div v-if="c.paso" class="mt-0.5 leading-tight text-red-600" data-paso>Pasó lo presupuestado. La aprobó {{ c.paso }}.</div></td>
                        <td class="w-28 text-right">{{ c.monto !== null ? soles(c.monto) : c.estado === 'sin_orden' ? '—' : 'Sin tipo de cambio' }}</td>
                      </tr>
                    </table>
                  </td>
                </tr>
              </template>
            </template>
          </tbody>
          <tfoot><tr><td></td><td>TOTAL</td><td v-for="c in COLUMNAS" :key="c" class="text-right" :data-control-total="c">{{ soles(datos.total[c]) }}</td></tr></tfoot>
        </table>
      </div>
      <p class="mt-1 text-xs text-gray-500">Gastado: órdenes aprobadas. En trámite: órdenes que todavía no se aprueban y lo recibido que espera su orden. Todo en soles y con IGV.</p>
    </template>
  </div>
</template>

<style scoped>
.tabla > thead th { position: sticky; top: 0; z-index: 2; background: #002060; color: #fff; font-size: 11px; font-weight: 600; text-align: left; padding: 6px 8px; }
.tabla td { padding: 4px 8px; border-bottom: 1px solid var(--el-border-color-lighter); vertical-align: top; line-height: 1.5; }
.grupo td { font-weight: 600; color: #c00000; background: var(--el-fill-color-light); }
.tabla > tfoot td { position: sticky; bottom: 0; background: #002060; color: #fff; font-weight: 600; }
</style>
