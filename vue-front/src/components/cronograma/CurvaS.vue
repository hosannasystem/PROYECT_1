<script setup>
import { ref, computed } from 'vue'
import { useElementSize } from '@vueuse/core'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { fechaCorta, sumarDias, totalesPorPeriodo, curvaS, curvaReal, programadoAl } from '@/utils/cronograma'

/** Curva S: el avance programado y el real (de los reportes diarios aprobados), periodo por periodo, con su cuadro debajo. */
const props = defineProps({
  filas: { type: Array, required: true },
  periodos: { type: Array, required: true },
  resumen: { type: Object, required: true },
  avance: { type: Object, default: null }, // { dias: [{ fecha, monto }], topadas: [ítem] }
  moneda: { type: String, default: 'PEN' },
})
const ALTO = 340
const M = { arriba: 28, derecha: 64, abajo: 34, izquierda: 52 }
const DIA = 86400000
const caja = ref(null)
const { width } = useElementSize(caja)
const sobre = ref(null) // el periodo señalado

const curva = computed(() => curvaS(totalesPorPeriodo(props.filas, props.periodos), props.resumen.subtotal))
/** Con los decimales que se ven, para que la resta cuadre. */
const resta = (a, b) => (Math.round(a * 100) - Math.round(b * 100)) / 100
const real = computed(() => curvaReal(props.avance, props.resumen))
const ultimo = computed(() => props.periodos.at(-1).hasta)
/** Hay avance después de que terminó el cronograma. */
const despues = computed(() => !!real.value && real.value.corte > ultimo.value)
/** Los periodos con lo real a su cierre; el que está en marcha, a la fecha del último reporte y sin diferencia. */
const cuadro = computed(() => {
  const filas = curva.value.map((c, i) => ({ ...c, ...props.periodos[i], n: i + 1 }))
  if (despues.value) filas.push({ ...curva.value.at(-1), valorizado: 0, parcial: 0, n: 'Después', desde: sumarDias(ultimo.value, 1), hasta: real.value.corte })
  return filas.map((f) => {
    if (!real.value || f.desde > real.value.corte) return f
    const cerrado = f.hasta <= real.value.corte
    const r = real.value.en(f.hasta)
    return { ...f, real: r.acumulado, real_monto: r.acumulado_monto, al: cerrado ? null : real.value.corte, diferencia: cerrado ? resta(r.acumulado, f.acumulado) : null }
  })
})
const corte = computed(() => {
  if (!real.value) return null
  const r = real.value.dias.at(-1)
  const programado = programadoAl(curva.value, props.periodos, r.fecha)
  return { ...r, programado, diferencia: resta(r.acumulado, programado) }
})
const conSigno = (n) => `${n >= 0.005 ? '+' : ''}${pct(Math.abs(n) < 0.005 ? 0 : n)}`
const suma = computed(() => ['Costo directo', props.resumen.gastos_generales !== null && 'gastos generales', Number(props.resumen.utilidad) > 0 && 'utilidad', Number(props.resumen.otros_costos) > 0 && 'otros costos'].filter(Boolean).join(' + '))
const dinero = (n) => `${simboloMoneda(props.moneda)} ${numeroS10(n)}`
const pct = (n) => `${numeroS10(n)} %`

const dia = (f) => Date.parse(`${f}T00:00:00Z`)
const inicio = computed(() => Math.min(dia(props.periodos[0].desde), real.value ? dia(real.value.dias[0].fecha) : Infinity))
const fin = computed(() => dia(despues.value ? real.value.corte : ultimo.value) + DIA) // el día completo
const ancho = computed(() => Math.max(width.value, 320))
const x = (t) => M.izquierda + ((t - inicio.value) / (fin.value - inicio.value)) * (ancho.value - M.izquierda - M.derecha)
const y = (p) => M.arriba + (1 - p / 100) * (ALTO - M.arriba - M.abajo)

/** El inicio (0 %) y el cierre de cada periodo. */
const puntos = computed(() => [
  { x: x(dia(props.periodos[0].desde)), y: y(0) },
  ...cuadro.value.map((c) => ({ ...c, x: x(dia(c.hasta) + DIA), y: y(c.acumulado) })),
])
const trazo = (ps) => ps.map((p, i) => `${i ? 'L' : 'M'}${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ')
const linea = computed(() => trazo(puntos.value))
/** La real sube solo los días con reporte: entre uno y otro va plana. */
const puntosReal = computed(() => {
  const ps = [{ x: x(inicio.value), y: y(0) }]
  for (const d of real.value?.dias || []) ps.push({ x: x(dia(d.fecha)), y: ps.at(-1).y }, { x: x(dia(d.fecha) + DIA), y: y(d.acumulado) })
  return ps
})
const finReal = computed(() => puntosReal.value.at(-1))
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
      <b>Avance acumulado</b>
      <span class="curva"><i class="muestra" />Programado</span>
      <span v-if="corte" class="curva"><i class="muestra real" />Real</span>
      <span data-total-curva>{{ suma }}, sin IGV: <b>{{ dinero(resumen.subtotal) }}</b></span>
    </div>
    <p v-if="corte" class="mb-1 flex flex-wrap items-baseline gap-x-5 text-sm" data-avance-real>
      <span>Al <b>{{ fechaCorta(corte.fecha) }}</b> (último reporte diario aprobado):</span>
      <span>Programado <b>{{ pct(corte.programado) }}</b></span>
      <span>Real <b>{{ pct(corte.acumulado) }}</b> ({{ dinero(corte.acumulado_monto) }})</span>
      <b v-if="corte.diferencia <= -0.005" class="text-red-600 dark:text-red-400">Atraso {{ pct(-corte.diferencia) }}</b>
      <b v-else-if="corte.diferencia >= 0.005" class="text-green-700 dark:text-green-400">Adelanto {{ pct(corte.diferencia) }}</b>
      <b v-else>Al día</b>
    </p>
    <p v-else class="mb-1 text-sm text-gray-500" data-avance-real>Avance real: saldrá aquí cuando se apruebe el primer reporte diario.</p>
    <p v-if="despues" class="mb-1 text-sm text-amber-600 dark:text-amber-400" data-avance-despues>Hay avance después del {{ fechaCorta(ultimo) }}, cuando termina este cronograma. Si la obra sigue, hay que modificar sus fechas.</p>
    <p v-if="avance?.topadas.length" class="mb-1 text-sm text-gray-500" data-avance-topadas>Solo se cuenta hasta el metrado del presupuesto. Pasaron: {{ avance.topadas.join(', ') }}.</p>
    <el-alert v-if="resumen.gastos_generales === null" class="!mb-2" type="info" show-icon :closable="false" title="Esta obra todavía no tiene gastos generales: cuando se suban, la curva los incluirá sola." />
    <div
      ref="caja" class="curva relative" tabindex="0" role="img"
      :aria-label="`Curva S del avance programado, de 0 % a 100 % en ${periodos.length} periodos${corte ? `, y del avance real, que va en ${pct(corte.acumulado)}` : ''}. Las cifras están en el cuadro de abajo.`"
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
        <g v-if="corte" data-linea-real>
          <path :d="trazo(puntosReal)" class="linea real" />
          <circle :cx="finReal.x" :cy="finReal.y" r="4" class="punto real" />
          <text :x="finReal.x + 10" :y="finReal.y + (corte.diferencia < 0 ? (corte.acumulado < 4 ? -8 : 14) : -8)" class="final">{{ pct(corte.acumulado) }}</text>
        </g>
        <text :x="puntos.at(-1).x + 10" :y="puntos.at(-1).y + 4" class="final">{{ pct(puntos.at(-1).acumulado) }}</text>
      </svg>
      <div
        v-if="activo" class="globo" data-globo
        :style="{ top: `${Math.min(activo.y + 12, ALTO - 150)}px`, ...(activo.x > ancho / 2 ? { right: `${ancho - activo.x + 12}px` } : { left: `${activo.x + 12}px` }) }"
      >
        <div class="font-semibold">{{ activo.n > 0 ? `Periodo ${activo.n}` : activo.n }}: {{ fechaCorta(activo.desde, false) }} - {{ fechaCorta(activo.hasta, false) }}</div>
        <div>Programado: <b>{{ pct(activo.acumulado) }}</b> · {{ dinero(activo.acumulado_monto) }}</div>
        <div>En el periodo: {{ pct(activo.parcial) }} · {{ dinero(activo.valorizado) }}</div>
        <div v-if="activo.real !== undefined">Real{{ activo.al ? ` al ${fechaCorta(activo.al, false)}` : '' }}: <b>{{ pct(activo.real) }}</b> · {{ dinero(activo.real_monto) }}</div>
      </div>
    </div>
    <el-table :data="cuadro" border size="small" class="mt-3" data-cuadro-curva>
      <el-table-column label="Periodo" width="90"><template #default="{ row }">{{ row.n }}</template></el-table-column>
      <el-table-column label="Fechas" min-width="190"><template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</template></el-table-column>
      <el-table-column :label="`Valorizado ${simboloMoneda(moneda)}`" min-width="130" align="right"><template #default="{ row }">{{ numeroS10(row.valorizado) }}</template></el-table-column>
      <el-table-column :label="`Acumulado ${simboloMoneda(moneda)}`" min-width="130" align="right"><template #default="{ row }">{{ numeroS10(row.acumulado_monto) }}</template></el-table-column>
      <el-table-column label="% parcial" min-width="100" align="right"><template #default="{ row }">{{ pct(row.parcial) }}</template></el-table-column>
      <el-table-column label="% acumulado" min-width="110" align="right"><template #default="{ row }">{{ pct(row.acumulado) }}</template></el-table-column>
      <template v-if="corte">
        <el-table-column :label="`Real acumulado ${simboloMoneda(moneda)}`" min-width="130" align="right"><template #default="{ row }">{{ row.real === undefined ? '' : numeroS10(row.real_monto) }}</template></el-table-column>
        <el-table-column label="% real acumulado" min-width="120" align="right">
          <template #default="{ row }"><template v-if="row.real !== undefined"><b>{{ pct(row.real) }}</b><div v-if="row.al" class="text-xs text-gray-500">al {{ fechaCorta(row.al, false) }}</div></template></template>
        </el-table-column>
        <el-table-column label="Diferencia" min-width="100" align="right">
          <template #default="{ row }"><span v-if="row.diferencia !== null && row.diferencia !== undefined" :class="row.diferencia <= -0.005 ? 'text-red-600 dark:text-red-400' : row.diferencia >= 0.005 ? 'text-green-700 dark:text-green-400' : ''">{{ conSigno(row.diferencia) }}</span></template>
        </el-table-column>
      </template>
    </el-table>
  </div>
</template>

<style scoped>
.curva { --serie: #4f46e5; --real: #059669; --fondo: #f9fafb; }
.curva[role='img'] { touch-action: pan-y; }
html.dark .curva { --serie: #818cf8; --real: #34d399; --fondo: #030712; }
.muestra { display: inline-block; margin-right: 6px; vertical-align: middle; width: 16px; height: 3px; border-radius: 2px; background: var(--serie); }
.muestra.real { background: var(--real); }
text { font-size: 12px; fill: var(--el-text-color-secondary); font-variant-numeric: tabular-nums; }
.final { font-weight: 600; fill: var(--el-text-color-primary); }
.guia { stroke: var(--el-border-color-lighter); }
.hoy { stroke: var(--el-text-color-secondary); stroke-dasharray: 4 4; }
.cruz { stroke: var(--el-border-color-darker); }
.linea { fill: none; stroke: var(--serie); stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
.area { fill: var(--serie); opacity: 0.1; }
.punto { fill: var(--serie); stroke: var(--fondo); stroke-width: 2; }
.linea.real { stroke: var(--real); }
.punto.real { fill: var(--real); }
.globo { position: absolute; pointer-events: none; padding: 8px 12px; border-radius: 6px; font-size: 13px; line-height: 1.5; white-space: nowrap; color: var(--el-text-color-primary); background: var(--el-bg-color-overlay); border: 1px solid var(--el-border-color-light); box-shadow: var(--el-box-shadow-light); }
</style>
