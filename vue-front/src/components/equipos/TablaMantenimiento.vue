<script setup>
import { computed } from 'vue'
import { Delete, Plus } from '@element-plus/icons-vue'
import { medida } from '@/utils/partesEquipos'
import { fechaCorta } from '@/utils/requerimiento'

/**
 * Tabla PREVENTIVO o CORRECTIVO de la hoja modelo: actividades, INGRESO y
 * MANTENIMIENTO 1, 2, 3… Pesado muestra horómetro; liviano, km.
 * Con «editando», cambia directamente las filas recibidas: cada una trae su
 * «i» (posición en la lista completa, para los errores).
 */
const props = defineProps({
  clase: { type: String, required: true },
  tipo: { type: String, required: true },
  filas: { type: Array, required: true },
  editando: { type: Boolean, default: false },
  errores: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['crear', 'eliminar'])
const preventivo = computed(() => props.clase === 'preventivo')
const mide = computed(() => (props.tipo === 'pesado' ? 'HORÓMETRO' : 'KM'))
const unidad = computed(() => medida(props.tipo).unidad)
const veces = computed(() => Math.max(1, ...props.filas.map((f) => f.hechos.length)))
const err = (f, c) => props.errores[`actividades.${f.i}.${c}`]?.[0]
const agregarColumna = () => { const n = veces.value + 1; props.filas.forEach((f) => { while (f.hechos.length < n) f.hechos.push({ fecha: '', lectura: '' }) }) }
const COLOR = { vencido: 'text-red-600 font-semibold', pronto: 'text-amber-600 font-semibold', bien: 'text-green-700 dark:text-green-400' }
const num = (n) => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 2 })
function falta(p) {
  if (p.faltan === null) return ''
  if (p.faltan > 0) return `faltan ${num(p.faltan)} ${unidad.value}`
  return p.faltan === 0 ? 'ya toca' : `pasó por ${num(-p.faltan)} ${unidad.value}`
}
const CELDA = 'border border-gray-200 dark:border-gray-700 px-2 py-1 whitespace-nowrap'
const CASILLA = 'rounded border bg-white dark:bg-gray-900 px-1.5 py-1 text-xs'
const borde = (e) => (e ? 'border-red-500' : 'border-gray-300 dark:border-gray-600')
</script>

<template>
  <section :data-clase="clase">
    <div class="flex items-center justify-between gap-2 px-3 py-1.5 font-semibold text-sm text-white" :class="preventivo ? 'bg-[#00b0f0]' : 'bg-[#00b050]'">
      {{ preventivo ? 'PREVENTIVO' : 'CORRECTIVO' }}
      <span v-if="editando" class="flex gap-1.5 [&_.el-button]:!ml-0">
        <el-button size="small" :icon="Plus" data-boton="crear" @click="emit('crear', clase)">Crear actividad</el-button>
        <el-button v-if="filas.length" size="small" :icon="Plus" data-boton="agregar-mantenimiento" @click="agregarColumna">Mantenimiento {{ veces + 1 }}</el-button>
      </span>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full border-collapse text-xs">
        <thead class="text-white">
          <tr>
            <th class="bg-[#002060]" :colspan="editando ? 2 : 1" />
            <th v-if="preventivo" class="bg-[#002060]" />
            <th colspan="2" class="bg-[#92d050] text-black px-2 py-1">INGRESO</th>
            <th v-for="n in veces" :key="n" colspan="2" class="bg-gray-500 px-2 py-1 border-l border-white/40">MANTENIMIENTO {{ n }}</th>
            <th v-if="preventivo && !editando" class="bg-[#833c0b] px-2 py-1">PRÓXIMO</th>
          </tr>
          <tr class="[&>th]:bg-[#002060] [&>th]:px-2 [&>th]:py-1 text-left">
            <th v-if="editando" class="w-10" />
            <th class="min-w-40">ACTIVIDADES</th>
            <th v-if="preventivo">CADA ({{ unidad }})</th>
            <template v-for="n in veces + 1" :key="n"><th>FECHA</th><th>{{ mide }}</th></template>
            <th v-if="preventivo && !editando">{{ mide }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(f, k) in filas" :key="f.i" class="align-top" :data-fila="k + 1">
            <template v-if="editando">
              <td :class="CELDA"><el-button size="small" type="danger" plain :icon="Delete" title="Eliminar" data-boton="eliminar" @click="emit('eliminar', f)" /></td>
              <td :class="CELDA">
                <input v-model="f.descripcion" maxlength="200" :placeholder="preventivo ? 'CAMBIO DE ACEITE' : 'CAMBIO DE ESPEJO'" class="w-56" :class="[CASILLA, borde(err(f, 'descripcion'))]" data-campo="descripcion" />
                <div v-if="err(f, 'descripcion')" class="text-red-500" data-error>{{ err(f, 'descripcion') }}</div>
              </td>
              <td v-if="preventivo" :class="CELDA">
                <input v-model="f.cada" maxlength="9" inputmode="decimal" :placeholder="tipo === 'pesado' ? '250' : '5000'" class="w-20" :class="[CASILLA, borde(err(f, 'cada'))]" data-campo="cada" />
                <div v-if="err(f, 'cada')" class="text-red-500 whitespace-normal w-24" data-error>{{ err(f, 'cada') }}</div>
              </td>
              <template v-for="(x, n) in [f.ingreso, ...f.hechos]" :key="n">
                <td :class="CELDA">
                  <input v-model="x.fecha" type="date" class="w-32" :class="[CASILLA, borde(err(f, n ? `hechos.${n - 1}.fecha` : 'ingreso.fecha'))]" :data-campo="`fecha-${n}`" />
                  <div v-if="err(f, n ? `hechos.${n - 1}.fecha` : 'ingreso.fecha')" class="text-red-500" data-error>{{ err(f, n ? `hechos.${n - 1}.fecha` : 'ingreso.fecha') }}</div>
                </td>
                <td :class="CELDA">
                  <input v-model="x.lectura" maxlength="10" inputmode="decimal" class="w-24" :class="[CASILLA, borde(err(f, n ? `hechos.${n - 1}.lectura` : 'ingreso.lectura'))]" :data-campo="`lectura-${n}`" />
                  <div v-if="err(f, n ? `hechos.${n - 1}.lectura` : 'ingreso.lectura')" class="text-red-500 whitespace-normal w-24" data-error>{{ err(f, n ? `hechos.${n - 1}.lectura` : 'ingreso.lectura') }}</div>
                </td>
              </template>
            </template>
            <template v-else>
              <td :class="CELDA" class="!whitespace-normal font-medium">{{ f.descripcion }}</td>
              <td v-if="preventivo" :class="CELDA">{{ f.cada ? num(f.cada) : '' }}</td>
              <template v-for="n in veces + 1" :key="n">
                <td :class="CELDA">{{ fechaCorta((n === 1 ? f.ingreso : f.hechos[n - 2])?.fecha) }}</td>
                <td :class="CELDA">{{ (n === 1 ? f.ingreso : f.hechos[n - 2])?.lectura ?? '' }}</td>
              </template>
              <td v-if="preventivo" :class="CELDA" data-proximo><template v-if="f.proximo"><b>{{ f.proximo.lectura }}</b><div :class="COLOR[f.proximo.estado]">{{ falta(f.proximo) }}</div></template></td>
            </template>
          </tr>
          <tr v-if="!filas.length"><td :class="CELDA" class="text-center text-gray-400" :colspan="veces * 2 + 6">Sin actividades</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
