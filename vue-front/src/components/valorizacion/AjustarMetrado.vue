<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { ajustarMetrado } from '@/api/valorizaciones'
import { numeroS10 } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'

/** Lo que se valoriza de una partida en una valorización abierta, en lugar de lo que sale de los reportes. */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  fila: { type: Object, default: null },
  valorizacion: { type: Object, default: null },
})
const emit = defineEmits(['guardado'])
const visible = defineModel({ type: Boolean, default: false })
const metrado = ref('')
const motivo = ref('')
const guardando = ref(false)
const error = ref('')

const n = computed(() => props.valorizacion?.numero)
const ajuste = computed(() => props.fila?.ajustes[n.value])
const propuesto = computed(() => Number(props.fila?.propuesto[n.value] || 0))
const escrito = computed(() => String(metrado.value).trim().replace(',', '.'))
/** Lo que este ajuste le quita a lo que sale de los reportes. */
const queda = computed(() => (escrito.value === '' || Number.isNaN(Number(escrito.value)) ? 0 : propuesto.value - Number(escrito.value)))

watch(visible, (abierta) => {
  if (!abierta) return
  error.value = ''
  metrado.value = String(Number(props.fila.ejecutado[n.value] || 0))
  motivo.value = ajuste.value?.motivo || ''
})

async function enviar(datos, aviso) {
  guardando.value = true
  error.value = ''
  try {
    emit('guardado', await ajustarMetrado(props.proyectoId, props.valorizacion.id, { partida_id: props.fila.id, ...datos }))
    ElMessage.success(aviso)
    visible.value = false
  } catch (e) {
    error.value = Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar. Inténtalo otra vez.'
  } finally {
    guardando.value = false
  }
}
function guardar() {
  error.value = escrito.value === '' ? 'Escribe el metrado. Si no se valoriza nada, escribe 0.' : !motivo.value.trim() ? 'Escribe el motivo del ajuste.' : ''
  if (!error.value) enviar({ metrado: escrito.value, motivo: motivo.value }, 'Metrado ajustado.')
}
</script>

<template>
  <el-dialog v-model="visible" :title="`Ajustar metrado · Valorización ${n}`" width="min(540px, 96vw)" data-ajustar-metrado>
    <div v-if="fila && valorizacion" class="space-y-4 text-sm">
      <div>
        <b>{{ fila.item }} {{ fila.descripcion }}</b>
        <div class="text-gray-500">Del {{ fechaCorta(valorizacion.desde) }} al {{ fechaCorta(valorizacion.hasta) }} · Metrado base: {{ numeroS10(fila.metrado, 4) }} {{ fila.unidad }}</div>
      </div>
      <p>Según los reportes diarios: <b data-propuesto>{{ numeroS10(propuesto, 4) }} {{ fila.unidad }}</b></p>
      <label class="block"><span class="mb-1 block font-semibold">Metrado a valorizar ({{ fila.unidad }})</span>
        <el-input v-model="metrado" class="!w-44" data-metrado-ajuste />
      </label>
      <label class="block"><span class="mb-1 block font-semibold">Motivo</span>
        <el-input v-model="motivo" type="textarea" :rows="2" maxlength="500" show-word-limit placeholder="Ej.: la supervisión reconoce solo el avance de este mes" data-motivo-ajuste />
      </label>
      <p v-if="queda > 0.00004" class="text-gray-600 dark:text-gray-300" data-queda>Lo que dejas de valorizar ({{ numeroS10(queda, 4) }} {{ fila.unidad }}) se propone en la valorización siguiente.</p>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-ajuste />
    </div>
    <template #footer>
      <el-button v-if="ajuste" class="float-left" :disabled="guardando" data-boton="quitar-ajuste" @click="enviar({ metrado: null }, 'Ajuste quitado: vale lo de los reportes.')">Quitar ajuste</el-button>
      <el-button @click="visible = false">Volver</el-button>
      <el-button type="primary" :loading="guardando" data-boton="guardar-ajuste" @click="guardar">Guardar ajuste</el-button>
    </template>
  </el-dialog>
</template>
