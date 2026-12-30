<script setup>
import { ref } from 'vue'
import { ElMessage } from 'element-plus'
import { Download } from '@element-plus/icons-vue'
import { partePdf } from '@/api/partesEquipos'
import { descargarArchivo } from '@/utils/descargarArchivo'

/** «Descargar PDF» de la hoja del parte diario. */
const props = defineProps({ parte: { type: Object, required: true }, quien: { type: String, required: true } }) // trabajador | empleado
const bajando = ref(false)
async function bajar() {
  bajando.value = true
  try {
    const p = props.parte
    descargarArchivo(await partePdf(props.quien, p.id), `Parte ${p.numero} ${p.codigo} ${p.fecha} ${p.turno}.pdf`)
  } catch {
    ElMessage.error('No se pudo descargar el PDF. Vuelve a intentarlo.')
  } finally {
    bajando.value = false
  }
}
</script>

<template>
  <el-button type="danger" plain :icon="Download" :loading="bajando" data-boton="pdf" @click="bajar">Descargar PDF</el-button>
</template>
