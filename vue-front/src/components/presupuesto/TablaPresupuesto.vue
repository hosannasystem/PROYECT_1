<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Upload, Plus, Edit, Delete, Download, Search, EditPen, Check, CircleCheck, Unlock, Clock } from '@element-plus/icons-vue'
import { opcionesPresupuesto, verPresupuesto, guardarPresupuesto, guardarCabecera as enviarCabecera, abrirBase, excelPresupuesto, excelApus, marcarCompraPartida } from '@/api/presupuestos'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { numeroS10, claseNivel, estaDebajo, itemSugerido, nombreProyecto, errorPresupuesto, simboloMoneda, textoContrato, esTym, parcialDe, COLUMNAS_FACTOR, CONTRATOS, MONEDAS } from '@/utils/presupuesto'
import { coincideTexto } from '@/utils/texto'
import ImportarPresupuesto from '@/components/presupuesto/ImportarPresupuesto.vue'
import ImportarApus from '@/components/presupuesto/ImportarApus.vue'
import ConformidadPresupuesto from '@/components/presupuesto/ConformidadPresupuesto.vue'
import EliminarPresupuesto from '@/components/presupuesto/EliminarPresupuesto.vue'
import TablaModificatoria from '@/components/presupuesto/TablaModificatoria.vue'
import EditarPartida from '@/components/presupuesto/EditarPartida.vue'
import HistorialCambios from '@/components/presupuesto/HistorialCambios.vue'
import GastosGenerales from '@/components/presupuesto/GastosGenerales.vue'
import ApuPartida from '@/components/presupuesto/ApuPartida.vue'
import HorasTym from '@/components/presupuesto/HorasTym.vue'
import InsumosPartida from '@/components/presupuesto/InsumosPartida.vue'

/**
 * «Presupuesto base» (hoja «Parte de administrador», formato S10) de cada
 * proyecto y adicional. quien = 'empleado' (residente de obra, Control
 * de proyecto y administrador corporativo: importan, agregan, modifican y eliminan) o
 * 'staff' (gerente: solo ve y descarga). Es lo que las áreas verán al
 * «Seleccionar partida» en los vales.
 *
 * Para modificar o eliminar se hace clic en una fila y luego en el botón.
 * Cada cambio se guarda al momento (todo el presupuesto junto): el sistema
 * vuelve a calcular parciales y total.
 *
 * La pestaña «Gastos generales y resumen» es de GastosGenerales.vue.
 *
 * En el contrato TYM no hay APUs: cada fila lleva cantidad, horas y meses en vez
 * de metrado, y el Excel trae también el gasto general (se suben y se les da conformidad juntos).
 *
 * Nace como borrador: las áreas no pueden usarlo. Con «Dar conformidad» ya
 * pueden, y pasa a la modificatoria: se ve el base junto al editado y cada cambio pide un motivo y queda en el historial.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const route = useRoute()
const router = useRouter()

const proyectos = ref([])
const cargandoOpciones = ref(true)
const proyectoId = ref(null)
const datos = ref(null) // { proyecto, presupuesto, partidas, puede_editar }
const cargando = ref(false)
const buscar = ref('')
const elegida = ref(null)
const tabla = ref(null)
const importando = ref(false)
const importandoApus = ref(false)
const eliminandoTodo = ref(false)
const dandoConformidad = ref(false)
const bajando = ref(false)
const guardando = ref(false)

const proyecto = computed(() => proyectos.value.find((p) => p.id === proyectoId.value) || null)
const puedeEditar = computed(() => !!datos.value?.puede_editar)
const partidas = computed(() => datos.value?.partidas || [])
const filas = computed(() =>
  buscar.value.trim()
    ? partidas.value.filter((p) => coincideTexto(p.descripcion, buscar.value) || coincideTexto(p.item, buscar.value) || coincideTexto(p.centro_costo, buscar.value))
    : partidas.value
)
const vista = ref('directo') // directo | gastos | insumos (con APUs) | horas (solo TYM)
const enInsumos = computed(() => vista.value === 'insumos' && hayApus.value)
const enHoras = computed(() => vista.value === 'horas' && tym.value && partidas.value.length > 0)
const enGastos = computed(() => vista.value === 'gastos' && partidas.value.length > 0)
const enDirecto = computed(() => !enGastos.value && !enHoras.value && !enInsumos.value)
const cab = computed(() => datos.value?.presupuesto || null)
const simbolo = computed(() => simboloMoneda(cab.value?.moneda))
const tym = computed(() => esTym(cab.value?.tipo_contrato))
const fijada = computed(() => !!cab.value?.base_fijada_en)
const diferencia = computed(() => Number(cab.value?.total || 0) - Number(cab.value?.base_total || 0))

async function cargarOpciones() {
  cargandoOpciones.value = true
  try {
    proyectos.value = (await opcionesPresupuesto(props.quien)).proyectos
  } catch {
    ElMessage.error('No se pudo cargar la lista de proyectos.')
  } finally {
    cargandoOpciones.value = false
  }
  const desdeUrl = Number(route.query.proyecto)
  proyectoId.value = proyectos.value.some((p) => p.id === desdeUrl) ? desdeUrl : proyectos.value[0]?.id ?? null
}

async function cargar() {
  elegida.value = null
  datos.value = null
  if (!proyectoId.value) return
  cargando.value = true
  try {
    datos.value = await verPresupuesto(props.quien, proyectoId.value)
    if (enDirecto.value) vista.value = 'directo' // la pestaña que se veía no existe en este presupuesto
  } catch {
    ElMessage.error('No se pudo cargar el presupuesto.')
  } finally {
    cargando.value = false
  }
}

watch(proyectoId, (id) => {
  if (id && Number(route.query.proyecto) !== id) router.replace({ query: { ...route.query, proyecto: id } })
  cargar()
})
onMounted(cargarOpciones)

function alGuardar(nuevos) {
  datos.value = nuevos
  elegida.value = nuevos.partidas.find((p) => p.id === elegida.value?.id) || null
  const p = proyectos.value.find((x) => x.id === nuevos.proyecto.id)
  if (p) {
    p.tiene_presupuesto = nuevos.partidas.length > 0
    p.conforme = !!nuevos.presupuesto?.base_fijada_en
    p.total = nuevos.presupuesto?.total ?? null
    p.moneda = nuevos.presupuesto?.moneda ?? 'PEN'
  }
}

/** Manda TODO el presupuesto con el cambio hecho. Devuelve true si se guardó. */
async function enviar(filasNuevas, cabecera = cab.value) {
  guardando.value = true
  try {
    const numero = (v) => (v === '' || v === undefined ? null : v)
    const limpias = filasNuevas.map((f) => ({
      id: f.id ?? null,
      item: f.item,
      descripcion: f.descripcion,
      centro_costo: f.centro_costo || null,
      unidad: f.unidad || null,
      ...(tym.value ? { cantidad: numero(f.cantidad), horas: numero(f.horas), meses: numero(f.meses) } : { metrado: numero(f.metrado) }),
      precio: numero(f.precio),
    }))
    alGuardar(await guardarPresupuesto(proyectoId.value, { cabecera: cabecera || {}, filas: limpias }))
    return true
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo guardar.'), duration: 7000 })
    return false
  } finally {
    guardando.value = false
  }
}

// ───── Agregar / modificar ítem ─────
const ventanaFila = ref(false)
const editando = ref(null) // fila original (modificar) o null (agregar)
const form = ref({})

function abrirAgregar() {
  editando.value = null
  form.value = {
    item: itemSugerido(elegida.value, partidas.value.map((p) => p.item)),
    centro_costo: '',
    descripcion: '',
    unidad: '',
    metrado: '',
    cantidad: '',
    horas: '',
    meses: '',
    precio: '',
  }
  ventanaFila.value = true
}

function abrirModificar() {
  if (!elegida.value) return ElMessage.warning('Primero haz clic en la fila que quieres modificar.')
  editando.value = elegida.value
  const p = elegida.value
  form.value = { item: p.item, centro_costo: p.centro_costo || '', descripcion: p.descripcion, unidad: p.unidad || '', metrado: p.metrado ?? '', precio: p.precio ?? '' }
  if (tym.value) for (const c of ['cantidad', 'horas', 'meses', 'precio']) form.value[c] = p[c] === null ? '' : String(Number(p[c])) // 200.0000 → 200
  ventanaFila.value = true
}

const esTituloForm = computed(() => (editando.value ? partidas.value.some((p) => p.id !== editando.value.id && estaDebajo(editando.value.item, p.item)) : false))

async function guardarFila() {
  const f = { ...form.value, item: (form.value.item || '').trim(), descripcion: (form.value.descripcion || '').trim() }
  if (!f.item || !f.descripcion) return ElMessage.warning('Escribe el ítem y la descripción.')
  if (esTituloForm.value) {
    f.unidad = ''
    f.metrado = f.cantidad = f.horas = f.meses = ''
    f.precio = ''
  }
  // Si un título cambia de ítem, sus filas de abajo cambian igual (01.02.05 → 01.03.05).
  const viejo = editando.value?.item
  const renumerar = (p) => (viejo && f.item !== viejo && estaDebajo(viejo, p.item) ? { ...p, item: f.item + p.item.slice(viejo.length) } : p)
  const nuevas = editando.value ? partidas.value.map((p) => (p.id === editando.value.id ? { ...p, ...f } : renumerar(p))) : [...partidas.value, f]
  if (await enviar(nuevas)) {
    ventanaFila.value = false
    elegida.value = datos.value.partidas.find((p) => (editando.value ? p.id === editando.value.id : p.item === f.item)) || null
    ElMessage.success(editando.value ? 'Ítem modificado.' : 'Ítem agregado.')
  }
}

// ───── Eliminar ítem ─────
async function eliminar() {
  if (!elegida.value) return ElMessage.warning('Primero haz clic en la fila que quieres eliminar.')
  const p = elegida.value
  const debajo = partidas.value.filter((x) => estaDebajo(p.item, x.item))
  const texto = debajo.length
    ? `«${p.item} ${p.descripcion}» es un título: se eliminará junto con sus ${debajo.length} fila(s) de abajo.`
    : `Se eliminará «${p.item} ${p.descripcion}».`
  try {
    await ElMessageBox.confirm(texto, 'Eliminar ítem', { confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  const quitar = new Set([p.id, ...debajo.map((x) => x.id)])
  if (await enviar(partidas.value.filter((x) => !quitar.has(x.id)))) {
    elegida.value = null
    ElMessage.success('Ítem eliminado.')
  }
}

// ───── Datos del presupuesto (cabecera) ─────
const ventanaCab = ref(false)
const formCab = ref({})
const CAMPOS_CAB = [
  ['codigo', 'Presupuesto (código)', 30],
  ['nombre', 'Nombre del presupuesto', 500],
  ['subpresupuesto_codigo', 'Subpresupuesto (código)', 20],
  ['subpresupuesto_nombre', 'Nombre del subpresupuesto', 300],
  ['cliente', 'Cliente', 300],
  ['lugar', 'Lugar', 300],
]
function abrirCabecera() {
  formCab.value = Object.fromEntries(CAMPOS_CAB.map(([c]) => [c, cab.value?.[c] || '']))
  formCab.value.tipo_contrato = cab.value?.tipo_contrato || proyecto.value?.contrato_proyecto || ''
  formCab.value.moneda = cab.value?.moneda || 'PEN'
  ventanaCab.value = true
}
async function guardarCabecera() {
  guardando.value = true
  try {
    alGuardar(await enviarCabecera(proyectoId.value, formCab.value))
    ventanaCab.value = false
    ElMessage.success('Datos del presupuesto guardados.')
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo guardar.'), duration: 7000 })
  } finally {
    guardando.value = false
  }
}

// ───── Modificatoria: fijar la base, modificar con motivo, historial ─────
const editandoPartida = ref(false)
const partidaEditada = ref(null) // null = nueva
const viendoHistorial = ref(false)
const partidaHistorial = ref(null) // null = todo el presupuesto

async function quitarConformidad() {
  try {
    await ElMessageBox.confirm(
      'El presupuesto volverá a ser un borrador, para corregirlo o subirlo otra vez, y las áreas no podrán usarlo. Solo se puede mientras no haya cambios registrados ni lo use un requerimiento o un vale.',
      'Quitar conformidad',
      { confirmButtonText: 'Quitar conformidad', cancelButtonText: 'Cancelar', type: 'warning' }
    )
  } catch {
    return
  }
  guardando.value = true
  try {
    alGuardar(await abrirBase(proyectoId.value))
    ElMessage.success('El presupuesto vuelve a ser un borrador.')
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo hacer.'), duration: 7000 })
  } finally {
    guardando.value = false
  }
}
function editarPartida(partida) {
  partidaEditada.value = partida
  editandoPartida.value = true
}
function verHistorial(partida = null) {
  partidaHistorial.value = partida
  viendoHistorial.value = true
}

// ───── TYM: «No se compra» (mano de obra, equipos propios). En un título, vale para todas las suyas. ─────
const suyas = computed(() => (elegida.value ? partidas.value.filter((p) => !p.es_titulo && (p.id === elegida.value.id || estaDebajo(elegida.value.item, p.item))) : []))
const algunaSeCompra = computed(() => suyas.value.some((p) => p.se_compra))
async function marcarCompra() {
  guardando.value = true
  try {
    const compra = !algunaSeCompra.value
    alGuardar(await marcarCompraPartida(proyectoId.value, elegida.value.id, compra))
    ElMessage.success(compra ? 'Ya se puede elegir en los requerimientos.' : 'Marcado como «No se compra»: no sale en los requerimientos y se ve aparte en el control del gasto.')
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo hacer.'), duration: 7000 })
  } finally {
    guardando.value = false
  }
}

async function bajarExcel() {
  bajando.value = true
  try {
    descargarArchivo(await excelPresupuesto(props.quien, proyectoId.value), `presupuesto-${proyecto.value?.codigo || ''}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    bajando.value = false
  }
}

// ───── APU de una partida (clic en el precio) y todos los APUs en Excel ─────
const viendoApu = ref(false)
const partidaApu = ref(null)
const hayApus = computed(() => partidas.value.some((p) => p.tiene_apu))
function abrirApu(fila) {
  partidaApu.value = fila
  viendoApu.value = true
}
const bajandoApus = ref(false)
async function bajarApus() {
  bajandoApus.value = true
  try {
    descargarArchivo(await excelApus(props.quien, proyectoId.value), `apus-${proyecto.value?.codigo || ''}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el Excel de los APUs.')
  } finally {
    bajandoApus.value = false
  }
}

function elegir(fila) {
  elegida.value = elegida.value?.id === fila.id ? null : fila
  tabla.value?.setCurrentRow(elegida.value)
}
const claseFila = ({ row }) => [row.es_titulo ? 'fila-titulo' : '', elegida.value?.id === row.id ? 'fila-elegida' : ''].join(' ')
const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' }) : '')
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Presupuesto base</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          Presupuesto (formato S10) de cada proyecto y adicional. Las áreas elegirán de aquí la partida y su centro de costo en los vales de salida.
          <template v-if="!puedeEditar && datos"> Solo para ver.</template>
        </p>
      </div>
      <el-select
        v-model="proyectoId"
        :loading="cargandoOpciones"
        filterable
        placeholder="Elige el proyecto"
        class="w-full sm:w-96"
        data-proyecto
      >
        <el-option v-for="p in proyectos" :key="p.id" :label="nombreProyecto(p)" :value="p.id">
          <span :class="p.es_adicional ? 'pl-4' : 'font-medium'">{{ nombreProyecto(p) }}</span>
          <span class="float-right text-xs text-gray-400 ml-3">{{ p.tiene_presupuesto ? `${simboloMoneda(p.moneda)} ${numeroS10(p.total)}${p.conforme ? '' : ' · borrador'}` : 'sin presupuesto' }}</span>
        </el-option>
      </el-select>
    </div>

    <el-empty v-if="!cargandoOpciones && !proyectos.length" description="No tienes proyectos con presupuesto a tu cargo. Lo ven el residente de obra, Control de proyecto y el administrador corporativo." />

    <div v-else-if="proyectoId" v-loading="cargando || guardando">
      <!-- Cabecera del S10 -->
      <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 mb-3 text-sm" data-cabecera>
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div class="space-y-1 min-w-0 flex-1">
            <div><span class="inline-block w-32 text-gray-500">Presupuesto</span> <b data-cab="codigo">{{ cab?.codigo || '—' }}</b> <span class="font-semibold">{{ cab?.nombre }}</span></div>
            <div><span class="inline-block w-32 text-gray-500">Subpresupuesto</span> <b>{{ cab?.subpresupuesto_codigo || '—' }}</b> {{ cab?.subpresupuesto_nombre }}</div>
            <div><span class="inline-block w-32 text-gray-500">Cliente</span> {{ cab?.cliente || '—' }}</div>
            <div><span class="inline-block w-32 text-gray-500">Lugar</span> {{ cab?.lugar || '—' }}</div>
            <div v-if="cab"><span class="inline-block w-32 text-gray-500">Tipo de contrato</span> <b data-cab="contrato">{{ textoContrato(cab.tipo_contrato) || '—' }}</b></div>
            <div v-if="cab"><span class="inline-block w-32 text-gray-500">Moneda</span> <b data-cab="moneda">{{ cab.moneda }}</b></div>
            <div v-if="cab && !tym"><span class="inline-block w-32 text-gray-500">Jornada</span> <b data-cab="jornada">{{ Number(cab.jornada) }} horas</b></div>
          </div>
          <div class="text-right">
            <el-tag v-if="partidas.length" :type="fijada ? 'success' : 'warning'" effect="dark" class="mb-1" data-estado>{{ fijada ? 'Conforme' : 'Borrador' }}</el-tag>
            <div class="text-gray-500">Costo directo</div>
            <div class="text-xl font-bold text-brand-primary dark:text-white" data-total>{{ simbolo }} {{ numeroS10(cab?.total ?? 0) }}</div>
            <div v-if="fijada" class="text-sm" data-base>
              Presupuesto base: <b data-base-total>{{ simbolo }} {{ numeroS10(cab.base_total) }}</b>
              <div>Diferencia: <b :class="diferencia > 0 ? 'text-red-600' : diferencia < 0 ? 'text-green-700 dark:text-green-400' : ''" data-diferencia-total>{{ diferencia > 0 ? '+' : '' }}{{ numeroS10(diferencia) }}</b></div>
              <div class="text-xs text-gray-400">Conformidad: {{ cab.base_fijada_nombre }} · {{ fechaHora(cab.base_fijada_en) }}</div>
            </div>
            <div v-if="cab?.actualizado_nombre" class="text-xs text-gray-400">Actualizado por {{ cab.actualizado_nombre }} · {{ fechaHora(cab.actualizado_en) }}</div>
            <el-button v-if="puedeEditar" class="mt-2" size="small" :icon="EditPen" data-boton="datos" @click="abrirCabecera">Editar datos</el-button>
          </div>
        </div>
      </div>

      <el-radio-group v-if="partidas.length" v-model="vista" class="mb-3" data-vista>
        <el-radio-button value="directo">Costo directo</el-radio-button>
        <el-radio-button value="gastos" data-vista-gastos>Gastos generales y resumen</el-radio-button>
        <el-radio-button v-if="hayApus" value="insumos">Insumos</el-radio-button>
        <el-radio-button v-if="tym" value="horas">Horas reales</el-radio-button>
      </el-radio-group>
      <GastosGenerales v-if="enGastos && proyecto" :key="proyectoId" :quien="quien" :proyecto="proyecto" :puede-editar="puedeEditar" :tym="tym" />

      <InsumosPartida v-if="enInsumos && proyecto" :quien="quien" :proyecto-id="proyectoId" :codigo="proyecto.codigo" />
      <HorasTym v-if="enHoras && proyecto" :quien="quien" :proyecto-id="proyectoId" :puede-editar="puedeEditar" />

      <el-alert v-if="partidas.length && !fijada && enDirecto" type="warning" show-icon :closable="false" class="mb-3" data-aviso-borrador
        :title="`Borrador: las áreas todavía no pueden usarlo en sus requerimientos y vales. ${puedeEditar ? 'Cuando esté correcto, pulsa «Dar conformidad».' : 'Falta la conformidad de Control de proyecto o del administrador corporativo.'}`" />

      <details v-if="datos?.eliminados?.length && enDirecto" class="text-xs text-gray-500 mb-3" data-eliminados>
        <summary class="cursor-pointer">Presupuestos eliminados en este proyecto ({{ datos.eliminados.length }})</summary>
        <div v-for="x in datos.eliminados" :key="x.id" class="mt-1 pl-4">
          {{ fechaHora(x.eliminado_en) }} · {{ x.eliminado_nombre }} · {{ x.partidas }} partidas por {{ simboloMoneda(x.moneda) }} {{ numeroS10(x.total) }} · Motivo: {{ x.motivo }}
        </div>
      </details>

      <!-- Botones (como la hoja) -->
      <div v-if="enDirecto" class="flex flex-wrap items-center gap-2 mb-3">
        <template v-if="puedeEditar && fijada">
          <el-button type="warning" :icon="Edit" :disabled="!elegida" data-boton="modificar-partida" @click="editarPartida(elegida)">Modificar partida</el-button>
          <el-button type="primary" :icon="Plus" data-boton="agregar-partida" @click="editarPartida(null)">Agregar partida</el-button>
          <el-button v-if="!tym" type="success" plain :icon="Upload" data-boton="importar-apus" @click="importandoApus = true">Subir APUs desde Excel</el-button>
          <el-button v-if="!cab.tiene_cambios" :icon="Unlock" data-boton="abrir-base" @click="quitarConformidad">Quitar conformidad</el-button>
        </template>
        <template v-else-if="puedeEditar">
          <el-button type="success" :icon="Upload" data-boton="importar" @click="importando = true">Subir presupuesto desde Excel</el-button>
          <el-button v-if="!tym" type="success" plain :icon="Upload" :disabled="!partidas.length" data-boton="importar-apus" @click="importandoApus = true">Subir APUs desde Excel</el-button>
          <el-button type="primary" :icon="Plus" data-boton="agregar" @click="abrirAgregar">Agregar ítem</el-button>
          <el-button type="warning" :icon="Edit" :disabled="!elegida" data-boton="modificar" @click="abrirModificar">Modificar</el-button>
          <el-button type="danger" plain :icon="Delete" :disabled="!elegida" data-boton="eliminar" @click="eliminar">Eliminar ítem</el-button>
          <el-button type="success" :icon="CircleCheck" :disabled="!partidas.length" data-boton="fijar-base" @click="dandoConformidad = true">Dar conformidad</el-button>
          <el-button v-if="partidas.length" type="danger" :icon="Delete" data-boton="eliminar-todo" @click="eliminandoTodo = true">Eliminar todo el presupuesto</el-button>
        </template>
        <el-tooltip v-if="puedeEditar && tym" content="Para la mano de obra, los equipos propios y lo demás que no pasa por requerimientos" placement="top">
          <el-button :disabled="!suyas.length" data-boton="no-se-compra-partida" @click="marcarCompra">{{ !elegida || algunaSeCompra ? 'No se compra' : 'Sí se compra' }}</el-button>
        </el-tooltip>
        <el-button v-if="fijada" :icon="Clock" data-boton="historial" @click="verHistorial()">Historial de cambios</el-button>
        <el-button :icon="Download" :loading="bajando" :disabled="!partidas.length" data-boton="excel" @click="bajarExcel">Descargar Excel</el-button>
        <el-button v-if="hayApus" :icon="Download" :loading="bajandoApus" data-boton="excel-apus" @click="bajarApus">Descargar APUs</el-button>
        <div class="flex-1" />
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar por descripción, partida o centro de costo" class="w-full sm:w-80" data-buscar />
      </div>
      <p v-if="puedeEditar && partidas.length && enDirecto" class="text-xs text-gray-500 mb-2">
        <template v-if="fijada">Haz clic en una fila y luego en «Modificar partida».<template v-if="!tym"> Haz clic en el <b>precio</b> para ver o modificar su APU.</template></template>
        <template v-else>Haz clic en una fila para elegirla y luego pulsa «Modificar» o «Eliminar ítem». «Agregar ítem» sugiere el ítem según la fila elegida.<template v-if="!tym"> Haz clic en el <b>precio</b> para ver o modificar su APU.</template></template>
        <b v-if="elegida" class="ml-1" data-elegida>Elegida: {{ elegida.item }} {{ elegida.descripcion }}</b>
      </p>

      <el-empty v-if="!cargando && datos && !partidas.length" :description="puedeEditar ? 'Este proyecto todavía no tiene presupuesto. Impórtalo desde Excel o agrégalo ítem por ítem.' : 'Este proyecto todavía no tiene presupuesto.'" />
      <TablaModificatoria v-else-if="partidas.length && fijada && enDirecto" :tym="tym" :key="proyectoId" :filas="filas" :simbolo="simbolo" :puede-editar="puedeEditar" :elegida="elegida" @elegir="elegir" @apu="abrirApu" @historial="verHistorial" />
      <el-table
        v-else-if="partidas.length && enDirecto"
        ref="tabla"
        :data="filas"
        border
        size="small"
        height="62vh"
        row-key="id"
        :highlight-current-row="puedeEditar"
        :row-class-name="claseFila"
        data-tabla-presupuesto
        @row-click="(f) => puedeEditar && elegir(f)"
      >
        <el-table-column label="Grupo de partida" :width="tym ? 130 : 190" show-overflow-tooltip>
          <template #default="{ row }"><span :class="claseNivel(1)" data-grupo>{{ row.grupo }}</span></template>
        </el-table-column>
        <el-table-column label="Item" :width="tym ? 85 : 120">
          <template #default="{ row }"><span :class="claseNivel(row.nivel)" :data-item="row.item">{{ row.item }}</span></template>
        </el-table-column>
        <el-table-column label="Descripción" :min-width="tym ? 250 : 340">
          <template #default="{ row }">
            <span :class="[claseNivel(row.nivel), row.es_titulo ? 'font-semibold' : '']" :style="{ paddingLeft: `${(row.nivel - 1) * 10}px` }">{{ row.descripcion }}</span> <el-tag v-if="tym && !row.es_titulo && !row.se_compra" size="small" type="info" data-no-se-compra>No se compra</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Und." prop="unidad" :width="tym ? 105 : 70" />
        <template v-if="tym">
          <el-table-column v-for="[campo, texto] in COLUMNAS_FACTOR.horas" :key="campo" :label="texto" width="80" align="right">
            <template #default="{ row }"><span :data-factor="`${row.item}-${campo}`">{{ numeroS10(row[campo], 4) }}</span></template>
          </el-table-column>
        </template>
        <el-table-column v-else label="Metrado" width="105" align="right">
          <template #default="{ row }">{{ numeroS10(row.metrado, 4) }}</template>
        </el-table-column>
        <el-table-column :label="`Precio ${simbolo}`" width="110" align="right">
          <template #default="{ row }">
            <button v-if="!tym && !row.es_titulo && (puedeEditar || row.tiene_apu)" type="button" class="precio-apu" title="Ver su APU" :data-ver-apu="row.item" @click.stop="abrirApu(row)">
              {{ numeroS10(row.precio, 4) || 'APU' }}
            </button>
            <template v-else>{{ numeroS10(row.precio, 4) }}</template>
          </template>
        </el-table-column>
        <el-table-column :label="`Parcial ${simbolo}`" width="125" align="right">
          <template #default="{ row }"><span :class="claseNivel(row.nivel)" :data-parcial="row.item">{{ numeroS10(row.parcial) }}</span></template>
        </el-table-column>
        <el-table-column v-if="!tym" label="APU" width="60" align="center">
          <template #default="{ row }"><el-icon v-if="row.tiene_apu" class="text-green-600" title="El precio sale de su APU" :data-tiene-apu="row.item"><Check /></el-icon></template>
        </el-table-column>
        <el-table-column label="Centro de costo" width="120">
          <template #default="{ row }"><span class="font-semibold" data-cc>{{ row.centro_costo }}</span></template>
        </el-table-column>
      </el-table>
    </div>

    <!-- Agregar / modificar ítem -->
    <el-dialog v-model="ventanaFila" :title="editando ? 'Modificar ítem' : 'Agregar ítem'" width="min(620px, 95vw)" :close-on-click-modal="false">
      <el-form label-position="top" @submit.prevent="guardarFila">
        <div class="grid grid-cols-2 gap-x-4">
          <el-form-item label="Item (números con puntos: 01.01.02)">
            <el-input v-model="form.item" maxlength="40" data-campo="item" />
          </el-form-item>
          <el-form-item label="Centro de costo">
            <el-input v-model="form.centro_costo" maxlength="20" placeholder="Ej. OFI1" data-campo="centro_costo" @input="form.centro_costo = form.centro_costo.toUpperCase()" />
          </el-form-item>
        </div>
        <el-form-item label="Descripción">
          <el-input v-model="form.descripcion" type="textarea" :rows="2" maxlength="500" data-campo="descripcion" />
        </el-form-item>
        <el-alert v-if="esTituloForm" type="info" :closable="false" class="mb-3" :title="`Esta fila es un título (tiene filas debajo): no lleva unidad, ${tym ? 'cantidad' : 'metrado'} ni precio; su parcial es la suma de las de abajo.`" />
        <div v-else class="grid grid-cols-3 gap-x-4">
          <el-form-item label="Und.">
            <el-input v-model="form.unidad" maxlength="20" placeholder="m2, und, m3…" data-campo="unidad" />
          </el-form-item>
          <template v-if="tym">
            <el-form-item v-for="[campo, texto] in COLUMNAS_FACTOR.horas" :key="campo" :label="texto">
              <el-input v-model="form[campo]" inputmode="decimal" :data-campo="campo" />
            </el-form-item>
          </template>
          <el-form-item v-else label="Metrado">
            <el-input v-model="form.metrado" inputmode="decimal" placeholder="0.00" data-campo="metrado" />
          </el-form-item>
          <el-form-item :label="`Precio ${simbolo}`">
            <el-input v-model="form.precio" inputmode="decimal" placeholder="0.00" :disabled="!!editando?.tiene_apu" data-campo="precio" />
            <div v-if="editando?.tiene_apu" class="text-xs text-gray-500 leading-tight mt-1">Sale de su APU.</div>
          </el-form-item>
          <el-form-item v-if="tym" :label="`Subtotal ${simbolo}`"><b data-subtotal-form>{{ numeroS10(parcialDe(form, ['cantidad', 'horas', 'meses'])) }}</b></el-form-item>
        </div>
        <p v-if="tym" class="text-xs text-gray-500">
          Subtotal = cantidad × horas × meses × precio. Si las horas o los meses no se usan, déjalos vacíos. Para un título nuevo deja vacío todo eso. Los números van con punto decimal (1500.50).
        </p>
        <p v-else class="text-xs text-gray-500">
          Para un título nuevo deja vacíos unidad, metrado y precio. El parcial (metrado × precio) y el total los calcula el sistema. Los números van con punto decimal (1500.50).
        </p>
      </el-form>
      <template #footer>
        <el-button @click="ventanaFila = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-boton="guardar-fila" @click="guardarFila">Guardar</el-button>
      </template>
    </el-dialog>

    <!-- Datos del presupuesto -->
    <el-dialog v-model="ventanaCab" title="Datos del presupuesto" width="min(640px, 95vw)" :close-on-click-modal="false">
      <el-form label-position="top">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4">
          <el-form-item label="Tipo de contrato">
            <el-select v-model="formCab.tipo_contrato" placeholder="Elige" data-cab-campo="tipo_contrato">
              <el-option v-for="c in CONTRATOS" :key="c.valor" :label="c.texto" :value="c.valor" :disabled="partidas.length > 0 && esTym(c.valor) !== tym" />
            </el-select>
          </el-form-item>
          <el-form-item label="Moneda">
            <el-select v-model="formCab.moneda" data-cab-campo="moneda">
              <el-option v-for="m in MONEDAS" :key="m.valor" :label="m.texto" :value="m.valor" />
            </el-select>
          </el-form-item>
        </div>
        <p class="text-xs text-gray-500 -mt-2 mb-3">Cambiar la moneda no convierte los precios: solo cambia el símbolo.</p>
        <el-form-item v-for="[campo, texto, max] in CAMPOS_CAB" :key="campo" :label="texto">
          <el-input v-model="formCab[campo]" :maxlength="max" :type="max > 300 ? 'textarea' : 'text'" :rows="2" :data-cab-campo="campo" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="ventanaCab = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-boton="guardar-datos" @click="guardarCabecera">Guardar</el-button>
      </template>
    </el-dialog>

    <ApuPartida v-model="viendoApu" :quien="quien" :proyecto="proyecto" :partida="partidaApu" :puede-editar="puedeEditar" :con-motivo="fijada" @guardado="alGuardar" />
    <EditarPartida v-if="puedeEditar" :tym="tym" v-model="editandoPartida" :proyecto="proyecto" :partida="partidaEditada" :cerca="elegida" :partidas="partidas" :simbolo="simbolo" @guardado="alGuardar" @apu="abrirApu" />
    <HistorialCambios v-model="viendoHistorial" :quien="quien" :proyecto="proyecto" :partida="partidaHistorial" :simbolo="simbolo" />
    <ImportarApus v-if="puedeEditar" v-model="importandoApus" :proyecto="proyecto" :presupuesto="cab" :partidas="partidas" @guardado="alGuardar" />
    <ConformidadPresupuesto v-if="puedeEditar" v-model="dandoConformidad" :proyecto="proyecto" :presupuesto="cab" :partidas="partidas" :tym="tym" @guardado="alGuardar" />
    <EliminarPresupuesto v-if="puedeEditar" v-model="eliminandoTodo" :proyecto="proyecto" :presupuesto="cab" :partidas="partidas" @guardado="alGuardar" @descargar="bajarExcel" />
    <ImportarPresupuesto v-if="puedeEditar" v-model="importando" :proyecto="proyecto" :presupuesto="cab" @guardado="alGuardar" />
  </div>
</template>

<style scoped>
.precio-apu {
  color: var(--el-color-primary);
  text-decoration: underline;
  text-underline-offset: 2px;
  cursor: pointer;
}
:deep(.fila-titulo td) {
  background: rgb(249 250 251);
}
:global(.dark) :deep(.fila-titulo td) {
  background: rgb(31 41 55 / 0.5);
}
:deep(.fila-elegida td) {
  background: rgb(254 243 199) !important;
}
:global(.dark) :deep(.fila-elegida td) {
  background: rgb(120 53 15 / 0.4) !important;
}
:deep(.el-table__row) {
  cursor: pointer;
}
</style>
