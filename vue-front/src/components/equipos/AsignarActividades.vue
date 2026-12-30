<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { Search, Edit, Check } from '@element-plus/icons-vue'
import { asignarActividades, guardarHorasProduccion } from '@/api/actividadesControl'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Asignar a equipos»: Control de proyecto elige un equipo, pesado o liviano,
 * marca sus actividades y pone las horas por día de cada una. Producción las ve
 * y digita al lado las suyas, por operador: son las del parte diario.
 * Emite guardado(respuesta) con la lista al día.
 */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  equipos: { type: Array, required: true },
  grupos: { type: Array, required: true }, // los de «Actividades de control»
  puedeEditar: { type: Boolean, default: false },
  puedeHoras: { type: Boolean, default: false },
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

// ── Horas de Producción ──
const cambios = ref({}) // { 'asignacion-actividad': '8' }: lo escrito y sin guardar
const claveH = (o, a) => `${o.asignacion_id}-${a.id}`
const deProduccion = (o, a) => cambios.value[claveH(o, a)] ?? (o.horas[a.id] == null ? '' : String(o.horas[a.id]))
const editable = (o, a) => props.puedeHoras && a.estado === 'activa' && !!o.asignacion_id
const filasDe = (e) => e.operadores.flatMap((o) => suyas(e).filter((a) => claveH(o, a) in cambios.value).map((a) => ({ asignacion_id: o.asignacion_id, actividad_id: a.id, horas: cambios.value[claveH(o, a)] })))
const pasan = (e, a) => {
  const suma = Math.round(e.operadores.reduce((s, o) => s + (Number(deProduccion(o, a)) || 0), 0) * 100) / 100
  return e.horas_control[a.id] != null && suma > e.horas_control[a.id] ? suma : 0
}
const guardandoHoras = ref(null)
async function guardarHoras(e) {
  guardandoHoras.value = e.id
  const filas = filasDe(e)
  try {
    const r = await guardarHorasProduccion(props.proyectoId, e.id, filas)
    const resto = { ...cambios.value }
    filas.forEach((f) => delete resto[`${f.asignacion_id}-${f.actividad_id}`])
    cambios.value = resto
    emit('guardado', r)
    ElMessage.success(r.message)
  } catch (er) {
    ElMessage.error(errorDe(er, 'No se pudo guardar.'))
  } finally {
    guardandoHoras.value = null
  }
}

// ── Ventana de un equipo ──
const equipo = ref(null)
const marcadas = ref(new Set())
const horas = ref({}) // las de Control: { [id]: '8' }
const buscarAct = ref('')
const guardando = ref(false)
function abrir(e) {
  marcadas.value = new Set(e.actividades)
  horas.value = Object.fromEntries(Object.entries(e.horas_control).map(([id, h]) => [id, String(h)]))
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
    const r = await asignarActividades(props.proyectoId, equipo.value.id, [...marcadas.value].filter((x) => !antes.includes(x)), antes.filter((x) => !marcadas.value.has(x)), Object.fromEntries([...marcadas.value].map((x) => [x, horas.value[x] ?? ''])))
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
      <template v-if="puedeHoras">Las actividades y sus horas las asigna Control de proyecto; en «Horas Producción» escribe cuántas horas por día le designas a cada operador.</template>
      <template v-else-if="!puedeEditar">Solo para ver: las asigna Control de proyecto.</template>
    </p>
    <div class="flex flex-wrap items-center gap-2 mb-3">
      <button v-for="[t, x] in [['pesado', 'PESADO'], ['liviano', 'LIVIANO']]" :key="t" type="button" class="rounded-lg border px-4 py-2 text-sm font-medium" :class="tipo === t ? 'bg-[#002060] border-[#002060] text-white' : 'border-gray-300 dark:border-gray-700'" :data-tipo="t" @click="tipo = t">{{ x }} ({{ cuantos(t) }})</button>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar equipo, código u operador" class="!w-full sm:!w-72" data-campo="buscar-equipo" />
    </div>
    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900">
      <table class="w-full min-w-[1000px] text-sm" data-tabla="asignar">
        <thead class="bg-[#1f7a4d] text-white text-left">
          <tr>
            <th class="px-3 py-2 w-56">DESCRIPCIÓN</th>
            <th class="px-3 py-2 w-32">CÓDIGO INTERNO</th>
            <th class="px-3 py-2 w-52">OPERADOR</th>
            <th class="px-3 py-2">ACTIVIDADES DE CONTROL</th>
            <th class="px-3 py-2 w-36">HORAS POR DÍA<br />CONTROL DE PROYECTO</th>
            <th class="px-3 py-2 w-48">HORAS POR DÍA<br />PRODUCCIÓN</th>
            <th v-if="puedeEditar || puedeHoras" class="px-3 py-2 w-32"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!lista.length">
            <td colspan="7" class="px-3 py-6 text-center text-gray-400">{{ cuantos(tipo) ? 'Ningún equipo coincide con la búsqueda.' : `No hay equipos de tipo ${tipo} activos en este proyecto. Los registra el área de equipos.` }}</td>
          </tr>
          <template v-for="e in lista" :key="e.id">
            <!-- Una línea por actividad; el equipo y su operador, una sola vez. -->
            <tr v-for="(a, i) in suyas(e).length ? suyas(e) : [null]" :key="a?.id ?? 0" class="align-top border-t" :class="i ? 'border-gray-100 dark:border-gray-800' : 'border-gray-200 dark:border-gray-700'" :data-equipo="e.codigo">
              <template v-if="!i">
                <td :rowspan="suyas(e).length || 1" class="px-3 py-2">{{ e.descripcion }}</td>
                <td :rowspan="suyas(e).length || 1" class="px-3 py-2 font-semibold">{{ e.codigo }}</td>
                <td :rowspan="suyas(e).length || 1" class="px-3 py-2">
                  <div v-for="o in e.operadores" :key="o.turno">{{ o.nombre }} <span class="text-xs text-gray-400">{{ o.turno }}</span></div>
                  <span v-if="!e.operadores.length" class="text-gray-400">Sin operador</span>
                </td>
              </template>
              <template v-if="a">
                <td class="px-3 py-2">
                  <el-tag size="small" :type="a.estado === 'activa' ? 'success' : a.estado === 'programada' ? 'warning' : 'info'" :title="a.estado" :data-asignada="a.codigo">{{ a.codigo }}</el-tag> {{ a.nombre }}
                  <div v-if="a.estado !== 'activa'" class="text-xs text-gray-500">{{ a.estado === 'programada' ? 'Todavía no empieza' : 'Ya terminó' }}</div>
                </td>
                <td class="px-3 py-2 font-semibold" :data-horas-control="a.codigo">{{ e.horas_control[a.id] == null ? '—' : `${e.horas_control[a.id]} h` }}</td>
                <td class="px-3 py-2" :data-horas-produccion="a.codigo">
                  <div v-for="o in e.operadores" :key="o.turno" class="flex items-center gap-2 mb-1">
                    <template v-if="editable(o, a)"><el-input :model-value="deProduccion(o, a)" size="small" class="!w-16" inputmode="decimal" maxlength="5" placeholder="0" :aria-label="`Horas de ${o.nombre}`" :data-turno-horas="o.turno" @update:model-value="(v) => (cambios = { ...cambios, [claveH(o, a)]: v })" /> h</template>
                    <span v-else>{{ deProduccion(o, a) ? `${deProduccion(o, a)} h` : '—' }}</span>
                    <span class="text-xs text-gray-400">{{ o.turno }}</span>
                  </div>
                  <span v-if="!e.operadores.length" class="text-xs text-gray-400">Primero asigna un operador</span>
                  <div v-if="pasan(e, a)" class="text-xs text-amber-600" data-pasan>Son {{ pasan(e, a) }} h: más que las {{ e.horas_control[a.id] }} h de Control</div>
                </td>
              </template>
              <td v-else colspan="3" class="px-3 py-2 text-gray-400">Ninguna: ve todas las vigentes</td>
              <td v-if="!i && (puedeEditar || puedeHoras)" :rowspan="suyas(e).length || 1" class="px-3 py-2 text-right">
                <el-button v-if="puedeEditar" size="small" type="primary" plain :icon="Edit" data-boton="asignar" @click="abrir(e)">Asignar</el-button>
                <el-button v-if="puedeHoras && suyas(e).length" size="small" type="success" :icon="Check" :disabled="!filasDe(e).length" :loading="guardandoHoras === e.id" data-boton="guardar-horas" @click="guardarHoras(e)">Guardar</el-button>
              </td>
            </tr>
          </template>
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
            <div v-for="a in g.actividades" :key="a.id" class="flex items-center gap-3 px-3 py-2 text-sm border-b border-gray-100 dark:border-gray-800">
              <label class="flex-1 flex items-start gap-3 cursor-pointer" :data-actividad="a.codigo">
                <input type="checkbox" class="mt-1" :checked="marcadas.has(a.id)" @change="marcar([a], $event.target.checked)" />
                <b class="min-w-12 max-w-28 break-all shrink-0">{{ a.codigo }}</b>
                <span class="flex-1">{{ a.nombre }}</span>
                <el-tag v-if="a.estado !== 'activa'" size="small" :type="a.estado === 'programada' ? 'warning' : 'info'">{{ a.estado === 'programada' ? 'Programada' : 'Terminada' }}</el-tag>
              </label>
              <span v-if="marcadas.has(a.id)" class="flex items-center gap-1 shrink-0 text-xs text-gray-500"><el-input v-model="horas[a.id]" size="small" class="!w-16" inputmode="decimal" maxlength="5" placeholder="horas" :aria-label="`Horas por día de ${a.codigo}`" :data-horas-de="a.codigo" /> h por día</span>
            </div>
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
