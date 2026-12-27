<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Check, RefreshLeft } from '@element-plus/icons-vue'
import { importarGastos } from '@/api/presupuestos'
import TablaGastos from '@/components/presupuesto/TablaGastos.vue'
import { numeroS10, nombreProyecto, errorPresupuesto } from '@/utils/presupuesto'

/**
 * «Subir gastos generales desde Excel»: el sistema revisa la hoja sin guardar,
 * muestra las filas con sus avisos y errores, y recién con «Guardar» reemplaza
 * los que había. Emite `guardado` con los gastos y el resumen nuevos.
 */
const props = defineProps({
  proyecto: { type: Object, default: null },
  resumen: { type: Object, default: null }, // el resumen guardado
  simbolo: { type: String, default: 'S/' },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const archivo = ref(null)
const revision = ref(null)
const revisando = ref(false)
const guardando = ref(false)
const errorArchivo = ref('')
const subida = ref(null)
const utilidad = ref('')
const otros = ref('')

const avisos = computed(() => (revision.value?.filas || []).filter((f) => f.avisos.length).length)
const totalDistinto = computed(() => revision.value?.total_excel != null && Math.abs(Number(revision.value.total_excel) - Number(revision.value.total)) >= 0.05)
const sinCeros = (v) => (v === null || v === undefined || v === '' ? '' : String(Number(v)))

async function revisar(elegido) {
  archivo.value = elegido.raw
  errorArchivo.value = ''
  revisando.value = true
  try {
    revision.value = await importarGastos(props.proyecto.id, archivo.value)
    utilidad.value = sinCeros(revision.value.utilidad_porcentaje ?? props.resumen?.utilidad_porcentaje)
    otros.value = sinCeros(revision.value.otros_costos ?? props.resumen?.otros_costos ?? 0)
  } catch (e) {
    errorArchivo.value = errorPresupuesto(e, 'No se pudo revisar el archivo.')
  } finally {
    revisando.value = false
    subida.value?.clearFiles()
  }
}

async function guardar() {
  if (String(utilidad.value).trim() === '') return ElMessage.warning('Escribe el porcentaje de utilidad (puede ser 0).')
  guardando.value = true
  try {
    const r = await importarGastos(props.proyecto.id, archivo.value, { utilidad_porcentaje: utilidad.value, otros_costos: otros.value })
    ElMessage.success('Gastos generales guardados.')
    emit('guardado', r)
    visible.value = false
  } catch (e) {
    if (e?.response?.status === 422 && e.response.data?.filas) revision.value = e.response.data
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo guardar.'), duration: 7000 })
  } finally {
    guardando.value = false
  }
}

function otroArchivo() {
  archivo.value = null
  revision.value = null
  errorArchivo.value = ''
}
</script>

<template>
  <el-dialog v-model="visible" title="Subir gastos generales desde Excel" width="min(1200px, 96vw)" top="4vh" :close-on-click-modal="false" @closed="otroArchivo">
    <p class="text-sm mb-3">Proyecto: <b>{{ nombreProyecto(proyecto) }}</b></p>

    <div v-if="!revision" class="space-y-4">
      <p class="text-sm text-gray-600 dark:text-gray-300">
        El sistema busca la hoja con las columnas <b>Item, Descripción, Unidad, Incidencia, Cantidad, Duración, Unitario y Parcial</b>. Te muestra todo antes de guardar.
      </p>
      <el-upload ref="subida" drag :auto-upload="false" :show-file-list="false" :limit="1" accept=".xlsx,.xls" :disabled="revisando" :on-change="revisar" data-subida-gastos>
        <div v-loading="revisando" element-loading-text="Revisando los gastos generales…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
          <div class="text-xs text-gray-400 mt-1">.xlsx o .xls · máximo 10 MB</div>
        </div>
      </el-upload>
      <el-alert v-if="errorArchivo" :title="errorArchivo" type="error" show-icon :closable="false" data-error-archivo />
    </div>

    <div v-else class="space-y-2" data-revision-gastos>
      <el-alert v-if="revision.con_errores" type="error" show-icon :closable="false" data-alerta="errores" :title="`Hay ${revision.con_errores} fila(s) con errores (en rojo). Corrígelas en tu Excel y vuelve a subirlo. No se guardó nada.`" />
      <el-alert v-else type="success" show-icon :closable="false" data-alerta="ok" :title="`${revision.filas.length} filas listas para guardar. Total de gastos generales: ${simbolo} ${numeroS10(revision.total)}.`" />
      <el-alert v-if="totalDistinto" type="warning" show-icon :closable="false" data-alerta="total" :title="`En tu Excel el total es ${simbolo} ${numeroS10(revision.total_excel)}, pero la suma de las filas da ${simbolo} ${numeroS10(revision.total)}.`" />
      <el-alert v-if="avisos" type="warning" show-icon :closable="false" data-alerta="avisos" :title="`${avisos} fila(s) con avisos (en naranja). Revísalas; se pueden guardar así.`" />
      <el-alert v-if="revision.total_actual !== null && !revision.con_errores" type="info" show-icon :closable="false" :title="`Reemplazará los gastos generales guardados (${simbolo} ${numeroS10(revision.total_actual)}).`" />
      <TablaGastos :filas="revision.filas" :simbolo="simbolo" alto="48vh" />
      <div v-if="!revision.con_errores" class="flex flex-wrap items-end gap-4 text-sm pt-1">
        <label>
          <span class="block mb-1">Utilidad (% del costo directo)</span>
          <el-input v-model="utilidad" inputmode="decimal" class="!w-44" data-campo="utilidad"><template #append>%</template></el-input>
        </label>
        <label>
          <span class="block mb-1">Otros costos {{ simbolo }}</span>
          <el-input v-model="otros" inputmode="decimal" class="!w-44" data-campo="otros" />
        </label>
      </div>
    </div>

    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <template v-if="revision">
        <el-button :icon="RefreshLeft" @click="otroArchivo">Subir otro archivo</el-button>
        <el-button type="primary" :icon="Check" :disabled="!!revision.con_errores" :loading="guardando" data-boton="guardar-gastos" @click="guardar">Guardar gastos generales</el-button>
      </template>
    </template>
  </el-dialog>
</template>
