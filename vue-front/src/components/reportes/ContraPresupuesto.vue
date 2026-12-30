<script setup>
import { computed } from 'vue'

/** Barras de lo presupuestado y lo gastado de cada grupo, en la misma escala. */
const props = defineProps({ grupos: { type: Array, required: true }, dinero: { type: Function, required: true } })
const mayor = computed(() => Math.max(1, ...props.grupos.flatMap((g) => [Number(g.presupuesto), Number(g.acumulado)])))
const ancho = (v) => `${Math.max(0, (Number(v) * 100) / mayor.value)}%`
const pasado = (g) => g.clave !== 'fuera' && Number(g.saldo) < 0
</script>

<template>
  <div class="contra" data-contra-presupuesto>
    <div class="mb-2 flex flex-wrap gap-x-5 text-sm">
      <span><i class="muestra previsto" />Presupuesto</span><span><i class="muestra gastado" />Gastado acumulado</span>
    </div>
    <el-tooltip v-for="g in grupos" :key="g.clave" placement="top" :content="`Presupuesto ${dinero(g.presupuesto)} · Gastado ${dinero(g.acumulado)} · En trámite ${dinero(g.tramite)} · Saldo ${dinero(g.saldo)}`">
      <div class="grid grid-cols-[9.5rem_1fr_4.5rem] items-center gap-2 py-1.5 text-sm" tabindex="0" :data-barra-grupo="g.clave">
        <span>{{ g.texto }}<el-tag v-if="pasado(g)" type="danger" size="small" class="ml-1">Pasado</el-tag></span>
        <div class="grid gap-0.5"><div class="barra previsto" :style="{ width: ancho(g.presupuesto) }" /><div class="barra gastado" :style="{ width: ancho(g.acumulado), minWidth: Number(g.acumulado) > 0 ? '3px' : 0 }" /></div>
        <span class="text-right tabular-nums">{{ g.avance === null ? '—' : `${g.avance.toFixed(2)} %` }}</span>
      </div>
    </el-tooltip>
  </div>
</template>

<style scoped>
.contra { --previsto: #c7d2fe; --gastado: #4f46e5; }
html.dark .contra { --previsto: #3f4580; --gastado: #818cf8; }
.muestra { display: inline-block; margin-right: 6px; width: 12px; height: 8px; border-radius: 2px; }
.barra { height: 8px; border-radius: 0 4px 4px 0; }
.previsto { background: var(--previsto); }
.gastado { background: var(--gastado); }
</style>
