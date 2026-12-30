<script setup>
/**
 * «Resumen de horómetro» de un equipo pesado, como la hoja modelo: una fila por
 * día y los turnos DÍA y NOCHE lado a lado. Lo arma el servidor (solo partes aprobados).
 */
defineProps({ r: { type: Object, required: true } })
const TURNOS = [['dia', 'DÍA'], ['noche', 'NOCHE']]
const GRUPOS = ['HORÓMETRO', 'HORAS PRODUCTIVAS', 'TIEMPO NO PRODUCTIVO']
const TOTALES = [['horometro', 'Horómetro', 'bg-[#bdd7ee]'], ['productivas', 'Horas productivas', 'bg-[#ffe699]'], ['no_productivas', 'Tiempo no productivo', 'bg-[#c6e0b4]']]
const COLOR = { 2: 'bg-[#bdd7ee] text-black', 5: 'bg-[#ffe699] text-black', 8: 'bg-[#c6e0b4] text-black' }
const num = (v) => (v === null || v === undefined ? '' : Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }))
const fecha = (f) => f.split('-').reverse().join('/')
const TH = 'bg-[#002060] text-white border border-gray-400 px-1.5 py-1 font-medium text-center'
const TD = 'border border-gray-300 dark:border-gray-700 px-1.5 py-1'
</script>

<template>
  <div class="space-y-3" data-resumen-horometro>
    <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 px-4 py-3 text-sm flex flex-wrap gap-x-6 gap-y-1" data-ficha>
      <span><b>{{ r.codigo }}</b> · {{ r.equipo }} ({{ r.tipo }})</span>
      <span>Proveedor: <b>{{ r.proveedor || '—' }}</b></span>
      <span>Del {{ fecha(r.desde) }} al {{ fecha(r.hasta) }}</span>
      <span>Partes aprobados: <b>{{ r.partes }}</b></span>
    </div>
    <p v-if="r.aviso" class="text-sm text-amber-600" data-sin-contar>{{ r.aviso }}</p>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
      <div v-for="[k, t, c] in TOTALES" :key="k" :class="c" class="rounded-lg px-4 py-2 text-black" :data-total="k">
        <div class="text-xs">{{ t }}</div>
        <div class="text-lg font-bold">{{ num(r.totales.ambos[k]) }} h</div>
        <div class="text-xs">Día {{ num(r.totales.dia[k]) }} · Noche {{ num(r.totales.noche[k]) }}</div>
      </div>
    </div>
    <div class="overflow-auto max-h-[75vh]">
      <table class="w-full border-collapse text-xs bg-white dark:bg-gray-900" data-tabla-horometro>
        <thead class="sticky top-0 z-10">
          <tr><th v-for="[k, t] in TURNOS" :key="k" colspan="11" :class="TH">TURNO {{ t }}</th></tr>
          <tr>
            <template v-for="[k] in TURNOS" :key="k">
              <th rowspan="2" :class="TH">DÍA</th>
              <th v-for="g in GRUPOS" :key="g" colspan="3" :class="TH">{{ g }}</th>
              <th rowspan="2" :class="TH">OBSERVACIONES</th>
            </template>
          </tr>
          <tr>
            <template v-for="[k] in TURNOS" :key="k">
              <template v-for="g in GRUPOS" :key="g"><th v-for="t in ['INICIAL', 'FINAL', 'TOTAL']" :key="t" :class="TH">{{ t }}</th></template>
            </template>
          </tr>
        </thead>
        <tbody>
          <template v-for="d in r.dias" :key="d.fecha">
            <tr v-for="(f, i) in d.filas" :key="i" :data-dia="d.fecha">
              <template v-for="[k] in TURNOS" :key="k">
                <td :class="[TD, k === 'noche' ? '!border-l-4 !border-l-[#002060]' : '']" class="text-center font-medium">{{ i === 0 ? d.dia : '' }}</td>
                <td v-for="c in 9" :key="c" :class="[TD, COLOR[c - 1]]" class="text-right whitespace-nowrap">{{ num(f[k]?.[c - 1]) }}</td>
                <td :class="TD" class="min-w-40">{{ f[k]?.[9] }}</td>
              </template>
            </tr>
          </template>
          <tr class="font-bold" data-fila-total>
            <template v-for="[k] in TURNOS" :key="k">
              <td colspan="3" :class="[TD, k === 'noche' ? '!border-l-4 !border-l-[#002060]' : '']" class="text-center">TOTAL</td>
              <template v-for="([t, , c], i) in TOTALES" :key="t">
                <td v-if="i" colspan="2" :class="TD" />
                <td :class="[TD, c]" class="text-right text-black">{{ num(r.totales[k][t]) }}</td>
              </template>
              <td :class="TD" />
            </template>
          </tr>
        </tbody>
      </table>
    </div>
    <p class="text-xs text-gray-500">Solo cuentan los partes diarios aprobados. El tiempo con el motor apagado no se resta, porque el horómetro no avanza.</p>
  </div>
</template>
