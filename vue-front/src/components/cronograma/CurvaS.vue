<script setup>
import { ref, computed } from 'vue'
import { useElementSize } from '@vueuse/core'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { fechaCorta, totalesPorPeriodo, curvaS } from '@/utils/cronograma'

/** Curva S: el avance programado acumulado, periodo por periodo, con su cuadro debajo. */
const props = defineProps({
  filas: { type: Array, required: true },
  periodos: { type: Array, required: true },
  resumen: { type: Object, required: true },
  moneda: { type: String, default: 'PEN' },
})
const ALTO = 340
const M = { arriba: 28, derecha: 64, abajo: 34, izquierda: 52 }
const DIA = 86400000
const caja = ref(null)
const { width } = useElementSize(caja)
const sobre = ref(null) // el periodo señalado

const curva = computed(() => curvaS(totalesPorPeriodo(props.filas, props.periodos), props.resumen.subtotal))
const cuadro = computed(() => curva.value.map((c, i) => ({ ...c, ...props.periodos[i], n: i + 1 })))
const suma = computed(() => ['Costo directo', props.resumen.gastos_generales !== null && 'gastos generales', Number(props.resumen.utilidad) > 0 && 'utilidad', Number(props.resumen.otros_costos) > 0 && 'otros costos'].filter(Boolean).join(' + '))
const dinero = (n) => `${simboloMoneda(props.moneda)} ${numeroS10(n)}`
const pct = (n) => `${numeroS10(n)} %`

const dia = (f) => Date.parse(`${f}T00:00:00Z`)
const inicio = computed(() => dia(props.periodos[0].desde))
const fin = computed(() => dia(props.periodos.at(-1).hasta) + DIA) // el día completo
const ancho = computed(() => Math.max(width.value, 320))
const x = (t) => M.izquierda + ((t - inicio.value) / (fin.value - inicio.value)) * (ancho.value - M.izquierda - M.derecha)
const y = (p) => M.arriba + (1 - p / 100) * (ALTO - M.arriba - M.abajo)

/** El inicio (0 %) y el cierre de cada periodo. */
const puntos = computed(() => [
  { x: x(inicio.value), y: y(0) },
  ...cuadro.value.map((c) => ({ ...c, x: x(dia(c.hasta) + DIA), y: y(c.acumulado) })),
])
const linea = computed(() => puntos.value.map((p, i) => `${i ? 'L' : 'M'}${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '))
const area = computed(() => `${linea.value} L${puntos.value.at(-1).x.toFixed(1)},${y(0)} L${puntos.value[0].x.toFixed(1)},${y(0)} Z`)
/** Las fechas de abajo: si no entran todas, se saltan, y la última siempre va. */
const fechas = computed(() => {
  const n = cuadro.value.length
  const salto = Math.ceil((n * 52) / (ancho.value - M.izquierda - M.derecha))
  return puntos.value.slice(1).filter((_, i) => (n - 1 - i) % salto === 0)
})
const hoy = computed(() => {
  const f = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Lima' }).format(new Date())
  const t = dia(f) + DIA / 2
  return t >= inicio.value && t <= fin.value ? x(t) : null
})
const activo = computed(() => (sobre.value === null ? null : puntos.value[sobre.value]))
function senalar(e) {
  const px = e.clientX - caja.value.getBoundingClientRect().left
  let mejor = 1
  puntos.value.forEach((p, i) => { if (i && Math.abs(p.x - px) < Math.abs(puntos.value[mejor].x - px)) mejor = i })
  sobre.value = mejor
}
const mover = (n) => (sobre.value = Math.min(Math.max((sobre.value ?? 0) + n, 1), cuadro.value.length))
</script>

<template>
  <div data-curva-s>
    <div class="mb-1 flex flex-wrap items-baseline gap-x-5 text-sm">
      <b>Avance programado acumulado</b>
      <span data-total-curva>{{ suma }}, sin IGV: <b>{{ dinero(resumen.subtotal) }}</b></span>
    </div>
    <el-alert v-if="resumen.gastos_generales === null" class="!mb-2" type="info" show-icon :closable="false" title="Esta obra todavía no tiene gastos generales: cuando se suban, la curva los incluirá sola." />
    <div
      ref="caja" class="curva relative" tabindex="0" role="img"
      :aria-label="`Curva S del avance programado, de 0 % a 100 % en ${periodos.length} periodos. Las cifras están en el cuadro de abajo.`"
      @pointermove="senalar" @pointerdown="senalar" @pointerleave="sobre = null" @blur="sobre = null"
      @keydown.right.prevent="mover(1)" @keydown.left.prevent="mover(-1)"
    >
      <svg v-if="width" :width="ancho" :height="ALTO" class="block">
        <g v-for="p in [0, 25, 50, 75, 100]" :key="p">
          <line :x1="M.izquierda" :x2="ancho - M.derecha" :y1="y(p)" :y2="y(p)" class="guia" />
          <text :x="M.izquierda - 8" :y="y(p) + 4" text-anchor="end">{{ p }} %</text>
        </g>
        <text v-for="f in fechas" :key="f.n" :x="f.x" :y="ALTO - 12" text-anchor="middle">{{ fechaCorta(f.hasta, false) }}</text>
        <g v-if="hoy !== null" data-hoy>
          <line :x1="hoy" :x2="hoy" :y1="M.arriba - 6" :y2="y(0)" class="hoy" />
          <text :x="hoy" :y="M.arriba - 12" text-anchor="middle">Hoy</text>
        </g>
        <path :d="area" class="area" />
        <line v-if="activo" :x1="activo.x" :x2="activo.x" :y1="M.arriba" :y2="y(0)" class="cruz" />
        <path :d="linea" class="linea" />
        <circle v-for="(p, i) in puntos" :key="i" :cx="p.x" :cy="p.y" :r="sobre === i && i ? 6 : 4" class="punto" />
        <text :x="puntos.at(-1).x + 10" :y="puntos.at(-1).y + 4" class="final">{{ pct(puntos.at(-1).acumulado) }}</text>
      </svg>
      <div
        v-if="activo" class="globo" data-globo
        :style="{ top: `${Math.min(activo.y + 12, ALTO - 130)}px`, ...(activo.x > ancho / 2 ? { right: `${ancho - activo.x + 12}px` } : { left: `${activo.x + 12}px` }) }"
      >
        <div class="font-semibold">Periodo {{ activo.n }}: {{ fechaCorta(activo.desde, false) }} - {{ fechaCorta(activo.hasta, false) }}</div>
        <div>Acumulado: <b>{{ pct(activo.acumulado) }}</b></div>
        <div>{{ dinero(activo.acumulado_monto) }}</div>
        <div>En el periodo: {{ pct(activo.parcial) }}</div>
        <div>{{ dinero(activo.valorizado) }}</div>
      </div>
    </div>
    <el-table :data="cuadro" border size="small" class="mt-3" data-cuadro-curva>
      <el-table-column label="Periodo" width="90"><template #default="{ row }">{{ row.n }}</template></el-table-column>
      <el-table-column label="Fechas" min-width="190"><template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</template></el-table-column>
      <el-table-column :label="`Valorizado ${simboloMoneda(moneda)}`" min-width="130" align="right"><template #default="{ row }">{{ numeroS10(row.valorizado) }}</template></el-table-column>
      <el-table-column :label="`Acumulado ${simboloMoneda(moneda)}`" min-width="130" align="right"><template #default="{ row }">{{ numeroS10(row.acumulado_monto) }}</template></el-table-column>
      <el-table-column label="% parcial" min-width="100" align="right"><template #default="{ row }">{{ pct(row.parcial) }}</template></el-table-column>
      <el-table-column label="% acumulado" min-width="110" align="right"><template #default="{ row }">{{ pct(row.acumulado) }}</template></el-table-column>
    </el-table>
  </div>
</template>

<style scoped>
.curva { --serie: #4f46e5; --fondo: #f9fafb; touch-action: pan-y; }
html.dark .curva { --serie: #818cf8; --fondo: #030712; }
text { font-size: 12px; fill: var(--el-text-color-secondary); font-variant-numeric: tabular-nums; }
.final { font-weight: 600; fill: var(--el-text-color-primary); }
.guia { stroke: var(--el-border-color-lighter); }
.hoy { stroke: var(--el-text-color-secondary); stroke-dasharray: 4 4; }
.cruz { stroke: var(--el-border-color-darker); }
.linea { fill: none; stroke: var(--serie); stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
.area { fill: var(--serie); opacity: 0.1; }
.punto { fill: var(--serie); stroke: var(--fondo); stroke-width: 2; }
.globo { position: absolute; pointer-events: none; padding: 8px 12px; border-radius: 6px; font-size: 13px; line-height: 1.5; white-space: nowrap; color: var(--el-text-color-primary); background: var(--el-bg-color-overlay); border: 1px solid var(--el-border-color-light); box-shadow: var(--el-box-shadow-light); }
</style>
