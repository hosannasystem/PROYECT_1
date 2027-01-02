<script setup>
import { ref, watch } from 'vue'

/** Ventana para marcar el tipo de proveedor: uno o varios rubros. `guardar(ids)` guarda y, si devuelve true, se cierra. */
const abierto = defineModel({ type: Boolean })
const props = defineProps({
  titulo: { type: String, default: 'Tipo de proveedor' },
  nota: { type: String, default: '' },
  rubros: { type: Array, required: true }, // los activos
  elegidos: { type: Array, default: () => [] }, // los que tiene [{ id, nombre }]
  boton: { type: String, default: 'Guardar' },
  guardar: { type: Function, required: true },
})
const ids = ref([])
const guardando = ref(false)
const lista = ref([])
watch(abierto, (si) => {
  if (!si) return
  ids.value = props.elegidos.map((r) => r.id)
  // Uno inactivo que ya tenía sigue a la vista.
  lista.value = [...props.rubros, ...props.elegidos.filter((e) => !props.rubros.some((r) => r.id === e.id))]
})
async function aceptar() {
  guardando.value = true
  try {
    if (await props.guardar(ids.value)) abierto.value = false
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="abierto" :title="titulo" width="min(460px, 94vw)" append-to-body>
    <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">{{ nota || 'Marca uno o varios: por ejemplo, un proveedor puede vender ferretería y también dar alimentación.' }}</p>
    <el-checkbox-group v-model="ids" class="flex flex-col items-start" data-rubros>
      <el-checkbox v-for="r in lista" :key="r.id" :value="r.id" :data-rubro="r.nombre">{{ r.nombre }}</el-checkbox>
    </el-checkbox-group>
    <template #footer>
      <el-button @click="abierto = false">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" :disabled="!ids.length" data-guardar-rubros @click="aceptar">{{ boton }}</el-button>
    </template>
  </el-dialog>
</template>
