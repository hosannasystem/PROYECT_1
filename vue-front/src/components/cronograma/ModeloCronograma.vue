<script setup>
import { ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Download } from '@element-plus/icons-vue'
import { descargarModeloCronograma } from '@/api/cronogramas'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { nombreProyecto } from '@/utils/presupuesto'

/** «Descargar modelo»: el Excel con las partidas de la obra y sus semanas o meses, listo para llenar y subir. */
const props = defineProps({
  proyecto: { type: Object, default: null },
  inicio: { type: String, default: null },
  fin: { type: String, default: null },
})
const visible = defineModel({ type: Boolean, default: false })
const tipo = ref('semana')
const desde = ref('')
const hasta = ref('')
const bajando = ref(false)
const error = ref('')

watch(visible, (abierta) => {
  if (!abierta) return
  desde.value = props.inicio || ''
  hasta.value = props.fin || ''
  error.value = ''
})

async function descargar() {
  error.value = !desde.value || !hasta.value ? 'Elige las dos fechas.' : desde.value > hasta.value ? 'La fecha de fin es antes que la de inicio.' : ''
  if (error.value) return
  bajando.value = true
  try {
    descargarArchivo(await descargarModeloCronograma(props.proyecto.id, { tipo: tipo.value, desde: desde.value, hasta: hasta.value }), `cronograma-${props.proyecto.codigo}-modelo.xlsx`)
    ElMessage.success('Modelo descargado. Llénalo y súbelo con el botón de subir.')
    visible.value = false
  } catch (e) {
    // La respuesta es un archivo: el mensaje viene adentro.
    const r = await e?.response?.data?.text?.().then(JSON.parse).catch(() => null)
    error.value = Object.values(r?.errors || {})[0]?.[0] || r?.message || 'No se pudo descargar. Inténtalo otra vez.'
  } finally {
    bajando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" title="Descargar modelo de Excel" width="min(560px, 96vw)" data-modelo-cronograma>
    <p class="mb-3 text-sm">Obra: <b>{{ nombreProyecto(proyecto) }}</b></p>
    <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">Sale con las partidas de su presupuesto. Llena las celdas amarillas con el monto de cada periodo, guarda el archivo y súbelo aquí.</p>
    <div class="space-y-4">
      <div>
        <div class="mb-1 text-sm font-semibold">Columnas</div>
        <el-radio-group v-model="tipo" data-tipo>
          <el-radio-button value="semana">Por semana</el-radio-button>
          <el-radio-button value="mes">Por mes</el-radio-button>
        </el-radio-group>
      </div>
      <div class="flex flex-wrap gap-4">
        <div data-desde>
          <div class="mb-1 text-sm font-semibold">Inicio</div>
          <el-date-picker v-model="desde" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" class="!w-52" />
        </div>
        <div data-hasta>
          <div class="mb-1 text-sm font-semibold">Fin</div>
          <el-date-picker v-model="hasta" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" class="!w-52" />
        </div>
      </div>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-modelo />
    </div>
    <template #footer>
      <el-button @click="visible = false">Cerrar</el-button>
      <el-button type="primary" :icon="Download" :loading="bajando" data-boton="bajar-modelo" @click="descargar">Descargar</el-button>
    </template>
  </el-dialog>
</template>
