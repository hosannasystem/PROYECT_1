<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Upload, EditPen, Edit, Plus, Delete, CircleCheck, Unlock, Clock, Download } from '@element-plus/icons-vue'
import { verGastos, guardarResumenPresupuesto, eliminarGasto, fijarGastos, abrirGastos, excelGastos, marcarCompraGasto } from '@/api/presupuestos'
import { numeroS10, simboloMoneda, errorPresupuesto } from '@/utils/presupuesto'
import { descargarArchivo } from '@/utils/descargarArchivo'
import TablaGastos from '@/components/presupuesto/TablaGastos.vue'
import ImportarGastos from '@/components/presupuesto/ImportarGastos.vue'
import TablaGastosModificatoria from '@/components/presupuesto/TablaGastosModificatoria.vue'
import EditarGasto from '@/components/presupuesto/EditarGasto.vue'
import HistorialCambios from '@/components/presupuesto/HistorialCambios.vue'
import MotivoCambio from '@/components/presupuesto/MotivoCambio.vue'

/**
 * Gastos generales del presupuesto y su resumen: costo directo + gastos
 * generales + utilidad + otros costos + IGV. Se suben desde Excel o se
 * escriben fila por fila. Con «Dar conformidad» queda el base a la
 * vista y cada cambio (también la utilidad) pide motivo y va al historial.
 */
const props = defineProps({
  quien: { type: String, default: 'empleado' },
  proyecto: { type: Object, required: true },
  puedeEditar: { type: Boolean, default: false },
  tym: { type: Boolean, default: false }, // se suben y se fijan junto con el costo directo
})

const datos = ref(null)
const cargando = ref(false)
const importando = ref(false)
const simbolo = computed(() => simboloMoneda(datos.value?.moneda))
const r = computed(() => datos.value?.resumen)
const base = computed(() => datos.value?.resumen_base)
const fijados = computed(() => !!datos.value?.fijados_en)
const elegida = ref(null)
const lineas = computed(() => [
  { id: 'costo_directo', texto: 'Costo directo', monto: r.value.costo_directo },
  { id: 'gastos_generales', texto: 'Gastos generales', detalle: r.value.gastos_generales && r.value.gastos_porcentaje ? `${numeroS10(r.value.gastos_porcentaje)} %` : '', monto: r.value.gastos_generales, falta: 'sin subir' },
  { id: 'utilidad', texto: 'Utilidad', detalle: r.value.utilidad_porcentaje ? `${numeroS10(r.value.utilidad_porcentaje, 4)} %` : '', monto: r.value.utilidad_porcentaje === null ? null : r.value.utilidad, falta: 'sin escribir' },
  { id: 'otros_costos', texto: 'Otros costos', monto: r.value.otros_costos },
  { id: 'subtotal', texto: 'Subtotal', monto: r.value.subtotal, fuerte: true },
  { id: 'igv', texto: 'IGV', detalle: '18 %', monto: r.value.igv },
  { id: 'total', texto: 'Total', monto: r.value.total, fuerte: true },
])

async function cargar() {
  cargando.value = true
  try {
    elegida.value = null
    datos.value = await verGastos(props.quien, props.proyecto.id)
  } catch {
    ElMessage.error('No se pudieron cargar los gastos generales.')
  } finally {
    cargando.value = false
  }
}
watch(() => props.proyecto.id, cargar, { immediate: true })

function alGuardar(nuevos) {
  datos.value = nuevos
  elegida.value = nuevos.gastos.find((g) => g.id === elegida.value?.id) || null
}
const elegir = (fila) => (elegida.value = elegida.value?.id === fila.id ? null : fila)

const editandoGasto = ref(false)
const gastoEditado = ref(null) // null = nuevo
function editarGasto(gasto) {
  gastoEditado.value = gasto
  editandoGasto.value = true
}
const viendoHistorial = ref(false)
const gastoHistorial = ref(null) // null = todos
function verHistorial(gasto = null) {
  gastoHistorial.value = gasto
  viendoHistorial.value = true
}

/** Pregunta y, si acepta, hace el cambio. */
async function confirmar(titulo, texto, boton, hacer, hecho) {
  try {
    await ElMessageBox.confirm(texto, titulo, { confirmButtonText: boton, cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  cargando.value = true
  try {
    alGuardar(await hacer(props.proyecto.id))
    ElMessage.success(hecho)
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo hacer.'), duration: 7000 })
  } finally {
    cargando.value = false
  }
}
function eliminar() {
  const g = elegida.value
  const debajo = datos.value.gastos.filter((x) => x.item.startsWith(`${g.item}.`)).length
  confirmar('Eliminar gasto', `Se eliminará «${g.item} ${g.descripcion}»${debajo ? ` junto con sus ${debajo} fila(s) de abajo` : ''}.`, 'Eliminar', (id) => eliminarGasto(id, g.id), 'Gasto eliminado.')
}
// «No se compra»: sueldos y otros que no pasan por requerimientos. En un grupo, vale para todos los suyos.
const suyos = computed(() => (elegida.value ? datos.value.gastos.filter((g) => !g.es_titulo && (g.id === elegida.value.id || g.item.startsWith(`${elegida.value.item}.`))) : []))
const algunoSeCompra = computed(() => suyos.value.some((g) => g.se_compra))
async function marcarCompra() {
  cargando.value = true
  try {
    const compra = !algunoSeCompra.value
    alGuardar(await marcarCompraGasto(props.proyecto.id, elegida.value.id, compra))
    ElMessage.success(compra ? 'Ya se puede elegir en los requerimientos.' : 'Marcado como «No se compra»: no sale en los requerimientos y se ve aparte en el control del gasto.')
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo hacer.'), duration: 7000 })
  } finally {
    cargando.value = false
  }
}
const fijar = () =>
  confirmar(
    'Dar conformidad a los gastos generales',
    `Los gastos generales quedarán en ${simbolo.value} ${numeroS10(r.value.gastos_generales)} y la utilidad en ${numeroS10(r.value.utilidad_porcentaje, 4)} %, como base. Ya se podrán cargar requerimientos a ellos. Desde ahora cada cambio pedirá su motivo y quedará en el historial. Hazlo cuando ya estén completos.`,
    'Dar conformidad',
    fijarGastos,
    'Gastos generales conformes.'
  )
const abrir = () => confirmar('Quitar la conformidad de los gastos generales', 'Volverán a ser un borrador, para corregirlos o subirlos otra vez. Solo se puede mientras no haya cambios registrados ni requerimientos cargados a ellos.', 'Quitar conformidad', abrirGastos, 'Los gastos generales vuelven a ser un borrador.')

const bajando = ref(false)
async function bajarExcel() {
  bajando.value = true
  try {
    descargarArchivo(await excelGastos(props.quien, props.proyecto.id), `gastos-generales-${props.proyecto.codigo}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    bajando.value = false
  }
}

const editando = ref(false)
const motivo = ref('')
const documento = ref('')
const guardando = ref(false)
const form = ref({})
function abrirResumen() {
  form.value = { utilidad_porcentaje: r.value.utilidad_porcentaje === null ? '' : String(Number(r.value.utilidad_porcentaje)), otros_costos: String(Number(r.value.otros_costos)) }
  motivo.value = ''
  documento.value = ''
  editando.value = true
}
async function guardarResumen() {
  if (fijados.value && !motivo.value.trim()) return ElMessage.warning('Escribe el motivo del cambio.')
  guardando.value = true
  try {
    datos.value = await guardarResumenPresupuesto(props.proyecto.id, { ...form.value, ...(fijados.value ? { motivo: motivo.value, documento: documento.value } : {}) })
    editando.value = false
    ElMessage.success('Resumen guardado.')
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo guardar.'), duration: 7000 })
  } finally {
    guardando.value = false
  }
}
const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' }) : '')
</script>

<template>
  <div v-loading="cargando" class="min-h-40" data-gastos-generales>
    <template v-if="datos">
      <div class="flex flex-wrap items-center gap-2 mb-3">
        <template v-if="puedeEditar">
          <el-button v-if="!fijados && !tym" type="success" :icon="Upload" data-boton="importar-gastos" @click="importando = true">Subir gastos generales desde Excel</el-button>
          <el-button type="primary" :icon="Plus" data-boton="agregar-gasto" @click="editarGasto(null)">Agregar gasto</el-button>
          <el-button type="warning" :icon="Edit" :disabled="!elegida" data-boton="modificar-gasto" @click="editarGasto(elegida)">Modificar gasto</el-button>
          <el-tooltip content="Para sueldos y otros gastos que no pasan por requerimientos" placement="top">
            <el-button :disabled="!suyos.length" data-boton="no-se-compra" @click="marcarCompra">{{ !elegida || algunoSeCompra ? 'No se compra' : 'Sí se compra' }}</el-button>
          </el-tooltip>
          <template v-if="!fijados">
            <el-button type="danger" plain :icon="Delete" :disabled="!elegida" data-boton="eliminar-gasto" @click="eliminar">Eliminar gasto</el-button>
            <el-button v-if="!tym" type="success" plain :icon="CircleCheck" :disabled="!datos.gastos.length" data-boton="fijar-gastos" @click="fijar">Dar conformidad a los gastos generales</el-button>
          </template>
          <el-button v-else-if="!datos.tiene_cambios && !tym" :icon="Unlock" data-boton="abrir-gastos" @click="abrir">Quitar conformidad</el-button>
        </template>
        <el-button v-if="fijados" :icon="Clock" data-boton="historial-gastos" @click="verHistorial()">Historial de cambios</el-button>
        <el-button :icon="Download" :loading="bajando" :disabled="!datos.gastos.length" data-boton="excel-gastos" @click="bajarExcel">Descargar Excel</el-button>
      </div>
      <el-tag v-if="datos.gastos.length" :type="fijados ? 'success' : 'warning'" class="mb-2" data-estado-gastos>{{ fijados ? 'Gastos generales conformes' : 'Gastos generales en borrador: todavía no se puede cargar requerimientos a ellos' }}</el-tag>
      <p v-if="puedeEditar && datos.gastos.length" class="text-xs text-gray-500 mb-2">
        Haz clic en una fila y luego en «Modificar gasto».<template v-if="fijados"> Para quitar un gasto, pon su cantidad en 0.</template>
        <b v-if="elegida" class="ml-1" data-gasto-elegido>Elegido: {{ elegida.item }} {{ elegida.descripcion }}</b>
      </p>
      <div class="grid gap-4 items-start" :class="fijados ? '' : 'min-[1750px]:grid-cols-[minmax(0,1fr)_360px]'">
        <TablaGastosModificatoria v-if="fijados" :tym="tym" class="order-2 min-w-0" :filas="datos.gastos" :simbolo="simbolo" :puede-editar="puedeEditar" :elegida="elegida" @elegir="elegir" @historial="verHistorial" />
        <TablaGastos v-else-if="datos.gastos.length" :modelo="tym ? 'dias' : 'gg'" :puede-elegir="puedeEditar" :elegida="elegida" @elegir="elegir" :filas="datos.gastos" :simbolo="simbolo" class="order-2 min-[1750px]:order-1" />
        <el-empty v-else class="order-2 min-[1750px]:order-1" :description="puedeEditar ? `Todavía no hay gastos generales. ${tym ? 'Se suben en «Costo directo», con el Excel TYM' : 'Súbelos desde Excel'} o agrégalos uno por uno.` : 'Todavía no hay gastos generales.'" />

        <div class="order-1 w-full rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 text-sm" :class="fijados ? 'max-w-2xl' : 'min-[1750px]:order-2 max-w-xl'" data-resumen>
          <div class="flex items-center justify-between mb-2">
            <h3 class="font-semibold">Resumen del presupuesto</h3>
            <el-button v-if="puedeEditar" size="small" :icon="EditPen" data-boton="editar-resumen" @click="abrirResumen">Editar</el-button>
          </div>
          <div v-if="base" class="flex justify-end gap-3 text-xs text-gray-500 pb-1"><span class="w-32 sm:w-36 text-right">Base</span><span class="w-32 sm:w-36 text-right">Editado</span></div>
          <div v-for="l in lineas" :key="l.id" class="flex gap-3 py-1.5 border-t border-gray-100 dark:border-gray-700" :class="l.fuerte ? 'font-bold' : ''">
            <span class="flex-1">{{ l.texto }} <span v-if="l.detalle" class="text-xs text-gray-500 font-normal">({{ l.detalle }})</span></span>
            <span v-if="base" class="w-32 sm:w-36 text-right whitespace-nowrap text-gray-500" :data-resumen-base="l.id">{{ simbolo }} {{ numeroS10(base[l.id]) }}<span v-if="l.id === 'utilidad'" class="block text-xs font-normal">{{ numeroS10(base.utilidad_porcentaje, 4) }} %</span></span>
            <span v-if="l.monto === null" class="text-gray-400" :data-resumen-monto="l.id">{{ l.falta }}</span>
            <span v-else class="whitespace-nowrap text-right" :class="[base ? 'w-32 sm:w-36' : '', base && Number(base[l.id]) !== Number(l.monto) ? 'text-amber-700 dark:text-amber-400' : '']" :data-resumen-monto="l.id">{{ simbolo }} {{ numeroS10(l.monto) }}</span>
          </div>
          <p v-if="fijados" class="text-xs text-gray-400 mt-2">Gastos generales conformes: {{ datos.fijados_nombre }} · {{ fechaHora(datos.fijados_en) }}</p>
          <p v-if="datos.actualizado_nombre" class="text-xs text-gray-400" :class="fijados ? '' : 'mt-2'">Actualizado por {{ datos.actualizado_nombre }} · {{ fechaHora(datos.actualizado_en) }}</p>
        </div>
      </div>
    </template>

    <el-dialog v-model="editando" title="Utilidad y otros costos" width="min(520px, 95vw)" :close-on-click-modal="false">
      <el-form label-position="top" @submit.prevent="guardarResumen">
        <el-form-item label="Utilidad (% del costo directo)">
          <el-input v-model="form.utilidad_porcentaje" inputmode="decimal" data-resumen-campo="utilidad"><template #append>%</template></el-input>
        </el-form-item>
        <el-form-item :label="`Otros costos ${simbolo}`">
          <el-input v-model="form.otros_costos" inputmode="decimal" data-resumen-campo="otros" />
        </el-form-item>
        <MotivoCambio v-if="fijados" v-model:motivo="motivo" v-model:documento="documento" />
      </el-form>
      <template #footer>
        <el-button @click="editando = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-boton="guardar-resumen" @click="guardarResumen">Guardar</el-button>
      </template>
    </el-dialog>
    <ImportarGastos v-if="puedeEditar" v-model="importando" :proyecto="proyecto" :resumen="r" :simbolo="simbolo" @guardado="alGuardar" />
    <EditarGasto v-if="puedeEditar" v-model="editandoGasto" :proyecto="proyecto" :gasto="gastoEditado" :cerca="elegida" :gastos="datos?.gastos" :simbolo="simbolo" :con-motivo="fijados" :tym="tym" @guardado="alGuardar" />
    <HistorialCambios v-model="viendoHistorial" gastos :quien="quien" :proyecto="proyecto" :partida="gastoHistorial" :simbolo="simbolo" />
  </div>
</template>
