<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Check, Promotion, RefreshLeft } from '@element-plus/icons-vue'
import { subirExcelRegularizacion } from '@/api/reportesDiarios'
import { numeroS10 } from '@/utils/presupuesto'
import { ESTADOS_REPORTE, fechaConDia } from '@/utils/reporteDiario'

/** Sube el Excel con los días que se regularizan: primero muestra qué cambia en cada día y recién entonces se guarda o se envía. */
const props = defineProps({ proyectoId: { type: Number, required: true }, envia: { type: Boolean, default: false } })
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])
const archivo = ref(null)
const revision = ref(null) // { errores, no_envia, huella, dias }
const revisando = ref(false)
const guardando = ref('') // borrador | enviar
const error = ref('')
const subida = ref(null)

const cambian = computed(() => revision.value?.dias.filter((d) => d.cambios.length) || [])
const mensaje = (e) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo revisar el archivo.'
const n = (v) => (v === null ? 'vacío' : numeroS10(v, 4))

async function revisar(elegido) {
  archivo.value = elegido.raw
  error.value = ''
  revision.value = null
  revisando.value = true
  try {
    revision.value = await subirExcelRegularizacion(props.proyectoId, archivo.value)
  } catch (e) {
    error.value = mensaje(e)
  } finally {
    revisando.value = false
    subida.value?.clearFiles()
  }
}
async function guardar(enviar) {
  guardando.value = enviar ? 'enviar' : 'borrador'
  try {
    await subirExcelRegularizacion(props.proyectoId, archivo.value, { huella: revision.value.huella, enviar })
    ElMessage.success(enviar ? 'Reportes enviados a Control de proyecto.' : 'Borradores guardados.')
    visible.value = false
    emit('guardado')
  } catch (e) {
    if (e?.response?.data?.errores) revision.value = e.response.data
    ElMessage.error(mensaje(e))
  } finally {
    guardando.value = ''
  }
}
function otro() {
  archivo.value = revision.value = null
  error.value = ''
}
</script>

<template>
  <el-dialog v-model="visible" title="Subir Excel de reportes diarios" width="min(900px, 96vw)" top="5vh" :close-on-click-modal="false" data-subir-regularizacion @closed="otro">
    <div v-if="!revision" class="space-y-3">
      <p class="text-sm">Sube el Excel que descargaste, ya lleno. El sistema lo revisa y te muestra qué cambia en cada día antes de guardar.</p>
      <el-upload ref="subida" drag :auto-upload="false" :show-file-list="false" accept=".xlsx,.xls" :disabled="revisando" :on-change="revisar" data-subida>
        <div v-loading="revisando" element-loading-text="Revisando el archivo…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
          <div class="mt-1 text-xs text-gray-400">.xlsx o .xls · máximo 10 MB</div>
        </div>
      </el-upload>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-archivo />
    </div>
    <div v-else class="space-y-3" data-revision-regularizacion>
      <el-alert v-if="revision.errores.length" type="error" show-icon :closable="false" title="Hay errores: corrígelos en tu Excel y vuelve a subirlo. No se guardó nada." data-errores-excel>
        <ul class="list-disc pl-4"><li v-for="e in revision.errores" :key="e">{{ e }}</li></ul>
      </el-alert>
      <el-alert v-else-if="!revision.dias.length" type="info" show-icon :closable="false" title="El Excel no trae ningún cambio: es igual a lo que ya está guardado." data-sin-cambios />
      <template v-else>
        <el-alert type="success" show-icon :closable="false" :title="`Está bien. ${cambian.length === 1 ? 'Cambia 1 día' : `Cambian ${cambian.length} días`}${revision.dias.length > cambian.length ? ` y ${revision.dias.length - cambian.length === 1 ? 'hay 1 borrador más' : `hay ${revision.dias.length - cambian.length} borradores más`} por enviar` : ''}.`" data-excel-ok />
        <el-alert v-if="revision.no_envia.length" type="warning" show-icon :closable="false" title="Puedes guardarlos como borrador, pero todavía no enviarlos:" data-no-envia>
          <ul class="list-disc pl-4"><li v-for="e in revision.no_envia" :key="e">{{ e }}</li></ul>
        </el-alert>
      </template>
      <el-table v-if="revision.dias.length" :data="revision.dias" border size="small" max-height="50vh" row-key="fecha" data-dias-excel>
        <el-table-column label="Día" width="170"><template #default="{ row }">{{ fechaConDia(row.fecha) }}</template></el-table-column>
        <el-table-column label="Hoy está" width="110"><template #default="{ row }"><el-tag v-if="row.estado" size="small" :type="ESTADOS_REPORTE[row.estado].tipo">{{ ESTADOS_REPORTE[row.estado].texto }}</el-tag><span v-else class="text-gray-400">Sin reporte</span></template></el-table-column>
        <el-table-column label="Qué cambia" min-width="360">
          <template #default="{ row }">
            <div v-for="c in row.cambios" :key="c.item">{{ c.item }} {{ c.descripcion }}: <template v-if="c.antes !== null">{{ n(c.antes) }} → </template><b>{{ n(c.ahora) }}</b> {{ c.unidad }}</div>
            <span v-if="!row.cambios.length" class="text-gray-500">Sin cambios</span>
          </template>
        </el-table-column>
        <el-table-column label="Partidas" prop="partidas" width="80" align="right" />
      </el-table>
    </div>
    <template #footer>
      <el-button v-if="revision" :icon="RefreshLeft" data-boton="otro-archivo" @click="otro">Elegir otro archivo</el-button>
      <el-button @click="visible = false">Cerrar</el-button>
      <template v-if="revision?.dias.length && !revision.errores.length">
        <el-button v-if="cambian.length" type="primary" :icon="Check" :loading="guardando === 'borrador'" :disabled="!!guardando" data-boton="guardar-excel" @click="guardar(false)">Guardar borradores</el-button>
        <el-button v-if="envia" type="success" :icon="Promotion" :loading="guardando === 'enviar'" :disabled="!!guardando || !!revision.no_envia.length" data-boton="enviar-excel" @click="guardar(true)">Enviar a revisión ({{ revision.dias.length }})</el-button>
      </template>
    </template>
  </el-dialog>
</template>
