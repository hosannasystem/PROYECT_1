<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Check } from '@element-plus/icons-vue'
import { personasAcciones, registrarAccion, corregirAccion } from '@/api/accionesTrabajador'
import { errorDe } from '@/utils/trasladoAlmacen'
import { useVentanaConCambios } from '@/composables/useVentanaConCambios'

// Ventana para agregar una acción o corregir una que todavía no está conciliada
// (la persona no se cambia: si se equivocó, se borra y se registra otra).
const abierto = defineModel({ type: Boolean, default: false })
const props = defineProps({
  quien: { type: String, required: true },
  obra: { type: Object, required: true },
  accion: { type: Object, default: null },
  indicadores: { type: Array, required: true },
  puntajes: { type: Array, required: true },
  hoy: { type: String, required: true },
})
const emit = defineEmits(['guardado', 'cambio-ajeno'])

const f = ref({})
const areaId = ref(null)
const personas = ref([])
const buscando = ref(false)
const guardando = ref(false)
const errores = ref({})
const { marcar, alCerrar } = useVentanaConCambios(() => f.value)

watch(abierto, (si) => {
  if (!si) return
  const a = props.accion
  errores.value = {}
  f.value = {
    dni: a?.dni ?? '', fecha: a?.fecha ?? props.hoy, rrhh_indicador_id: a?.rrhh_indicador_id ?? null,
    puntaje: a?.puntaje ?? null, observacion: a?.observacion ?? '', documento: a?.documento ?? '',
  }
  areaId.value = props.obra.areas[0].area_id
  marcar()
  personas.value = []
  if (!a) buscar('')
})

// El indicador de una acción vieja puede estar desactivado: igual se muestra.
const lista = computed(() => {
  const a = props.accion
  return a && !props.indicadores.some((i) => i.id === a.rrhh_indicador_id) ? [...props.indicadores, { id: a.rrhh_indicador_id, nombre: a.indicador }] : props.indicadores
})
const persona = computed(() => personas.value.find((p) => p.dni === f.value.dni))
const elegido = computed(() => props.puntajes.find((p) => p.puntaje === f.value.puntaje))

let turno = 0
async function buscar(texto) {
  const mio = ++turno
  buscando.value = true
  try {
    const r = await personasAcciones(props.quien, props.obra.id, areaId.value, texto.trim())
    if (mio !== turno) return
    // La persona ya elegida sigue en la lista, para que no se pierda su nombre.
    const actual = persona.value
    personas.value = actual && !r.data.some((p) => p.dni === actual.dni) ? [actual, ...r.data] : r.data
  } catch (e) {
    if (mio === turno) ElMessage.error(errorDe(e, 'No se pudo buscar.'))
  } finally {
    if (mio === turno) buscando.value = false
  }
}
function cambiarArea() {
  f.value.dni = ''
  personas.value = []
  buscar('')
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = props.accion
      ? await corregirAccion(props.quien, props.accion.id, { ...f.value, version: props.accion.version })
      : await registrarAccion(props.quien, { ...f.value, proyecto_id: props.obra.id, area_id: areaId.value })
    ElMessage.success(r.message)
    emit('guardado')
    abierto.value = false
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
    if (props.accion && [409, 422].includes(e?.response?.status) && !e.response.data?.errors) emit('cambio-ajeno')
  } finally {
    guardando.value = false
  }
}
const err = (c) => errores.value[c]?.[0]
// Al cambiar un campo se va su aviso.
for (const c of ['dni', 'fecha', 'rrhh_indicador_id', 'puntaje', 'observacion', 'documento']) watch(() => f.value[c], () => delete errores.value[c])
</script>

<template>
  <el-dialog v-model="abierto" :title="accion ? 'Editar acción' : 'Agregar acción'" width="min(680px, 95vw)" top="6vh" :close-on-click-modal="false" :before-close="alCerrar" data-ventana="accion">
    <el-form label-position="top" @submit.prevent>
      <el-form-item v-if="!accion && obra.areas.length > 1" label="Registro desde el área">
        <el-select v-model="areaId" data-campo="area" @change="cambiarArea">
          <el-option v-for="a in obra.areas" :key="a.area_id" :value="a.area_id" :label="a.area" />
        </el-select>
      </el-form-item>

      <el-form-item v-if="accion" label="Trabajador">
        <div data-persona><b>{{ accion.nombre_completo }}</b> · DNI {{ accion.dni }} · {{ accion.cargo || 'Sin cargo' }}</div>
      </el-form-item>
      <el-form-item v-else label="Trabajador" required :error="err('dni')">
        <el-select v-model="f.dni" filterable remote remote-show-suffix :remote-method="buscar" :loading="buscando" placeholder="Escribe el nombre o el DNI" no-data-text="No se encontró a nadie." no-match-text="No se encontró a nadie." data-campo="persona">
          <el-option v-for="p in personas" :key="p.dni" :value="p.dni" :label="p.nombre_completo">
            {{ p.nombre_completo }} <span class="text-xs text-gray-400">· {{ p.dni }} · {{ p.cargo || 'Sin cargo' }}{{ p.activo ? '' : ' · Inactivo' }}</span>
          </el-option>
        </el-select>
        <div v-if="persona" class="text-xs text-gray-500 mt-1" data-persona>DNI {{ persona.dni }} · {{ persona.cargo || 'Sin cargo' }}</div>
      </el-form-item>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
        <el-form-item label="Fecha" required :error="err('fecha')">
          <el-date-picker v-model="f.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" :disabled-date="(d) => d > new Date(`${hoy}T23:59:59`)" class="!w-full" data-campo="fecha" />
        </el-form-item>
        <el-form-item label="Indicador" required :error="err('rrhh_indicador_id')">
          <el-select v-model="f.rrhh_indicador_id" placeholder="Elige el indicador" data-campo="indicador">
            <el-option v-for="i in lista" :key="i.id" :value="i.id" :label="i.nombre" />
          </el-select>
        </el-form-item>
      </div>

      <el-form-item label="Puntaje" required :error="err('puntaje')">
        <div class="flex flex-wrap items-center gap-3">
          <el-radio-group v-model="f.puntaje" data-campo="puntaje">
            <el-radio-button v-for="p in puntajes" :key="p.puntaje" :value="p.puntaje">{{ p.puntaje }} {{ p.texto }}</el-radio-button>
          </el-radio-group>
          <el-tag v-if="elegido" :type="elegido.tipo === 'positivo' ? 'success' : 'danger'" data-tipo>{{ elegido.tipo_texto }}</el-tag>
        </div>
      </el-form-item>
      <el-form-item label="Observación" required :error="err('observacion')">
        <el-input v-model="f.observacion" type="textarea" :rows="3" maxlength="1000" show-word-limit placeholder="Qué pasó" data-campo="observacion" />
      </el-form-item>
      <el-form-item label="Documento de referencia (opcional)" :error="err('documento')">
        <el-input v-model="f.documento" maxlength="200" placeholder="Ejemplo: MEMORÁNDUM 012-2026" data-campo="documento" />
      </el-form-item>
    </el-form>
    <template #footer>
      <el-button :disabled="guardando" data-boton="cancelar" @click="alCerrar(() => (abierto = false))">Cancelar</el-button>
      <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar" @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>
