<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Download, Check, RefreshLeft, WarningFilled, CircleCheckFilled } from '@element-plus/icons-vue'
import { descargarModeloMateriales, importarMateriales } from '@/api/materiales'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * Ventana «Subir desde Excel» del catálogo de materiales (hoja 1.2):
 * 1. «Modelo de Excel» descarga la plantilla.
 * 2. Al elegir el archivo, el sistema lo revisa y muestra cada fila con
 *    sus errores (todavía no guarda nada).
 * 3. Si no hay errores, «Guardar» lo guarda todo junto.
 * Emite `guardado` cuando se guardó, para recargar el catálogo.
 */
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const archivo = ref(null)
const revision = ref(null) // respuesta del backend: { filas, total, con_errores }
const revisando = ref(false)
const guardando = ref(false)
const bajandoModelo = ref(false)
const soloErrores = ref(false)
const errorArchivo = ref('')
const subida = ref(null)

const filasVisibles = computed(() => {
  const filas = revision.value?.filas || []
  return soloErrores.value ? filas.filter((f) => Object.keys(f.errores || {}).length) : filas
})
const puedeGuardar = computed(() => revision.value && revision.value.total > 0 && revision.value.con_errores === 0)

const errorDe = (fila, campo) => fila.errores?.[campo]
const filaConError = ({ row }) => (Object.keys(row.errores || {}).length ? 'fila-con-error' : '')

async function bajarModelo() {
  bajandoModelo.value = true
  try {
    descargarArchivo(await descargarModeloMateriales(), 'modelo-catalogo-materiales.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el modelo.')
  } finally {
    bajandoModelo.value = false
  }
}

function mensajeDe(e, porDefecto) {
  return e?.response?.data?.errors?.archivo?.[0] || e?.response?.data?.message || porDefecto
}

async function elegirArchivo(elegido) {
  archivo.value = elegido.raw
  revision.value = null
  errorArchivo.value = ''
  soloErrores.value = false
  revisando.value = true
  try {
    revision.value = await importarMateriales(archivo.value)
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
    const respuesta = await importarMateriales(archivo.value, true)
    ElMessage.success(respuesta.guardados === 1 ? 'Se guardó 1 material.' : `Se guardaron ${respuesta.guardados} materiales.`)
    emit('guardado')
    cerrar()
  } catch (e) {
    if (e?.response?.status === 422 && e.response.data?.filas) {
      revision.value = e.response.data // alguien guardó lo mismo mientras tanto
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
  <el-dialog v-model="visible" title="Subir desde Excel" width="min(1200px, 96vw)" top="4vh" :close-on-click-modal="false" @closed="otroArchivo">
    <!-- Paso 1: modelo y archivo -->
    <div v-if="!revision" class="space-y-4">
      <p class="text-sm text-gray-600 dark:text-gray-300">
        Llena el <b>Modelo de Excel</b> con tus materiales (una fila por material) y súbelo. El sistema revisa cada fila antes de guardar:
        si alguna tiene un error, te dice cuál y no guarda nada hasta que lo corrijas.
      </p>
      <el-button class="boton-modelo" :icon="Download" :loading="bajandoModelo" @click="bajarModelo">Modelo de Excel</el-button>

      <el-upload
        ref="subida"
        drag
        :auto-upload="false"
        :show-file-list="false"
        :limit="1"
        accept=".xlsx,.xls,.csv"
        :disabled="revisando"
        :on-change="elegirArchivo"
      >
        <div v-loading="revisando" element-loading-text="Revisando el archivo…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
          <div class="text-xs text-gray-400 mt-1">.xlsx, .xls o .csv · hasta 2000 materiales · máximo 5 MB</div>
        </div>
      </el-upload>

      <el-alert v-if="errorArchivo" :title="errorArchivo" type="error" show-icon :closable="false" />
    </div>

    <!-- Paso 2: revisión -->
    <div v-else>
      <el-alert
        v-if="revision.con_errores"
        type="error"
        show-icon
        :closable="false"
        :title="`${revision.con_errores} de ${revision.total} filas tienen errores (marcados en rojo). Corrígelas en tu Excel y vuelve a subirlo. No se guardó nada.`"
      />
      <el-alert
        v-else
        type="success"
        show-icon
        :closable="false"
        :title="`Las ${revision.total} filas están bien. Pulsa «Guardar» para agregarlas al catálogo.`"
      />

      <div class="mt-3 mb-2 flex items-center gap-3 text-sm">
        <span class="text-gray-500">Archivo: <b>{{ archivo?.name }}</b></span>
        <el-switch v-if="revision.con_errores" v-model="soloErrores" active-text="Ver solo las filas con error" />
      </div>

      <el-table :data="filasVisibles" border max-height="55vh" class="tabla-excel" :row-class-name="filaConError" row-key="fila">
        <el-table-column label="Fila" prop="fila" width="64" align="center">
          <template #default="{ row }">
            <el-icon v-if="Object.keys(row.errores || {}).length" class="text-red-500 align-middle"><WarningFilled /></el-icon>
            <el-icon v-else class="text-green-600 align-middle"><CircleCheckFilled /></el-icon>
            {{ row.fila }}
          </template>
        </el-table-column>
        <el-table-column
          v-for="col in [
            { campo: 'codigo', titulo: 'Código', ancho: 110 },
            { campo: 'descripcion', titulo: 'Descripción principal', min: 170 },
            { campo: 'subcodigo', titulo: 'Subcódigo', ancho: 105 },
            { campo: 'descripcion_especifica', titulo: 'Descripción específica', min: 170 },
            { campo: 'unidad', titulo: 'Unidad de medida', ancho: 140 },
            { campo: 'marca', titulo: 'Marca', ancho: 130 },
            { campo: 'grupo', titulo: 'Grupo de material', ancho: 160 },
          ]"
          :key="col.campo"
          :label="col.titulo"
          :width="col.ancho"
          :min-width="col.min"
        >
          <template #default="{ row }">
            <span :class="{ 'text-red-600 font-medium': errorDe(row, col.campo) }">{{ row[col.campo] ?? '' }}</span>
            <div v-if="errorDe(row, col.campo)" class="msg-error">{{ errorDe(row, col.campo) }}</div>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <template #footer>
      <el-button @click="cerrar">Cerrar</el-button>
      <el-button v-if="revision" :icon="RefreshLeft" @click="otroArchivo">Subir otro archivo</el-button>
      <el-button v-if="revision" type="warning" :icon="Check" :loading="guardando" :disabled="!puedeGuardar" @click="guardar">
        Guardar {{ revision.total }} {{ revision.total === 1 ? 'material' : 'materiales' }}
      </el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
.tabla-excel {
  --el-table-header-bg-color: #002060;
  --el-table-header-text-color: #fff;
}
.tabla-excel :deep(.el-table__cell) {
  vertical-align: top;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-excel :deep(.fila-con-error) {
  --el-table-tr-bg-color: #fef2f2;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
/* «Modelo de Excel» en rojo, como en la hoja. */
.boton-modelo {
  --el-button-bg-color: #ff0000;
  --el-button-border-color: #ff0000;
  --el-button-text-color: #fff;
  --el-button-hover-bg-color: #d90000;
  --el-button-hover-border-color: #d90000;
  --el-button-hover-text-color: #fff;
}
</style>
