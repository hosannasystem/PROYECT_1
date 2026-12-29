<script setup>
import { ref, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Delete, Plus } from '@element-plus/icons-vue'
import { correosReporte, guardarCorreosReporte } from '@/api/reportesDiarios'

/** El gerente registra a qué correos llega el PDF del reporte diario de la obra. */
const props = defineProps({ proyectoId: { type: Number, required: true }, obra: { type: String, default: '' } })
const abierto = defineModel({ type: Boolean, default: false })
const lista = ref([])
const datos = ref(null)
const cargando = ref(false)
const errores = ref({})

function poner(d) {
  datos.value = d
  lista.value = d.correos.length ? [...d.correos] : ['']
  errores.value = {}
}
watch(abierto, async (si) => {
  if (!si) return
  datos.value = null
  cargando.value = true
  try {
    poner(await correosReporte(props.proyectoId))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los correos.')
    abierto.value = false
  } finally {
    cargando.value = false
  }
})
async function guardar() {
  cargando.value = true
  errores.value = {}
  try {
    poner(await guardarCorreosReporte(props.proyectoId, lista.value))
    ElMessage.success('Correos guardados.')
    abierto.value = false
  } catch (e) {
    const m = e?.response?.data?.errors || {}
    errores.value = Object.fromEntries(Object.entries(m).map(([k, v]) => [k, v[0]]))
    if (!Object.keys(m).some((k) => k.startsWith('correos.'))) ElMessage.error(m.correos?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    cargando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="abierto" title="Correos del reporte diario" width="520px" class="max-w-[95vw]" append-to-body>
    <div v-loading="cargando" class="min-h-24" data-correos-reporte>
      <p class="mb-3 text-sm">Obra: <b>{{ obra }}</b>. Al aprobarse cada reporte, su PDF con las fotos llega a estos correos. Las fotos no se quedan en el sistema.</p>
      <template v-if="datos">
        <el-alert v-if="!datos.envio_listo" class="!mb-3" type="warning" show-icon :closable="false" title="Falta configurar el «Correo de envío» de la empresa: es la cuenta desde la que salen los correos." />
        <el-alert v-if="!datos.correos.length && datos.del_principal.length" class="!mb-3" type="info" show-icon :closable="false" :title="`Si no registras ninguno, se usan los de la obra principal: ${datos.del_principal.join(', ')}.`" />
        <div v-for="(c, i) in lista" :key="i" class="mb-2">
          <div class="flex gap-2">
            <el-input v-model="lista[i]" type="email" maxlength="150" placeholder="reportes@gmail.com" :data-correo="i + 1" @keyup.enter="guardar" />
            <el-button :icon="Delete" type="danger" plain :aria-label="`Quitar correo ${i + 1}`" :data-quitar-correo="i + 1" @click="lista.splice(i, 1)" />
          </div>
          <p v-if="errores[`correos.${i}`]" class="mt-1 text-xs text-red-600" data-error-correo>{{ errores[`correos.${i}`] }}</p>
        </div>
        <el-button v-if="lista.length < datos.max" :icon="Plus" size="small" data-boton="otro-correo" @click="lista.push('')">Agregar correo ({{ lista.length }} de {{ datos.max }})</el-button>
      </template>
    </div>
    <template #footer>
      <el-button @click="abierto = false">Cerrar</el-button>
      <el-button type="primary" :loading="cargando" :disabled="!datos" data-boton="guardar-correos" @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>
