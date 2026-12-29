<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Check, RefreshLeft } from '@element-plus/icons-vue'
import { importarCronograma } from '@/api/cronogramas'
import { numeroS10, nombreProyecto, simboloMoneda } from '@/utils/presupuesto'
import { DIAS, fechaCorta } from '@/utils/cronograma'

/** «Subir cronograma»: se marcan los días de trabajo, se elige el Excel, el sistema lo compara con el presupuesto y recién entonces se guarda. */
const props = defineProps({
  proyecto: { type: Object, default: null },
  moneda: { type: String, default: 'PEN' },
  dias: { type: Array, default: () => [1, 2, 3, 4, 5] },
  reemplaza: { type: Boolean, default: false },
  reprograma: { type: Boolean, default: false }, // ya hay uno conforme: pide el motivo
  motivo: { type: String, default: '' }, // el del borrador que se reemplaza
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const marcados = ref([])
const porque = ref('')
const archivo = ref(null)
const revision = ref(null)
const revisando = ref(false)
const guardando = ref(false)
const error = ref('')
const subida = ref(null)
const soloRevisar = ref(false)

watch(visible, (abierta) => {
  if (!abierta) return
  marcados.value = [...props.dias]
  porque.value = props.motivo
})
/** Lo que falta antes de elegir el Excel. */
const falta = computed(() => (props.reprograma && !porque.value.trim() ? 'Primero escribe el motivo' : !marcados.value.length ? 'Primero marca los días de trabajo' : ''))
const conObservacion = (f) => f.errores.length || f.avisos.length
const observadas = computed(() => revision.value?.filas.filter(conObservacion) || [])
const filas = computed(() => (soloRevisar.value ? observadas.value : revision.value?.filas || []))
const repartido = (f, i) => f.programado?.[i]?.monto

const mensaje = (e, porDefecto) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || porDefecto

async function revisar(elegido) {
  archivo.value = elegido.raw
  error.value = ''
  revision.value = null
  revisando.value = true
  try {
    revision.value = await importarCronograma(props.proyecto.id, archivo.value, marcados.value)
    soloRevisar.value = observadas.value.length > 0
  } catch (e) {
    error.value = mensaje(e, 'No se pudo revisar el archivo.')
  } finally {
    revisando.value = false
    subida.value?.clearFiles()
  }
}
async function guardar() {
  guardando.value = true
  try {
    emit('guardado', await importarCronograma(props.proyecto.id, archivo.value, marcados.value, true, props.reprograma ? porque.value.trim() : ''))
    ElMessage.success((props.reprograma ? 'Modificatoria guardada' : 'Cronograma guardado') + '. Falta la conformidad del residente.')
    visible.value = false
  } catch (e) {
    if (e?.response?.data?.filas) revision.value = e.response.data
    ElMessage.error(mensaje(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
function otro() {
  archivo.value = revision.value = null
  error.value = ''
}
</script>

<template>
  <el-dialog v-model="visible" :title="reprograma ? 'Modificar el cronograma desde Excel' : 'Subir cronograma desde Excel'" width="min(1250px, 96vw)" top="4vh" :close-on-click-modal="false" data-importar-cronograma @closed="otro">
    <p class="mb-3 text-sm">Obra: <b>{{ nombreProyecto(proyecto) }}</b></p>
    <div v-if="!revision" class="space-y-4">
      <div v-if="reprograma" data-motivo>
        <div class="mb-1 text-sm font-semibold">¿Por qué se modifica?</div>
        <el-input v-model="porque" type="textarea" :rows="2" maxlength="500" show-word-limit placeholder="Por ejemplo: paralización por lluvias del 10/12 al 14/12" />
        <p class="mt-1 text-xs text-gray-500">El Excel debe traer toda la obra, también las semanas que ya pasaron. El cronograma actual sigue valiendo hasta que el residente dé su conformidad al nuevo.</p>
      </div>
      <div>
        <div class="mb-1 text-sm font-semibold">1. Días que se trabaja en la obra</div>
        <el-checkbox-group v-model="marcados" data-dias>
          <el-checkbox v-for="d in DIAS" :key="d.valor" :value="d.valor">{{ d.texto }}</el-checkbox>
        </el-checkbox-group>
      </div>
      <div>
        <div class="mb-1 text-sm font-semibold">2. Archivo de Excel</div>
        <p class="text-sm text-gray-600 dark:text-gray-300">
          Debe tener los títulos <b>ITEM</b>, <b>DESCRIPCION</b>, <b>METRADO</b> y <b>PARCIAL</b>, y después una columna por semana o por mes, con sus fechas
          (por ejemplo <b>27/11 - 03/12</b>) y los montos de cada partida. El sistema lo compara con el presupuesto antes de guardar.
          Si no tienes el archivo, usa «Descargar modelo de Excel».
        </p>
      </div>
      <el-upload ref="subida" drag :auto-upload="false" :show-file-list="false" accept=".xlsx,.xls" :disabled="revisando || !!falta" :on-change="revisar" data-subida>
        <div v-loading="revisando" element-loading-text="Revisando el archivo…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div class="el-upload__text"><template v-if="!falta">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></template><template v-else>{{ falta }}</template></div>
          <div class="mt-1 text-xs text-gray-400">.xlsx o .xls · máximo 10 MB</div>
        </div>
      </el-upload>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-archivo />
    </div>

    <div v-else class="space-y-2" data-revision>
      <el-alert v-if="revision.con_errores" type="error" show-icon :closable="false" title="Hay errores: corrígelos en tu Excel y vuelve a subirlo. No se guardó nada." data-alerta="errores">
        <ul v-if="revision.errores.length" class="list-disc pl-4"><li v-for="e in revision.errores" :key="e">{{ e }}</li></ul>
      </el-alert>
      <el-alert v-else type="success" show-icon :closable="false" :title="`Las ${revision.filas.length} partidas están bien. Total programado: ${simboloMoneda(moneda)} ${numeroS10(revision.total)}.`" data-alerta="ok" />
      <el-alert v-if="revision.avisos.length" type="warning" show-icon :closable="false" title="Revisa esto. Puedes guardar igual, si está bien así:" data-alerta="avisos">
        <ul class="list-disc pl-4"><li v-for="a in revision.avisos" :key="a">{{ a }}</li></ul>
      </el-alert>
      <el-alert v-if="reemplaza" type="info" show-icon :closable="false" title="Al guardar, reemplaza al borrador que ya estaba." />
      <div class="flex flex-wrap items-center gap-4 text-sm">
        <span class="text-gray-500">Archivo: <b>{{ archivo?.name }}</b> · hoja <b>{{ revision.hoja }}</b> · {{ revision.periodos.length }} periodos</span>
        <el-switch v-if="observadas.length" v-model="soloRevisar" :active-text="`Ver solo las ${observadas.length} con observación`" />
      </div>
      <el-table :data="filas" border size="small" height="48vh" :row-class-name="({ row }) => (row.errores.length ? 'fila-con-error' : '')" data-tabla-revision>
        <el-table-column label="Fila" prop="fila" width="60" align="center" fixed />
        <el-table-column label="Ítem" width="105" fixed><template #default="{ row }">{{ row.item_presupuesto || row.item }}</template></el-table-column>
        <el-table-column label="Descripción" min-width="320" fixed>
          <template #default="{ row }">
            {{ row.descripcion_presupuesto || row.descripcion }}
            <div v-for="m in row.errores" :key="m" class="text-xs text-red-600 dark:text-red-400" data-error-fila>{{ m }}</div>
            <div v-for="m in row.avisos" :key="m" class="text-xs text-amber-600 dark:text-amber-400" data-aviso-fila>{{ m }}</div>
          </template>
        </el-table-column>
        <el-table-column v-for="(p, i) in revision.periodos" :key="i" :label="`${fechaCorta(p.desde, false)} - ${fechaCorta(p.hasta, false)}`" width="115" align="right"><template #default="{ row }">{{ numeroS10(repartido(row, i)) }}</template></el-table-column>
      </el-table>
    </div>

    <template #footer>
      <el-button v-if="revision" :icon="RefreshLeft" data-boton="otro-archivo" @click="otro">Elegir otro archivo</el-button>
      <el-button @click="visible = false">Cerrar</el-button>
      <el-button v-if="revision" type="success" :icon="Check" :disabled="!!revision.con_errores" :loading="guardando" data-boton="guardar-cronograma" @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
:deep(.fila-con-error td) {
  background: rgb(254 226 226 / 0.6) !important;
}
:global(.dark) :deep(.fila-con-error td) {
  background: rgb(127 29 29 / 0.35) !important;
}
</style>
