<script setup>
import { computed } from 'vue'
import { Delete, Plus } from '@element-plus/icons-vue'

/**
 * Una tabla del acta de inspección. Las columnas vienen del servidor
 * (EquipoActa::SECCIONES). Con «editando» cambia directamente las filas
 * recibidas. Con «modelo» solo muestra lo que se prepara en la lista modelo.
 */
const props = defineProps({
  seccion: { type: Object, required: true },
  numero: { type: Number, required: true },
  filas: { type: Array, required: true },
  rotulo: { type: String, default: '' }, // INGRESO, MENSUAL o SALIDA
  editando: { type: Boolean, default: false },
  modelo: { type: Boolean, default: false },
  errores: { type: Object, default: () => ({}) },
})
const columnas = computed(() => props.seccion.columnas.filter((c) => !props.modelo || c.modelo))
/** Rótulo de arriba (INGRESO…): cuántas columnas hay antes y cuántas cubre. */
const arriba = computed(() => {
  const n = columnas.value.filter((c) => c.bajo_clase).length
  return n && props.rotulo ? { antes: columnas.value.findIndex((c) => c.bajo_clase), n, despues: columnas.value.length - columnas.value.findLastIndex((c) => c.bajo_clase) - 1 } : null
})
/** 1, 2, 3… o, con ítems y subítems, 1, 1.1, 1.2, 2… */
const numeros = computed(() => {
  let i = 0, s = 0
  return props.filas.map((f) => {
    if (!props.seccion.titulos) return `${++i}`
    if (f.titulo) { s = 0; return `${++i}` }
    return `${i}.${++s}`
  })
})
const err = (k, c) => props.errores[`contenido.${props.seccion.clave}.${k}.${c}`]?.[0]
const errLista = computed(() => props.errores[`contenido.${props.seccion.clave}`]?.[0])
const vacia = (titulo) => ({ ...(props.seccion.titulos ? { titulo } : {}), ...Object.fromEntries(props.seccion.columnas.map((c) => [c.clave, ''])) })
const emit = defineEmits(['quitar', 'movidas']) // movidas: cambió la posición de las filas (los errores ya no corresponden)
const crear = () => props.filas.push(vacia(true))
/** Subítem nuevo al final del ítem que está en la posición k. */
function crearSub(k) {
  let j = k + 1
  while (j < props.filas.length && !props.filas[j].titulo) j++
  props.filas.splice(j, 0, vacia(false))
  if (j < props.filas.length - 1) emit('movidas')
}
/** Un ítem se elimina con sus subítems. */
function quitar(k) {
  let j = k + 1
  if (props.filas[k].titulo) while (j < props.filas.length && !props.filas[j].titulo) j++
  emit('quitar', { filas: props.filas, desde: k, cuantas: j - k })
}
const texto = (c, v) => (v === null || v === undefined || v === '' ? '' : c.opciones ? c.opciones.find((o) => o.valor === v)?.texto : v)
const COLOR = { mal: 'text-red-600 font-semibold', no: 'text-red-600 font-semibold', no_tiene: 'text-red-600 font-semibold', ok: 'text-green-700 dark:text-green-400', si: 'text-green-700 dark:text-green-400' }
const ANCHO = { descripcion: 'w-36 sm:w-60', valor: 'w-36 sm:w-52', observacion: 'w-52', corresponde: 'w-36', estado: 'w-28', unidad: 'w-24', marca: 'w-28', diseno: 'w-24', ok: 'w-24', resultado: 'w-24' }
const CELDA = 'border border-gray-200 dark:border-gray-700 px-2 py-1'
const CASILLA = 'rounded border bg-white dark:bg-gray-900 px-1.5 py-1 text-xs max-w-full'
</script>

<template>
  <section :data-seccion="seccion.clave">
    <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 font-semibold text-sm text-white bg-[#00b050]">
      {{ numero }}. {{ seccion.titulo }}
      <el-button v-if="editando" size="small" :icon="Plus" data-boton="crear-item" @click="crear">Crear ítem</el-button>
    </div>
    <p v-if="errLista" class="text-red-500 text-xs mt-1" data-error>{{ errLista }}</p>
    <div class="overflow-x-auto">
      <table class="w-full border-collapse text-xs">
        <thead class="bg-[#002060] text-white text-left">
          <tr v-if="arriba" data-rotulo>
            <th :colspan="arriba.antes + 1" /><th :colspan="arriba.n" class="px-2 pt-1 text-center">{{ rotulo }}</th><th v-if="arriba.despues + (editando ? 1 : 0)" :colspan="arriba.despues + (editando ? 1 : 0)" />
          </tr>
          <tr>
            <th class="px-2 py-1 w-12">ÍTEM</th>
            <th v-for="c in columnas" :key="c.clave" class="px-2 py-1 whitespace-nowrap">{{ c.titulo }}</th>
            <th v-if="editando" class="w-10" />
          </tr>
        </thead>
        <tbody>
          <tr v-for="(f, k) in filas" :key="k" class="align-top" :class="f.titulo ? 'text-red-600 font-semibold bg-red-50/50 dark:bg-red-950/20' : ''" :data-fila="numeros[k]">
            <td :class="CELDA" class="text-right">{{ numeros[k] }}</td>
            <template v-for="c in columnas" :key="c.clave">
              <td v-if="!f.titulo || c.clave === 'descripcion'" :class="CELDA" :colspan="f.titulo ? columnas.length : 1">
                <div v-if="editando" class="flex flex-wrap items-center gap-2">
                  <select v-if="c.opciones" v-model="f[c.clave]" :class="[CASILLA, ANCHO[c.clave] || 'w-20', err(k, c.clave) ? 'border-red-500' : 'border-gray-300 dark:border-gray-600']" :aria-label="c.titulo" :data-campo="c.clave">
                    <option value="" /><option v-for="o in c.opciones" :key="o.valor" :value="o.valor">{{ o.texto }}</option>
                  </select>
                  <input v-else v-model="f[c.clave]" :maxlength="c.max || 10" :inputmode="c.numero ? 'decimal' : 'text'" :list="c.sugerencias ? `sug-${seccion.clave}-${c.clave}` : undefined" class="uppercase" :class="[CASILLA, ANCHO[c.clave] || 'w-20', err(k, c.clave) ? 'border-red-500' : 'border-gray-300 dark:border-gray-600']" :aria-label="c.titulo" :data-campo="c.clave" />
                  <el-button v-if="f.titulo" size="small" type="success" plain :icon="Plus" data-boton="crear-subitem" @click="crearSub(k)">Crear subítem</el-button>
                </div>
                <span v-else :class="c.opciones ? COLOR[f[c.clave]] : ''">{{ texto(c, f[c.clave]) }}</span>
                <div v-if="editando && err(k, c.clave)" class="text-red-500 font-normal" data-error>{{ err(k, c.clave) }}</div>
              </td>
            </template>
            <td v-if="editando" :class="CELDA"><el-button size="small" type="danger" plain :icon="Delete" title="Eliminar" data-boton="eliminar" @click="quitar(k)" /></td>
          </tr>
          <tr v-if="!filas.length"><td :class="CELDA" class="text-center text-gray-400" :colspan="columnas.length + 2">Sin ítems</td></tr>
        </tbody>
      </table>
    </div>
    <template v-if="editando">
      <datalist v-for="c in columnas.filter((x) => x.sugerencias)" :id="`sug-${seccion.clave}-${c.clave}`" :key="c.clave"><option v-for="s in c.sugerencias" :key="s" :value="s" /></datalist>
    </template>
  </section>
</template>
