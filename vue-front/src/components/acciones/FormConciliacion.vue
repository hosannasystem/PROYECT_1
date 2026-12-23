<script setup>
import { ref, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check } from '@element-plus/icons-vue'
import { conciliarAccion } from '@/api/accionesTrabajador'
import { errorDe } from '@/utils/trasladoAlmacen'
import { useVentanaConCambios } from '@/composables/useVentanaConCambios'

// Ventana de la conciliación: la llena la misma área que registró. Al guardarla la acción queda cerrada.
const abierto = defineModel({ type: Boolean, default: false })
const props = defineProps({ quien: { type: String, required: true }, accion: { type: Object, default: null } })
const emit = defineEmits(['guardado', 'cambio-ajeno'])

const f = ref({})
const guardando = ref(false)
const errores = ref({})
const { marcar, alCerrar } = useVentanaConCambios(() => f.value)

watch(abierto, (si) => {
  if (!si) return
  errores.value = {}
  f.value = { accion_tomada: '', respuesta: '', comentario: '' }
  marcar()
})

async function guardar() {
  try {
    await ElMessageBox.confirm('Al guardar la conciliación la acción queda cerrada: ya no se podrá corregir ni borrar.', 'Guardar conciliación', { confirmButtonText: 'Guardar y cerrar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  guardando.value = true
  errores.value = {}
  try {
    const r = await conciliarAccion(props.quien, props.accion.id, { ...f.value, version: props.accion.version })
    ElMessage.success(r.message)
    emit('guardado')
    abierto.value = false
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
    if ([409, 422].includes(e?.response?.status) && !e.response.data?.errors) emit('cambio-ajeno')
  } finally {
    guardando.value = false
  }
}
const err = (c) => errores.value[c]?.[0]
// Al cambiar un campo se va su aviso.
for (const c of ['accion_tomada', 'respuesta', 'comentario']) watch(() => f.value[c], () => delete errores.value[c])
</script>

<template>
  <el-dialog v-model="abierto" title="Conciliación" width="min(620px, 95vw)" top="6vh" :close-on-click-modal="false" :before-close="alCerrar" data-ventana="conciliacion">
    <div v-if="accion" class="rounded-md bg-gray-50 dark:bg-white/5 p-3 mb-4 text-sm" data-resumen>
      <b>{{ accion.nombre_completo }}</b> · {{ accion.fecha.split('-').reverse().join('/') }} · {{ accion.indicador }} · {{ accion.puntaje }} {{ accion.puntaje_texto }}
      <div class="text-gray-500 mt-1 whitespace-pre-line break-words">{{ accion.observacion }}</div>
    </div>
    <el-form label-position="top" @submit.prevent>
      <el-form-item label="Acción tomada" required :error="err('accion_tomada')">
        <el-input v-model="f.accion_tomada" type="textarea" :rows="3" maxlength="1000" show-word-limit data-campo="accion_tomada" />
      </el-form-item>
      <el-form-item label="Respuesta de trabajador" required :error="err('respuesta')">
        <el-input v-model="f.respuesta" type="textarea" :rows="3" maxlength="1000" show-word-limit data-campo="respuesta" />
      </el-form-item>
      <el-form-item label="Comentario (opcional)" :error="err('comentario')">
        <el-input v-model="f.comentario" type="textarea" :rows="2" maxlength="1000" show-word-limit data-campo="comentario" />
      </el-form-item>
    </el-form>
    <template #footer>
      <el-button :disabled="guardando" data-boton="cancelar" @click="alCerrar(() => (abierto = false))">Cancelar</el-button>
      <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar-conciliacion" @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>
