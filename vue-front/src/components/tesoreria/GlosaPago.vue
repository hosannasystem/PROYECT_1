<script setup>
import { ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { guardarGlosa } from '@/api/programarPagos'

/** Logística escribe la glosa de un comprobante, también si ya está pagado: cambia solo el texto. */
// fila: { id, proveedor, comprobante, glosa_completa, glosa_orden, pagado } | null = cerrada
const fila = defineModel({ type: Object, default: null })
const emit = defineEmits(['guardado'])

const glosa = ref('')
const guardando = ref(false)
watch(fila, (f) => {
  if (f) glosa.value = f.glosa_completa || ''
})
async function guardar() {
  guardando.value = true
  try {
    ElMessage.success((await guardarGlosa(fila.value.id, glosa.value)).message)
    fila.value = null
    emit('guardado')
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar la glosa.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog :model-value="!!fila" title="Glosa del pago" width="min(480px, 94vw)" @close="fila = null">
    <template v-if="fila">
      <p class="mb-2 text-sm text-gray-500">{{ fila.proveedor }} · {{ fila.comprobante }}. Escríbela como prefieras: también la verán el administrador, el gerente y Tesorería.</p>
      <p v-if="fila.pagado" class="mb-2 text-sm text-amber-600" data-ya-pagado>Ya está pagado: se corrige solo el texto. Los montos, las fechas y los pagos no cambian.</p>
      <el-input v-model="glosa" type="textarea" :rows="3" maxlength="200" show-word-limit placeholder="Ejemplo: Servicio de alquiler de tractor" data-texto-glosa />
      <el-link v-if="fila.glosa_orden && glosa !== fila.glosa_orden" type="primary" class="mt-2 !text-xs" data-glosa-orden @click="glosa = fila.glosa_orden">Usar la de la orden: {{ fila.glosa_orden }}</el-link>
    </template>
    <template #footer>
      <el-button @click="fila = null">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" data-guardar-glosa @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>
