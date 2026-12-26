<script setup>
import { ref, onBeforeUnmount } from 'vue'
import { ElMessage } from 'element-plus'
import { Camera, Delete, Plus } from '@element-plus/icons-vue'
import { achicarFoto } from '@/utils/achicarFoto'

/**
 * «7. Galería de fotos». Las imágenes viven solo en esta página: van en el
 * PDF del correo y no se guardan. «campos» (nombre y comentario) sí se
 * guardan con el acta; «imagenes» va a la par: { blob, url } o null.
 */
const props = defineProps({
  campos: { type: Array, required: true },
  imagenes: { type: Array, required: true },
  editando: { type: Boolean, default: false },
  max: { type: Number, required: true },
  errores: { type: Object, default: () => ({}) },
  correo: { type: String, default: null }, // al que ya se enviaron
})
const emit = defineEmits(['limpiar'])
const ocupado = ref(-1)
const err = (i, c) => props.errores[`fotos.${i}.${c}`]?.[0]
const soltar = (x) => x && URL.revokeObjectURL(x.url)
function crear() {
  props.campos.push({ nombre: '', comentario: '' })
  props.imagenes.push(null)
}
function quitar(i) {
  soltar(props.imagenes[i])
  props.campos.splice(i, 1)
  props.imagenes.splice(i, 1)
  emit('limpiar')
}
async function elegir(i, e) {
  const archivo = e.target.files?.[0]
  e.target.value = '' // para poder elegir la misma otra vez
  if (!archivo) return
  ocupado.value = i
  try {
    const blob = await achicarFoto(archivo)
    soltar(props.imagenes[i])
    props.imagenes[i] = { blob, url: URL.createObjectURL(blob) }
    emit('limpiar')
  } catch (x) {
    ElMessage.error(x.message)
  } finally {
    ocupado.value = -1
  }
}
onBeforeUnmount(() => props.imagenes.forEach(soltar))
const CASILLA = 'w-full rounded border bg-white dark:bg-gray-900 px-2 py-1 text-xs uppercase'
</script>

<template>
  <section data-seccion="fotos">
    <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 font-semibold text-sm text-white bg-[#00b050]">
      7. GALERÍA DE FOTOS
      <el-button v-if="editando" size="small" :icon="Plus" :disabled="campos.length >= max || ocupado >= 0" data-boton="crear-foto" @click="crear">Crear campo para foto ({{ campos.length }} de {{ max }})</el-button>
    </div>
    <p v-if="editando" class="text-xs text-amber-700 dark:text-amber-400 my-2">Las fotos no se guardan en el sistema: solo van en el correo. Súbelas y pulsa «Enviar» sin cerrar esta página.</p>
    <p v-else-if="campos.length && correo" class="text-xs text-gray-500 my-2" data-fotos-enviadas>Las fotos se enviaron a {{ correo }}.</p>
    <p v-if="errores.fotos" class="text-red-500 text-xs mb-1" data-error>{{ errores.fotos[0] }}</p>
    <p v-if="!campos.length" class="text-xs text-gray-400 my-2">Sin fotos</p>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 mt-2">
      <div v-for="(x, i) in campos" :key="i" class="rounded-lg border border-gray-200 dark:border-gray-700 p-2 text-xs space-y-1.5" :data-foto="i + 1">
        <template v-if="editando">
          <label class="flex items-center justify-center h-36 rounded cursor-pointer overflow-hidden bg-gray-50 dark:bg-gray-800 border border-dashed" :class="err(i, 'imagen') ? 'border-red-500' : 'border-gray-300 dark:border-gray-600'">
            <img v-if="imagenes[i]" :src="imagenes[i].url" class="h-full w-full object-contain" :alt="x.nombre || `Foto ${i + 1}`" />
            <span v-else class="text-gray-500 flex flex-col items-center gap-1"><el-icon :size="22"><Camera /></el-icon>{{ ocupado === i ? 'Preparando…' : 'SUBIR FOTO' }}</span>
            <input type="file" accept="image/*" class="hidden" :disabled="ocupado >= 0" data-campo="imagen" @change="(e) => elegir(i, e)" />
          </label>
          <div v-if="err(i, 'imagen')" class="text-red-500" data-error>{{ err(i, 'imagen') }}</div>
          <input v-model="x.nombre" maxlength="80" placeholder="Nombre: CABINA" :class="[CASILLA, err(i, 'nombre') ? 'border-red-500' : 'border-gray-300 dark:border-gray-600']" data-campo="nombre" />
          <div v-if="err(i, 'nombre')" class="text-red-500" data-error>{{ err(i, 'nombre') }}</div>
          <input v-model="x.comentario" maxlength="200" placeholder="EN BUEN ESTADO" :class="[CASILLA, 'border-gray-300 dark:border-gray-600']" data-campo="comentario" />
          <el-button size="small" type="danger" plain :icon="Delete" :disabled="ocupado >= 0" data-boton="eliminar-foto" @click="quitar(i)">Eliminar</el-button>
        </template>
        <template v-else><b>{{ i + 1 }}. {{ x.nombre }}</b><div>{{ x.comentario }}</div></template>
      </div>
    </div>
  </section>
</template>
