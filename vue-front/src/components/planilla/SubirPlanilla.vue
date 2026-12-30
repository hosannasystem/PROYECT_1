<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Check, RefreshLeft } from '@element-plus/icons-vue'
import { importarPlanilla } from '@/api/planillas'
import BotonModelo from './BotonModelo.vue'
import { numeroS10 } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { mesTexto } from '@/utils/horasObra'
import { nombreQuincena, textoCategoria } from '@/utils/planilla'

/** «Subir planilla», la quincenal o la mensual: se elige el Excel, el sistema lo revisa y recién entonces se guarda. */
const props = defineProps({ proyecto: { type: Object, default: null }, mensual: { type: Boolean, default: false } })
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado']) // (lo de verPlanillas o verPlanillasMensuales, primer día de la quincena o del mes)

const archivo = ref(null)
const revision = ref(null)
const revisando = ref(false)
const guardando = ref(false)
const error = ref('')
const subida = ref(null)
const soloRevisar = ref(false)
watch(visible, (abierta) => abierta && otro())

/** «1.ª quincena de diciembre 2026» o «diciembre 2026». */
const periodo = computed(() => (!revision.value?.desde ? '' : props.mensual ? mesTexto(revision.value.desde.slice(0, 7)) : nombreQuincena(revision.value.desde)))
const observadas = computed(() => revision.value?.filas.filter((f) => f.errores.length || f.avisos.length) || [])
const sinRegistrar = computed(() => revision.value?.filas.filter((f) => !f.registrado && !f.errores.length).length || 0)
const filas = computed(() => (soloRevisar.value ? observadas.value : revision.value?.filas || []))
const mensaje = (e, porDefecto) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || porDefecto

async function revisar(elegido) {
  archivo.value = elegido.raw
  error.value = ''
  revisando.value = true
  try {
    revision.value = await importarPlanilla(props.proyecto.id, archivo.value, false, props.mensual)
    soloRevisar.value = revision.value.filas.some((f) => f.errores.length)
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
    emit('guardado', await importarPlanilla(props.proyecto.id, archivo.value, true, props.mensual), revision.value.desde)
    ElMessage.success('Planilla guardada.')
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
  <el-dialog v-model="visible" :title="mensual ? 'Subir planilla mensual' : 'Subir planilla quincenal'" width="min(1000px, 96vw)" top="4vh" :close-on-click-modal="false" data-subir-planilla>
    <p class="mb-3 text-sm">Obra: <b>{{ proyecto?.codigo }} — {{ proyecto?.nombre }}</b></p>
    <div v-if="!revision" class="space-y-4">
      <p v-if="mensual" class="text-sm text-gray-600 dark:text-gray-300">
        Tu Excel debe tener arriba <b>AÑO</b> y <b>MES</b>, y las columnas <b>DNI</b>, <b>APELLIDOS Y NOMBRES</b>, <b>CARGO</b>, <b>F.INGRESO</b> y <b>SUELDO MENSUAL</b>.
        El monto debe ser todo el costo de la persona para la empresa: sueldo, EsSalud, gratificación, CTS y seguros. El sistema lo revisa antes de guardar.
      </p>
      <p v-else class="text-sm text-gray-600 dark:text-gray-300">
        Tu Excel debe tener arriba el periodo, con las fechas <b>DESDE</b> y <b>HASTA</b> (del 1 al 15, o del 16 a fin de mes), y las columnas
        <b>DNI</b>, <b>APELLIDOS Y NOMBRES</b>, <b>F.INGRESO</b>, <b>CATEGORIA</b> y <b>TOTAL GASTO DE PLANILLA</b>. El sistema lo revisa antes de guardar.
      </p>
      <div class="flex flex-wrap items-center gap-2 text-sm"><span>¿No tienes el archivo?</span><BotonModelo v-if="proyecto" :proyecto="proyecto" :mensual="mensual" /></div>
      <el-upload ref="subida" drag :auto-upload="false" :show-file-list="false" accept=".xlsx,.xls" :disabled="revisando" :on-change="revisar" data-subida>
        <div v-loading="revisando" element-loading-text="Revisando el archivo…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
          <div class="mt-1 text-xs text-gray-400">.xlsx o .xls · máximo 10 MB</div>
        </div>
      </el-upload>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-archivo />
    </div>

    <div v-else class="flex flex-col gap-2" data-revision>
      <el-alert v-if="revision.con_errores" type="error" show-icon :closable="false" title="Hay errores: corrígelos en tu Excel y vuelve a subirlo. No se guardó nada." data-alerta="errores">
        <ul v-if="revision.errores.length" class="list-disc pl-4"><li v-for="e in revision.errores" :key="e">{{ e }}</li></ul>
      </el-alert>
      <el-alert v-else type="success" show-icon :closable="false" :title="`${periodo.charAt(0).toUpperCase()}${periodo.slice(1)}: ${revision.filas.length} personas, S/ ${numeroS10(revision.total)}.`" data-alerta="bien" />
      <el-alert v-if="revision.avisos.length || sinRegistrar" type="warning" show-icon :closable="false" title="Revisa esto. Puedes guardar igual, si está bien así:" data-alerta="avisos">
        <ul class="list-disc pl-4">
          <li v-for="a in revision.avisos" :key="a">{{ a }}</li>
          <li v-if="sinRegistrar">{{ sinRegistrar === 1 ? 'Hay 1 persona que no está' : `Hay ${sinRegistrar} personas que no están` }} en {{ mensual ? '«Empleados y Proyectos» con ese DNI. Revisa que el DNI esté bien escrito.' : '«Trabajadores de obra» de este proyecto. Recursos Humanos debe registrarlas con su DNI para compararlas con el tareo.' }}</li>
        </ul>
      </el-alert>
      <el-alert v-if="revision.reemplaza" type="info" show-icon :closable="false" :title="`${mensual ? 'Ese mes' : 'Esa quincena'} ya tenía una planilla de S/ ${numeroS10(revision.reemplaza.total)}, subida por ${revision.reemplaza.subido_nombre}. Al guardar, esta la reemplaza.`" data-alerta="reemplaza" />
      <div class="flex flex-wrap items-center gap-4 text-sm">
        <span class="text-gray-500">Archivo: <b>{{ archivo?.name }}</b> · hoja <b>{{ revision.hoja }}</b></span>
        <el-switch v-if="observadas.length" v-model="soloRevisar" :active-text="`Ver solo las ${observadas.length} con observación`" />
      </div>
      <el-table :data="filas" border size="small" max-height="48vh" row-key="fila" :row-class-name="({ row }) => (row.errores.length ? 'fila-con-error' : '')" data-tabla-revision>
        <el-table-column label="Fila" prop="fila" width="60" align="center" />
        <el-table-column label="DNI" prop="dni" width="100" />
        <el-table-column label="Apellidos y nombres" min-width="280">
          <template #default="{ row }">
            {{ row.nombre }}
            <div v-for="m in row.errores" :key="m" class="text-xs text-red-600 dark:text-red-400" data-error-fila>{{ m }}</div>
            <div v-for="m in row.avisos" :key="m" class="text-xs text-amber-600 dark:text-amber-400" data-aviso-fila>{{ m }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Ingreso" width="100"><template #default="{ row }">{{ row.ingreso ? fechaCorta(row.ingreso) : '' }}</template></el-table-column>
        <el-table-column v-if="mensual" label="Cargo" min-width="170"><template #default="{ row }">{{ row.cargo }}</template></el-table-column>
        <el-table-column v-else label="Categoría" width="110"><template #default="{ row }">{{ textoCategoria(row.categoria) }}</template></el-table-column>
        <el-table-column label="Registrado" width="100" align="center"><template #default="{ row }"><el-tag size="small" :type="row.registrado ? 'success' : 'warning'">{{ row.registrado ? 'Sí' : 'No' }}</el-tag></template></el-table-column>
        <el-table-column :label="mensual ? 'Costo del mes' : 'Total gasto'" width="120" align="right"><template #default="{ row }">{{ row.monto === null ? '' : numeroS10(row.monto) }}</template></el-table-column>
      </el-table>
    </div>

    <template #footer>
      <el-button v-if="revision" :icon="RefreshLeft" data-boton="otro-archivo" @click="otro">Elegir otro archivo</el-button>
      <el-button @click="visible = false">Cerrar</el-button>
      <el-button v-if="revision" type="success" :icon="Check" :disabled="revision.con_errores" :loading="guardando" data-boton="guardar-planilla" @click="guardar">Guardar</el-button>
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
