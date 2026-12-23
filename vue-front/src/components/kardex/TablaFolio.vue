<script setup>
import { Delete } from '@element-plus/icons-vue'

/**
 * La tabla de un folio del kardex de EPP, como la hoja modelo: ítem,
 * descripción y «CARGO DE ENTREGA» con 6 entregas (fecha, condición, N.º de
 * vale). Con editando se escribe en las casillas; la condición (FIRMADO) sale
 * sola al poner la fecha.
 * items: [{ clave, id?, descripcion, entregas: { 1..max: { fecha, vale } } }] (se cambian aquí mismo)
 */
defineProps({
  items: { type: Array, required: true },
  editando: { type: Boolean, default: false },
  max: { type: Number, default: 6 },
  condicion: { type: String, default: 'FIRMADO' },
  hoy: { type: String, default: '' },
  errores: { type: Object, default: () => ({}) }, // { 'items.0.entregas.1.fecha': ['…'] }
  sugerencias: { type: Array, default: () => [] },
})
const emit = defineEmits(['quitar'])
const fechaTexto = (f) => (f ? f.split('-').reverse().join('/') : '')
</script>

<template>
  <div class="overflow-x-auto rounded-lg border border-gray-300 dark:border-gray-700">
    <datalist id="epp-sugerencias"><option v-for="s in sugerencias" :key="s" :value="s" /></datalist>
    <table class="kardex" data-tabla-kardex>
      <thead>
        <tr>
          <th rowspan="3" class="fija item">ÍTEM</th>
          <th rowspan="3" class="fija desc">DESCRIPCIÓN</th>
          <th :colspan="max * 3" class="cargo"><span>CARGO DE ENTREGA</span></th>
          <th v-if="editando" rowspan="3" class="quitar" />
        </tr>
        <tr><th v-for="n in max" :key="n" colspan="3" class="grupo">{{ n }}</th></tr>
        <tr>
          <template v-for="n in max" :key="n">
            <th class="grupo fecha">FECHA</th>
            <th class="cond">CONDICIÓN</th>
            <th class="vale">N.º VALE</th>
          </template>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(it, i) in items" :key="it.clave" :data-item="i + 1">
          <td class="fija item">{{ i + 1 }}</td>
          <td class="fija desc" :class="{ mal: errores[`items.${i}.descripcion`] }" :title="errores[`items.${i}.descripcion`]?.[0]">
            <input v-if="editando" v-model="it.descripcion" type="text" maxlength="100" list="epp-sugerencias" placeholder="Escribe el EPP" class="uppercase" :aria-label="`EPP del ítem ${i + 1}`" data-campo="descripcion" />
            <span v-else>{{ it.descripcion }}</span>
          </td>
          <template v-for="n in max" :key="n">
            <td class="grupo fecha" :class="{ mal: errores[`items.${i}.entregas.${n}.fecha`] }" :title="errores[`items.${i}.entregas.${n}.fecha`]?.[0]">
              <input v-if="editando" v-model="it.entregas[n].fecha" type="date" min="2000-01-01" :max="hoy" :aria-label="`Fecha de la entrega ${n}, ítem ${i + 1}`" :data-fecha="n" />
              <span v-else>{{ fechaTexto(it.entregas[n].fecha) }}</span>
            </td>
            <td class="cond" :data-condicion="n">{{ it.entregas[n].fecha ? condicion : '' }}</td>
            <td class="vale" :class="{ mal: errores[`items.${i}.entregas.${n}.vale`] }" :title="errores[`items.${i}.entregas.${n}.vale`]?.[0]">
              <input v-if="editando" v-model="it.entregas[n].vale" type="text" maxlength="20" size="8" class="uppercase" :aria-label="`N.º de vale de la entrega ${n}, ítem ${i + 1}`" :data-vale="n" />
              <span v-else>{{ it.entregas[n].vale }}</span>
            </td>
          </template>
          <td v-if="editando" class="quitar">
            <el-button :icon="Delete" link type="danger" :aria-label="`Quitar el ítem ${i + 1}`" data-boton="quitar-item" @click="emit('quitar', i)" />
          </td>
        </tr>
        <tr v-if="!items.length"><td :colspan="max * 3 + 3" class="!text-left !p-4 text-gray-500" data-sin-items>Este folio no tiene EPP.<span v-if="editando"> Pulsa «Agregar ítem».</span></td></tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.kardex { border-collapse: separate; border-spacing: 0; font-size: 12px; width: max-content; min-width: 100%; }
.kardex th, .kardex td { border-right: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1; padding: 4px 6px; text-align: center; white-space: nowrap; }
.kardex th { background: #46b1e1; color: #0f172a; font-weight: 700; }
.kardex td { background: #fff; color: #1f2937; height: 34px; }
.kardex .item { min-width: 48px; width: 48px; left: 0; }
.kardex .desc { min-width: 200px; max-width: 260px; left: 48px; text-align: left; white-space: normal; border-right: 2px solid #64748b; }
.kardex .fija { position: sticky; z-index: 1; }
.kardex .grupo { border-left: 2px solid #64748b; }
.kardex .cargo { text-align: left; border-left: 2px solid #64748b; }
.kardex .cargo span { position: sticky; left: 262px; }
.kardex .desc + .grupo { border-left: none; }
.kardex .fecha { min-width: 92px; }
.kardex .cond { min-width: 78px; }
.kardex .vale { min-width: 78px; }
.kardex .quitar { min-width: 44px; }
.kardex td.mal { background: #fee2e2; box-shadow: inset 0 0 0 2px #dc2626; }
.kardex input { width: 100%; border: 1px solid #cbd5e1; border-radius: 4px; padding: 3px 5px; background: #fff; color: #1f2937; font-size: 12px; }
.kardex input:focus { outline: 2px solid #4f46e5; }
.kardex input[type='date'] { min-width: 116px; }
.dark .kardex th { background: #1e6f96; color: #fff; }
.dark .kardex td { background: #111827; color: #e5e7eb; }
.dark .kardex td.mal { background: #7f1d1d; }
.dark .kardex input { background: #1f2937; color: #e5e7eb; border-color: #4b5563; color-scheme: dark; }
.dark .kardex th, .dark .kardex td { border-right-color: #374151; border-bottom-color: #374151; }
@media (max-width: 640px) {
  .kardex .desc { min-width: 130px; max-width: 130px; }
  .kardex .cargo span { left: 192px; }
}
</style>
