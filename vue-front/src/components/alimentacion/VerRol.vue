<script setup>
import { ref, computed } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { decidirRol } from '@/api/pedidosAlimentacion'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { ESTADO_ROL } from '@/utils/rolComidas'
import CuadroRol from './CuadroRol.vue'

/** El rol de alimentación de un pedido: lo ven todos; quien aprueba lo aprueba o lo observa. */
const props = defineProps({ pedido: { type: Object, default: null }, quien: { type: String, required: true } }) // quien: 'empleado' | 'staff'
const emit = defineEmits(['decidido'])
const visible = defineModel({ type: Boolean, required: true })

const rol = computed(() => props.pedido?.rol)
const ocupado = ref(false)
async function decidir(motivo) {
  ocupado.value = true
  try {
    ElMessage.success((await decidirRol(props.quien, props.pedido.id, rol.value.enviado_en, motivo)).message)
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
    // Si cambió mientras lo veía, hay que mirarlo de nuevo.
    if (e?.response?.status !== 409) return
  } finally {
    ocupado.value = false
  }
  visible.value = false
  emit('decidido')
}
async function observar() {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt('¿Qué debe corregir el proveedor? Él lo verá en su portal.', 'Observar rol', {
      confirmButtonText: 'Observar', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => ((v || '').trim().length < 3 ? 'Escribe qué debe corregir.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value.trim()
  } catch { return }
  await decidir(motivo)
}
</script>

<template>
  <el-dialog v-model="visible" :title="pedido ? `Rol de alimentación · pedido ${pedido.numero}` : ''" width="min(860px, 96vw)" top="5vh">
    <template v-if="pedido">
      <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
        <el-tag size="small" :type="ESTADO_ROL[rol.estado][2]" data-estado-rol>{{ ESTADO_ROL[rol.estado][0] }}</el-tag>
        <span><b>{{ pedido.proveedor }}</b></span><span>{{ pedido.proyecto }} — {{ pedido.proyecto_nombre }}</span><span>{{ fechaCorta(pedido.desde) }} al {{ fechaCorta(pedido.hasta) }}</span>
      </div>
      <el-alert v-if="rol.estado === 'observado'" class="mb-3" type="error" show-icon :closable="false" :title="`${rol.motivo} — ${rol.revisado_nombre}, ${fechaHora(rol.revisado_en).texto}`" data-motivo />
      <p v-if="rol.estado === 'por_llenar'" class="text-sm text-gray-500">El proveedor todavía no envía su rol de alimentación. Lo escribe en su portal, en «Pedidos de alimentación».</p>
      <CuadroRol v-else :platos="rol.platos" :dias="pedido.dias" :pedido="pedido" />
      <p class="mt-3 text-xs text-gray-500">
        <span v-if="rol.estado === 'aprobado'">Aprobado por {{ rol.revisado_nombre }}, {{ fechaHora(rol.revisado_en).texto }}.</span>
        <span v-else-if="rol.aprueban.length">Lo aprueba: {{ rol.aprueban.join(', ') }}.</span>
        <span v-else class="text-amber-600">Nadie puede aprobarlo: el gerente debe revisar quién aprueba el rol en «Quién aprueba → Responsables de alimentación».</span>
      </p>
    </template>
    <template #footer>
      <el-button @click="visible = false">Cerrar</el-button>
      <template v-if="rol?.decide">
        <el-button type="danger" plain :disabled="ocupado" data-observar @click="observar">Observar</el-button>
        <el-button v-if="rol.estado === 'enviado'" type="success" :loading="ocupado" data-aprobar @click="decidir(null)">Aprobar rol</el-button>
      </template>
    </template>
  </el-dialog>
</template>
