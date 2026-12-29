<script setup>
import { ref, reactive } from 'vue'
import { ElMessage } from 'element-plus'
import { Check } from '@element-plus/icons-vue'
import { comentarReporte } from '@/api/reportesDiarios'

/** El comentario de cada área: cada una escribe solo el suyo, hasta que el reporte se aprueba. */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  fecha: { type: String, required: true },
  comentarios: { type: Array, required: true }, // [{ area, titulo, texto, autor, puede }]
})
const emit = defineEmits(['cambio'])
const escrito = reactive(Object.fromEntries(props.comentarios.map((c) => [c.area, c.texto || ''])))
const guardando = ref(null)
const cambiado = (c) => c.puede && escrito[c.area].trim() !== (c.texto || '')
defineExpose({ sucio: () => props.comentarios.some(cambiado) })

async function guardar(c) {
  guardando.value = c.area
  try {
    emit('cambio', await comentarReporte(props.proyectoId, props.fecha, c.area, escrito[c.area]))
    ElMessage.success('Comentario guardado.')
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = null
  }
}
</script>

<template>
  <div class="space-y-4" data-comentarios>
    <section v-for="c in comentarios" :key="c.area" :data-area="c.area">
      <h3 class="mb-1 text-sm font-semibold">{{ c.titulo }} <span v-if="c.autor" class="font-normal text-gray-500">· {{ c.autor }}</span></h3>
      <template v-if="c.puede">
        <el-input v-model="escrito[c.area]" type="textarea" :autosize="{ minRows: 3, maxRows: 12 }" maxlength="3000" show-word-limit placeholder="Escribe el comentario de tu área" />
        <el-button class="mt-2" type="primary" size="small" :icon="Check" :disabled="!cambiado(c)" :loading="guardando === c.area" :data-guardar-comentario="c.area" @click="guardar(c)">Guardar comentario</el-button>
      </template>
      <p v-else-if="c.texto" class="whitespace-pre-line rounded border border-gray-200 p-3 text-sm dark:border-gray-700">{{ c.texto }}</p>
      <p v-else class="text-sm text-gray-400">Sin comentario</p>
    </section>
    <p class="text-xs text-gray-500">El comentario de supervisión se escribe a mano en el documento impreso.</p>
  </div>
</template>
