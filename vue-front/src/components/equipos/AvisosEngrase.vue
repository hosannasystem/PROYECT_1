<script setup>
import { ref, reactive, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { guardarAvisosEngrase } from '@/api/engrasesEquipos'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/** Cada cuánto toca engrasar cada equipo (opcional) y cuánto falta. */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  equipos: { type: Array, required: true },
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['cambio', 'guardado'])
const texto = (v) => (v === null ? '' : String(v))
const cada = reactive(Object.fromEntries(props.equipos.map((e) => [e.id, texto(e.cada)])))
const cambiados = () => props.equipos.filter((e) => cada[e.id].trim() !== texto(e.cada)).map((e) => ({ id: e.id, cada: cada[e.id] }))
const errores = ref({})
const guardando = ref(false)
const hay = ref(false)
watch(cada, () => { hay.value = cambiados().length > 0; emit('cambio', hay.value) })
const unidad = (e) => (e.tipo === 'pesado' ? 'horas' : 'km')
const ESTADO = {
  vencido: ['danger', (e) => (e.faltan === 0 ? 'Toca ahora' : `Pasado por ${-e.faltan} ${unidad(e)}`)],
  pronto: ['warning', (e) => `Faltan ${e.faltan} ${unidad(e)}`],
  bien: ['success', (e) => `Faltan ${e.faltan} ${unidad(e)}`],
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarAvisosEngrase(props.proyectoId, cambiados())
    ElMessage.success(r.message)
    emit('guardado', r)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errores.value.filas?.[0] || (Object.keys(errores.value).length ? 'Revisa lo marcado en rojo.' : errorDe(e, 'No se pudo guardar.')))
  } finally {
    guardando.value = false
  }
}
const CELDA = 'border border-gray-200 dark:border-gray-700 px-2 py-1.5'
</script>

<template>
  <div data-avisos-engrase>
    <p class="text-sm text-gray-500 mb-3">Escribe cada cuántas horas (pesado) o km (liviano) toca engrasar. Es opcional: vacío es sin aviso. Se cuenta desde el último engrase y se compara con el último parte diario.</p>
    <p v-if="!equipos.length" class="text-sm text-gray-500">No hay equipos activos en el máster.</p>
    <div v-else class="overflow-x-auto">
      <table class="w-full min-w-[820px] border-collapse text-sm bg-white dark:bg-gray-900">
        <thead><tr><th v-for="t in ['CÓDIGO', 'EQUIPO', 'ÚLTIMO ENGRASE', 'HORÓMETRO O KM ACTUAL', 'ENGRASAR CADA', 'PRÓXIMO', 'AVISO']" :key="t" class="bg-black text-white px-2 py-1.5 text-left text-xs font-medium">{{ t }}</th></tr></thead>
        <tbody>
          <tr v-for="e in equipos" :key="e.id" :data-equipo="e.codigo">
            <td :class="CELDA"><b>{{ e.codigo }}</b></td><td :class="CELDA">{{ e.nombre }}</td>
            <td :class="CELDA">{{ e.ultimo ? `${fechaCorta(e.ultimo.fecha)}, a ${e.ultimo.lectura} ${unidad(e)}` : 'Ninguno' }}</td>
            <td :class="CELDA">{{ e.actual === null ? '—' : `${e.actual} ${unidad(e)}` }}</td>
            <td :class="CELDA" class="w-40">
              <label v-if="puedeEditar" class="flex items-center gap-2"><input v-model="cada[e.id]" inputmode="decimal" maxlength="9" autocomplete="off" class="w-20 rounded-lg border bg-white dark:bg-gray-900 px-2 py-1 text-sm" :class="errores[`cada.${e.id}`] ? 'border-red-500' : 'border-gray-300 dark:border-gray-700'" data-campo="cada" @input="delete errores[`cada.${e.id}`]" /> {{ unidad(e) }}</label>
              <template v-else>{{ e.cada === null ? '—' : `${e.cada} ${unidad(e)}` }}</template>
              <span v-if="errores[`cada.${e.id}`]" class="block text-xs text-red-500 mt-1" data-error>{{ errores[`cada.${e.id}`][0] }}</span>
            </td>
            <td :class="CELDA">{{ e.proximo === null ? '—' : `${e.proximo} ${unidad(e)}` }}</td>
            <td :class="CELDA" data-aviso><el-tag v-if="e.estado" :type="ESTADO[e.estado][0]">{{ ESTADO[e.estado][1](e) }}</el-tag><span v-else class="text-gray-400">{{ e.cada !== null ? 'Falta el primer engrase' : 'Sin aviso' }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
    <el-button v-if="puedeEditar && equipos.length" type="primary" color="#002060" class="mt-3" :disabled="!hay" :loading="guardando" data-boton="guardar-avisos" @click="guardar">Guardar</el-button>
  </div>
</template>
