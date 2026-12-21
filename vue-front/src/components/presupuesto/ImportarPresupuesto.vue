<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Download, Check, RefreshLeft } from '@element-plus/icons-vue'
import { importarPresupuesto, modeloPresupuesto } from '@/api/presupuestos'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { numeroS10, claseNivel, nombreProyecto } from '@/utils/presupuesto'

/**
 * «Importar Excel para presupuesto base»:
 * 1. Se elige el Excel (el del S10 con la columna CENTRO DE COSTO, o el
 *    que se descarga de esta pantalla). El sistema lo revisa sin guardar.
 * 2. Muestra cómo quedará (con parciales y total) o las filas con error.
 * 3. «Guardar» reemplaza TODO el presupuesto por el del Excel.
 * Emite `guardado` con los datos nuevos del presupuesto.
 */
const props = defineProps({ proyecto: { type: Object, default: null } })
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const archivo = ref(null)
const revision = ref(null)
const revisando = ref(false)
const guardando = ref(false)
const bajandoModelo = ref(false)
const soloErrores = ref(false)
const errorArchivo = ref('')
const subida = ref(null)

const CABECERA = [
  ['codigo', 'Presupuesto'],
  ['nombre', 'Nombre'],
  ['subpresupuesto_codigo', 'Subpresupuesto'],
  ['subpresupuesto_nombre', 'Nombre del subpresupuesto'],
  ['cliente', 'Cliente'],
  ['lugar', 'Lugar'],
]

const filasVisibles = computed(() => {
  const filas = revision.value?.filas || []
  return soloErrores.value ? filas.filter((f) => Object.keys(f.errores || {}).length) : filas
})
const puedeGuardar = computed(() => revision.value && revision.value.con_errores === 0)
const mensajes = (f) => Object.values(f.errores || {})
const filaConError = ({ row }) => (mensajes(row).length ? 'fila-con-error' : '')

function mensajeDe(e, porDefecto) {
  return e?.response?.data?.errors?.archivo?.[0] || e?.response?.data?.message || porDefecto
}

async function bajarModelo() {
  bajandoModelo.value = true
  try {
    descargarArchivo(await modeloPresupuesto(), 'modelo-presupuesto.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el modelo.')
  } finally {
    bajandoModelo.value = false
  }
}

async function elegirArchivo(elegido) {
  archivo.value = elegido.raw
  revision.value = null
  errorArchivo.value = ''
  revisando.value = true
  try {
    revision.value = await importarPresupuesto(props.proyecto.id, archivo.value)
    soloErrores.value = revision.value.con_errores > 0
  } catch (e) {
    errorArchivo.value = mensajeDe(e, 'No se pudo revisar el archivo.')
  } finally {
    revisando.value = false
    subida.value?.clearFiles()
  }
}

async function guardar() {
  guardando.value = true
  try {
    const r = await importarPresupuesto(props.proyecto.id, archivo.value, true)
    ElMessage.success(`Presupuesto guardado: ${r.filas.length} filas, total S/ ${numeroS10(r.total)}.`)
    emit('guardado', r.presupuesto)
    cerrar()
  } catch (e) {
    if (e?.response?.status === 422 && e.response.data?.filas) {
      revision.value = e.response.data
      soloErrores.value = true
    }
    ElMessage.error(mensajeDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}

function otroArchivo() {
  archivo.value = null
  revision.value = null
  errorArchivo.value = ''
}

function cerrar() {
  visible.value = false
  otroArchivo()
}
</script>

<template>
  <el-dialog v-model="visible" title="Importar Excel para presupuesto base" width="min(1250px, 96vw)" top="4vh" :close-on-click-modal="false" @closed="otroArchivo">
    <p class="text-sm mb-3">Proyecto: <b>{{ nombreProyecto(proyecto) }}</b></p>

    <!-- Paso 1: elegir el archivo -->
    <div v-if="!revision" class="space-y-4">
      <p class="text-sm text-gray-600 dark:text-gray-300">
        Sube el Excel del presupuesto (el que exportas del S10, con la columna <b>CENTRO DE COSTO</b>). Debe tener los títulos
        <b>Item</b>, <b>Descripción</b>, <b>Und.</b>, <b>Metrado</b> y <b>Precio</b>. El sistema lo revisa antes de guardar y calcula los parciales.
        Al guardar, el presupuesto queda <b>exactamente como el Excel</b>.
      </p>
      <el-button :icon="Download" :loading="bajandoModelo" data-boton="modelo" @click="bajarModelo">Modelo de Excel</el-button>
      <el-upload
        ref="subida"
        drag
        :auto-upload="false"
        :show-file-list="false"
        :limit="1"
        accept=".xlsx,.xls,.csv"
        :disabled="revisando"
        :on-change="elegirArchivo"
        data-subida
      >
        <div v-loading="revisando" element-loading-text="Revisando el archivo…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
          <div class="text-xs text-gray-400 mt-1">.xlsx, .xls o .csv · hasta 5000 filas · máximo 10 MB</div>
        </div>
      </el-upload>
      <el-alert v-if="errorArchivo" :title="errorArchivo" type="error" show-icon :closable="false" data-error-archivo />
    </div>

    <!-- Paso 2: revisión -->
    <div v-else data-revision>
      <el-alert
        v-if="revision.con_errores"
        type="error"
        show-icon
        :closable="false"
        :title="`Hay ${revision.con_errores} fila(s) con errores (en rojo). Corrígelas en tu Excel y vuelve a subirlo. No se guardó nada.`"
        data-alerta="errores"
      />
      <el-alert
        v-else
        type="success"
        show-icon
        :closable="false"
        :title="`Las ${revision.filas.length} filas están bien. Total del presupuesto: S/ ${numeroS10(revision.total)}. Pulsa «Guardar» para reemplazar el presupuesto.`"
        data-alerta="ok"
      />
      <el-alert
        v-for="(m, i) in revision.errores_cabecera"
        :key="i"
        class="mt-2"
        type="error"
        :title="`Datos del presupuesto: ${m}`"
        :closable="false"
      />
      <el-alert
        v-if="revision.se_quitan"
        class="mt-2"
        type="warning"
        show-icon
        :closable="false"
        :title="`El presupuesto actual tiene ${revision.se_quitan} fila(s) que no están en este Excel: se quitarán al guardar.`"
        data-alerta="se-quitan"
      />
      <el-alert
        v-if="revision.omitidas?.length"
        class="mt-2"
        type="info"
        show-icon
        :closable="false"
        :title="`${revision.omitidas.length} fila(s) sin ítem no se importan (por ejemplo totales): ${revision.omitidas.slice(0, 4).map((o) => `fila ${o.fila} «${o.texto}»`).join(', ')}${revision.omitidas.length > 4 ? '…' : ''}`"
        data-alerta="omitidas"
      />

      <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1 text-sm" data-cabecera-revision>
        <div v-for="[campo, texto] in CABECERA" :key="campo">
          <span class="text-gray-500">{{ texto }}:</span> <b>{{ revision.cabecera?.[campo] || '—' }}</b>
        </div>
      </div>

      <div class="mt-3 mb-2 flex items-center gap-3 text-sm">
        <span class="text-gray-500">Archivo: <b>{{ archivo?.name }}</b></span>
        <el-switch v-if="revision.con_errores" v-model="soloErrores" active-text="Ver solo las filas con error" />
      </div>
      <el-table :data="filasVisibles" border size="small" height="48vh" :row-class-name="filaConError" data-tabla-revision>
        <el-table-column label="Fila" prop="fila" width="60" align="center" />
        <el-table-column label="CENTRO DE COSTO" prop="centro_costo" width="110" />
        <el-table-column label="Item" width="115">
          <template #default="{ row }"><span :class="claseNivel(row.nivel)">{{ row.item }}</span></template>
        </el-table-column>
        <el-table-column label="Descripción" min-width="300">
          <template #default="{ row }">
            <span :class="[claseNivel(row.nivel), row.es_titulo ? 'font-semibold' : '']" :style="{ paddingLeft: `${(row.nivel - 1) * 10}px` }">{{ row.descripcion }}</span>
            <div v-for="(m, i) in mensajes(row)" :key="i" class="text-xs text-red-600 dark:text-red-400" data-error-fila>{{ m }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Und." prop="unidad" width="65" />
        <el-table-column label="Metrado" width="95" align="right">
          <template #default="{ row }">{{ numeroS10(row.metrado, 4) }}</template>
        </el-table-column>
        <el-table-column label="Precio S/." width="100" align="right">
          <template #default="{ row }">{{ numeroS10(row.precio, 4) }}</template>
        </el-table-column>
        <el-table-column label="Parcial S/." width="115" align="right">
          <template #default="{ row }"><span :class="claseNivel(row.nivel)">{{ numeroS10(row.parcial) }}</span></template>
        </el-table-column>
      </el-table>
    </div>

    <template #footer>
      <el-button v-if="revision" :icon="RefreshLeft" data-boton="otro-archivo" @click="otroArchivo">Elegir otro archivo</el-button>
      <el-button @click="cerrar">Cerrar</el-button>
      <el-button v-if="revision" type="success" :icon="Check" :disabled="!puedeGuardar" :loading="guardando" data-boton="guardar-importacion" @click="guardar">Guardar</el-button>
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
