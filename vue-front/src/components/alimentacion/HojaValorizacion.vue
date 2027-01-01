<script setup>
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/** La hoja de una valorización de alimentación: resumen por comida y detalle por día. */
defineProps({ hoja: { type: Object, required: true } })
const COMIDAS = { desayuno: 'DESAYUNO', almuerzo: 'ALMUERZO', cena: 'CENA' }
</script>

<template>
  <div>
    <div class="overflow-x-auto">
      <table class="hoja w-full min-w-[560px] text-sm" data-resumen>
        <thead><tr><th>DESCRIPCIÓN</th><th class="w-24">PLATOS</th><th class="w-40">PRECIO S/ {{ hoja.incluye_igv ? '(con IGV)' : '(sin IGV)' }}</th><th class="w-36">IMPORTE S/</th></tr></thead>
        <tbody>
          <tr v-for="(r, i) in hoja.resumen" :key="i"><td>{{ r.texto }}</td><td class="text-center">{{ r.platos }}</td><td class="text-right">{{ dinero(r.precio) }}</td><td class="text-right">{{ dinero(r.importe) }}</td></tr>
          <tr><td colspan="3" class="text-right">SUBTOTAL{{ hoja.incluye_igv ? ' (sin IGV)' : '' }}</td><td class="text-right">{{ dinero(hoja.subtotal) }}</td></tr>
          <tr><td colspan="3" class="text-right">IGV ({{ Number(hoja.igv_pct) }}%)</td><td class="text-right">{{ dinero(hoja.igv) }}</td></tr>
          <tr class="total"><td colspan="3" class="text-right">TOTAL A PAGAR</td><td class="text-right" data-total>{{ dinero(hoja.total) }}</td></tr>
        </tbody>
      </table>
    </div>
    <h4 class="mb-1 mt-3 text-sm font-semibold">Detalle por día</h4>
    <div class="max-h-[34vh] overflow-auto">
      <table class="hoja w-full min-w-[760px] text-xs" data-detalle>
        <thead class="sticky top-0"><tr><th>FECHA</th><th>PEDIDO</th><th>COMIDA</th><th>PEDIDOS</th><th>CONFORMES</th><th>VALORIZAR</th><th class="w-48">COMENTARIO</th><th>A PAGAR</th><th>PRECIO</th><th>IMPORTE</th></tr></thead>
        <tbody>
          <tr v-for="(f, i) in hoja.filas" :key="i">
            <td class="text-center">{{ fechaCorta(f.fecha) }}</td><td class="text-center">{{ f.pedido }}</td><td>{{ COMIDAS[f.comida] }}</td><td class="text-center">{{ f.pedidos }}</td><td class="text-center">{{ f.conforme }}</td>
            <td class="text-center"><b :class="f.valorizar ? 'text-green-700' : 'text-red-600'">{{ f.valorizar ? 'SI' : 'NO' }}</b></td><td>{{ f.comentario }}</td>
            <td class="text-center">{{ f.platos }}</td><td class="text-right">{{ f.precio === null ? '—' : dinero(f.precio) }}</td><td class="text-right">{{ dinero(f.importe) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.hoja { border-collapse: collapse; }
.hoja th, .hoja td { border: 1px solid #cbd5e1; padding: 3px 8px; }
.hoja th { background: #002060; color: #fff; font-size: 11px; }
.total td { background: #ffff00; color: #111; font-weight: 700; }
</style>
