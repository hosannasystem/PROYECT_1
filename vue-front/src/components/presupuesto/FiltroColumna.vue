<script setup>
import { ref, computed } from 'vue'
import { Filter } from '@element-plus/icons-vue'
import { coincideTexto } from '@/utils/texto'

/**
 * Título de una columna con su filtro, como el de Excel. Con `numero`, desde y
 * hasta; si no, los valores con casillas y buscador.
 * modelValue: null (sin filtro) | string[] | { desde, hasta }.
 */
const props = defineProps({
  titulo: { type: String, required: true },
  clave: { type: String, required: true },
  numero: { type: Boolean, default: false },
  modelValue: { type: [Array, Object], default: null },
  opciones: { type: Function, default: () => [] }, // se pide solo al abrir: [{ valor, texto }]
})
const emit = defineEmits(['update:modelValue'])
const MOSTRAR = 200
const abierto = ref(false)
const buscar = ref('')
const lista = ref([])
const marcados = ref([])
const desde = ref('')
const hasta = ref('')
const encontrados = computed(() => lista.value.filter((o) => coincideTexto(o.texto, buscar.value)))
const visibles = computed(() => encontrados.value.slice(0, MOSTRAR))
const todos = computed(() => encontrados.value.length > 0 && encontrados.value.every((o) => marcados.value.includes(o.valor)))

function alAbrir() {
  buscar.value = ''
  desde.value = props.modelValue?.desde ?? ''
  hasta.value = props.modelValue?.hasta ?? ''
  if (props.numero) return
  lista.value = props.opciones()
  marcados.value = props.modelValue ? [...props.modelValue] : []
}
function marcarTodos(si) {
  const estos = new Set(encontrados.value.map((o) => o.valor))
  const resto = marcados.value.filter((v) => !estos.has(v))
  marcados.value = si ? [...resto, ...estos] : resto
}
const limite = (v) => (String(v ?? '').trim() === '' || Number.isNaN(Number(v)) ? null : Number(v))
function aplicar() {
  if (props.numero) {
    const [d, h] = [limite(desde.value), limite(hasta.value)]
    emit('update:modelValue', d === null && h === null ? null : { desde: d, hasta: h })
  } else {
    emit('update:modelValue', marcados.value.length ? [...marcados.value] : null)
  }
  abierto.value = false
}
function quitar() {
  emit('update:modelValue', null)
  abierto.value = false
}
</script>

<template>
  <span class="inline-flex items-center gap-1 whitespace-normal">
    <span>{{ titulo }}</span>
    <el-popover v-model:visible="abierto" trigger="click" placement="bottom" :width="numero ? 220 : 300" @before-enter="alAbrir">
      <template #reference>
        <button type="button" class="inline-flex cursor-pointer items-center rounded p-0.5" :class="modelValue ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-indigo-600'" :title="`Filtrar por ${titulo}`" :aria-label="`Filtrar por ${titulo}`" :data-filtro="clave">
          <el-icon><Filter /></el-icon>
        </button>
      </template>
      <div :data-panel-filtro="clave" @keyup.enter="aplicar">
        <div v-if="numero" class="grid grid-cols-2 gap-2">
          <label class="text-xs">Desde<el-input v-model="desde" size="small" inputmode="decimal" /></label>
          <label class="text-xs">Hasta<el-input v-model="hasta" size="small" inputmode="decimal" /></label>
        </div>
        <template v-else>
          <el-input v-model="buscar" size="small" placeholder="Buscar" clearable />
          <el-checkbox class="mt-1" :model-value="todos" @change="marcarTodos">{{ buscar.trim() ? 'Todos los encontrados' : 'Todos' }}</el-checkbox>
          <el-checkbox-group v-model="marcados" class="max-h-56 overflow-y-auto border-t border-gray-200 pt-1 dark:border-gray-700">
            <el-checkbox v-for="o in visibles" :key="o.valor" :value="o.valor" class="!mr-0 !flex !h-auto py-1 [&_.el-checkbox__label]:whitespace-normal">{{ o.texto }}</el-checkbox>
          </el-checkbox-group>
          <p v-if="encontrados.length > visibles.length" class="mt-1 text-xs text-gray-500">Hay {{ encontrados.length }}: escribe arriba para encontrar los demás.</p>
          <p v-if="!encontrados.length" class="mt-1 text-xs text-gray-500">No se encontró nada.</p>
        </template>
        <div class="mt-2 flex justify-end gap-2">
          <el-button size="small" data-filtro-quitar @click="quitar">Quitar</el-button>
          <el-button size="small" type="primary" data-filtro-aplicar @click="aplicar">Filtrar</el-button>
        </div>
      </div>
    </el-popover>
  </span>
</template>
