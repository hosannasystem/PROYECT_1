<script setup>
import { ref, reactive, watch, nextTick, onBeforeUnmount } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Camera, Delete } from '@element-plus/icons-vue'
import { fechaHora } from '@/utils/reporteDiario'
import { achicarFoto } from '@/utils/achicarFoto'
import { fotoReporte, subirFoto, titularFoto, quitarFoto } from '@/api/reportesDiarios'

/** Panel fotográfico del día. Cada cambio se guarda al momento, sin tocar lo que se está escribiendo en las otras hojas. */
const props = defineProps({
  quien: { type: String, required: true },
  proyectoId: { type: Number, required: true },
  fecha: { type: String, required: true },
  fotos: { type: Array, required: true }, // [{ id, titulo, enviada }]
  max: { type: Number, required: true },
  cambios: { type: Number, required: true },
  edita: { type: Boolean, default: false },
  correos: { type: String, default: '' }, // a dónde viajaron, si ya se aprobó
  correoEn: { type: String, default: '' },
})
const emit = defineEmits(['cambio']) // el día como quedó
const imagenes = reactive({}) // id => url local, o null si no se pudo cargar
const titulos = reactive({})
const ocupado = ref(false)
let vivo = true
let cola = Promise.resolve() // uno tras otro: cada cambio necesita el número que dejó el anterior
defineExpose({ listo: () => cola }) // para guardar el reporte después de lo que esté en camino

watch(() => props.fotos, (fotos) => {
  for (const f of fotos) {
    if (!(f.id in titulos)) titulos[f.id] = f.titulo || ''
    if (f.enviada || f.id in imagenes) continue
    imagenes[f.id] = ''
    fotoReporte(props.quien, props.proyectoId, props.fecha, f.id)
      .then((b) => { if (vivo) imagenes[f.id] = URL.createObjectURL(b) })
      .catch(() => { imagenes[f.id] = null })
  }
}, { immediate: true })
onBeforeUnmount(() => {
  vivo = false
  Object.values(imagenes).forEach((u) => u && URL.revokeObjectURL(u))
})

function hacer(accion) {
  return (cola = cola.then(() => ejecutar(accion)))
}
async function ejecutar(accion) {
  ocupado.value = true
  try {
    emit('cambio', await accion())
    await nextTick()
    return true
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || e.message || 'No se pudo hacer.')
    return false
  } finally {
    ocupado.value = false
  }
}
function elegir(e) {
  const archivo = e.target.files?.[0]
  e.target.value = '' // para poder elegir la misma otra vez
  if (archivo) hacer(async () => subirFoto(props.proyectoId, props.fecha, await achicarFoto(archivo), props.cambios))
}
async function titular(f) {
  if (titulos[f.id].trim() === (f.titulo || '')) return
  if (!(await hacer(() => titularFoto(props.proyectoId, props.fecha, f.id, titulos[f.id], props.cambios)))) titulos[f.id] = f.titulo || ''
}
async function quitar(f) {
  try {
    await ElMessageBox.confirm('Se elimina esta foto. ¿Continuar?', 'Eliminar', { confirmButtonText: 'Eliminar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  hacer(() => quitarFoto(props.proyectoId, props.fecha, f.id, props.cambios))
}
</script>

<template>
  <div v-loading="ocupado" data-fotos>
    <p v-if="edita" class="mb-2 text-sm text-gray-600 dark:text-gray-300">Hasta {{ max }} fotos por día, cada una con su título. Se guardan solas al subirlas. Al aprobarse el reporte van en el PDF por correo y se borran del sistema.</p>
    <el-alert v-if="fotos.some((f) => f.enviada)" class="!mb-3" type="info" show-icon :closable="false" :title="`Las fotos se enviaron por correo a ${correos} el ${fechaHora(correoEn)}. No se guardan en el sistema: aquí quedan sus títulos.`" data-fotos-enviadas />
    <el-empty v-if="!fotos.length && !edita" description="Este reporte no tiene fotos" />
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="(f, i) in fotos" :key="f.id" class="rounded-lg border border-gray-200 p-2 text-sm dark:border-gray-700" :data-foto="i + 1">
        <div v-if="!f.enviada" class="mb-2 flex h-52 items-center justify-center overflow-hidden rounded bg-gray-50 dark:bg-gray-800">
          <el-image v-if="imagenes[f.id]" :src="imagenes[f.id]" :preview-src-list="[imagenes[f.id]]" preview-teleported fit="contain" class="h-full w-full" :alt="f.titulo || `Foto ${i + 1}`" />
          <span v-else class="text-gray-400">{{ imagenes[f.id] === null ? 'No se pudo cargar la foto' : 'Cargando…' }}</span>
        </div>
        <template v-if="edita">
          <el-input v-model="titulos[f.id]" type="textarea" :rows="2" maxlength="200" :placeholder="`Título de la foto ${i + 1}`" :data-titulo="i + 1" @change="titular(f)" />
          <el-button class="mt-2" size="small" type="danger" plain :icon="Delete" :data-quitar-foto="i + 1" @click="quitar(f)">Eliminar</el-button>
        </template>
        <div v-else><b>Figura {{ i + 1 }}:</b> {{ f.titulo || 'sin título' }}</div>
      </div>
      <label v-if="edita && fotos.length < max" class="flex h-52 cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-gray-300 bg-gray-50 text-gray-500 dark:border-gray-600 dark:bg-gray-800">
        <el-icon :size="26"><Camera /></el-icon>Subir foto ({{ fotos.length }} de {{ max }})
        <input type="file" accept="image/*" class="hidden" :disabled="ocupado" data-subir-foto @change="elegir" />
      </label>
    </div>
  </div>
</template>
