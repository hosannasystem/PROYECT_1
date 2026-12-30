<script setup>
import { ref } from 'vue'
import { ElMessage } from 'element-plus'
import { Download, Printer } from '@element-plus/icons-vue'
import FechasReporte from './FechasReporte.vue'
import { descargarReporte } from '@/api/reportesObra'
import { descargarArchivo } from '@/utils/descargarArchivo'

/** Las fechas de un reporte y su descarga en Excel y PDF, con las mismas fechas que se ven. */
const props = defineProps({
  quien: { type: String, required: true },
  proyecto: { type: Object, required: true },
  cual: { type: String, required: true }, // 'gastos' | 'valorizado' | 'personal'
  datos: { type: Object, required: true },
})
defineEmits(['cambio'])
const bajando = ref('')
async function bajar(formato) {
  bajando.value = formato
  const { desde, hasta } = props.datos
  try {
    descargarArchivo(await descargarReporte(props.quien, props.proyecto.id, props.cual, formato, { desde, hasta }), `reporte-${props.cual}-${props.proyecto.codigo}-${desde}-al-${hasta}.${formato === 'pdf' ? 'pdf' : 'xlsx'}`)
  } catch {
    ElMessage.error('No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = ''
  }
}
</script>

<template>
  <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <FechasReporte :desde="datos.desde" :hasta="datos.hasta" @cambio="(f) => $emit('cambio', f)" />
    <div>
      <el-button :icon="Download" :loading="bajando === 'excel'" data-bajar="excel" @click="bajar('excel')">Excel</el-button>
      <el-button :icon="Printer" :loading="bajando === 'pdf'" data-bajar="pdf" @click="bajar('pdf')">PDF</el-button>
    </div>
  </div>
</template>
