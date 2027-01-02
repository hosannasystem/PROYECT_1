<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Delete } from '@element-plus/icons-vue'
import { crearPersonal } from '@/api/requerimientosPersonal'

/** Nuevo requerimiento de personal: para quién es y los puestos que se necesitan. */
const props = defineProps({ opciones: { type: Object, required: true } })
const visible = defineModel({ type: Boolean, required: true })
const emit = defineEmits(['guardado'])

const nuevoItem = () => ({ cargo: '', cantidad: 1, tiempo: undefined, tiempo_unidad: 'meses', sin_experiencia: false, experiencia: undefined, experiencia_unidad: 'anios', regimen: '', observacion: '', fase_proyecto_id: null, fecha_inicio: '' })
const lugarId = ref(null) // 0 = el gerente
const destino = ref('') // 'corporativo' | id del proyecto
const items = ref([])
const errores = ref({})
const guardando = ref(false)
const intento = ref(false) // ya apretó enviar: los avisos en rojo se van al corregir

const lugar = computed(() => props.opciones.lugares.find((l) => l.empleado_id === lugarId.value))
const corporativo = computed(() => !!lugar.value?.elige && destino.value === 'corporativo')
const total = computed(() => items.value.reduce((s, i) => s + (i.cantidad || 0), 0))

watch(visible, (v) => {
  if (!v) return
  lugarId.value = props.opciones.lugares[0]?.empleado_id ?? null
  destino.value = ''
  items.value = [nuevoItem()]
  errores.value = {}
  intento.value = false
}, { immediate: true })

watch([items, destino, lugarId], () => { if (visible.value && intento.value) revisar() }, { deep: true })

const error = (i, campo) => errores.value[`items.${i}.${campo}`]?.[0] || ''

function revisar() {
  const e = {}
  if (!lugar.value) e.empleado_id = ['Elige desde dónde lo pides.']
  else if (lugar.value.elige && !destino.value) e.proyecto_id = ['Elige si es corporativo o de qué obra.']
  items.value.forEach((x, i) => {
    const falta = (campo, texto) => { e[`items.${i}.${campo}`] = [texto] }
    if (!x.cargo) falta('cargo', 'Elige el cargo.')
    if (!x.cantidad) falta('cantidad', 'Escribe cuántas personas.')
    if (!x.tiempo) falta('tiempo', 'Escribe por cuánto tiempo.')
    if (!x.sin_experiencia && !x.experiencia) falta('experiencia', 'Escribe la experiencia o marca «Sin experiencia».')
    if (!x.regimen) falta('regimen', 'Elige el régimen.')
    if (!x.fecha_inicio) falta('fecha_inicio', 'Elige la fecha de inicio.')
  })
  errores.value = e
  return !Object.keys(e).length
}

async function enviar() {
  intento.value = true
  if (!revisar()) return ElMessage.warning('Falta completar lo que está en rojo.')
  guardando.value = true
  try {
    const { data } = await crearPersonal({
      empleado_id: lugarId.value,
      proyecto_id: lugar.value.elige ? (corporativo.value ? null : destino.value) : lugar.value.proyecto.id,
      items: items.value.map(({ sin_experiencia, ...x }) => ({ ...x, experiencia: sin_experiencia ? null : x.experiencia })),
    })
    ElMessage.success(data.estado === 'aprobado' ? `Requerimiento ${data.numero} registrado y aprobado.` : `Requerimiento ${data.numero} enviado. Lo aprueba el gerente general.`)
    visible.value = false
    emit('guardado', data)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(Object.values(errores.value)[0]?.[0] || e?.response?.data?.message || 'No se pudo enviar. Inténtalo otra vez.')
  } finally {
    guardando.value = false
  }
}

async function cerrar(listo) {
  if (items.value.length > 1 || items.value[0]?.cargo) {
    try {
      await ElMessageBox.confirm('Todavía no lo enviaste. Si cierras, se pierde lo que escribiste.', '¿Cerrar sin enviar?', { confirmButtonText: 'Cerrar sin enviar', cancelButtonText: 'Seguir escribiendo', type: 'warning' })
    } catch { return }
  }
  listo()
}
</script>

<template>
  <el-dialog v-model="visible" title="Nuevo requerimiento de personal" width="880px" class="max-w-[96vw]" top="4vh" :close-on-click-modal="false" :before-close="cerrar" data-form-personal>
    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
      <div v-if="opciones.lugares.length > 1">
        <div class="etiqueta">Lo pides desde *</div>
        <el-select v-model="lugarId" class="w-full" data-lugar @change="destino = ''">
          <el-option v-for="l in opciones.lugares" :key="l.empleado_id" :value="l.empleado_id" :label="`${l.area}${l.proyecto ? ` — ${l.proyecto.codigo}` : ''}`" />
        </el-select>
      </div>
      <div v-if="lugar">
        <div class="etiqueta">El personal es para *</div>
        <el-select v-if="lugar.elige" v-model="destino" placeholder="Elige corporativo o una obra" class="w-full" data-destino>
          <el-option value="corporativo" label="CORPORATIVO (oficina central)" />
          <el-option v-for="p in opciones.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
        </el-select>
        <div v-else class="py-1 font-semibold" data-obra-fija>{{ lugar.proyecto.codigo }} — {{ lugar.proyecto.nombre }}</div>
        <div v-if="errores.proyecto_id" class="malo">{{ errores.proyecto_id[0] }}</div>
      </div>
    </div>

    <div v-for="(x, i) in items" :key="i" class="mt-4 rounded-lg border border-gray-200 p-3 dark:border-gray-700" :data-puesto="i + 1">
      <div class="mb-2 flex items-center justify-between">
        <span class="font-semibold text-brand-primary dark:text-white">Ítem {{ i + 1 }}</span>
        <el-button v-if="items.length > 1" link type="danger" :icon="Delete" @click="items.splice(i, 1)">Quitar</el-button>
      </div>
      <div class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
        <div>
          <div class="etiqueta">Descripción (cargo) *</div>
          <el-select v-model="x.cargo" filterable :allow-create="corporativo" default-first-option :placeholder="corporativo ? 'Elige o escribe otro' : 'Elige el cargo'" class="w-full" data-cargo>
            <el-option v-for="c in opciones.cargos" :key="c" :value="c" :label="c" />
          </el-select>
          <div v-if="error(i, 'cargo')" class="malo">{{ error(i, 'cargo') }}</div>
        </div>
        <div>
          <div class="etiqueta">Cantidad de personas *</div>
          <el-input-number v-model="x.cantidad" :min="1" :max="999" :precision="0" class="!w-full" data-cantidad />
          <div v-if="error(i, 'cantidad')" class="malo">{{ error(i, 'cantidad') }}</div>
        </div>
        <div>
          <div class="etiqueta">Tiempo proyectado *</div>
          <div class="flex gap-2">
            <el-input-number v-model="x.tiempo" :min="1" :max="999" :precision="0" :controls="false" placeholder="0" class="!w-20" data-tiempo />
            <el-select v-model="x.tiempo_unidad" class="flex-1" data-tiempo-unidad><el-option value="dias" label="días" /><el-option value="meses" label="meses" /><el-option value="anios" label="años" /></el-select>
          </div>
          <div v-if="error(i, 'tiempo')" class="malo">{{ error(i, 'tiempo') }}</div>
        </div>
        <div>
          <div class="etiqueta">Experiencia *</div>
          <div v-if="!x.sin_experiencia" class="flex gap-2">
            <el-input-number v-model="x.experiencia" :min="1" :max="600" :precision="0" :controls="false" placeholder="0" class="!w-20" data-experiencia />
            <el-select v-model="x.experiencia_unidad" class="flex-1" data-experiencia-unidad><el-option value="meses" label="meses" /><el-option value="anios" label="años" /></el-select>
          </div>
          <el-checkbox v-model="x.sin_experiencia" data-sin-experiencia>Sin experiencia</el-checkbox>
          <div v-if="error(i, 'experiencia')" class="malo">{{ error(i, 'experiencia') }}</div>
        </div>
        <div>
          <div class="etiqueta">Régimen *</div>
          <el-select v-model="x.regimen" placeholder="Elige" class="w-full" data-regimen><el-option v-for="r in opciones.regimenes" :key="r.valor" :value="r.valor" :label="r.texto" /></el-select>
          <div v-if="error(i, 'regimen')" class="malo">{{ error(i, 'regimen') }}</div>
        </div>
        <div data-inicio>
          <div class="etiqueta">Inicio de actividades *</div>
          <el-date-picker v-model="x.fecha_inicio" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" placeholder="Elige la fecha" class="!w-full" />
          <div v-if="error(i, 'fecha_inicio')" class="malo">{{ error(i, 'fecha_inicio') }}</div>
          <div v-else-if="x.fecha_inicio && x.fecha_inicio < opciones.hoy" class="text-xs text-amber-600" data-fecha-pasada>Esa fecha ya pasó. Revísala antes de enviar.</div>
        </div>
        <div>
          <div class="etiqueta">Fase</div>
          <el-select v-model="x.fase_proyecto_id" clearable placeholder="Opcional" class="w-full" data-fase><el-option v-for="f in opciones.fases" :key="f.id" :value="f.id" :label="`${f.codigo} — ${f.nombre}`" /></el-select>
          <div v-if="error(i, 'fase_proyecto_id')" class="malo">{{ error(i, 'fase_proyecto_id') }}</div>
        </div>
        <div class="sm:col-span-1 lg:col-span-2">
          <div class="etiqueta">Observación</div>
          <el-input v-model="x.observacion" maxlength="300" placeholder="Opcional" data-observacion />
          <div v-if="error(i, 'observacion')" class="malo">{{ error(i, 'observacion') }}</div>
        </div>
      </div>
    </div>
    <el-button class="mt-3" :icon="Plus" :disabled="items.length >= opciones.maximo_items" data-agregar @click="items.push(nuevoItem())">Agregar otro cargo</el-button>

    <template #footer>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="text-sm text-gray-500" data-total>Total: {{ total }} {{ total === 1 ? 'persona' : 'personas' }}</span>
        <el-button type="primary" :loading="guardando" data-enviar @click="enviar">{{ lugarId === 0 ? 'Registrar y aprobar' : 'Enviar al gerente' }}</el-button>
      </div>
    </template>
  </el-dialog>
</template>

<style scoped>
.etiqueta { font-size: 12px; font-weight: 600; margin-bottom: 2px; }
.malo { font-size: 12px; color: var(--el-color-danger); }
</style>
