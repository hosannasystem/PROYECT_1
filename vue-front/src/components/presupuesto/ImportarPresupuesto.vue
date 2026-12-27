<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Download, Check, RefreshLeft } from '@element-plus/icons-vue'
import { importarPresupuesto, modeloPresupuesto } from '@/api/presupuestos'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { numeroS10, claseNivel, nombreProyecto, textoContrato, simboloMoneda, esTym, CONTRATOS, MONEDAS } from '@/utils/presupuesto'
import RevisionTym from '@/components/presupuesto/RevisionTym.vue'

/**
 * «Subir presupuesto desde Excel»:
 * 1. Se elige el tipo de contrato, la moneda y el Excel (el modelo, el del
 *    S10 o el que se descarga de esta pantalla). El sistema lo revisa sin guardar.
 * 2. Muestra cómo quedará (con parciales y total) o las filas con error.
 * 3. «Guardar» reemplaza TODO el presupuesto por el del Excel.
 * El Excel del contrato TYM trae también el gasto general (lo muestra RevisionTym).
 * Emite `guardado` con los datos nuevos del presupuesto.
 */
const props = defineProps({
  proyecto: { type: Object, default: null },
  presupuesto: { type: Object, default: null }, // el que ya existe, si hay
})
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
const contrato = ref('')
const moneda = ref('')
const simbolo = computed(() => simboloMoneda(moneda.value))
const tym = computed(() => esTym(contrato.value))
const listo = computed(() => !!contrato.value && !!moneda.value)

// Al abrir: lo que ya tenía el presupuesto o, si es nuevo, el contrato registrado en el proyecto (la moneda se elige).
watch(visible, (abierta) => {
  if (!abierta) return
  contrato.value = props.presupuesto?.tipo_contrato || props.proyecto?.contrato_proyecto || ''
  moneda.value = props.presupuesto?.moneda || ''
})
const condiciones = () => ({ tipo_contrato: contrato.value, moneda: moneda.value })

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
    descargarArchivo(await modeloPresupuesto(contrato.value), `modelo-presupuesto${tym.value ? '-tym' : ''}.xlsx`)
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
    revision.value = await importarPresupuesto(props.proyecto.id, archivo.value, condiciones())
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
    const r = await importarPresupuesto(props.proyecto.id, archivo.value, condiciones(), true)
    ElMessage.success(`Presupuesto guardado: ${tym.value ? '' : `${r.filas.length} filas, `}total ${simbolo.value} ${numeroS10(tym.value ? r.resumen.total : r.total)}.`)
    emit('guardado', r.presupuesto)
    cerrar()
  } catch (e) {
    if (e?.response?.status === 422 && (e.response.data?.filas || e.response.data?.tym)) {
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
  <el-dialog v-model="visible" title="Subir presupuesto base desde Excel" width="min(1250px, 96vw)" top="4vh" :close-on-click-modal="false" @closed="otroArchivo">
    <p class="text-sm mb-3">Proyecto: <b>{{ nombreProyecto(proyecto) }}</b></p>

    <!-- Paso 1: elegir el archivo -->
    <div v-if="!revision" class="space-y-4">
      <div>
        <div class="text-sm font-semibold mb-1">1. Tipo de contrato</div>
        <el-radio-group v-model="contrato" data-contrato>
          <el-radio v-for="c in CONTRATOS" :key="c.valor" :value="c.valor" border class="!mr-2 mb-2">{{ c.texto }}</el-radio>
        </el-radio-group>
      </div>
      <div>
        <div class="text-sm font-semibold mb-1">2. Moneda del presupuesto</div>
        <el-radio-group v-model="moneda" data-moneda>
          <el-radio v-for="m in MONEDAS" :key="m.valor" :value="m.valor" border class="!mr-2">{{ m.texto }}</el-radio>
        </el-radio-group>
      </div>
      <div class="text-sm font-semibold">3. Archivo de Excel</div>
      <p v-if="tym" class="text-sm text-gray-600 dark:text-gray-300" data-ayuda-tym>
        El Excel TYM lleva dos hojas, y se suben juntas: <b>COSTO DIRECTO</b> (cantidad, HH, meses, precio unitario y subtotal), con la utilidad al pie, y
        <b>GASTO GENERAL</b> (lo mismo, con días en vez de HH). El sistema lo revisa antes de guardar. Al guardar, el presupuesto queda <b>como el Excel</b>.
      </p>
      <p v-else class="text-sm text-gray-600 dark:text-gray-300">
        Debe tener los títulos <b>ITEM</b>, <b>DESCRIPCION</b>, <b>UNIDAD DE MEDIDA</b>, <b>METRADO</b> y <b>PRECIO</b>; la columna
        <b>CENTRO DE COSTO</b> es opcional. También sirve el Excel del S10. El sistema lo revisa antes de guardar, calcula los parciales y pone el grupo de partida.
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
        :disabled="revisando || !listo"
        :on-change="elegirArchivo"
        data-subida
      >
        <div v-loading="revisando" element-loading-text="Revisando el archivo…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div v-if="!listo" class="el-upload__text" data-falta-elegir>Primero elige el tipo de contrato y la moneda</div>
          <div v-else class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
          <div class="text-xs text-gray-400 mt-1">.xlsx, .xls o .csv · hasta 5000 filas · máximo 10 MB</div>
        </div>
      </el-upload>
      <el-alert v-if="errorArchivo" :title="errorArchivo" type="error" show-icon :closable="false" data-error-archivo />
    </div>

    <!-- Paso 2: revisión -->
    <RevisionTym v-else-if="revision.tym" :key="archivo?.lastModified + '-' + revision.con_errores" :revision="revision" :moneda="moneda" />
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
        :title="`Las ${revision.filas.length} filas están bien. Total del presupuesto: ${simbolo} ${numeroS10(revision.total)}. Pulsa «Guardar» para reemplazar el presupuesto.`"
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
        v-if="revision.con_apu"
        class="mt-2"
        type="info"
        show-icon
        :closable="false"
        :title="`${revision.con_apu} partida(s) tienen APU: conservan el precio de su APU, no el de este Excel.`"
        data-alerta="con-apu"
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

      <el-alert
        v-if="revision.diferencias?.length"
        class="mt-2"
        type="warning"
        show-icon
        :closable="false"
        :title="`En ${revision.diferencias.length} partida(s) el parcial de tu Excel no es metrado × precio. Se guardará el que calcula el sistema: ${revision.diferencias.slice(0, 4).map((d) => `${d.item} (Excel ${numeroS10(d.excel)}, sistema ${numeroS10(d.sistema)})`).join(', ')}${revision.diferencias.length > 4 ? '…' : ''}`"
        data-alerta="diferencias"
      />

      <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1 text-sm" data-cabecera-revision>
        <div><span class="text-gray-500">Tipo de contrato:</span> <b>{{ textoContrato(contrato) }}</b></div>
        <div><span class="text-gray-500">Moneda:</span> <b>{{ moneda }}</b></div>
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
        <el-table-column label="Grupo de partida" width="170" show-overflow-tooltip>
          <template #default="{ row }"><span :class="claseNivel(1)">{{ row.grupo }}</span></template>
        </el-table-column>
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
        <el-table-column :label="`Precio ${simbolo}`" width="100" align="right">
          <template #default="{ row }">{{ numeroS10(row.precio, 4) }}</template>
        </el-table-column>
        <el-table-column :label="`Parcial ${simbolo}`" width="115" align="right">
          <template #default="{ row }"><span :class="claseNivel(row.nivel)">{{ numeroS10(row.parcial) }}</span></template>
        </el-table-column>
        <el-table-column label="Centro de costo" prop="centro_costo" width="110" />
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
