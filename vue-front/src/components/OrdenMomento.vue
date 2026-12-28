<script setup>
import { ref } from 'vue'
import { ElMessage } from 'element-plus'
import { Edit } from '@element-plus/icons-vue'
import { cambiarOrdenMomento } from '@/api/requerimientos'
import { fechaHora } from '@/utils/requerimiento'

/**
 * «Generar orden»: antes o después de recibir el material en almacén, en un
 * requerimiento. Logística lo cambia con un motivo, mientras no haya orden ni
 * envío a almacén; abajo queda quién lo cambió. Emite `cambiado` con el
 * requerimiento al día.
 */
const props = defineProps({ req: { type: Object, required: true } })
const emit = defineEmits(['cambiado'])

const abierto = ref(false)
const guardando = ref(false)
const nuevo = ref('')
const motivo = ref('')
const error = ref('')

function abrir() {
  nuevo.value = props.req.orden_momento
  motivo.value = ''
  error.value = ''
  abierto.value = true
}

async function guardar() {
  if (!motivo.value.trim()) {
    error.value = 'Escribe por qué lo cambias.'
    return
  }
  guardando.value = true
  error.value = ''
  try {
    const r = await cambiarOrdenMomento(props.req.id, nuevo.value, motivo.value.trim())
    abierto.value = false
    ElMessage.success(r.message)
    emit('cambiado', r.data)
  } catch (e) {
    const errs = e?.response?.data?.errors
    error.value = errs ? Object.values(errs)[0][0] : e?.response?.data?.message || 'No se pudo cambiar.'
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div class="mb-3 text-sm" data-orden-momento>
    <div class="flex flex-wrap items-center gap-2">
      <span class="text-gray-400">Generar orden:</span>
      <el-tag :type="req.orden_momento === 'despues' ? 'warning' : 'primary'" data-orden-momento-texto>{{ req.orden_momento_texto }}</el-tag>
      <el-button v-if="!req.orden_momento_bloqueo" size="small" :icon="Edit" data-cambiar-orden-momento @click="abrir">Cambiar</el-button>
      <span v-else class="text-xs text-gray-500" data-orden-momento-bloqueo>{{ req.orden_momento_bloqueo }}</span>
    </div>
    <div v-for="c in req.orden_cambios" :key="c.id" class="mt-1 text-xs text-gray-500" data-orden-cambio>
      {{ fechaHora(c.created_at).texto }} · {{ c.nombre }} lo cambió a «{{ c.a_texto }}»: {{ c.motivo }}
    </div>

    <el-dialog v-model="abierto" title="¿Cuándo se genera la orden?" width="min(480px, 94vw)" append-to-body>
      <el-radio-group v-model="nuevo" class="!flex !flex-col !items-start">
        <el-radio v-for="m in req.orden_momentos" :key="m.valor" :value="m.valor" :data-momento="m.valor">{{ m.texto }}</el-radio>
      </el-radio-group>
      <p class="mt-2 text-xs text-gray-500">
        «Antes»: la orden se hace con lo pedido y luego se manda el material. «Después»: primero llega el material y la orden se hace con lo que el almacén recibió conforme.
      </p>
      <el-input v-model="motivo" class="mt-3" type="textarea" :rows="2" maxlength="300" show-word-limit placeholder="Motivo del cambio (obligatorio)" data-motivo-momento @input="motivo = motivo.toUpperCase()" />
      <p v-if="error" class="mt-1 text-xs text-red-600" data-error-momento>{{ error }}</p>
      <template #footer>
        <el-button @click="abierto = false">Volver</el-button>
        <el-button type="primary" :loading="guardando" :disabled="nuevo === req.orden_momento" data-guardar-momento @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </div>
</template>
