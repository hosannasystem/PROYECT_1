<script setup>
import { ref, computed } from 'vue'
import { useElementSize } from '@vueuse/core'

/** Columnas de uno o varios montos por día, mes o valorización; las cifras completas van en el cuadro de al lado. */
const props = defineProps({
  filas: { type: Array, required: true }, // [{ clave, etiqueta, corta, monto (o valores: uno por serie), detalle: [texto] }]
  series: { type: Array, default: () => [{ color: 'gastado' }] }, // [{ texto, color: 'gastado' | 'valorizado' | 'previsto' }]
  dinero: { type: Function, required: true },
  descripcion: { type: String, required: true },
})
const ALTO = 260
const M = { arriba: 26, derecha: 12, abajo: 28, izquierda: 64 }
const caja = ref(null)
const { width } = useElementSize(caja)
const sobre = ref(null)
const ancho = computed(() => Math.max(width.value, 280))
const valores = computed(() => props.filas.map((f) => (f.valores || [f.monto]).map(Number)))
const montos = computed(() => valores.value.flat())
/** El eje termina en un número redondo (1, 2 o 5 por una potencia de 10). */
const paso = computed(() => {
  const rango = Math.max(1, ...montos.value) - Math.min(0, ...montos.value)
  const p = 10 ** Math.floor(Math.log10(rango / 4))
  return [1, 2, 5, 10].map((n) => n * p).find((n) => rango / n <= 5)
})
const techo = computed(() => Math.max(paso.value, Math.ceil(Math.max(0, ...montos.value) / paso.value) * paso.value))
const piso = computed(() => Math.floor(Math.min(0, ...montos.value) / paso.value) * paso.value)
const marcas = computed(() => Array.from({ length: Math.round((techo.value - piso.value) / paso.value) + 1 }, (_, i) => piso.value + i * paso.value))
const y = (v) => M.arriba + ((techo.value - v) / (techo.value - piso.value)) * (ALTO - M.arriba - M.abajo)
const banda = computed(() => (ancho.value - M.izquierda - M.derecha) / props.filas.length)
const x = (i) => M.izquierda + banda.value * (i + 0.5)
const cuantas = computed(() => props.series.length)
const grosor = computed(() => Math.min(24, Math.max(2, (banda.value * (cuantas.value > 1 ? 0.8 : 1)) / cuantas.value - 2)))
/** Redonda solo en la punta. */
function columna(i, k) {
  const v = valores.value[i][k]
  const centro = x(i) + (k - (cuantas.value - 1) / 2) * (grosor.value + 2)
  const [base, punta] = [y(0), y(v)]
  const r = Math.min(4, grosor.value / 2, Math.abs(base - punta))
  const s = v < 0 ? -1 : 1
  const [a, b] = [centro - grosor.value / 2, centro + grosor.value / 2]
  return `M${a},${base} L${a},${punta + s * r} Q${a},${punta} ${a + r},${punta} L${b - r},${punta} Q${b},${punta} ${b},${punta + s * r} L${b},${base} Z`
}
const mayor = computed(() => montos.value.indexOf(Math.max(...montos.value)))
const salto = computed(() => Math.max(1, Math.ceil(56 / banda.value)))
const eje = (v) => v.toLocaleString('en-US')
const senalar = (e) => {
  const i = Math.floor((e.clientX - caja.value.getBoundingClientRect().left - M.izquierda) / banda.value)
  sobre.value = i >= 0 && i < props.filas.length ? i : null
}
const mover = (n) => (sobre.value = Math.min(Math.max((sobre.value ?? (n > 0 ? -1 : props.filas.length)) + n, 0), props.filas.length - 1))
</script>

<template>
  <div>
  <div v-if="cuantas > 1" class="columnas mb-1 flex flex-wrap gap-x-5 text-sm"><span v-for="s in series" :key="s.texto"><i class="muestra" :class="s.color" />{{ s.texto }}</span></div>
  <div
    ref="caja" class="columnas relative" tabindex="0" role="img" :aria-label="descripcion" data-columnas
    @pointermove="senalar" @pointerdown="senalar" @pointerleave="sobre = null" @blur="sobre = null"
    @keydown.right.prevent="mover(1)" @keydown.left.prevent="mover(-1)"
  >
    <svg v-if="width" :width="ancho" :height="ALTO" class="block">
      <g v-for="v in marcas" :key="v">
        <line :x1="M.izquierda" :x2="ancho - M.derecha" :y1="y(v)" :y2="y(v)" class="guia" />
        <text :x="M.izquierda - 8" :y="y(v) + 4" text-anchor="end">{{ eje(v) }}</text>
      </g>
      <rect v-if="sobre !== null" :x="x(sobre) - banda / 2" :y="M.arriba" :width="banda" :height="ALTO - M.arriba - M.abajo" class="banda" />
      <template v-for="(f, i) in filas" :key="f.clave">
        <template v-for="(s, k) in series" :key="k"><path v-if="valores[i][k]" :d="columna(i, k)" class="barra" :class="s.color" /></template>
        <text v-if="i % salto === 0" :x="x(i)" :y="ALTO - 8" text-anchor="middle">{{ f.corta }}</text>
      </template>
      <text v-if="cuantas === 1 && montos[mayor] > 0" :x="Math.min(Math.max(x(mayor), M.izquierda + 40), ancho - 50)" :y="y(montos[mayor]) - 6" text-anchor="middle" class="valor">{{ dinero(filas[mayor].monto) }}</text>
    </svg>
    <div v-if="sobre !== null" class="globo" data-globo-columna :style="{ top: '30px', ...(x(sobre) > ancho / 2 ? { right: `${ancho - x(sobre) + banda / 2 + 8}px` } : { left: `${x(sobre) + banda / 2 + 8}px` }) }">
      <div class="font-semibold">{{ filas[sobre].etiqueta }}</div>
      <div v-for="(s, k) in series" :key="k"><i v-if="cuantas > 1" class="muestra" :class="s.color" />{{ s.texto }} <b>{{ dinero(valores[sobre][k]) }}</b></div>
      <div v-for="t in filas[sobre].detalle" :key="t">{{ t }}</div>
    </div>
  </div>
  </div>
</template>

<style scoped>
.columnas { --gastado: #4f46e5; --valorizado: #059669; --previsto: #c7d2fe; touch-action: pan-y; }
html.dark .columnas { --gastado: #818cf8; --valorizado: #10b981; --previsto: #3f4580; }
.muestra { display: inline-block; margin-right: 6px; width: 12px; height: 8px; border-radius: 2px; }
.muestra.gastado { background: var(--gastado); }
.muestra.valorizado { background: var(--valorizado); }
.muestra.previsto { background: var(--previsto); }
text { font-size: 12px; fill: var(--el-text-color-secondary); font-variant-numeric: tabular-nums; }
.valor { font-weight: 600; fill: var(--el-text-color-primary); }
.guia { stroke: var(--el-border-color-lighter); }
.barra.gastado { fill: var(--gastado); }
.barra.valorizado { fill: var(--valorizado); }
.barra.previsto { fill: var(--previsto); }
.banda { fill: var(--el-fill-color-light); }
.globo { position: absolute; z-index: 1; pointer-events: none; padding: 8px 12px; border-radius: 6px; font-size: 13px; line-height: 1.5; white-space: nowrap; color: var(--el-text-color-primary); background: var(--el-bg-color-overlay); border: 1px solid var(--el-border-color-light); box-shadow: var(--el-box-shadow-light); }
</style>
