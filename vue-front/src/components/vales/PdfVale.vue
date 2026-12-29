<script setup>
import { ref } from 'vue'
import { ElMessage } from 'element-plus'
import { Printer } from '@element-plus/icons-vue'
import { abrirPdf } from '@/utils/abrirPdf'

/** Botón con el PDF del vale de salida como se pidió. `pedirPdf()` devuelve la promesa del PDF (Blob). */
const props = defineProps({
  numero: { type: String, required: true },
  pedirPdf: { type: Function, required: true },
})

const abriendo = ref(false)
async function ver() {
  abriendo.value = true
  try {
    await abrirPdf(props.pedirPdf, `vale-salida-${props.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF.')
  } finally {
    abriendo.value = false
  }
}
</script>

<template>
  <el-button type="primary" plain :icon="Printer" :loading="abriendo" data-boton="ver-pdf" @click="ver">Ver PDF</el-button>
</template>
