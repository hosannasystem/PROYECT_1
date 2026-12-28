<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Delete, Download } from '@element-plus/icons-vue'
import { eliminarPresupuesto } from '@/api/presupuestos'
import { numeroS10, nombreProyecto, simboloMoneda, errorPresupuesto } from '@/utils/presupuesto'

/**
 * «Eliminar todo el presupuesto» (se subió uno que no era): muestra qué se
 * pierde y pide el motivo y el código del proyecto. Emite `guardado` con los
 * datos nuevos (sin presupuesto) y `descargar` para guardar antes una copia.
 */
const props = defineProps({
  proyecto: { type: Object, default: null },
  presupuesto: { type: Object, default: null },
  partidas: { type: Array, default: () => [] },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado', 'descargar'])

const motivo = ref('')
const codigo = ref('')
const error = ref('')
const eliminando = ref(false)
watch(visible, (abierta) => {
  if (abierta) motivo.value = codigo.value = error.value = ''
})

const cuantas = computed(() => props.partidas.filter((p) => !p.es_titulo).length)
const apus = computed(() => props.partidas.filter((p) => p.tiene_apu).length)
const simbolo = computed(() => simboloMoneda(props.presupuesto?.moneda))
const coincide = computed(() => codigo.value.trim().toUpperCase() === (props.proyecto?.codigo || '').toUpperCase())

async function eliminar() {
  if (!motivo.value.trim()) return (error.value = 'Escribe el motivo.')
  eliminando.value = true
  error.value = ''
  try {
    const nuevos = await eliminarPresupuesto(props.proyecto.id, { codigo: codigo.value, motivo: motivo.value, total: props.presupuesto.total })
    ElMessage.success('Presupuesto eliminado. Ya puedes subir el correcto.')
    emit('guardado', nuevos)
    visible.value = false
  } catch (e) {
    error.value = errorPresupuesto(e, 'No se pudo eliminar.')
  } finally {
    eliminando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" title="Eliminar todo el presupuesto" width="min(560px, 96vw)" :close-on-click-modal="false">
    <div class="space-y-4 text-sm" data-eliminar-todo>
      <div>
        <p>Se eliminará todo el presupuesto de <b>{{ nombreProyecto(proyecto) }}</b>:</p>
        <ul class="list-disc pl-5 mt-1" data-se-pierde>
          <li>{{ cuantas }} partidas, por <b>{{ simbolo }} {{ numeroS10(presupuesto?.total ?? 0) }}</b> de costo directo</li>
          <li>{{ apus }} APUs, con sus insumos</li>
          <li>Los gastos generales, la utilidad y los datos de arriba (cliente, lugar…)</li>
        </ul>
      </div>
      <el-alert type="warning" show-icon :closable="false" title="No se puede deshacer. Si tienes dudas, descarga antes una copia." />
      <el-button :icon="Download" size="small" data-boton="copia" @click="emit('descargar')">Descargar una copia del costo directo</el-button>
      <label class="block">
        <span class="block mb-1">Motivo <b class="text-red-600">*</b></span>
        <el-input v-model="motivo" maxlength="500" placeholder="Ej. Se subió el presupuesto de otra obra" data-campo="motivo-eliminar" />
      </label>
      <label class="block">
        <span class="block mb-1">Para confirmar, escribe el código del proyecto: <b>{{ proyecto?.codigo }}</b></span>
        <el-input v-model="codigo" autocomplete="off" data-campo="codigo-eliminar" />
      </label>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-eliminar />
    </div>
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="danger" :icon="Delete" :disabled="!coincide || !motivo.trim()" :loading="eliminando" data-boton="confirmar-eliminar-todo" @click="eliminar">Eliminar todo</el-button>
    </template>
  </el-dialog>
</template>
