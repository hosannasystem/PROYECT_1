<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Check, Plus, Delete } from '@element-plus/icons-vue'
import { verTurnosRrhh, guardarTurnosRrhh } from '@/api/rrhhConfiguracion'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Horario de trabajo»: turnos de cada proyecto (DÍA, NOCHE…) con ingreso,
 * refrigerio, almuerzo y salida. Con el turno de cada trabajador el tareo
 * calcula las horas cuando cambian la hora de entrada o de salida.
 * quien: 'empleado' (Recursos Humanos: edita sus proyectos) | 'staff' (gerente: solo ve).
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })

const cargando = ref(true)
const guardando = ref(false)
const errores = ref({})
const proyectos = ref([])
const proyectoId = ref(null)
const turnos = ref([])
const puedeEditar = ref(false)

function aplicar(d) {
  proyectos.value = d.proyectos
  proyectoId.value = d.proyecto_id
  puedeEditar.value = !!d.puede_editar
  turnos.value = d.turnos.map((t) => ({ ...t }))
}

async function cargar(id) {
  cargando.value = true
  errores.value = {}
  try {
    aplicar(await verTurnosRrhh(props.quien, id))
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el horario.'))
  } finally {
    cargando.value = false
  }
}
onMounted(() => cargar(null))

function nuevo() {
  turnos.value.push({ id: null, nombre: turnos.value.length ? '' : 'DÍA', ingreso: '07:00', salida: '18:00', refrigerio_inicio: '', refrigerio_fin: '', almuerzo_inicio: '12:00', almuerzo_fin: '13:00', activo: true })
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarTurnosRrhh(proyectoId.value, turnos.value)
    aplicar(r)
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}

const err = (clave) => errores.value[clave]?.[0]

// Horas del turno (como el sistema): salida − ingreso − pausas que caen dentro.
function minutos(h) {
  const m = /^(\d{1,2}):(\d{2})/.exec(h || '')
  return m ? Number(m[1]) * 60 + Number(m[2]) : null
}
function horas(t) {
  let e = minutos(t.ingreso)
  let s = minutos(t.salida)
  if (e === null || s === null || e === s) return '—'
  if (s <= e) s += 1440
  let total = s - e
  for (const [a0, b0] of [[t.refrigerio_inicio, t.refrigerio_fin], [t.almuerzo_inicio, t.almuerzo_fin]]) {
    let a = minutos(a0)
    let b = minutos(b0)
    if (a === null || b === null) continue
    if (b <= a) b += 1440
    for (const c of [0, 1440]) total -= Math.max(0, Math.min(s, b + c) - Math.max(e, a + c))
  }
  return (Math.max(0, total) / 60).toFixed(2).replace(/\.?0+$/, '') + ' h'
}
const CAMPOS = [['ingreso', 'Ingreso'], ['refrigerio_inicio', 'Refrigerio desde'], ['refrigerio_fin', 'Refrigerio hasta'], ['almuerzo_inicio', 'Almuerzo desde'], ['almuerzo_fin', 'Almuerzo hasta'], ['salida', 'Salida']]
</script>

<template>
  <div v-loading="cargando">
    <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-5xl">
      El horario es de cada <b>proyecto</b>. A cada trabajador le pones su turno en «Trabajadores de obra».
      En el tareo, si cambias la hora de entrada o de salida, las horas se calculan restando el refrigerio y el almuerzo.
      Si la salida es menor que el ingreso, el turno pasa la medianoche (turno noche).
    </el-alert>
    <div v-if="!cargando && !proyectos.length" class="text-sm text-gray-500" data-sin-proyectos>No manejas la lista de trabajadores de ningún proyecto.</div>
    <template v-else>
      <div class="flex items-center gap-2 mb-3">
        <span class="text-sm">Proyecto:</span>
        <el-select v-model="proyectoId" class="!w-72" data-campo="proyecto" @change="cargar">
          <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
        </el-select>
      </div>
      <el-table :data="turnos" border size="small" empty-text="Este proyecto todavía no tiene turnos." class="max-w-6xl" data-tabla="turnos">
        <el-table-column label="Turno" min-width="130">
          <template #default="{ row, $index }">
            <el-input v-if="puedeEditar" v-model="row.nombre" maxlength="30" placeholder="DÍA" data-campo="nombre" />
            <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
            <div v-if="err(`turnos.${$index}.nombre`)" class="text-xs text-red-500 mt-1">{{ err(`turnos.${$index}.nombre`) }}</div>
          </template>
        </el-table-column>
        <el-table-column v-for="[campo, titulo] in CAMPOS" :key="campo" :label="titulo" width="118" align="center">
          <template #default="{ row, $index }">
            <el-input v-if="puedeEditar" v-model="row[campo]" type="time" :data-campo="campo" />
            <span v-else>{{ row[campo] || '—' }}</span>
            <div v-if="err(`turnos.${$index}.${campo}`)" class="text-xs text-red-500 mt-1">{{ err(`turnos.${$index}.${campo}`) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Horas" width="80" align="center">
          <template #default="{ row }"><span class="font-semibold" data-horas>{{ horas(row) }}</span></template>
        </el-table-column>
        <el-table-column label="Activo" width="80" align="center">
          <template #default="{ row }">
            <el-switch v-if="puedeEditar" v-model="row.activo" data-campo="activo" />
            <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column v-if="puedeEditar" label="" width="60" align="center">
          <template #default="{ $index }">
            <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-turno" @click="turnos.splice($index, 1)" />
          </template>
        </el-table-column>
      </el-table>
      <div class="text-xs text-gray-400 mt-1">Para quitar una pausa, deja vacías sus dos horas. Un turno que ya tiene trabajadores no se borra: queda inactivo.</div>
      <div v-if="err('turnos')" class="text-sm text-red-500 mt-2">{{ err('turnos') }}</div>
      <div v-if="puedeEditar" class="flex gap-2 mt-4">
        <el-button :icon="Plus" data-boton="agregar-turno" @click="nuevo">Agregar turno</el-button>
        <el-button type="primary" :icon="Check" :loading="guardando" data-boton="guardar-turnos" @click="guardar">Guardar horario</el-button>
      </div>
    </template>
  </div>
</template>
