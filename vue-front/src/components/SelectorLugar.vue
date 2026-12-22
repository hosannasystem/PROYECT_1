<script setup>
import { ref, watch, onMounted } from 'vue'
import { listarDepartamentos, listarProvincias, listarDistritos } from '@/api/ubigeo'

/**
 * Lugar en tres pasos: departamento → provincia → distrito (ubigeo INEI).
 * v-model = id del distrito (6 dígitos). «lugar» = lo que ya tenía
 * ({ departamento_id, provincia_id, distrito_id }) para mostrarlo al abrir.
 * quien: 'staff' | 'empleado' (de qué ruta se leen las listas).
 */
const props = defineProps({
  modelValue: { type: String, default: null },
  lugar: { type: Object, default: null },
  quien: { type: String, default: 'empleado' },
  disabled: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

// Las listas se guardan para no pedirlas otra vez (las comparten todos los selectores).
const cache = (globalThis.__ubigeoCache ??= { departamentos: null, provincias: {}, distritos: {} })

const departamentos = ref([])
const provincias = ref([])
const distritos = ref([])
const dep = ref(null)
const prov = ref(null)

async function cargarDepartamentos() {
  cache.departamentos ??= (await listarDepartamentos(props.quien)).data
  departamentos.value = cache.departamentos
}
async function cargarProvincias(id) {
  provincias.value = []
  if (!id) return
  cache.provincias[id] ??= (await listarProvincias(id, props.quien)).data
  provincias.value = cache.provincias[id]
}
async function cargarDistritos(id) {
  distritos.value = []
  if (!id) return
  cache.distritos[id] ??= (await listarDistritos(id, props.quien)).data
  distritos.value = cache.distritos[id]
}

async function iniciar() {
  await cargarDepartamentos()
  const id = props.modelValue
  dep.value = props.lugar?.departamento_id ?? (id ? id.slice(0, 2) : null)
  prov.value = props.lugar?.provincia_id ?? (id ? id.slice(0, 4) : null)
  await cargarProvincias(dep.value)
  await cargarDistritos(prov.value)
}
onMounted(iniciar)

async function cambiarDep(v) {
  prov.value = null
  emit('update:modelValue', null)
  distritos.value = []
  await cargarProvincias(v)
}
async function cambiarProv(v) {
  emit('update:modelValue', null)
  await cargarDistritos(v)
}
// Si desde fuera cambian el distrito (por ejemplo, al recargar la ficha), se vuelve a armar.
watch(() => props.modelValue, (v) => {
  if (v && prov.value !== v.slice(0, 4)) iniciar()
})
</script>

<template>
  <div class="grid grid-cols-3 gap-2" data-selector-lugar>
    <el-select v-model="dep" filterable clearable placeholder="Departamento" :disabled="disabled" data-lugar="departamento" @change="cambiarDep">
      <el-option v-for="d in departamentos" :key="d.id" :value="d.id" :label="d.nombre" />
    </el-select>
    <el-select v-model="prov" filterable clearable placeholder="Provincia" :disabled="disabled || !dep" data-lugar="provincia" @change="cambiarProv">
      <el-option v-for="p in provincias" :key="p.id" :value="p.id" :label="p.nombre" />
    </el-select>
    <el-select :model-value="modelValue" filterable clearable placeholder="Distrito" :disabled="disabled || !prov" data-lugar="distrito" @update:model-value="(v) => emit('update:modelValue', v || null)">
      <el-option v-for="d in distritos" :key="d.id" :value="d.id" :label="d.nombre" />
    </el-select>
  </div>
</template>
