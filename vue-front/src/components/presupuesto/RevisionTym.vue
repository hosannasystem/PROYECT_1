<script setup>
import { ref, computed } from 'vue'
import TablaGastos from '@/components/presupuesto/TablaGastos.vue'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/** Revisión del Excel TYM antes de guardar: costo directo, gasto general y el resumen que queda. */
const props = defineProps({
  revision: { type: Object, required: true },
  moneda: { type: String, required: true },
})
const simbolo = computed(() => simboloMoneda(props.moneda))
const dinero = (v) => `${simbolo.value} ${numeroS10(v)}`
const hojas = computed(() =>
  [
    { id: 'directo', texto: 'Costo directo', ...props.revision.directo },
    props.revision.gastos && { id: 'gastos', texto: 'Gasto general', ...props.revision.gastos },
  ]
    .filter(Boolean)
    .map((h) => ({ ...h, avisos: h.filas.filter((f) => f.avisos.length).length }))
)
const vista = ref(hojas.value.find((h) => h.con_errores)?.id || 'directo')
const hoja = computed(() => hojas.value.find((h) => h.id === vista.value) || hojas.value[0])
const soloMarcadas = ref(props.revision.con_errores > 0)
const filas = computed(() => (soloMarcadas.value ? hoja.value.filas.filter((f) => f.errores.length || f.avisos.length) : hoja.value.filas))
const avisos = computed(() => hojas.value.reduce((s, h) => s + h.avisos, 0))
const distintos = computed(() => hojas.value.filter((h) => !h.con_errores && h.total_excel !== null && Math.abs(Number(h.total_excel) - Number(h.total)) >= 0.05))
const lineas = computed(() => {
  const r = props.revision.resumen
  return [
    ['Costo directo', r.costo_directo],
    ['Gasto general', r.gastos_generales],
    [`Utilidad${r.utilidad_porcentaje === null ? '' : ` (${numeroS10(r.utilidad_porcentaje, 4)} %)`}`, r.utilidad],
    ['Otros', r.otros_costos],
    ['Subtotal', r.subtotal],
    ['IGV (18 %)', r.igv],
    ['Total', r.total],
  ]
})
</script>

<template>
  <div class="space-y-2" data-revision data-revision-tym>
    <el-alert v-if="revision.con_errores" type="error" show-icon :closable="false" data-alerta="errores" :title="`Hay ${revision.con_errores} fila(s) con errores (en rojo). Corrígelas en tu Excel, guárdalo y vuelve a subirlo. No se guardó nada.`" />
    <el-alert v-else type="success" show-icon :closable="false" data-alerta="ok" :title="`Todo está bien. Total del presupuesto: ${dinero(revision.resumen.total)}. Pulsa «Guardar» para guardar el costo directo y el gasto general juntos.`" />
    <el-alert v-for="h in distintos" :key="h.id" type="warning" show-icon :closable="false" data-alerta="total" :title="`${h.texto}: en tu Excel el total es ${dinero(h.total_excel)}, pero la suma de las filas da ${dinero(h.total)}.`" />
    <el-alert v-if="avisos && !revision.con_errores" type="warning" show-icon :closable="false" data-alerta="avisos" :title="`${avisos} fila(s) con avisos (en naranja). Revísalas; se pueden guardar así.`" />
    <el-alert v-if="!revision.gastos" type="warning" show-icon :closable="false" data-alerta="sin-gastos" title="No encontré la hoja del gasto general: solo se guardará el costo directo." />
    <el-alert v-if="revision.se_quitan && !revision.con_errores" type="warning" show-icon :closable="false" data-alerta="se-quitan" :title="`El presupuesto actual tiene ${revision.se_quitan} fila(s) que no están en este Excel: se quitarán al guardar.`" />

    <dl v-if="!revision.con_errores" class="flex flex-wrap gap-x-6 gap-y-1 text-sm" data-resumen-tym>
      <div v-for="[texto, monto] in lineas" :key="texto">
        <dt class="text-xs text-gray-500">{{ texto }}</dt>
        <dd :class="texto === 'Total' ? 'font-bold' : ''">{{ monto === null ? '—' : dinero(monto) }}</dd>
      </div>
    </dl>
    <div class="flex flex-wrap items-center gap-4">
      <el-radio-group v-model="vista" data-hojas>
        <el-radio-button v-for="h in hojas" :key="h.id" :value="h.id">{{ h.texto }}<span v-if="h.con_errores"> · {{ h.con_errores }} con error</span></el-radio-button>
      </el-radio-group>
      <el-switch v-if="revision.con_errores || avisos" v-model="soloMarcadas" active-text="Ver solo las filas con errores o avisos" />
    </div>
    <TablaGastos :key="hoja.id" :filas="filas" :simbolo="simbolo" :modelo="hoja.id === 'directo' ? 'horas' : 'dias'" alto="44vh" />
  </div>
</template>
