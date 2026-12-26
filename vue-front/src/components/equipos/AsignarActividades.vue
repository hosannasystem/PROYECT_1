<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { Search, Edit, Check } from '@element-plus/icons-vue'
import { asignarActividades } from '@/api/actividadesControl'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Asignar a equipos»: Control de proyecto elige un equipo, pesado o liviano,
 * y marca sus actividades. Los demás solo miran.
 * Emite guardado(respuesta) con la lista al día.
 */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  equipos: { type: Array, required: true },
  grupos: { type: Array, required: true }, // los de «Actividades de control»
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado'])

const cuantos = (t) => props.equipos.filter((e) => e.tipo === t).length
const tipo = ref(cuantos('pesado') || !cuantos('liviano') ? 'pesado' : 'liviano')
const buscar = ref('')
// Sin tildes ni mayúsculas: «camion» encuentra «CAMIÓN».
const plano = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
const contiene = (texto, busca) => plano(busca).split(/\s+/).every((p) => plano(texto).includes(p))
const lista = computed(() => props.equipos.filter((e) => e.tipo === tipo.value && contiene([e.descripcion, e.codigo, ...e.operadores.map((o) => o.nombre)].join(' '), buscar.value)))
const todas = computed(() => props.grupos.flatMap((g) => g.actividades))
const suyas = (e) => todas.value.filter((a) => e.actividades.includes(a.id))

// ── Ventana de un equipo ──
const equipo = ref(null)
const marcadas = ref(new Set())
const buscarAct = ref('')
const guardando = ref(false)
function abrir(e) {
  marcadas.value = new Set(e.actividades)
  buscarAct.value = ''
  equipo.value = e
}
// Las terminadas solo salen si ya las tenía, para poder quitarlas.
const opciones = computed(() =>
  props.grupos
    .map((g) => ({ ...g, actividades: g.actividades.filter((a) => (a.estado !== 'terminada' || equipo.value?.actividades.includes(a.id)) && contiene(`${a.codigo} ${a.nombre} ${g.nombre}`, buscarAct.value)) }))
    .filter((g) => g.actividades.length)
)
function marcar(filas, si) {
  const s = new Set(marcadas.value)
  filas.forEach((a) => (si ? s.add(a.id) : s.delete(a.id)))
  marcadas.value = s
}
const estan = (filas) => filas.every((a) => marcadas.value.has(a.id))
async function guardar() {
  guardando.value = true
  try {
    const antes = equipo.value.actividades
    const r = await asignarActividades(props.proyectoId, equipo.value.id, [...marcadas.value].filter((x) => !antes.includes(x)), antes.filter((x) => !marcadas.value.has(x)))
    emit('guardado', r)
    equipo.value = null
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div data-lista="asignar">
    <p class="text-sm text-gray-500 mb-3">
      El operador verá en su parte diario las actividades de su equipo que estén vigentes ese día. Si ese día no tiene ninguna, verá todas las vigentes.
      <template v-if="!puedeEditar">Solo para ver: las asigna Control de proyecto.</template>
    </p>
    <div class="flex flex-wrap items-center gap-2 mb-3">
      <button v-for="[t, x] in [['pesado', 'PESADO'], ['liviano', 'LIVIANO']]" :key="t" type="button" class="rounded-lg border px-4 py-2 text-sm font-medium" :class="tipo === t ? 'bg-[#002060] border-[#002060] text-white' : 'border-gray-300 dark:border-gray-700'" :data-tipo="t" @click="tipo = t">{{ x }} ({{ cuantos(t) }})</button>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar equipo, código u operador" class="!w-full sm:!w-72" data-campo="buscar-equipo" />
    </div>
    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900">
      <table class="w-full min-w-[760px] text-sm" data-tabla="asignar">
        <thead class="bg-[#1f7a4d] text-white text-left">
          <tr>
            <th class="px-3 py-2 w-56">DESCRIPCIÓN</th>
            <th class="px-3 py-2 w-32">CÓDIGO INTERNO</th>
            <th class="px-3 py-2 w-52">OPERADOR</th>
            <th class="px-3 py-2">ACTIVIDADES DE CONTROL</th>
            <th v-if="puedeEditar" class="px-3 py-2 w-28"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!lista.length">
            <td colspan="5" class="px-3 py-6 text-center text-gray-400">{{ cuantos(tipo) ? 'Ningún equipo coincide con la búsqueda.' : `No hay equipos de tipo ${tipo} activos en este proyecto. Los registra el área de equipos.` }}</td>
          </tr>
          <tr v-for="e in lista" :key="e.id" class="border-t border-gray-100 dark:border-gray-800 align-top" :data-equipo="e.codigo">
            <td class="px-3 py-2">{{ e.descripcion }}</td>
            <td class="px-3 py-2 font-semibold">{{ e.codigo }}</td>
            <td class="px-3 py-2">
              <div v-for="o in e.operadores" :key="o.turno">{{ o.nombre }} <span class="text-xs text-gray-400">{{ o.turno }}</span></div>
              <span v-if="!e.operadores.length" class="text-gray-400">Sin operador</span>
            </td>
            <td class="px-3 py-2">
              <div class="flex flex-wrap gap-1">
                <el-tag v-for="a in suyas(e)" :key="a.id" size="small" :type="a.estado === 'activa' ? 'success' : a.estado === 'programada' ? 'warning' : 'info'" :title="`${a.nombre} (${a.estado})`" :data-asignada="a.codigo">{{ a.codigo }}</el-tag>
                <span v-if="!e.actividades.length" class="text-gray-400">Ninguna: ve todas las vigentes</span>
              </div>
            </td>
            <td v-if="puedeEditar" class="px-3 py-2 text-right"><el-button size="small" type="primary" plain :icon="Edit" data-boton="asignar" @click="abrir(e)">Asignar</el-button></td>
          </tr>
        </tbody>
      </table>
    </div>

    <el-dialog :model-value="!!equipo" title="Asignar actividades" width="min(640px, 96vw)" top="5vh" append-to-body @close="equipo = null">
      <div v-if="equipo" data-dialogo="asignar">
        <div class="rounded-lg bg-gray-100 dark:bg-gray-800 px-3 py-2 mb-3 text-sm">
          <b>{{ equipo.codigo }}</b> — {{ equipo.descripcion }}
          <div class="text-xs text-gray-500">{{ equipo.operadores.map((o) => `${o.nombre} (${o.turno})`).join(', ') || 'Sin operador' }}</div>
        </div>
        <el-input v-model="buscarAct" :prefix-icon="Search" clearable placeholder="Buscar actividad" class="mb-2" data-campo="buscar-actividad" />
        <div class="max-h-[50vh] overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700">
          <p v-if="!opciones.length" class="px-3 py-6 text-center text-sm text-gray-400">{{ buscarAct ? 'Ninguna actividad coincide.' : 'No hay actividades por asignar: agrégalas en «1. Actividades de control».' }}</p>
          <template v-for="g in opciones" :key="g.id">
            <label class="flex items-start gap-3 bg-emerald-700 text-white font-semibold text-sm px-3 py-1.5 cursor-pointer">
              <input type="checkbox" class="mt-1" :checked="estan(g.actividades)" @change="marcar(g.actividades, $event.target.checked)" />{{ g.nombre }}
            </label>
            <label v-for="a in g.actividades" :key="a.id" class="flex items-start gap-3 px-3 py-2 text-sm border-b border-gray-100 dark:border-gray-800 cursor-pointer" :data-actividad="a.codigo">
              <input type="checkbox" class="mt-1" :checked="marcadas.has(a.id)" @change="marcar([a], $event.target.checked)" />
              <b class="min-w-12 max-w-28 break-all shrink-0">{{ a.codigo }}</b>
              <span class="flex-1">{{ a.nombre }}</span>
              <el-tag v-if="a.estado !== 'activa'" size="small" :type="a.estado === 'programada' ? 'warning' : 'info'">{{ a.estado === 'programada' ? 'Programada' : 'Terminada' }}</el-tag>
            </label>
          </template>
        </div>
      </div>
      <template #footer>
        <span class="text-sm text-gray-500 mr-3" data-cuantas>{{ marcadas.size }} {{ marcadas.size === 1 ? 'marcada' : 'marcadas' }}</span>
        <el-button :disabled="guardando" @click="equipo = null">Cancelar</el-button>
        <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar-asignacion" @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </div>
</template>
