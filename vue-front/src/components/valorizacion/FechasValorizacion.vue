<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { guardarValorizacion } from '@/api/valorizaciones'
import { nombreProyecto } from '@/utils/presupuesto'
import { fechaCorta, sumarDias } from '@/utils/cronograma'
import { cierreDesde } from '@/utils/valorizacion'

/** Las fechas de una valorización nueva o de la última: a mes cerrado o con un día de corte. */
const props = defineProps({
  datos: { type: Object, required: true }, // de verMetrados
  editar: { type: Object, default: null }, // la última, o null si es nueva
})
const emit = defineEmits(['guardado'])
const visible = defineModel({ type: Boolean, default: false })
const tipo = ref('corte') // mes | corte
const dia = ref(20)
const desde = ref('')
const hasta = ref('')
const guardando = ref(false)
const error = ref('')

const anterior = computed(() => (props.editar ? props.datos.valorizaciones.at(-2) : props.datos.valorizaciones.at(-1)))
const numero = computed(() => props.editar?.numero ?? props.datos.valorizaciones.length + 1)
const corte = computed(() => (tipo.value === 'mes' ? null : dia.value))
/** El primer reporte aprobado sin valorización, si queda después de este cierre. */
const primero = computed(() => (!props.editar && hasta.value && props.datos.despues[0] > hasta.value ? props.datos.despues[0] : null))
const proponer = () => (hasta.value = cierreDesde(desde.value, corte.value))

watch(visible, (abierta) => {
  if (!abierta) return
  error.value = ''
  const modelo = props.editar || anterior.value
  tipo.value = modelo && !modelo.dia_corte ? 'mes' : 'corte'
  dia.value = modelo?.dia_corte || 20
  desde.value = props.editar?.desde || (anterior.value ? sumarDias(anterior.value.hasta, 1) : [props.datos.despues[0], props.datos.inicio].filter(Boolean).sort()[0] || '')
  if (props.editar) hasta.value = props.editar.hasta
  else proponer()
})

async function guardar() {
  error.value = !desde.value || !hasta.value ? 'Elige las dos fechas.' : hasta.value < desde.value ? 'La fecha de cierre es antes que la de inicio.' : ''
  if (error.value) return
  guardando.value = true
  try {
    emit('guardado', await guardarValorizacion(props.datos.proyecto.id, { desde: desde.value, hasta: hasta.value, dia_corte: corte.value }, props.editar?.id))
    ElMessage.success(props.editar ? 'Fechas cambiadas.' : `Valorización ${numero.value} abierta.`)
    visible.value = false
  } catch (e) {
    error.value = Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar. Inténtalo otra vez.'
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" :title="editar ? `Cambiar fechas de la valorización ${numero}` : `Abrir valorización ${numero}`" width="min(560px, 96vw)" data-fechas-valorizacion>
    <p class="mb-4 text-sm">Obra: <b>{{ nombreProyecto(datos.proyecto) }}</b></p>
    <div class="space-y-4">
      <div>
        <div class="mb-1 text-sm font-semibold">¿Cómo se cierra?</div>
        <div class="flex flex-wrap items-center gap-3">
          <el-radio-group v-model="tipo" data-tipo-cierre @change="proponer">
            <el-radio-button value="mes">Mes cerrado</el-radio-button>
            <el-radio-button value="corte">Con fecha de corte</el-radio-button>
          </el-radio-group>
          <label v-if="tipo === 'corte'" class="flex items-center gap-2 text-sm">Día de corte
            <el-select v-model="dia" class="!w-20" data-dia-corte @change="proponer"><el-option v-for="n in 30" :key="n" :value="n" :label="String(n)" /></el-select>
          </label>
        </div>
        <p class="mt-1 text-xs text-gray-500">{{ tipo === 'mes' ? 'Cierra el último día del mes.' : `Cierra el día ${dia} y la siguiente empieza al otro día.` }}</p>
      </div>
      <div class="flex flex-wrap gap-4">
        <div data-desde>
          <div class="mb-1 text-sm font-semibold">Desde</div>
          <b v-if="anterior" class="block py-1.5" title="Al día siguiente de la anterior">{{ desde ? fechaCorta(desde) : '' }}</b>
          <el-date-picker v-else v-model="desde" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" class="!w-52" @change="proponer" />
        </div>
        <div data-hasta>
          <div class="mb-1 text-sm font-semibold">Hasta (cierre)</div>
          <el-date-picker v-model="hasta" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" class="!w-52" />
        </div>
      </div>
      <p class="text-sm text-gray-600 dark:text-gray-300">Entran los reportes diarios aprobados de esas fechas. Si esta vez cierra otro día, cambia la fecha de cierre.</p>
      <p v-if="primero" class="text-sm text-amber-600 dark:text-amber-400" data-sin-reportes>En estas fechas no hay ningún reporte aprobado: el primero es del {{ fechaCorta(primero) }}. Puedes abrirla así, o cambiar las fechas para que entre.</p>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-fechas />
    </div>
    <template #footer>
      <el-button @click="visible = false">Volver</el-button>
      <el-button type="primary" :loading="guardando" data-boton="guardar-valorizacion" @click="guardar">{{ editar ? 'Guardar fechas' : 'Abrir valorización' }}</el-button>
    </template>
  </el-dialog>
</template>
