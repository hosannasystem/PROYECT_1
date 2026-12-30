<script setup>
import { computed } from 'vue'
import { Delete } from '@element-plus/icons-vue'

/**
 * El cuadro PRESUPUESTO de un contrato de alquiler, como la hoja modelo. Con
 * `editar` se digitan las celdas azules; los totales se calculan solos (el
 * servidor los vuelve a calcular al guardar).
 */
const c = defineModel({ type: Object, required: true })
const props = defineProps({
  editar: { type: Boolean, default: false },
  equipos: { type: Array, default: () => [] },
  simbolo: { type: String, default: 'S/' },
  errores: { type: Object, default: () => ({}) },
})
const n = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0)
const redondo = (v) => Math.round((v + Number.EPSILON) * 100) / 100
const dinero = (v) => n(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const totalDe = (i) => redondo(n(i.cantidad) * n(i.precio))
const m = computed(() => {
  const total = redondo(c.value.items.reduce((s, i) => s + totalDe(i), 0))
  const igv = redondo((total * n(c.value.igv)) / 100)
  return { total, igv, pagar: redondo(total + igv) }
})
const libres = (i) => props.equipos.filter((e) => e.id === i.equipo_id || !c.value.items.some((x) => x.equipo_id === e.id))
function elegir(i, id) {
  const antes = props.equipos.find((e) => e.id === i.equipo_id)
  i.equipo_id = id
  // El concepto se propone; si ya lo cambiaron a mano, se respeta.
  if (!i.concepto || (antes && i.concepto === `ALQUILER DE ${antes.nombre}`)) i.concepto = `ALQUILER DE ${props.equipos.find((e) => e.id === id).nombre}`
}
const agregar = () => c.value.items.push({ equipo_id: null, concepto: '', cantidad: '', precio: '', horas_minimas: '' })
const TD = 'border border-gray-300 dark:border-gray-700 px-2 py-1.5'
const TH = 'border border-gray-400 bg-[#002060] text-white px-2 py-1.5 font-medium'
</script>

<template>
  <div class="overflow-x-auto">
    <table class="w-full min-w-[760px] border-collapse text-sm bg-white dark:bg-gray-900" data-presupuesto>
      <thead>
        <tr><th :class="TH" colspan="3" /><th :class="TH" colspan="4">PRESUPUESTO</th></tr>
        <tr>
          <th :class="TH" class="w-14">ÍTEM</th><th :class="TH">CONCEPTO</th><th :class="TH" class="w-16">UNID</th>
          <th :class="TH" class="w-32">Cantidad</th><th :class="TH" class="w-32">Costo unitario ({{ simbolo }}, sin IGV)</th><th :class="TH" class="w-32">Horas mínimas al mes</th><th :class="TH" class="w-40">Total ({{ simbolo }})</th>
        </tr>
      </thead>
      <tbody>
        <tr class="font-semibold bg-gray-100 dark:bg-gray-800"><td :class="TD" class="text-center">1</td><td :class="TD" colspan="6">ALQUILER DE EQUIPOS</td></tr>
        <tr v-for="(i, k) in c.items" :key="k" :data-item="k + 1" class="align-top">
          <td :class="TD" class="text-center whitespace-nowrap">
            1.{{ k + 1 }}
            <el-button v-if="editar && c.items.length > 1" link type="danger" :icon="Delete" title="Quitar" :data-quitar-item="k + 1" @click="c.items.splice(k, 1)" />
          </td>
          <td :class="TD">
            <template v-if="editar">
              <el-select :model-value="i.equipo_id" placeholder="Elige el equipo" class="w-full" data-campo="equipo" @change="(v) => elegir(i, v)">
                <el-option v-for="e in libres(i)" :key="e.id" :value="e.id" :label="`${e.codigo} — ${e.nombre}`" />
              </el-select>
              <p v-if="errores[`items.${k}.equipo_id`]" class="text-xs text-red-600" data-error>{{ errores[`items.${k}.equipo_id`] }}</p>
              <el-input v-if="i.equipo_id" v-model="i.concepto" maxlength="200" class="mt-1" data-campo="concepto" />
              <p v-if="errores[`items.${k}.concepto`]" class="text-xs text-red-600" data-error>{{ errores[`items.${k}.concepto`] }}</p>
            </template>
            <template v-else>{{ i.concepto }} <span class="text-xs text-gray-500">({{ i.codigo }})</span></template>
          </td>
          <td :class="TD" class="text-center">HM</td>
          <td v-for="campo in ['cantidad', 'precio', 'horas_minimas']" :key="campo" :class="TD" class="text-right">
            <template v-if="editar">
              <el-input v-model="i[campo]" inputmode="decimal" :placeholder="campo === 'horas_minimas' ? 'Opcional' : '0.00'" class="celda-digitar" :data-campo="campo" />
              <p v-if="errores[`items.${k}.${campo}`]" class="text-xs text-red-600 text-left" data-error>{{ errores[`items.${k}.${campo}`] }}</p>
            </template>
            <template v-else>{{ i[campo] === null ? '—' : dinero(i[campo]) }}</template>
          </td>
          <td :class="TD" class="text-right font-medium" data-total-item>{{ dinero(totalDe(i)) }}</td>
        </tr>
        <tr v-if="editar">
          <td :class="TD" colspan="7">
            <el-button size="small" :disabled="c.items.length >= equipos.length" data-boton="agregar-equipo" @click="agregar">+ Agregar equipo</el-button>
            <span v-if="errores.items" class="text-xs text-red-600 ml-2" data-error>{{ errores.items }}</span>
          </td>
        </tr>
        <tr class="font-semibold"><td :class="TD" colspan="6">Total</td><td :class="TD" class="text-right" data-monto="total">{{ dinero(m.total) }}</td></tr>
        <tr>
          <td :class="TD" colspan="6">ADELANTO <span class="text-xs text-gray-500">(sin IGV; vacío si no hay)</span></td>
          <td :class="TD" class="text-right">
            <template v-if="editar">
              <el-input v-model="c.adelanto" inputmode="decimal" placeholder="0.00" class="celda-digitar" data-campo="adelanto" />
              <p v-if="errores.adelanto" class="text-xs text-red-600 text-left" data-error>{{ errores.adelanto }}</p>
            </template>
            <template v-else>{{ dinero(c.adelanto) }}</template>
          </td>
        </tr>
        <tr><td :class="TD" colspan="6">AMORTIZACIÓN DEL ADELANTO <span class="text-xs text-gray-500">(se descuenta en las valorizaciones)</span></td><td :class="TD" class="text-right">{{ n(c.adelanto) ? `-${dinero(c.adelanto)}` : dinero(0) }}</td></tr>
        <tr class="font-semibold"><td :class="TD" colspan="6">Total a facturar</td><td :class="TD" class="text-right">{{ dinero(m.total) }}</td></tr>
        <tr>
          <td :class="TD" colspan="6">
            <span class="inline-flex items-center gap-2">IGV
              <el-input v-if="editar" v-model="c.igv" inputmode="decimal" class="!w-24 celda-digitar" data-campo="igv"><template #suffix>%</template></el-input>
              <template v-else>{{ n(c.igv) }}%</template>
              <span v-if="errores.igv" class="text-xs text-red-600" data-error>{{ errores.igv }}</span>
            </span>
          </td>
          <td :class="TD" class="text-right" data-monto="igv">{{ dinero(m.igv) }}</td>
        </tr>
        <tr class="font-bold bg-[#bdd7ee] text-black"><td :class="TD" colspan="6">TOTAL A PAGAR (inc. IGV)</td><td :class="TD" class="text-right" data-monto="pagar">{{ simbolo }} {{ dinero(m.pagar) }}</td></tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
/* Lo que se digita va en azul, como en la hoja modelo. */
.celda-digitar {
  --el-input-text-color: #1d4ed8;
}
.celda-digitar :deep(input) {
  text-align: right;
}
:global(.dark) .celda-digitar {
  --el-input-text-color: #93c5fd;
}
</style>
