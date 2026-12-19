<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { UploadFilled, Download, Upload, RefreshLeft, WarningFilled, CircleCheckFilled, View, CircleClose } from '@element-plus/icons-vue'
import {
  opcionesInventario, listarInventarios, verInventario, descargarModeloInventario, importarInventario, anularInventario,
} from '@/api/inventarioAlmacen'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaHora } from '@/utils/requerimiento'

/**
 * Hoja «2.3 Importar materiales desde Excel para inventario inicial»
 * (Almacén, pasos 4-5-6).
 * - El responsable del almacén (puede_importar): descarga el Excel modelo,
 *   elige su archivo (el sistema muestra cada fila con sus errores, sin
 *   guardar nada) y con «IMPORTAR» los materiales entran al stock. Puede
 *   subir varias veces; una subida se anula completa si no se movió nada.
 * - Los demás (residente, administradores, gerente) solo ven las subidas.
 */
const props = defineProps({
  actor: { type: String, default: 'empleado' }, // 'empleado' | 'staff'
  vista: { type: String, default: 'almacen' }, // 'almacen' | 'consulta'
  sinAlmacenes: { type: String, default: 'No hay almacenes para mostrar.' },
})
const emit = defineEmits(['importado'])

const op = ref(null)
const almacenId = ref(null)
const puedeImportar = computed(() => !!op.value?.puede_importar)
const almacenes = computed(() => op.value?.almacenes || [])
const almacenActual = computed(() => almacenes.value.find((a) => a.id === almacenId.value) || null)

// Columnas de la hoja (vista previa y detalle).
const COLUMNAS = [
  { campo: 'descripcion', titulo: 'DESCRIPCIÓN', min: 180 },
  { campo: 'cantidad', titulo: 'CANTIDAD', ancho: 90, centro: true },
  { campo: 'unidad', titulo: 'UNIDAD DE MEDIDA', ancho: 105, centro: true },
  { campo: 'estado_material', error: 'estado', titulo: 'ESTADO DE MATERIAL', ancho: 110, centro: true },
  { campo: 'condicion', titulo: 'CONDICIÓN DE MATERIAL', ancho: 120 },
  { campo: 'codigo_inventario', error: 'codigo', titulo: 'CÓDIGO DE INVENTARIO', ancho: 120, mono: true },
  { campo: 'motivo', titulo: 'MOTIVO', ancho: 120 },
  { campo: 'guia', titulo: 'NÚMERO DE GUÍA', ancho: 110, mono: true },
  { campo: 'referencia', titulo: 'REFERENCIA', min: 150 },
  { campo: 'ubicacion', titulo: 'UBICACIÓN QUE ESTUVO EL MATERIAL EN ALMACÉN', ancho: 125, centro: true },
]
const hoy = new Date().toLocaleDateString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric' })
const fechaCorta = (iso) => (iso ? iso.split('-').reverse().join('/') : '')
const valor = (row, col) => (col.campo === 'cantidad' && typeof row.cantidad === 'number' ? cantidad(row.cantidad) : row[col.campo] ?? '')
const errorDe = (row, col) => row.errores?.[col.error || col.campo]
const filaConError = ({ row }) => (Object.keys(row.errores || {}).length ? 'fila-con-error' : '')

// ---------- Importar (solo el responsable) ----------
const archivo = ref(null)
const revision = ref(null)
const revisando = ref(false)
const importando = ref(false)
const bajandoModelo = ref(false)
const soloErrores = ref(false)
const errorArchivo = ref('')
const subida = ref(null)
const filasVisibles = computed(() => {
  const filas = revision.value?.filas || []
  return soloErrores.value ? filas.filter((f) => Object.keys(f.errores || {}).length) : filas
})
const puedeGuardar = computed(() => revision.value && revision.value.total > 0 && revision.value.con_errores === 0)
const mensajeDe = (e, porDefecto) => e?.response?.data?.errors?.archivo?.[0] || e?.response?.data?.errors?.almacen_id?.[0] || e?.response?.data?.message || porDefecto

async function bajarModelo() {
  bajandoModelo.value = true
  try {
    descargarArchivo(await descargarModeloInventario(), 'modelo-inventario-inicial.xlsx')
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
  soloErrores.value = false
  revisando.value = true
  try {
    revision.value = await importarInventario(almacenId.value, archivo.value)
    soloErrores.value = revision.value.con_errores > 0
  } catch (e) {
    errorArchivo.value = mensajeDe(e, 'No se pudo revisar el archivo.')
  } finally {
    revisando.value = false
    subida.value?.clearFiles()
  }
}

async function importar() {
  try {
    await ElMessageBox.confirm(
      `Se agregarán ${revision.value.total} ${revision.value.total === 1 ? 'material' : 'materiales'} al stock de ${almacenActual.value?.nombre}.`,
      'Importar inventario', { confirmButtonText: 'Importar', cancelButtonText: 'Cancelar', type: 'info' },
    )
  } catch {
    return
  }
  importando.value = true
  try {
    const r = await importarInventario(almacenId.value, archivo.value, true)
    ElMessage.success(r.message)
    otroArchivo()
    emit('importado', r.inventario)
    await cargarLista()
  } catch (e) {
    if (e?.response?.status === 422 && e.response.data?.filas) {
      revision.value = e.response.data // otra subida usó un código mientras tanto
      soloErrores.value = true
    }
    ElMessage.error(mensajeDe(e, 'No se pudo importar.'))
  } finally {
    importando.value = false
  }
}

function otroArchivo() {
  archivo.value = null
  revision.value = null
  errorArchivo.value = ''
}

// ---------- Subidas ----------
const subidas = ref([])
const cargandoLista = ref(false)
async function cargarLista() {
  cargandoLista.value = true
  try {
    subidas.value = (await listarInventarios(props.actor, props.vista, { almacen_id: almacenId.value || undefined })).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las subidas.')
  } finally {
    cargandoLista.value = false
  }
}
watch(almacenId, () => {
  otroArchivo()
  cargarLista()
})

const detalle = ref({ visible: false, cargando: false, datos: null })
async function verDetalle(s) {
  detalle.value = { visible: true, cargando: true, datos: null }
  try {
    detalle.value.datos = (await verInventario(props.actor, props.vista, s.id)).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la subida.')
  } finally {
    detalle.value.cargando = false
  }
}

async function anular(s) {
  try {
    await ElMessageBox.confirm(
      `${s.filas === 1 ? 'El material' : `Los ${s.filas} materiales`} de la subida N° ${s.numero} ${s.filas === 1 ? 'saldrá' : 'saldrán'} del stock. Solo se puede si no se movió ninguno.`,
      `Anular subida N° ${s.numero}`, { confirmButtonText: 'Anular', cancelButtonText: 'No', type: 'warning' },
    )
  } catch {
    return
  }
  try {
    const r = await anularInventario(s.id)
    ElMessage.success(r.message)
    detalle.value.visible = false
    await cargarLista()
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.estado?.[0] || e?.response?.data?.message || 'No se pudo anular.')
  }
}

onMounted(async () => {
  try {
    op.value = await opcionesInventario(props.actor, props.vista)
    // El responsable importa a un almacén (el primero); los demás ven todos.
    if (almacenes.value.length === 1 || (puedeImportar.value && almacenes.value.length)) almacenId.value = almacenes.value[0].id
    else cargarLista()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  }
})
</script>

<template>
  <div>
    <el-alert v-if="op && !almacenes.length" type="info" show-icon :closable="false" data-sin-almacenes :title="sinAlmacenes" />

    <template v-else-if="op">
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <el-select v-if="almacenes.length > 1" v-model="almacenId" :clearable="!puedeImportar" placeholder="Todos los almacenes" class="!w-80" :disabled="revisando || importando" data-almacen>
          <el-option v-for="a in almacenes" :key="a.id" :label="`${a.nombre} (${a.codigo})`" :value="a.id" />
        </el-select>
        <span v-else class="text-sm text-gray-600 dark:text-gray-300" data-almacen-unico>
          <b>{{ almacenes[0].nombre }}</b> ({{ almacenes[0].codigo }})
        </span>
        <div class="flex-1" />
        <el-button v-if="puedeImportar" class="boton-verde" :icon="Download" :loading="bajandoModelo" data-modelo @click="bajarModelo">
          DESCARGAR EXCEL DE IMPORTACIÓN (MODELO)
        </el-button>
      </div>

      <!-- Importar -->
      <section v-if="puedeImportar" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 mb-6" data-importar>
        <template v-if="!revision">
          <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">
            Llena el Excel modelo con lo que ya tienes en el almacén (una fila por material) y súbelo. Primero verás las filas; si alguna tiene un error,
            te dice cuál y no se guarda nada hasta que lo corrijas. La <b>fecha de subida</b> la pone el sistema.
          </p>
          <el-upload ref="subida" drag :auto-upload="false" :show-file-list="false" :limit="1" accept=".xlsx,.xls,.csv" :disabled="revisando" :on-change="elegirArchivo" data-subir>
            <div v-loading="revisando" element-loading-text="Revisando el archivo…">
              <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
              <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
              <div class="text-xs text-gray-400 mt-1">.xlsx, .xls o .csv · hasta 2000 materiales · máximo 5 MB</div>
            </div>
          </el-upload>
          <el-alert v-if="errorArchivo" :title="errorArchivo" type="error" show-icon :closable="false" class="!mt-3" data-error-archivo />
        </template>

        <template v-else>
          <el-alert v-if="revision.con_errores" type="error" show-icon :closable="false" data-resumen
            :title="`${revision.con_errores} de ${revision.total} filas tienen errores (marcadas en rojo). Corrígelas en tu Excel y vuelve a subirlo. No se guardó nada.`" />
          <el-alert v-else type="success" show-icon :closable="false" data-resumen
            :title="`Las ${revision.total} filas están bien. Presiona «IMPORTAR» para agregarlas al stock de ${almacenActual?.nombre}.`" />
          <div class="mt-3 mb-2 flex items-center gap-3 text-sm">
            <span class="text-gray-500">Archivo: <b>{{ archivo?.name }}</b></span>
            <el-switch v-if="revision.con_errores" v-model="soloErrores" active-text="Ver solo las filas con error" />
          </div>
          <el-table :data="filasVisibles" border max-height="55vh" size="small" class="tabla-inventario" :row-class-name="filaConError" row-key="fila" data-tabla-revision>
            <el-table-column label="ITEM" width="70" align="center">
              <template #default="{ row }">
                <el-icon v-if="Object.keys(row.errores || {}).length" class="text-red-500 align-middle"><WarningFilled /></el-icon>
                <el-icon v-else class="text-green-600 align-middle"><CircleCheckFilled /></el-icon>
                {{ row.item }}
              </template>
            </el-table-column>
            <el-table-column v-for="col in COLUMNAS" :key="col.campo" :label="col.titulo" :width="col.ancho" :min-width="col.min" :align="col.centro ? 'center' : 'left'">
              <template #default="{ row }">
                <span :class="{ 'text-red-600 font-medium': errorDe(row, col), 'font-mono': col.mono }">{{ valor(row, col) }}</span>
                <div v-if="errorDe(row, col)" class="msg-error">{{ errorDe(row, col) }}</div>
              </template>
            </el-table-column>
            <el-table-column label="FECHA DE SUBIDA" width="100" align="center" class-name="col-fecha">
              <template #default>{{ hoy }}</template>
            </el-table-column>
          </el-table>
          <div class="mt-3 flex flex-wrap items-center gap-3">
            <el-button :icon="RefreshLeft" data-otro-archivo @click="otroArchivo">Subir otro archivo</el-button>
            <el-button class="boton-verde boton-importar" :icon="Upload" :loading="importando" :disabled="!puedeGuardar" data-importar-boton @click="importar">
              IMPORTAR
            </el-button>
          </div>
        </template>
      </section>

      <!-- Subidas -->
      <h3 class="text-base font-semibold text-brand-primary dark:text-white mb-2">Materiales subidos del inventario inicial</h3>
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table v-loading="cargandoLista" :data="subidas" border size="small" class="tabla-inventario" empty-text="Todavía no hay subidas de inventario." data-tabla-subidas>
          <el-table-column label="N°" prop="numero" width="60" align="center" />
          <el-table-column v-if="!almacenId && almacenes.length > 1" label="ALMACÉN" width="90" align="center">
            <template #default="{ row }"><span class="font-mono text-xs">{{ row.almacen }}</span></template>
          </el-table-column>
          <el-table-column label="FECHA DE SUBIDA" width="115" align="center" class-name="col-fecha">
            <template #default="{ row }">{{ fechaCorta(row.fecha) }}</template>
          </el-table-column>
          <el-table-column label="ARCHIVO" min-width="180">
            <template #default="{ row }">{{ row.archivo || '—' }}</template>
          </el-table-column>
          <el-table-column label="MATERIALES" width="100" align="center" prop="filas" />
          <el-table-column label="SUBIDO POR" min-width="160">
            <template #default="{ row }">
              {{ row.empleado }}
              <div class="text-xs text-gray-400">{{ fechaHora(row.subido_en).texto }}</div>
            </template>
          </el-table-column>
          <el-table-column label="ESTADO" width="190">
            <template #default="{ row }">
              <el-tag v-if="row.estado === 'vigente'" type="success" size="small">En el stock</el-tag>
              <template v-else>
                <el-tag type="info" size="small">Anulada</el-tag>
                <div class="text-xs text-gray-400 mt-0.5">{{ row.anulado_por }} · {{ fechaHora(row.anulado_en).fecha }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column label="" width="190" align="center">
            <template #default="{ row }">
              <el-button size="small" :icon="View" :data-ver="row.numero" @click="verDetalle(row)">Ver</el-button>
              <el-button v-if="row.puede_anular" size="small" type="danger" plain :icon="CircleClose" :data-anular="row.numero" @click="anular(row)">Anular</el-button>
            </template>
          </el-table-column>
        </el-table>
      </section>
    </template>

    <el-dialog v-model="detalle.visible" width="min(1300px, 96vw)" top="4vh" data-dialogo-detalle
      :title="detalle.datos ? `Subida N° ${detalle.datos.numero} — ${detalle.datos.almacen_nombre} (${detalle.datos.almacen})` : 'Subida'">
      <div v-loading="detalle.cargando">
        <template v-if="detalle.datos">
          <p class="text-sm text-gray-500 mb-2">
            Subida el <b>{{ fechaCorta(detalle.datos.fecha) }}</b> por <b>{{ detalle.datos.empleado }}</b>
            <template v-if="detalle.datos.archivo"> · Archivo: <b>{{ detalle.datos.archivo }}</b></template>
            <template v-if="detalle.datos.estado === 'anulado'"> · <el-tag type="info" size="small">Anulada por {{ detalle.datos.anulado_por }}</el-tag></template>
          </p>
          <el-alert v-if="detalle.datos.movidos.length" type="warning" show-icon :closable="false" class="!mb-2" data-movidos
            :title="`Ya se movieron materiales de esta subida (${detalle.datos.movidos.join(', ')}): no se puede anular.`" />
          <el-table :data="detalle.datos.items" border size="small" max-height="60vh" class="tabla-inventario" data-tabla-detalle>
            <el-table-column label="ITEM" prop="item" width="60" align="center" />
            <el-table-column v-for="col in COLUMNAS" :key="col.campo" :label="col.titulo" :width="col.ancho" :min-width="col.min" :align="col.centro ? 'center' : 'left'">
              <template #default="{ row }"><span :class="{ 'font-mono': col.mono }">{{ valor(row, col) }}</span></template>
            </el-table-column>
            <el-table-column label="FECHA DE SUBIDA" width="100" align="center" class-name="col-fecha">
              <template #default>{{ fechaCorta(detalle.datos.fecha) }}</template>
            </el-table-column>
          </el-table>
        </template>
      </div>
      <template #footer>
        <el-button v-if="detalle.datos?.puede_anular && !detalle.datos.movidos.length" type="danger" plain :icon="CircleClose" data-anular-detalle @click="anular(detalle.datos)">
          Anular esta subida
        </el-button>
        <el-button @click="detalle.visible = false">Cerrar</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
/* Colores de la hoja: títulos celestes, fecha de subida amarilla, botones verdes. */
.tabla-inventario :deep(.el-table__header th.el-table__cell) {
  background-color: #5fc8f2 !important;
  color: #000;
  font-weight: 600;
  font-size: 11px;
}
.tabla-inventario :deep(.el-table__header th.col-fecha.el-table__cell) {
  background-color: #ffff00 !important;
}
.tabla-inventario :deep(td.col-fecha.el-table__cell) {
  background-color: rgb(255 255 0 / 0.35);
}
.tabla-inventario :deep(.el-table__cell) {
  vertical-align: top;
}
.tabla-inventario :deep(.fila-con-error) {
  --el-table-tr-bg-color: #fef2f2;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 11px;
  line-height: 1.25;
  margin-top: 2px;
}
.boton-verde {
  --el-button-bg-color: #00b050;
  --el-button-border-color: #00b050;
  --el-button-text-color: #fff;
  --el-button-hover-bg-color: #009944;
  --el-button-hover-border-color: #009944;
  --el-button-hover-text-color: #fff;
  --el-button-disabled-bg-color: #9fd9b8;
  --el-button-disabled-border-color: #9fd9b8;
  --el-button-disabled-text-color: #fff;
  font-weight: 600;
}
.boton-importar {
  min-width: 160px;
}
</style>
