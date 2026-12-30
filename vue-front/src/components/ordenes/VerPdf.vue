<script setup>
import { ref, onBeforeUnmount } from 'vue'
import { ElMessage } from 'element-plus'
import { Download } from '@element-plus/icons-vue'

/** Un PDF que pide el backend, a la vista en la misma pantalla y con su botón de descarga. */
const visible = ref(false)
const titulo = ref('')
const nombre = ref('')
const url = ref('')
const cargando = ref(false)
let turno = 0 // si se abre otro mientras carga, vale el último

function soltar() {
  if (url.value) URL.revokeObjectURL(url.value)
  url.value = ''
}
/** peticion: función que devuelve la promesa del PDF (un Blob). */
async function abrir(t, peticion, archivo) {
  const mio = ++turno
  soltar()
  titulo.value = t
  nombre.value = archivo
  visible.value = cargando.value = true
  try {
    const blob = await peticion()
    if (mio === turno && visible.value) url.value = URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }))
  } catch {
    if (mio !== turno) return
    visible.value = false
    ElMessage.error('No se pudo abrir el PDF.')
  } finally {
    if (mio === turno) cargando.value = false
  }
}
function descargar() {
  const a = document.createElement('a')
  a.href = url.value
  a.download = nombre.value
  a.click()
}
onBeforeUnmount(soltar)
defineExpose({ abrir })
</script>

<template>
  <el-dialog v-model="visible" :title="titulo" width="min(1000px, 96vw)" top="3vh" append-to-body data-ver-pdf-ventana @closed="soltar">
    <div v-loading="cargando" class="h-[76vh]">
      <iframe v-if="url" :src="url" :title="titulo" class="h-full w-full rounded border-0" data-pdf />
    </div>
    <template #footer>
      <el-button @click="visible = false">Cerrar</el-button>
      <el-button type="primary" :icon="Download" :disabled="!url" data-boton="descargar-pdf" @click="descargar">Descargar</el-button>
    </template>
  </el-dialog>
</template>
