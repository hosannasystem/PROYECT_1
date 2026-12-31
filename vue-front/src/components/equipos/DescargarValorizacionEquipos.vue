<script setup>
import { ref } from 'vue'
import { ElMessage } from 'element-plus'
import { descargarValorizacionEquipos } from '@/api/valorizacionProveedor'
import { descargarArchivo } from '@/utils/descargarArchivo'

/** Botones para bajar una valorización de equipos guardada en Excel o PDF, con el resumen de horómetro como sustento. */
const props = defineProps({
  quien: { type: String, required: true },
  proyecto: { type: Number, required: true },
  id: { type: Number, required: true },
  nombre: { type: String, required: true }, // del archivo, sin extensión
  size: { type: String, default: 'default' },
  disabled: { type: Boolean, default: false },
})
const bajando = ref('')
async function bajar(formato) {
  bajando.value = formato
  try {
    descargarArchivo(await descargarValorizacionEquipos(props.quien, props.proyecto, props.id, formato), `${props.nombre}.${formato === 'pdf' ? 'pdf' : 'xlsx'}`)
  } catch {
    ElMessage.error('No se pudo descargar. Vuelve a abrir la página e inténtalo otra vez.')
  } finally {
    bajando.value = ''
  }
}
</script>

<template>
  <span class="inline-flex gap-2 [&_.el-button]:!ml-0">
    <el-button v-for="[f, t] in [['excel', 'Excel'], ['pdf', 'PDF']]" :key="f" :size="size" :loading="bajando === f" :disabled="disabled || !!bajando" :data-boton="f" @click="bajar(f)">{{ t }}</el-button>
  </span>
</template>
