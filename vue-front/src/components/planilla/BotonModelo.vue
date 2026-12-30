<script setup>
import { ref } from 'vue'
import { ElMessage } from 'element-plus'
import { Download } from '@element-plus/icons-vue'
import { descargarModeloPlanilla } from '@/api/planillas'
import { descargarArchivo } from '@/utils/descargarArchivo'

/** El Excel para llenar la planilla, con la gente de la obra. */
const props = defineProps({ proyecto: { type: Object, required: true }, mensual: { type: Boolean, default: false } })
const bajando = ref(false)
async function descargar() {
  bajando.value = true
  try {
    descargarArchivo(await descargarModeloPlanilla(props.proyecto.id, props.mensual), `planilla-${props.mensual ? 'mensual' : 'quincenal'}-${props.proyecto.codigo}-modelo.xlsx`)
    ElMessage.success('Modelo descargado. Llénalo y súbelo con «Subir planilla».')
  } catch {
    ElMessage.error('No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = false
  }
}
</script>

<template>
  <el-button :icon="Download" :loading="bajando" data-boton="modelo-planilla" @click="descargar">Descargar modelo de Excel</el-button>
</template>
