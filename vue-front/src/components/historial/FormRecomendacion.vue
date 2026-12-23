<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Check } from '@element-plus/icons-vue'
import { marcarRecomendacion } from '@/api/historialTrabajador'
import { errorDe } from '@/utils/trasladoAlmacen'
import { useVentanaConCambios } from '@/composables/useVentanaConCambios'

// Ventana de Recursos Humanos para poner, cambiar o quitar la marca «Recomendado», con las anteriores debajo.
const abierto = defineModel({ type: Boolean, default: false })
const props = defineProps({
  quien: { type: String, required: true },
  proyectoId: { type: Number, required: true },
  persona: { type: Object, required: true },
  marcas: { type: Array, required: true }, // la última primero
})
const emit = defineEmits(['guardado', 'cambio-ajeno'])

const f = ref({ valor: null, motivo: '' })
const guardando = ref(false)
const errores = ref({})
const { marcar, alCerrar } = useVentanaConCambios(() => f.value)
const actual = computed(() => props.marcas[0])
const tieneMarca = computed(() => !!actual.value && actual.value.valor !== 'sin_marca')

watch(abierto, (si) => {
  if (!si) return
  errores.value = {}
  f.value = { valor: null, motivo: '' }
  marcar()
})
const err = (c) => errores.value[c]?.[0]
for (const c of ['valor', 'motivo']) watch(() => f.value[c], () => delete errores.value[c])
const hora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' }) : '')

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await marcarRecomendacion(props.quien, props.persona.dni, { proyecto_id: props.proyectoId, ...f.value, ultima_id: actual.value?.id ?? null })
    ElMessage.success(r.message)
    abierto.value = false
    emit('guardado', r)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
    if (e?.response?.status === 409) emit('cambio-ajeno') // la ventana sigue abierta, ya con la marca nueva
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="abierto" title="¿Volver a contratar a esta persona?" width="min(600px, 95vw)" top="8vh" :close-on-click-modal="false" :before-close="alCerrar" data-ventana="recomendacion">
    <p class="text-sm mb-4"><b>{{ persona.nombre_completo }}</b> · DNI {{ persona.dni }}. La marca se ve en todas las obras de la empresa.</p>
    <el-form label-position="top" @submit.prevent>
      <el-form-item label="Marca" required :error="err('valor')">
        <el-radio-group v-model="f.valor" data-campo="valor">
          <el-radio-button value="recomendado">Recomendado</el-radio-button>
          <el-radio-button value="no_recomendado">No recomendado</el-radio-button>
          <el-radio-button v-if="tieneMarca" value="sin_marca">Quitar la marca</el-radio-button>
        </el-radio-group>
      </el-form-item>
      <el-form-item label="Motivo" required :error="err('motivo')">
        <el-input v-model="f.motivo" type="textarea" :rows="3" maxlength="500" show-word-limit placeholder="Por qué" data-campo="motivo" />
      </el-form-item>
    </el-form>
    <template v-if="marcas.length">
      <div class="text-sm font-semibold mb-2">Marcas anteriores</div>
      <ul class="space-y-2 max-h-48 overflow-auto" data-anteriores>
        <li v-for="m in marcas" :key="m.id" class="text-sm">
          <el-tag size="small" :type="{ recomendado: 'success', no_recomendado: 'danger' }[m.valor] || 'info'">{{ m.texto }}</el-tag>
          <span class="text-xs text-gray-500 ml-2">{{ m.nombre }} · {{ hora(m.en) }}</span>
          <div class="text-gray-600 dark:text-gray-300 whitespace-pre-line break-words">{{ m.motivo }}</div>
        </li>
      </ul>
    </template>
    <template #footer>
      <el-button :disabled="guardando" data-boton="cancelar" @click="alCerrar(() => (abierto = false))">Cancelar</el-button>
      <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar" @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>
