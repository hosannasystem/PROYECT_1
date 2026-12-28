<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Check, RefreshLeft, Download } from '@element-plus/icons-vue'
import { importarApus, modeloApus } from '@/api/presupuestos'
import { descargarArchivo } from '@/utils/descargarArchivo'
import MotivoCambio from '@/components/presupuesto/MotivoCambio.vue'
import { numeroS10, nombreProyecto, simboloMoneda, errorPresupuesto, TIPOS_RECURSO } from '@/utils/presupuesto'

/**
 * «Subir APUs desde Excel» (hoja APU, el mismo Excel del presupuesto):
 * 1. Se escribe la jornada, se baja el modelo si hace falta y se elige el Excel. El sistema lo revisa sin guardar.
 * 2. Muestra cada APU ya calculado, con sus avisos y errores.
 * 3. «Guardar» deja los APUs y pone sus precios en el presupuesto.
 * Emite `guardado` con los datos nuevos del presupuesto.
 */
const props = defineProps({
  proyecto: { type: Object, default: null },
  presupuesto: { type: Object, default: null },
  partidas: { type: Array, default: () => [] },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const jornada = ref(8)
const motivo = ref('')
const documento = ref('')
const archivo = ref(null)
const revision = ref(null)
const revisando = ref(false)
const guardando = ref(false)
const errorArchivo = ref('')
const subida = ref(null)
const ver = ref('todos') // todos | avisos | errores
const simbolo = computed(() => simboloMoneda(props.presupuesto?.moneda))

watch(visible, (abierta) => {
  if (!abierta) return
  jornada.value = Number(props.presupuesto?.jornada ?? 8)
  motivo.value = ''
  documento.value = ''
  soloFaltan.value = hayConApu.value && sinApu.value > 0
})

// Modelo para llenar, con las partidas ya puestas.
const sueltas = computed(() => props.partidas.filter((p) => !p.es_titulo))
const sinApu = computed(() => sueltas.value.filter((p) => !p.tiene_apu).length)
const hayConApu = computed(() => sinApu.value < sueltas.value.length)
const soloFaltan = ref(false)
const bajandoModelo = ref(false)
async function bajarModelo() {
  bajandoModelo.value = true
  try {
    descargarArchivo(await modeloApus(props.proyecto.id, soloFaltan.value), `modelo-apus-${props.proyecto.codigo}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el modelo.')
  } finally {
    bajandoModelo.value = false
  }
}

// Los cuadros del modelo que quedaron sin llenar se avisan aparte: no son un error.
const VACIO = 'no tiene recursos'
const vacios = computed(() => (revision.value?.sin_partida || []).filter((x) => x.motivo === VACIO))
const noVan = computed(() => (revision.value?.sin_partida || []).filter((x) => x.motivo !== VACIO))
const conAvisos = computed(() => (revision.value?.apus || []).filter((a) => a.avisos.length).length)
const filas = computed(() => {
  const apus = (revision.value?.apus || []).map((a) => ({ ...a, clave: a.fila }))
  if (ver.value === 'errores') return apus.filter((a) => a.errores.length)
  if (ver.value === 'avisos') return apus.filter((a) => a.avisos.length)
  return apus
})
const lista = (xs, n = 6) => `${xs.slice(0, n).join(', ')}${xs.length > n ? '…' : ''}`
const cambia = (a) => a.precio !== null && Math.abs(Number(a.precio) - Number(a.precio_actual || 0)) >= 0.005
const secciones = (a) => TIPOS_RECURSO.map((t) => ({ ...t, recursos: a.recursos.filter((r) => r.tipo === t.valor) })).filter((s) => s.recursos.length)
const cantidad = (r) => (r.unidad?.startsWith('%') ? `${numeroS10(Number(r.cantidad) * 100)} %` : numeroS10(r.cantidad, 4))
const claseFila = ({ row }) => (row.errores.length ? 'fila-con-error' : '')

async function revisar(elegido) {
  archivo.value = elegido.raw
  revision.value = null
  errorArchivo.value = ''
  revisando.value = true
  try {
    revision.value = await importarApus(props.proyecto.id, archivo.value, jornada.value)
    ver.value = revision.value.con_errores ? 'errores' : 'todos'
  } catch (e) {
    errorArchivo.value = errorPresupuesto(e, 'No se pudo revisar el archivo.')
  } finally {
    revisando.value = false
    subida.value?.clearFiles()
  }
}

async function guardar() {
  if (props.presupuesto?.base_fijada_en && !motivo.value.trim()) return ElMessage.warning('Escribe el motivo del cambio.')
  guardando.value = true
  try {
    const r = await importarApus(props.proyecto.id, archivo.value, jornada.value, true, { motivo: motivo.value, documento: documento.value })
    ElMessage.success(`${r.apus.length} APUs guardados. Total del presupuesto: ${simbolo.value} ${numeroS10(r.total)}.`)
    emit('guardado', r.presupuesto)
    visible.value = false
  } catch (e) {
    if (e?.response?.status === 422 && e.response.data?.apus) {
      revision.value = e.response.data
      ver.value = 'errores'
    }
    ElMessage.error(errorPresupuesto(e, 'No se pudo guardar.'))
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
  <el-dialog v-model="visible" title="Subir APUs desde Excel" width="min(1250px, 96vw)" top="4vh" :close-on-click-modal="false" @closed="otroArchivo">
    <p class="text-sm mb-3">Proyecto: <b>{{ nombreProyecto(proyecto) }}</b></p>

    <!-- Paso 1 -->
    <div v-if="!revision" class="space-y-4">
      <div>
        <div class="text-sm font-semibold mb-1">1. Horas de la jornada de este presupuesto</div>
        <el-input-number v-model="jornada" :min="0.5" :max="24" :step="0.5" :precision="2" data-jornada />
        <p class="text-xs text-gray-500 mt-1">Con ella se calculan las horas hombre y horas máquina: cuadrilla × jornada ÷ rendimiento.</p>
      </div>
      <div>
        <div class="text-sm font-semibold mb-1">2. Modelo de Excel, si todavía no tienes tus APUs</div>
        <p class="text-sm text-gray-600 dark:text-gray-300 mb-2">
          Trae un cuadro por partida, con su número, nombre, unidad y metrado ya puestos. Llena las celdas amarillas (mira la hoja <b>Ejemplo</b>), guárdalo y súbelo abajo.
        </p>
        <div class="flex flex-wrap items-center gap-3">
          <el-radio-group v-if="hayConApu && sinApu" v-model="soloFaltan" size="small" data-modelo-partidas>
            <el-radio-button :value="true">Solo las que faltan ({{ sinApu }})</el-radio-button>
            <el-radio-button :value="false">Todas ({{ sueltas.length }})</el-radio-button>
          </el-radio-group>
          <el-button type="primary" plain :icon="Download" :loading="bajandoModelo" :disabled="!sueltas.length" data-boton="modelo-apus" @click="bajarModelo">Descargar modelo de APUs</el-button>
        </div>
        <p v-if="(soloFaltan ? sinApu : sueltas.length) > 500" class="text-xs text-amber-700 dark:text-amber-400 mt-1">El archivo trae las primeras 500 partidas. Cuando las subas, descarga otra vez «Solo las que faltan».</p>
      </div>
      <div class="text-sm font-semibold">3. Archivo de Excel</div>
      <p class="text-sm text-gray-600 dark:text-gray-300">
        Sube el modelo ya lleno, o el mismo Excel del presupuesto: el sistema lee la hoja <b>APU</b> y une cada una a su partida por el <b>número de partida</b>. Calcula cantidades, herramienta manual (% de
        la mano de obra) y precio unitario, y te lo muestra antes de guardar.
      </p>
      <el-upload ref="subida" drag :auto-upload="false" :show-file-list="false" :limit="1" accept=".xlsx,.xls" :disabled="revisando || !jornada" :on-change="revisar" data-subida-apus>
        <div v-loading="revisando" element-loading-text="Revisando los APUs…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
          <div class="text-xs text-gray-400 mt-1">.xlsx o .xls · máximo 10 MB</div>
        </div>
      </el-upload>
      <el-alert v-if="errorArchivo" :title="errorArchivo" type="error" show-icon :closable="false" data-error-archivo />
    </div>

    <!-- Paso 2 -->
    <div v-else class="space-y-2" data-revision-apus>
      <el-alert v-if="revision.con_errores" type="error" show-icon :closable="false" data-alerta="errores" :title="`Hay ${revision.con_errores} APU(s) con errores (en rojo). Corrígelos en tu Excel y vuelve a subirlo. No se guardó nada.`" />
      <el-alert v-else-if="!revision.apus.length" type="error" show-icon :closable="false" :title="noVan.length || !vacios.length ? 'Ningún APU de este Excel corresponde a una partida del presupuesto.' : 'Todos los APUs de este Excel están vacíos: llena por lo menos uno.'" />
      <el-alert v-else type="success" show-icon :closable="false" data-alerta="ok" :title="`${revision.apus.length} APUs listos para guardar. El presupuesto pasará de ${simbolo} ${numeroS10(revision.total_actual)} a ${simbolo} ${numeroS10(revision.total)}.`" />
      <el-alert
        v-if="noVan.length"
        type="warning"
        show-icon
        :closable="false"
        data-alerta="sin-partida"
        :title="`${noVan.length} APU(s) no se guardarán: ${lista(noVan.map((x) => `${x.item} ${x.nombre} (fila ${x.fila}: ${x.motivo})`), 5)}`"
      />
      <el-alert v-if="vacios.length && revision.apus.length" type="info" show-icon :closable="false" data-alerta="vacios" :title="`${vacios.length} APU(s) de este Excel están sin llenar: no se guardan. Puedes subirlos después.`" />
      <el-alert v-if="revision.sin_apu.length" type="warning" show-icon :closable="false" data-alerta="sin-apu" :title="`${revision.sin_apu.length} partida(s) del presupuesto no tienen APU y conservan su precio: ${lista(revision.sin_apu.map((x) => `${x.item} ${x.descripcion}`))}`" />
      <el-alert v-if="revision.se_conservan" type="info" show-icon :closable="false" :title="`${revision.se_conservan} APU(s) ya guardados que no vienen en este Excel se conservan.`" />
      <el-alert v-if="revision.precios_distintos.length" type="warning" show-icon :closable="false" data-alerta="precios" title="Recursos con precios distintos según la partida (se guardan así):">
        <div v-for="p in revision.precios_distintos" :key="p.descripcion" class="text-xs">
          <b>{{ p.descripcion }}</b>: {{ p.precios.map((x) => `${numeroS10(x.precio)} en ${lista(x.partidas, 4)}`).join(' · ') }}
        </div>
      </el-alert>

      <div class="flex flex-wrap items-center gap-3 text-sm">
        <span class="text-gray-500">Archivo: <b>{{ archivo?.name }}</b> · Jornada: <b>{{ numeroS10(revision.jornada) }} h</b></span>
        <el-radio-group v-model="ver" size="small" data-ver>
          <el-radio-button value="todos">Todos ({{ revision.apus.length }})</el-radio-button>
          <el-radio-button value="avisos">Con avisos ({{ conAvisos }})</el-radio-button>
          <el-radio-button v-if="revision.con_errores" value="errores">Con errores ({{ revision.con_errores }})</el-radio-button>
        </el-radio-group>
      </div>
      <el-table :data="filas" border size="small" height="50vh" row-key="clave" :row-class-name="claseFila" data-tabla-apus>
        <el-table-column type="expand">
          <template #default="{ row }">
            <div class="px-4 py-2 text-xs overflow-x-auto" :data-detalle="row.item">
              <div class="mb-2">Rendimiento: <b>{{ row.rendimiento_unidad || '—' }}</b> · MO <b>{{ numeroS10(row.rendimiento_mo, 4) || '—' }}</b> · EQ <b>{{ numeroS10(row.rendimiento_eq, 4) || '—' }}</b></div>
              <table class="w-full min-w-[640px]">
                <thead>
                  <tr class="text-left text-gray-500">
                    <th>Recurso</th><th>U.M.</th><th class="text-right">Cuadrilla</th><th class="text-right">Cantidad</th><th class="text-right">Precio {{ simbolo }}</th><th class="text-right">Parcial {{ simbolo }}</th>
                  </tr>
                </thead>
                <tbody v-for="s in secciones(row)" :key="s.valor">
                  <tr><td colspan="6" class="font-semibold pt-2">{{ s.texto }}</td></tr>
                  <tr v-for="(r, i) in s.recursos" :key="i" class="border-t border-gray-100 dark:border-gray-700">
                    <td class="py-1 pr-2">{{ r.descripcion }}</td><td>{{ r.unidad }}</td><td class="text-right">{{ numeroS10(r.cuadrilla, 4) }}</td><td class="text-right">{{ cantidad(r) }}</td>
                    <td class="text-right">{{ r.detalle ? 'Solo detalle' : numeroS10(r.precio, 4) }}</td><td class="text-right">{{ numeroS10(r.parcial, 4) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Fila" prop="fila" width="60" align="center" />
        <el-table-column label="Partida" prop="item" width="105" />
        <el-table-column label="Nombre de la partida" min-width="330">
          <template #default="{ row }">
            {{ row.descripcion }}
            <div v-for="(m, i) in row.errores" :key="`e${i}`" class="text-xs text-red-600 dark:text-red-400" data-error-fila>{{ m }}</div>
            <div v-for="(m, i) in row.avisos" :key="`a${i}`" class="text-xs text-amber-700 dark:text-amber-400" data-aviso-fila>{{ m }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Und." prop="unidad" width="65" />
        <el-table-column label="Metrado" width="95" align="right"><template #default="{ row }">{{ numeroS10(row.metrado, 4) }}</template></el-table-column>
        <el-table-column label="Precio actual" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.precio_actual, 4) }}</template></el-table-column>
        <el-table-column label="Precio del APU" width="120" align="right">
          <template #default="{ row }"><span :class="cambia(row) ? 'font-bold text-amber-700 dark:text-amber-400' : ''" :data-precio-apu="row.item">{{ numeroS10(row.precio, 4) }}</span></template>
        </el-table-column>
        <el-table-column label="Parcial" width="115" align="right"><template #default="{ row }">{{ numeroS10(row.parcial) }}</template></el-table-column>
      </el-table>
      <MotivoCambio v-if="presupuesto?.base_fijada_en" v-model:motivo="motivo" v-model:documento="documento" />
      <p class="text-xs text-gray-500">Abre la flecha de cada fila para ver sus recursos. En negrita, los precios que cambian en el presupuesto.</p>
    </div>

    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <template v-if="revision">
        <el-button :icon="RefreshLeft" data-boton="otro-archivo-apus" @click="otroArchivo">Subir otro archivo</el-button>
        <el-button type="primary" :icon="Check" :disabled="!!revision.con_errores || !revision.apus.length" :loading="guardando" data-boton="guardar-apus" @click="guardar">Guardar APUs</el-button>
      </template>
    </template>
  </el-dialog>
</template>

<style scoped>
:deep(.fila-con-error td) {
  background: rgb(254 242 242) !important;
}
:global(.dark) :deep(.fila-con-error td) {
  background: rgb(127 29 29 / 0.3) !important;
}
</style>
