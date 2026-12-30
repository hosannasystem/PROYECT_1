<script setup>
import { ref, reactive, computed, watch, onMounted, provide } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowLeft, Download, Check, Promotion, Delete, CircleCheck, ChatLineSquare, Search } from '@element-plus/icons-vue'
import { verReporte, guardarReporte, eliminarReporte, revisarReporte, descargarReporte } from '@/api/reportesDiarios'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { numeroS10, nombreProyecto } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { useFiltrosColumna } from '@/composables/useFiltrosColumna'
import FiltroColumna from '@/components/presupuesto/FiltroColumna.vue'
import HorasReporte from './HorasReporte.vue'
import ConsumoPartida from './ConsumoPartida.vue'
import PersonalDelDia from './PersonalDelDia.vue'
import PasarPersonal from './PasarPersonal.vue'
import FotosReporte from './FotosReporte.vue'
import ComentariosReporte from './ComentariosReporte.vue'
import { ESTADOS_REPORTE, fechaConDia, fechaHora, avanceDe, estadoPartida, fechasAntes, metradoEscrito, repartoPersonal, avisosPersonal, conVale, consumeDeMas } from '@/utils/reporteDiario'
import { useAuthStore } from '@/stores/AuthStore'

/** El reporte de un día: las partidas que tocan, su metrado de hoy y la revisión de Control de proyecto. */
const props = defineProps({
  quien: { type: String, default: 'empleado' },
  proyecto: { type: Object, required: true },
  fecha: { type: String, required: true },
})
const emit = defineEmits(['volver'])
const authStore = useAuthStore()
const datos = ref(null)
const falla = ref('')
const cargando = ref(true)
const ocupado = ref(false)
const bajando = ref(null) // pdf | excel
const escrito = reactive({}) // id de la partida => { metrado, motivo, horas, cuadrilla y refuerzo (su motivo): { [clave]: texto }, otros: [recurso agregado],
// personal: { [clave del cargo]: [{ trabajador_id, nombre, horas }] }, insumos: { [clave]: texto }, herramientas: [{ nombre, cantidad }] }
const errores = ref({}) // id de la partida => mensaje
const erroresHoras = ref({})
const erroresInsumos = ref({})
const hoja = ref('metrados') // metrados | horas | fotos | comentarios
const cuadroComentarios = ref(null)
const cuadroFotos = ref(null)
const vioFotos = ref(false) // se cargan recién al abrir su hoja
watch(hoja, (h) => { if (h === 'fotos') vioFotos.value = true })
const agregadas = ref([])
const porAgregar = ref(null)
const mostrar = ref('todas') // todas | programada | atrasada | escritas
const grupo = ref('')
const buscar = ref('')
const escritas = ref([]) // las que tenían metrado al elegir ese filtro: no desaparecen al borrarlo para corregir
watch(mostrar, (m) => { if (m === 'escritas') escritas.value = conMetrado.value.map((p) => p.id) })
const consumo = ref(null) // la partida de la ventana
const verConsumo = ref(false)
let guardado = ''

const r = computed(() => datos.value?.reporte)
const abierto = computed(() => !datos.value?.cerrado && (!r.value || ['borrador', 'observado'].includes(r.value.estado)))
const edita = computed(() => !!datos.value?.puede_llenar && abierto.value)
/** Al llenar: lo que toca y lo escrito. Al mirar: solo lo reportado (si no hay reporte, lo que tocaba). */
const filas = computed(() => {
  const ps = datos.value?.partidas || []
  if (!edita.value && r.value) return ps.filter((p) => p.hoy !== null)
  return ps.filter((p) => p.tipo || p.hoy !== null || agregadas.value.includes(p.id))
})
const grupos = computed(() => [...new Set(filas.value.map((p) => p.grupo))])
const comparable = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase()
/** Filtros en los encabezados: solo lo que no cambia al escribir, para que una fila no desaparezca mientras se llena. */
const COLUMNAS = [
  { clave: 'grupo', titulo: 'Grupo de partida' },
  { clave: 'item', titulo: 'Partida' },
  { clave: 'descripcion', titulo: 'Descripción' },
  { clave: 'unidad', titulo: 'Und.' },
  { clave: 'metrado', titulo: 'Metrado base', numero: true },
  { clave: 'anterior', titulo: 'Anterior', numero: true },
]
const { filtros, filtradas, opciones, filtrar, quitarFiltros, cuantosFiltros } = useFiltrosColumna(filas, COLUMNAS)
function encabezado(clave) {
  const c = COLUMNAS.find((x) => x.clave === clave)
  return { titulo: c.titulo, clave, numero: !!c.numero, modelValue: filtros.value[clave] || null, opciones: () => opciones(c) }
}
const visibles = computed(() => {
  const t = comparable(buscar.value.trim())
  return filtradas.value.filter((p) => (mostrar.value === 'todas' || (mostrar.value === 'escritas' ? escritas.value.includes(p.id) : p.tipo === mostrar.value))
    && (!grupo.value || p.grupo === grupo.value) && (!t || comparable(`${p.item} ${p.descripcion}`).includes(t)))
})
const filtrado = computed(() => mostrar.value !== 'todas' || !!grupo.value || !!buscar.value.trim() || cuantosFiltros.value > 0)
function sinFiltros() {
  mostrar.value = 'todas'
  grupo.value = buscar.value = ''
  quitarFiltros()
}
const cuantas = (tipo) => filas.value.filter((p) => p.tipo === tipo).length
const otras = computed(() => (datos.value?.partidas || []).filter((p) => !filas.value.includes(p)))
const conMetrado = computed(() => (datos.value?.partidas || []).filter((p) => (edita.value ? metradoEscrito(escrito[p.id]?.metrado) > 0 : p.hoy !== null)))
const conHoras = computed(() => (edita.value ? conMetrado.value : conMetrado.value.filter((p) => p.horas.length)))
const vacio = (v) => !String(v ?? '').trim()
/** Cargos y equipos del APU sin horas escritas; un detalle no se exige, y si tiene horas, tampoco su original. */
const faltanHoras = (p) => p.recursos.filter((x) => !x.detalle && [x, ...p.recursos.filter((d) => d.detalle_de === x.clave)].every((r) => vacio(escrito[p.id].horas[r.clave]))).length
const obligatorios = (p) => p.insumos_partida.filter((x) => x.obligatorio && conVale(x))
const hayDeMas = (p) => p.insumos_partida.some((x) => consumeDeMas(x, escrito[p.id].insumos[x.clave]))
const faltanEn = (p) => datos.value.regulariza ? 0 : faltanHoras(p) + obligatorios(p).filter((x) => vacio(escrito[p.id].insumos[x.clave])).length
const porLlenar = computed(() => (edita.value && !datos.value.regulariza ? conMetrado.value.reduce((n, p) => n + faltanHoras(p), 0) : 0))
const tieneConsumo = (p) => (edita.value ? metradoEscrito(escrito[p.id]?.metrado) > 0 : p.horas.length + p.insumos.length + p.herramientas.length > 0)
function abrirConsumo(p) {
  if (!tieneConsumo(p)) return
  consumo.value = p
  verConsumo.value = true
}
/** Las horas de cada trabajador en todas las partidas del día, contra su tareo. */
const reparto = computed(() => repartoPersonal(datos.value?.personal || [], conMetrado.value.flatMap((p) => {
  const cargos = Object.fromEntries([...p.recursos, ...p.horas, ...escrito[p.id].otros].map((x) => [x.clave, x.descripcion]))
  const gente = edita.value ? Object.entries(escrito[p.id].personal).flatMap(([clave, g]) => g.map((x) => ({ ...x, clave }))) : p.personal
  return gente.map((x) => ({ trabajador_id: x.trabajador_id, horas: x.horas, item: p.item, cargo: cargos[x.clave] }))
})))
const avisos = computed(() => avisosPersonal(datos.value?.personal || [], reparto.value))
const foto = () => JSON.stringify(Object.entries(escrito).filter(([, x]) => String(x.metrado).trim() !== '').map(([id, x]) => [id, x.metrado, x.motivo, ...[x.horas, x.cuadrilla, x.refuerzo].map((y) => Object.entries(y).filter(([, h]) => !vacio(h))), Object.entries(x.personal).filter(([, g]) => g.length), Object.entries(x.insumos).filter(([, n]) => !vacio(n)), x.herramientas.filter((h) => !vacio(h.nombre) || !vacio(h.cantidad))]))
const sucio = () => (edita.value && foto() !== guardado) || !!cuadroComentarios.value?.sucio()
const sinComentar = computed(() => (datos.value?.comentarios || []).filter((x) => !x.texto).map((x) => x.titulo))

const cuenta = (p) => avanceDe(p, edita.value ? escrito[p.id]?.metrado : p.hoy)
/** Lo que falta para el metrado del presupuesto, sin contar lo de hoy. */
const quedan = (p) => -avanceDe(p, '').sobra
function exceso(p) {
  const [n, hoy, por] = [(x) => numeroS10(x, 4), edita.value ? escrito[p.id].metrado : p.hoy, `se pasa por ${numeroS10(cuenta(p).sobra, 4)}`]
  const puso = `${edita.value ? 'escribiste' : 'se reportó'} ${n(hoy)}`
  if (Number(p.posterior) > 0) return `El presupuesto tiene ${n(p.metrado)}; en otros días ya se reportó ${n(Number(p.anterior) + Number(p.posterior))} (${n(p.posterior)} después de este) y ${puso}: ${por}. Si es lo mismo, corrige el otro día.`
  if (!(Number(p.anterior) > 0)) return `El presupuesto tiene ${n(p.metrado)} y ${puso}: ${por}.`
  return `Ya se reportó ${n(p.anterior)} en días anteriores (${fechasAntes(p)}). ${quedan(p) > 0 ? `Quedaban ${n(quedan(p))}` : 'Ya no quedaba nada'} y ${puso}: ${por}.`
}
function usarQuedan(p) {
  escrito[p.id].metrado = String(quedan(p))
  delete errores.value[p.id]
}
const pase = ref(null)
provide('pasarPersonal', (origen) => pase.value?.abrir(origen))
/** Cambió el personal de esas partidas: sus errores ya no valen y se ven aunque no tocaran ese día. */
function pasado(ids) {
  for (const id of ids) {
    delete erroresHoras.value[id]
    if (!agregadas.value.includes(id)) agregadas.value.push(id)
  }
}
const limpio = (n) => (n === null ? '' : String(Number(n)))

function poner(d) {
  datos.value = d
  errores.value = {}
  erroresHoras.value = {}
  erroresInsumos.value = {}
  agregadas.value = []
  mostrar.value = 'todas'
  Object.keys(escrito).forEach((k) => delete escrito[k])
  d.partidas.forEach((p) => (escrito[p.id] = {
    metrado: limpio(p.hoy), motivo: p.motivo || '',
    horas: Object.fromEntries(p.horas.map((h) => [h.clave, limpio(h.reales)])),
    cuadrilla: Object.fromEntries(p.horas.map((h) => [h.clave, limpio(h.cuadrilla_real)])),
    refuerzo: Object.fromEntries(p.horas.map((h) => [h.clave, h.motivo_refuerzo || ''])),
    otros: p.horas.filter((h) => !p.recursos.some((x) => x.clave === h.clave)),
    personal: Object.fromEntries([...p.recursos, ...p.horas].map((h) => [h.clave, p.personal.filter((x) => x.clave === h.clave).map((x) => ({ trabajador_id: x.trabajador_id, nombre: x.nombre, horas: limpio(x.horas) }))])),
    // Sin vale, su casilla está cerrada: lo que tuviera un borrador de antes no vale.
    insumos: Object.fromEntries(p.insumos.filter((x) => conVale(p.insumos_partida.find((y) => y.clave === x.clave))).map((x) => [x.clave, limpio(x.cantidad)])),
    herramientas: p.herramientas.map((h) => ({ nombre: h.nombre, cantidad: limpio(h.cantidad) })),
  }))
  guardado = foto()
}
onMounted(async () => {
  try {
    poner(await verReporte(props.quien, props.proyecto.id, props.fecha))
  } catch (e) {
    falla.value = mensaje(e, 'No se pudo cargar el reporte.')
  } finally {
    cargando.value = false
  }
})
const mensaje = (e, porDefecto) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || porDefecto

/** Fotos y comentarios se guardan aparte: no se toca lo que se está escribiendo en metrados y horas. */
function anexos(d) {
  datos.value = { ...datos.value, reporte: d.reporte, fotos: d.fotos, comentarios: d.comentarios }
}
function agregar(id) {
  agregadas.value.push(id)
  porAgregar.value = null
  sinFiltros()
}
async function hacer(accion, listo) {
  ocupado.value = true
  try {
    await cuadroFotos.value?.listo()
    poner(await accion())
    ElMessage.success(listo)
    authStore.fetchUser().catch(() => {}) // el aviso del menú
    return true
  } catch (e) {
    ElMessage.error(mensaje(e, 'No se pudo hacer.'))
    return e
  } finally {
    ocupado.value = false
  }
}
async function guardar(enviar) {
  const conValor = Object.entries(escrito).filter(([, x]) => String(x.metrado).trim() !== '')
  const mal = conValor.filter(([, x]) => Number.isNaN(metradoEscrito(x.metrado)))
  if (mal.length) {
    errores.value = Object.fromEntries(mal.map(([id]) => [id, 'Escribe un número, con punto y hasta 4 decimales.']))
    sinFiltros()
    hoja.value = 'metrados'
    return ElMessage.error('Hay metrados mal escritos.')
  }
  if (enviar && !(await preguntar('Control de proyecto lo revisará y ya no lo podrás cambiar, salvo que lo observe. ¿Enviar el reporte?', 'Enviar'))) return
  const lista = conValor.map(([id, x]) => ({ partida_id: Number(id), metrado: String(x.metrado).trim(), motivo: x.motivo, horas: [...new Set([...Object.keys(x.horas), ...Object.keys(x.cuadrilla)])].map((clave) => ({ clave, horas: String(x.horas[clave] ?? '').trim(), cuadrilla: String(x.cuadrilla[clave] ?? '').trim(), motivo: (x.refuerzo[clave] || '').trim() })),
    personal: Object.entries(x.personal).flatMap(([clave, g]) => g.map((t) => ({ clave, trabajador_id: t.trabajador_id, horas: String(t.horas).trim() }))),
    insumos: Object.entries(x.insumos).map(([clave, cantidad]) => ({ clave, cantidad: String(cantidad).trim() })), herramientas: x.herramientas }))
  const e = await hacer(() => guardarReporte(props.proyecto.id, props.fecha, lista, r.value?.cambios ?? 0, enviar), enviar ? 'Reporte enviado a Control de proyecto.' : 'Guardado.')
  if (e === true) return
  errores.value = {}
  erroresHoras.value = {}
  erroresInsumos.value = {}
  for (const [clave, m] of Object.entries(e?.response?.data?.errors || {})) {
    const n = clave.match(/^filas\.(\d+)\.(horas|insumos)?/)
    if (n) ({ horas: erroresHoras, insumos: erroresInsumos }[n[2]] || errores).value[lista[n[1]].partida_id] = m[0]
  }
  if (Object.keys(errores.value).length) {
    sinFiltros()
    hoja.value = 'metrados'
  } else if (Object.keys(erroresHoras.value).length) hoja.value = 'horas'
  else if (Object.keys(erroresInsumos.value).length) {
    sinFiltros()
    hoja.value = 'metrados'
    abrirConsumo(datos.value.partidas.find((p) => erroresInsumos.value[p.id]))
  } else if (e?.response?.data?.errors?.fotos) hoja.value = 'fotos'
}
async function preguntar(texto, boton, tipo = 'warning') {
  try {
    await ElMessageBox.confirm(texto, boton, { confirmButtonText: boton, cancelButtonText: 'Volver', type: tipo })
    return true
  } catch {
    return false
  }
}
async function eliminar() {
  if (await preguntar('Se borra lo guardado de este día. ¿Continuar?', 'Eliminar')) hacer(() => eliminarReporte(props.proyecto.id, props.fecha, r.value.cambios), 'Reporte eliminado.')
}
async function aprobar() {
  if (cuadroComentarios.value?.sucio()) {
    hoja.value = 'comentarios'
    return ElMessage.warning('Guarda primero tu comentario: después de aprobar ya no se podrá escribir.')
  }
  if (await preguntar(`Estos metrados quedan como avance de la obra.${sinComentar.value.length ? ` Falta el comentario de: ${sinComentar.value.join(', ')}. Después de aprobar ya no se podrá escribir.` : ''}${datos.value.correos_obra.length ? ` El PDF se enviará a: ${datos.value.correos_obra.join(', ')}${datos.value.fotos.length ? ', y las fotos se borrarán del sistema' : ''}.` : ''} ¿Aprobar el reporte?`, 'Aprobar', sinComentar.value.length ? 'warning' : 'success')) hacer(() => revisarReporte(props.proyecto.id, props.fecha, r.value.cambios, true), 'Reporte aprobado.')
}
async function observar() {
  let texto
  try {
    texto = (await ElMessageBox.prompt(`Vuelve a Producción para que lo corrija.${datos.value.fotos.some((f) => f.enviada) ? ' Las fotos ya se enviaron por correo: tendrá que subirlas otra vez.' : ''} ¿Qué debe corregir?`, 'Observar', {
      confirmButtonText: 'Observar', cancelButtonText: 'Volver', inputType: 'textarea', inputValidator: (v) => (v || '').trim() !== '' || 'Escribe qué debe corregir.',
    })).value
  } catch {
    return
  }
  hacer(() => revisarReporte(props.proyecto.id, props.fecha, r.value.cambios, false, texto), 'Reporte observado: Producción lo corregirá.')
}
async function descargar(formato) {
  if (sucio()) ElMessage.warning('El documento sale con lo último que guardaste.')
  bajando.value = formato
  try {
    await cuadroFotos.value?.listo()
    descargarArchivo(await descargarReporte(props.quien, props.proyecto.id, props.fecha, formato), `reporte-diario-${props.proyecto.codigo}-${props.fecha}.${formato === 'pdf' ? 'pdf' : 'xlsx'}`)
  } catch {
    ElMessage.error('No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = null
  }
}
const salir = async () => !sucio() || (await preguntar('Tienes cambios sin guardar y se perderán. ¿Salir igual?', 'Salir'))
async function volver() {
  if (await salir()) {
    emit('volver')
  }
}
onBeforeRouteLeave(salir)
</script>

<template>
  <div v-loading="cargando" class="min-h-60" data-dia-reporte>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-button :icon="ArrowLeft" data-boton="volver" @click="volver">Días</el-button>
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Reporte del {{ fechaConDia(fecha) }}</h2>
      <el-tag v-if="datos" :type="r ? ESTADOS_REPORTE[r.estado].tipo : 'info'" data-estado>{{ r ? ESTADOS_REPORTE[r.estado].texto : 'Sin reporte' }}</el-tag>
      <div v-if="r" class="ml-auto flex gap-2">
        <el-button :icon="Download" :loading="bajando === 'pdf'" :disabled="!!bajando" data-boton="pdf" @click="descargar('pdf')">PDF</el-button>
        <el-button class="!ml-0" :icon="Download" :loading="bajando === 'excel'" :disabled="!!bajando" data-boton="excel" @click="descargar('excel')">Excel</el-button>
      </div>
    </div>
    <el-alert v-if="falla" type="warning" show-icon :closable="false" :title="falla" data-falla />
    <template v-if="datos">
      <div class="mb-3 flex flex-wrap gap-x-5 gap-y-1 text-sm">
        <span>Obra: <b>{{ nombreProyecto(proyecto) }}</b></span>
        <span v-if="datos.periodo">Periodo {{ datos.periodo.numero }}: <b>{{ fechaCorta(datos.periodo.desde, false) }} - {{ fechaCorta(datos.periodo.hasta, false) }}</b> ({{ datos.periodo.dias }} días de trabajo)</span>
        <span v-else>Este día no está dentro de ningún periodo del cronograma.</span>
        <span v-if="r?.estado === 'aprobado' && r.correos" class="text-gray-500" data-correo-enviado>Enviado por correo a {{ r.correos }} el {{ fechaHora(r.correo_en) }}</span>
        <span v-if="r?.enviado_nombre" class="text-gray-500">Lo envió {{ r.enviado_nombre }}<template v-if="r.revisado_nombre"> · Lo revisó {{ r.revisado_nombre }}</template></span>
      </div>
      <el-alert v-if="r?.estado === 'observado'" class="!mb-3" type="error" show-icon :closable="false" title="Control de proyecto lo observó:" data-observacion><p class="whitespace-pre-line">{{ r.observacion }}</p></el-alert>
      <el-alert v-if="datos.cerrado && r?.estado !== 'aprobado'" class="!mb-3" type="info" show-icon :closable="false" :title="datos.valorizado || 'Ya hay un reporte aprobado de un día posterior: este día quedó cerrado.'" />
      <el-alert v-if="datos.regulariza && (edita || datos.puede_revisar)" class="!mb-3" type="info" show-icon :closable="false" title="Día en regularización: las horas y el consumo son opcionales. Lo que no se escriba no saldrá en el control del gasto." data-dia-regulariza />
      <el-alert v-if="edita && !datos.se_trabaja" class="!mb-3" type="info" show-icon :closable="false" title="Según el cronograma, este día no se trabaja. Puedes llenarlo si se trabajó." />

      <div class="mb-3 flex flex-wrap items-center gap-2">
        <template v-if="edita">
          <el-button v-if="datos.puede_enviar" type="success" :icon="Promotion" :loading="ocupado" data-boton="enviar" @click="guardar(true)">Enviar a revisión</el-button>
          <el-button type="primary" :icon="Check" :loading="ocupado" data-boton="guardar" @click="guardar(false)">Guardar borrador</el-button>
          <el-button v-if="r?.estado === 'borrador'" type="danger" plain :icon="Delete" :loading="ocupado" data-boton="eliminar" @click="eliminar">Eliminar</el-button>
        </template>
        <template v-if="datos.puede_revisar && !datos.cerrado">
          <el-button v-if="r?.estado === 'enviado'" type="success" :icon="CircleCheck" :loading="ocupado" data-boton="aprobar" @click="aprobar">Aprobar</el-button>
          <el-button v-if="['enviado', 'aprobado'].includes(r?.estado)" type="warning" plain :icon="ChatLineSquare" :loading="ocupado" data-boton="observar" @click="observar">Observar</el-button>
        </template>
        <el-radio-group v-model="hoja" class="ml-auto" data-hoja>
          <el-radio-button value="metrados">Metrados</el-radio-button>
          <el-radio-button value="horas">Horas<template v-if="porLlenar"> (faltan {{ porLlenar }})</template></el-radio-button>
          <el-radio-button value="fotos">Fotos ({{ datos.fotos.length }})</el-radio-button>
          <el-radio-button value="comentarios">Comentarios ({{ datos.comentarios.length - sinComentar.length }})</el-radio-button>
        </el-radio-group>
      </div>
      <div v-if="hoja === 'metrados' && filas.length" class="mb-3 flex flex-wrap items-center gap-2" data-filtros>
        <el-select v-model="grupo" clearable placeholder="Todos los grupos de partida" class="!w-72 max-w-full" data-filtro-grupo>
          <el-option v-for="g in grupos" :key="g" :value="g" :label="g" />
        </el-select>
        <el-input v-model="buscar" clearable :prefix-icon="Search" placeholder="Buscar partida" class="!w-56" data-filtro-buscar />
        <el-radio-group v-model="mostrar" data-mostrar>
          <el-radio-button value="todas">Todas ({{ filas.length }})</el-radio-button>
          <el-radio-button v-if="edita" value="programada">Del periodo ({{ cuantas('programada') }})</el-radio-button>
          <el-radio-button v-if="cuantas('atrasada')" value="atrasada">Atrasadas ({{ cuantas('atrasada') }})</el-radio-button>
          <el-radio-button v-if="edita" value="escritas">Con metrado ({{ conMetrado.length }})</el-radio-button>
        </el-radio-group>
        <el-button v-if="filtrado" link type="primary" data-boton="sin-filtros" @click="sinFiltros">Quitar filtros</el-button>
        <span v-if="filtrado" class="text-sm text-gray-500">Ves {{ visibles.length }} de {{ filas.length }}. Al guardar van todas.</span>
      </div>

      <FotosReporte v-if="vioFotos" v-show="hoja === 'fotos'" ref="cuadroFotos" :quien="quien" :proyecto-id="proyecto.id" :fecha="fecha" :fotos="datos.fotos" :max="datos.max_fotos" :cambios="r?.cambios ?? 0" :edita="edita" :correos="r?.correos ?? ''" :correo-en="r?.correo_en ?? ''" @cambio="anexos" />
      <ComentariosReporte v-show="hoja === 'comentarios'" ref="cuadroComentarios" :proyecto-id="proyecto.id" :fecha="fecha" :comentarios="datos.comentarios" @cambio="anexos" />
      <HorasReporte v-if="hoja === 'horas'" :partidas="conHoras" :escrito="escrito" :edita="edita" :otros="datos.otros_recursos" :personal="datos.personal" :avisos="avisos" :reparto="reparto" :errores="erroresHoras" />
      <PersonalDelDia v-if="hoja === 'horas'" :lista="datos.personal" :reparto="reparto" :avisos="avisos" :adicional="!!proyecto.es_adicional" />
      <el-table v-show="hoja === 'metrados'" :data="visibles" row-key="id" border size="small" max-height="62vh" data-partidas>
        <el-table-column min-width="110" show-overflow-tooltip><template #header><FiltroColumna v-bind="encabezado('grupo')" @update:model-value="(v) => filtrar('grupo', v)" /></template><template #default="{ row }">{{ row.grupo }}</template></el-table-column>
        <el-table-column prop="item" width="90"><template #header><FiltroColumna v-bind="encabezado('item')" @update:model-value="(v) => filtrar('item', v)" /></template></el-table-column>
        <el-table-column min-width="175">
          <template #header><FiltroColumna v-bind="encabezado('descripcion')" @update:model-value="(v) => filtrar('descripcion', v)" /></template>
          <template #default="{ row }">
            {{ row.descripcion }}
            <el-tag v-if="row.tipo === 'atrasada'" size="small" type="warning" class="ml-1">Atrasada</el-tag>
            <el-tag v-else-if="!row.tipo" size="small" type="info" class="ml-1">No programada</el-tag>
            <el-tooltip :disabled="!row.dias_antes.length" placement="top">
              <template #content><div v-for="x in row.dias_antes.slice(0, 10)" :key="x.fecha">{{ fechaCorta(x.fecha, false) }}: {{ numeroS10(x.metrado, 4) }} {{ row.unidad }}</div><div v-if="row.dias_antes.length > 10">y {{ row.dias_antes.length - 10 }} días más</div></template>
              <el-tag size="small" :type="estadoPartida(row).tipo" class="ml-1" :data-estado-partida="row.item">{{ estadoPartida(row).texto }}<template v-if="Number(row.anterior) > 0"> · {{ numeroS10(row.anterior, 4) }} de {{ numeroS10(row.metrado, 4) }}</template></el-tag>
            </el-tooltip>
            <div v-if="cuenta(row).pasa" class="mt-1" :data-exceso="row.item">
              <span class="text-xs text-amber-600 dark:text-amber-400">{{ exceso(row) }}</span>
              <el-input v-if="edita" v-model="escrito[row.id].motivo" size="small" maxlength="500" placeholder="Escribe el motivo" :data-motivo="row.item" @input="delete errores[row.id]" />
              <span v-else class="text-xs"> Motivo: {{ row.motivo || 'sin motivo' }}</span>
            </div>
            <div v-if="errores[row.id]" class="text-xs text-red-600 dark:text-red-400" data-error-fila>{{ errores[row.id] }}</div>
          </template>
        </el-table-column>
        <el-table-column prop="unidad" width="70"><template #header><FiltroColumna v-bind="encabezado('unidad')" @update:model-value="(v) => filtrar('unidad', v)" /></template></el-table-column>
        <el-table-column width="90" align="right"><template #header><FiltroColumna v-bind="encabezado('metrado')" @update:model-value="(v) => filtrar('metrado', v)" /></template><template #default="{ row }">{{ numeroS10(row.metrado, 4) }}</template></el-table-column>
        <el-table-column width="95" align="right"><template #header><FiltroColumna v-bind="encabezado('anterior')" @update:model-value="(v) => filtrar('anterior', v)" /></template><template #default="{ row }">{{ numeroS10(row.anterior, 4) }}</template></el-table-column>
        <el-table-column v-if="edita" label="Meta del día" width="70" align="right"><template #default="{ row }"><span class="text-gray-500">{{ Number(row.meta) ? numeroS10(row.meta, 2) : '' }}</span></template></el-table-column>
        <el-table-column label="Hoy" width="115" align="right">
          <template #default="{ row }">
            <el-input v-if="edita" v-model="escrito[row.id].metrado" size="small" inputmode="decimal" maxlength="14" class="derecha" :class="{ 'con-error': errores[row.id] }" :data-hoy="row.item" @input="delete errores[row.id]" @keydown.enter="abrirConsumo(row)" />
            <el-button v-if="edita && quedan(row) > 0 && metradoEscrito(escrito[row.id].metrado) !== quedan(row)" link type="primary" size="small" title="Escribir todo lo que queda" :data-quedan="row.item" @click="usarQuedan(row)">Quedan {{ numeroS10(quedan(row), 4) }}</el-button>
            <b v-else>{{ row.hoy === null ? '' : numeroS10(row.hoy, 4) }}</b>
          </template>
        </el-table-column>
        <el-table-column label="Consumo" width="98" align="center">
          <template #default="{ row }">
            <el-button v-if="tieneConsumo(row)" size="small" :type="!edita ? '' : erroresHoras[row.id] || erroresInsumos[row.id] ? 'danger' : faltanEn(row) || hayDeMas(row) ? 'warning' : 'success'" plain :data-consumo="row.item" @click="abrirConsumo(row)">{{ !edita ? 'Ver' : faltanEn(row) ? `Faltan ${faltanEn(row)}` : hayDeMas(row) ? 'Revisar' : datos.regulariza ? 'Opcional' : row.recursos.length + obligatorios(row).length ? 'Completo' : 'Agregar' }}</el-button>
          </template>
        </el-table-column>
        <el-table-column label="Acumulado" width="85" align="right"><template #default="{ row }">{{ numeroS10(cuenta(row).acumulado, 4) }}</template></el-table-column>
        <el-table-column label="% avance" width="75" align="right"><template #default="{ row }">{{ numeroS10(cuenta(row).avance) }} %</template></el-table-column>
        <el-table-column label="Saldo" width="70" align="right"><template #default="{ row }"><span :class="{ 'text-amber-600 dark:text-amber-400': cuenta(row).saldo < 0 }">{{ numeroS10(cuenta(row).saldo, 4) }}</span></template></el-table-column>
        <template #empty>{{ filtrado ? 'Ninguna partida con ese filtro.' : r ? 'Sin metrados' : 'No hay partidas programadas para este día.' }}</template>
      </el-table>
      <div v-if="hoja === 'metrados' && edita && otras.length" class="mt-3 flex flex-wrap items-center gap-2 text-sm">
        <span>¿Se hizo otra partida?</span>
        <el-select v-model="porAgregar" filterable placeholder="Búscala por ítem o nombre" class="!w-[28rem] max-w-full" data-agregar @change="agregar">
          <el-option v-for="p in otras" :key="p.id" :value="p.id" :label="`${p.item} ${p.descripcion}`" />
        </el-select>
      </div>
      <ConsumoPartida v-model="verConsumo" :partida="consumo" :escrito="escrito" :edita="edita" :otros="datos.otros_recursos" :errores="erroresHoras" :personal="datos.personal" :avisos="avisos" :reparto="reparto" :errores-insumos="erroresInsumos" />
      <PasarPersonal v-if="edita" ref="pase" :partidas="datos.partidas" :escrito="escrito" :otros="datos.otros_recursos" @listo="pasado" />
    </template>
  </div>
</template>

<style scoped>
.derecha :deep(input) { text-align: right; }
.con-error :deep(.el-input__wrapper) { box-shadow: 0 0 0 1px var(--el-color-danger) inset; }
</style>
