<script setup>
import { ElMessage } from 'element-plus'
import { configurarIngresos } from '@/api/clientes'

/** Quién registra clientes, ingresos, préstamos y cobros: lo elige el gerente; los demás solo lo leen. */
defineProps({ quien: { type: String, required: true }, por: { type: String, default: null } })
const emit = defineEmits(['cambio'])

const OPCIONES = {
  gerente: 'A. Solo el gerente',
  gerente_tesorero: 'B. El gerente y el tesorero',
  tesorero: 'C. Solo el tesorero',
  todos: 'D. El gerente, el administrador corporativo y el tesorero',
  gerente_administrador: 'E. El gerente y el administrador corporativo',
  administrador: 'F. Solo el administrador corporativo',
}
async function configurar(por) {
  try {
    ElMessage.success((await configurarIngresos(por)).message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  }
  emit('cambio')
}
</script>

<template>
  <div v-if="por" class="flex flex-wrap items-center gap-2 text-sm" data-quien-ingresos>
    <span class="text-gray-600 dark:text-gray-300">Registrar clientes, prestamistas, ingresos y préstamos lo realiza:</span>
    <el-select v-if="quien === 'staff'" :model-value="por" size="small" class="!w-[26rem] max-w-full" aria-label="Quién registra clientes, prestamistas, ingresos y préstamos" data-configurar-ingresos @change="configurar">
      <el-option v-for="(t, k) in OPCIONES" :key="k" :value="k" :label="t" />
    </el-select>
    <b v-else>{{ OPCIONES[por].slice(3) }}</b>
  </div>
</template>
