<script setup>
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/** Las dos hojas de una valorización de hospedaje: la de resumen, como la de equipos, y el alojamiento diario. */
defineProps({ hoja: { type: Object, required: true } })
const COLUMNAS = ['anterior', 'actual', 'acumulado']
const PIE = { facturar: 'Total a facturar', igv: 'IGV', pagar: 'TOTAL A PAGAR (inc. IGV)' }
</script>

<template>
  <div>
    <h4 class="mb-1 text-sm font-semibold">Hoja resumen de valorización ({{ hoja.simbolo }})</h4>
    <div class="overflow-x-auto">
      <table class="hoja w-full min-w-[900px] text-xs" data-resumen>
        <thead>
          <tr><th colspan="2" /><th colspan="3">PRESUPUESTO</th><th colspan="2">ACUMULADO ANTERIOR</th><th colspan="2" class="act">PERIODO ACTUAL</th><th colspan="2">ACUMULADO ACTUAL</th></tr>
          <tr><th>CONCEPTO</th><th>UNID</th><th>Cantidad</th><th>Costo unitario</th><th>Total</th><th>Cantidad</th><th>Monto</th><th class="act">Cantidad</th><th class="act">Monto</th><th>Cantidad</th><th>Monto</th></tr>
        </thead>
        <tbody>
          <tr v-for="r in hoja.resumen" :key="r.tipo" :data-tipo="r.tipo">
            <td>{{ r.concepto }}</td><td class="text-center">{{ r.unidad }}</td><td class="text-right">{{ r.contratado.cantidad }}</td><td class="text-right">{{ r.precio === null ? '—' : dinero(r.precio) }}</td><td class="text-right">{{ dinero(r.contratado.monto) }}</td>
            <template v-for="c in COLUMNAS" :key="c"><td class="text-right" :class="{ act: c === 'actual' }">{{ r[c].cantidad }}</td><td class="text-right" :class="{ act: c === 'actual' }">{{ dinero(r[c].monto) }}</td></template>
          </tr>
          <tr v-for="(t, k) in PIE" :key="k" class="font-semibold">
            <td colspan="4">{{ t }}{{ k === 'igv' ? ` ${hoja.igv_pct}%` : '' }}</td><td class="text-right">{{ dinero(hoja.pie.contratado[k]) }}</td>
            <td v-for="c in COLUMNAS" :key="c" colspan="2" class="text-right" :class="{ act: c === 'actual' }" :data-pie="`${c}-${k}`">{{ dinero(hoja.pie[c][k]) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-for="r in hoja.resumen.filter((x) => x.fuente)" :key="r.tipo" class="mt-1 text-[11px] text-gray-500">{{ r.concepto }}: {{ hoja.simbolo }} {{ dinero(r.fuente.precio) }} {{ r.fuente.incluye_igv ? 'con IGV' : 'sin IGV' }} por {{ r.fuente.unidad }}, precio aprobado de la lista {{ r.fuente.lista }} ({{ r.fuente.descripcion }}).</p>

    <h4 class="mb-1 mt-3 text-sm font-semibold">Resumen de alojamiento diario</h4>
    <div class="max-h-[40vh] overflow-auto">
      <table class="hoja diario text-xs" data-diario>
        <thead class="sticky top-0 z-10"><tr><th>ÍTEM</th><th>DNI</th><th class="min-w-44">NOMBRE Y APELLIDOS</th><th>N.º DE HABITACIÓN</th><th v-for="f in hoja.diario.fechas" :key="f" class="noche"><span>{{ fechaCorta(f) }}</span></th></tr></thead>
        <tbody>
          <tr v-for="(p, i) in hoja.diario.personas" :key="i">
            <td class="text-center">{{ i + 1 }}</td><td>{{ p.dni }}</td><td>{{ p.nombre }}</td><td class="text-center">{{ p.habitacion || '—' }}</td>
            <td v-for="(x, j) in p.noches" :key="j" class="text-center" :class="{ 'font-bold text-red-600': x === 0 }">{{ x }}</td>
          </tr>
          <tr v-if="!hoja.diario.personas.length"><td :colspan="4 + hoja.diario.fechas.length" class="text-center text-gray-500">No hay nombres en esas noches.</td></tr>
          <tr class="suma"><td colspan="4">TOTAL DE CONSUMOS (PERSONAS)</td><td v-for="(x, j) in hoja.diario.total" :key="j">{{ x }}</td></tr>
          <tr v-for="h in hoja.diario.habitaciones" :key="h.tipo" class="suma" :data-pagan="h.tipo"><td colspan="4">HABITACIONES QUE SE PAGAN: {{ h.concepto }}</td><td v-for="(x, j) in h.noches" :key="j">{{ x }}</td></tr>
        </tbody>
      </table>
    </div>
    <div v-if="hoja.diario.notas.length" class="mt-2 text-xs" data-notas><b>Observaciones</b><div v-for="(t, i) in hoja.diario.notas" :key="i">{{ t }}</div></div>
  </div>
</template>

<style scoped>
.hoja { border-collapse: collapse; }
.hoja th, .hoja td { border: 1px solid #cbd5e1; padding: 3px 6px; }
.hoja th { background: #002060; color: #fff; font-size: 11px; }
.hoja th.act { background: #ffc000; color: #111; }
.hoja td.act { background: #daf0d0; color: #111; }
.noche { vertical-align: bottom; padding: 4px 2px !important; }
.noche span { writing-mode: vertical-rl; transform: rotate(180deg); font-weight: 500; }
.suma td { background: #d9d9d9; color: #111; font-weight: 700; text-align: center; }
</style>
