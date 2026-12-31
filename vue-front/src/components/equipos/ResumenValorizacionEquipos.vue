<script setup>
import { computed } from 'vue'

/** «Hoja resumen de valorización»: contratado, acumulado anterior, periodo actual y acumulado actual. Lo calcula el servidor. */
const props = defineProps({ hoja: { type: Object, required: true } })
const GRUPOS = [['anterior', 'ACUMULADO ANTERIOR'], ['actual', 'PERIODO ACTUAL'], ['acumulado', 'ACUMULADO ACTUAL']]
const TODO = [['total', 'Total'], ['penalidad', 'PENALIDAD POR DISPONIBILIDAD', '-'], ['ajustes', 'OTRAS CONSIDERACIONES'], ['adelanto', 'ADELANTO'], ['amortizacion', 'AMORTIZACIÓN DEL ADELANTO', '-'], ['facturar', 'Total a facturar'], ['igv', 'IGV'], ['pagar', 'TOTAL A PAGAR (inc. IGV)']]
// La línea de otras consideraciones solo sale si hay.
const PIE = computed(() => TODO.filter(([c]) => c !== 'ajustes' || props.hoja.pie.anterior.ajustes || props.hoja.pie.actual.ajustes))
const num = (v) => Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const monto = (v, menos) => (menos && v ? `-${num(v)}` : num(v))
const TH = 'bg-[#002060] text-white border border-gray-400 px-2 py-1 font-medium text-center'
const TD = 'border border-gray-300 dark:border-gray-700 px-2 py-1'
</script>

<template>
  <div class="overflow-x-auto">
    <table class="w-full min-w-[980px] border-collapse text-xs bg-white dark:bg-gray-900" data-resumen-valorizacion>
      <thead>
        <tr><th colspan="3" :class="TH" /><th colspan="3" :class="TH">PRESUPUESTO</th><th v-for="[k, t] in GRUPOS" :key="k" colspan="2" :class="TH">{{ t }}</th></tr>
        <tr>
          <th v-for="t in ['ÍTEM', 'CONCEPTO', 'UNID', 'Cantidad', 'Costo unitario', 'Total']" :key="t" :class="TH">{{ t }}</th>
          <template v-for="[k] in GRUPOS" :key="k"><th :class="TH">Cantidad</th><th :class="TH">Monto</th></template>
        </tr>
      </thead>
      <tbody>
        <tr class="font-semibold bg-gray-100 dark:bg-gray-800"><td :class="TD" class="text-center">1</td><td :class="TD" colspan="11">ALQUILER DE EQUIPOS</td></tr>
        <tr v-for="(f, i) in hoja.resumen" :key="f.item_id" class="text-right" :data-resumen-item="i + 1">
          <td :class="TD" class="text-center">1.{{ i + 1 }}</td><td :class="TD" class="text-left">{{ f.concepto }}</td><td :class="TD" class="text-center">{{ f.unidad }}</td>
          <td :class="TD">{{ num(f.contratado.cantidad) }}</td><td :class="TD">{{ num(f.contratado.precio) }}</td><td :class="TD">{{ num(f.contratado.monto) }}</td>
          <template v-for="[k] in GRUPOS" :key="k"><td :class="TD">{{ num(f[k].cantidad) }}</td><td :class="TD">{{ num(f[k].monto) }}</td></template>
        </tr>
        <tr v-for="[c, t, menos] in PIE" :key="c" class="text-right" :class="{ 'font-semibold': ['total', 'facturar'].includes(c), 'font-bold bg-[#bdd7ee] text-black': c === 'pagar' }" :data-pie="c">
          <td :class="TD" colspan="5" class="text-left">{{ c === 'igv' ? `${t} ${hoja.contrato.igv}%` : t }}</td>
          <td :class="TD">{{ monto(hoja.pie.contratado[c], menos) }}</td>
          <td v-for="[k] in GRUPOS" :key="k" colspan="2" :class="TD" :data-pie-de="k">{{ monto(hoja.pie[k][c], menos) }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
