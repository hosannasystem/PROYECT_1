<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Plus, Delete, Check } from '@element-plus/icons-vue'
import { buscarMateriales } from '@/api/misRequerimientos'
import { crearEngrase, guardarEngrase } from '@/api/engrasesEquipos'
import { horas } from '@/utils/partesEquipos'
import { duracion } from '@/utils/engrasesEquipos'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * Digitar o corregir los puntos de engrase de un equipo en una fecha.
 * Sin «hoja» es una nueva. Emite cambio(hay sin guardar), guardado(respuesta) y cancelar.
 */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  equipos: { type: Array, required: true },
  hoy: { type: String, required: true },
  hoja: { type: Object, default: null },
})
const emit = defineEmits(['cambio', 'guardado', 'cancelar'])

let clave = 0
const vacia = (lectura = '') => ({ clave: ++clave, material_id: null, material: null, opciones: [], buscando: false, cantidad: '', descripcion: '', hora_inicio: '', hora_final: '', lectura })
const deHoja = (i) => {
  const m = { id: i.material_id, codigo: i.material_codigo, descripcion: i.material, unidad: i.unidad }
  return { ...vacia(), material_id: m.id, material: m, opciones: [m], cantidad: String(i.cantidad), descripcion: i.descripcion, hora_inicio: i.hora_inicio, hora_final: i.hora_final, lectura: String(i.lectura) }
}
const equipoId = ref(props.hoja?.equipo_id ?? null)
const fecha = ref(props.hoja?.fecha ?? props.hoy)
const items = ref(props.hoja ? props.hoja.items.map(deHoja) : [vacia()])
const errores = ref({})
const guardando = ref(false)
const equipo = computed(() => props.equipos.find((e) => e.id === equipoId.value))
const pesado = computed(() => (props.hoja?.tipo ?? equipo.value?.tipo) !== 'liviano')
const datos = () => ({ equipo_id: equipoId.value, fecha: fecha.value, items: items.value.map(({ material_id, cantidad, descripcion, hora_inicio, hora_final, lectura }) => ({ material_id, cantidad, descripcion, hora_inicio, hora_final, lectura })) })
const base = JSON.stringify(datos())
watch([equipoId, fecha, items], () => emit('cambio', JSON.stringify(datos()) !== base), { deep: true })
// El aviso rojo se va apenas se corrige.
const corregido = (...claves) => claves.forEach((k) => delete errores.value[k])
watch(equipoId, () => corregido('equipo_id', 'fecha'))
watch(fecha, () => corregido('fecha'))
const err = (i, c) => errores.value[`items.${i}.${c}`]?.[0]
const agregar = () => {
  errores.value = {} // los avisos van por número de ítem
  items.value.push(vacia(items.value.at(-1)?.lectura ?? '')) // casi siempre es el mismo horómetro
}
function quitar(i) {
  errores.value = {}
  items.value.splice(i, 1)
}
async function buscar(f, texto) {
  f.buscando = true
  try {
    f.opciones = (await buscarMateriales(texto)).data
  } catch {
    f.opciones = []
  } finally {
    f.buscando = false
  }
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = props.hoja ? await guardarEngrase(props.hoja.id, { ...datos(), version: props.hoja.version }) : await crearEngrase(props.proyectoId, datos())
    ElMessage.success(r.message)
    emit('guardado', r)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errores.value.hoja?.[0] || (Object.keys(errores.value).length ? 'Revisa lo marcado en rojo.' : errorDe(e, 'No se pudo guardar.')))
  } finally {
    guardando.value = false
  }
}
const CASILLA = 'w-full min-w-0 rounded-lg border bg-white dark:bg-gray-900 px-2 py-1.5 text-sm'
const borde = (e) => (e ? 'border-red-500' : 'border-gray-300 dark:border-gray-700')
const CELDA = 'border border-gray-200 dark:border-gray-700 p-1.5 align-top'
</script>

<template>
  <form class="space-y-4" data-form="engrase" @submit.prevent="guardar">
    <div class="grid sm:grid-cols-2 gap-3 max-w-2xl">
      <label class="block">
        <span class="block text-xs font-medium mb-1">FECHA</span>
        <input v-model="fecha" type="date" :max="hoy" :class="[CASILLA, borde(errores.fecha)]" data-campo="fecha" />
        <span v-if="errores.fecha" class="block text-xs text-red-500 mt-1" data-error>{{ errores.fecha[0] }}</span>
      </label>
      <div>
        <span class="block text-xs font-medium mb-1">EQUIPO</span>
        <div v-if="hoja" class="rounded-lg bg-[#0070c0] text-white px-3 py-1.5 text-sm font-medium">{{ hoja.codigo }} — {{ hoja.equipo }}</div>
        <el-select v-else v-model="equipoId" filterable placeholder="Elige el equipo" class="w-full" data-campo="equipo">
          <el-option v-for="e in equipos" :key="e.id" :value="e.id" :label="`${e.codigo} — ${e.nombre}`" />
        </el-select>
        <span v-if="errores.equipo_id" class="block text-xs text-red-500 mt-1" data-error>{{ errores.equipo_id[0] }}</span>
        <span v-if="equipo && equipo.actual !== null" class="block text-xs text-gray-500 mt-1" data-actual>{{ pesado ? 'Horómetro' : 'Km' }} del último parte diario: <b>{{ equipo.actual }}</b></span>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full min-w-[1080px] border-collapse text-sm">
        <thead><tr><th v-for="[t, w] in [['ÍTEM', 'w-12'], ['MATERIAL (CÓDIGO O NOMBRE)', ''], ['U.M.', 'w-16'], ['CANTIDAD', 'w-24'], ['DESCRIPCIÓN DEL TRABAJO', 'w-72'], ['HRS. INICIO', 'w-32'], ['HRS. FINAL', 'w-32'], [pesado ? 'HORÓMETRO' : 'KM', 'w-28'], ['', 'w-12']]" :key="t" :class="w" class="bg-black text-white px-2 py-1.5 text-left text-xs font-medium">{{ t }}</th></tr></thead>
        <tbody>
          <tr v-for="(f, i) in items" :key="f.clave" :data-item="i + 1">
            <td :class="CELDA" class="text-center">{{ i + 1 }}</td>
            <td :class="CELDA">
              <el-select v-model="f.material_id" filterable remote :remote-method="(t) => buscar(f, t)" :loading="f.buscando" placeholder="Busca en el catálogo" no-data-text="No está en el catálogo. Pide a Logística que lo agregue." class="w-full" data-campo="material" @focus="f.opciones.length < 2 && buscar(f, '')" @change="(id) => { f.material = f.opciones.find((o) => o.id === id); corregido(`items.${i}.material_id`, 'items') }">
                <el-option v-for="m in f.opciones" :key="m.id" :value="m.id" :label="`${m.codigo} · ${m.descripcion}`" />
              </el-select>
              <span v-if="err(i, 'material_id')" class="block text-xs text-red-500 mt-1" data-error>{{ err(i, 'material_id') }}</span>
            </td>
            <td :class="CELDA" class="pt-3" data-unidad>{{ f.material?.unidad || '—' }}</td>
            <td v-for="[c, tipo] in [['cantidad', 'numero'], ['descripcion', 'texto'], ['hora_inicio', 'time'], ['hora_final', 'time'], ['lectura', 'numero']]" :key="c" :class="CELDA">
              <input v-model="f[c]" :type="tipo === 'time' ? 'time' : 'text'" :inputmode="tipo === 'numero' ? 'decimal' : undefined" :maxlength="tipo === 'texto' ? 200 : undefined" :placeholder="c === 'descripcion' ? 'ENGRASE PARCIAL (LUBRICACIÓN)' : ''" autocomplete="off" :class="[CASILLA, borde(err(i, c)), tipo === 'texto' ? 'uppercase placeholder:normal-case' : '']" :data-campo="c" @input="corregido(`items.${i}.${c}`, 'items')" />
              <span v-if="err(i, c)" class="block text-xs text-red-500 mt-1" data-error>{{ err(i, c) }}</span>
              <span v-else-if="c === 'hora_final' && duracion(f.hora_inicio, f.hora_final)" class="block text-xs mt-1" :class="duracion(f.hora_inicio, f.hora_final) > 720 ? 'text-amber-600 font-semibold' : 'text-gray-500'" data-duracion>{{ horas(duracion(f.hora_inicio, f.hora_final)) }} h<template v-if="duracion(f.hora_inicio, f.hora_final) > 720">: ¿a. m. o p. m.?</template></span>
            </td>
            <td :class="CELDA"><el-button type="danger" plain size="small" :icon="Delete" title="Eliminar ítem" data-boton="eliminar-item" @click="quitar(i)" /></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="errores.items" class="text-xs text-red-500" data-error>{{ errores.items[0] }}</p>
    <div class="flex flex-wrap gap-2 [&_.el-button]:!ml-0">
      <el-button type="success" :icon="Plus" :disabled="guardando || items.length >= 60" data-boton="agregar" @click="agregar">Agregar ítem</el-button>
      <el-button type="primary" color="#002060" native-type="submit" :icon="Check" :loading="guardando" data-boton="guardar">Guardar</el-button>
      <el-button :disabled="guardando" data-boton="cancelar" @click="$emit('cancelar')">Cancelar</el-button>
    </div>
  </form>
</template>
