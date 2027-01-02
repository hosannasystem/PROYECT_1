<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRouter, useRoute, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Delete, Check, Back, Document, CircleClose, List } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { opcionesRequerimiento, buscarMateriales, crearRequerimiento, verGuardado, crearGuardado, corregirGuardado, descartarGuardado, insumosParaPedir, partidasParaPedir, gastosParaPedir, centrosParaPedir, corporativosParaPedir } from '@/api/misRequerimientos'
import ElegirInsumos from '@/components/presupuesto/ElegirInsumos.vue'
import { fechaCorta } from '@/utils/requerimiento'
import { numeroS10, grupoDeRecurso } from '@/utils/presupuesto'
import { quedaPorPedir, pedidoEnFilas, pasaPrevisto, partesDe, sumaPartes, totalizar, ponerPartes, juntarIguales } from '@/utils/pedidoPartida'

/**
 * Nuevo requerimiento (modelo de la empresa):
 * - cabecera: el lugar desde donde pide (área y proyecto), el tipo; el
 *   número y la fecha los pone el sistema al guardar;
 * - detalle: en MATERIALES cada ítem se elige del catálogo o se escribe a
 *   mano; en SERVICIOS se escribe a mano. Centro de costo, por ahora, a mano.
 * Al guardar queda «Pendiente de aprobación».
 *
 * PRODUCCIÓN y RESIDENTE, si su obra tiene presupuesto, eligen los materiales
 * por partida: cada fila recuerda su insumo y avisa si pasa lo presupuestado. Lo
 * que no está en un APU se puede pedir y queda «fuera de presupuesto».
 * También los subcontratos, los equipos alquilados y las herramientas de su APU,
 * en materiales o en servicios: se controlan por monto.
 * El mismo material para varias partidas va en un solo ítem, con lo que
 * necesita cada una y el total, que se puede redondear a la unidad siguiente.
 * «Cargar a»: cada ítem va a una partida o a un gasto general (residente,
 * administrador de obra y administrador corporativo), para el control del gasto.
 * Un presupuesto TYM no tiene APUs: solo se elige la fila, que se controla por monto.
 *
 * DIGITADOR: si el lugar elegido es de digitador, el botón es «Guardar»
 * (no se envía: lo envía el jefe de su área). Con ?guardado=ID se abre lo
 * que guardó un digitador: el digitador lo corrige y vuelve a guardar; el
 * jefe lo corrige y lo ENVÍA (o lo descarta).
 *
 * GERENTE (ruta /staff): pide, para una obra, lo que dejó para él en «Quién puede pedir»; y para
 * la oficina central, lo de un presupuesto corporativo aprobado.
 * Para la oficina central, «Cargar a» ofrece las partidas de los presupuestos corporativos.
 */
const esGerente = useAuthStore().actor === 'staff'
const misRequerimientos = esGerente ? 'staff-mis-requerimientos' : 'empleado-mis-requerimientos'
const router = useRouter()
const route = useRoute()
const guardadoAbierto = ref(null) // requerimiento guardado por un digitador (?guardado=ID)
const cargando = ref(true)
const guardando = ref(false)
const guardado = ref(false)
const op = ref({ lugares: [], tipos: [], unidades: [], fases: [], hoy: '', maximo_items: 200 })
const empleadoId = ref(null)
const tipoId = ref(null)
const filas = ref([])
const errores = ref({}) // { campo | `items.N.campo`: mensaje }
let clave = 1

const suLugar = computed(() => op.value.lugares.find((l) => l.empleado_id === empleadoId.value))
/** El administrador corporativo elige para quién es: la oficina central («corporativo») o una obra («proyecto»). */
const eligePara = computed(() => !!suLugar.value?.obras?.length || (esGerente && !!suLugar.value?.usa_corporativos))
const para = ref(esGerente ? 'proyecto' : 'corporativo')
const obraId = ref(null)
const obra = computed(() => (eligePara.value && para.value === 'proyecto' ? suLugar.value.obras.find((o) => o.proyecto.id === obraId.value) : null))
const faltaObra = computed(() => eligePara.value && para.value === 'proyecto' && !obra.value)
const lugar = computed(() => obra.value || suLugar.value)
const tipo = computed(() => op.value.tipos.find((t) => t.id === tipoId.value))
const esMaterial = computed(() => tipo.value?.clase === 'material')
const esRestringido = computed(() => tipo.value?.clase === 'restringido') // alimentación, hospedaje
const tipos = computed(() => op.value.tipos.filter((t) => t.clase !== 'restringido' || lugar.value?.pide_restringidos))
/** Según quién pide: la oficina central tiene su flujo, aunque pida para una obra. Alimentación y hospedaje los aprueba el gerente. */
const aprobadores = computed(() => (esRestringido.value ? lugar.value?.aprobadores_restringido : lugar.value?.aprobadores) || [])
const textoLugar = (l) => (l.proyecto ? `${l.area} — ${l.proyecto.codigo} (${l.proyecto.nombre})` : `${l.area} — Oficina central`)
const formato = (n) => String(n ?? '').padStart(4, '0')

function filaNueva() {
  return { _key: clave++, modo: 'catalogo', material_id: null, _material: null, _opciones: [], _buscando: false, descripcion: '', unidad_medida_id: null, cantidad: '', centro_costo: '', observaciones: '', fase_proyecto_id: null, presupuesto_partida_id: null, presupuesto_gasto_id: null, centro_adicional_id: null, corporativo_partida_id: null, insumo_clave: null, compra_clave: null, recurso_clave: null, _partida: null, _insumo: null, partes: [], redondeado: false }
}

// ───── Por partida ─────
const eligiendo = ref(false)
const porPartida = computed(() => (esMaterial.value || tipo.value?.clase === 'servicio') && !!lugar.value?.elige_insumos && !soloVer.value)
/** De una fila o de una de sus partidas. */
const pasa = (f) => (f._insumo ? pasaPrevisto(filas.value, f._insumo) : 0)
const fueraDePresupuesto = (f) => !!f.presupuesto_partida_id && !f.insumo_clave && !f.recurso_clave && !f._partida?.tym
/** El subcontrato, equipo o herramienta del APU al que va. */
const recursoDe = (f) => f._partida?.recursos?.find((r) => r.clave === f.recurso_clave)
/** El insumo del que sale la unidad del ítem. */
const insumoDe = (f) => partesDe(f).find((p) => p._insumo)?._insumo || null
const redondeo = (f) => Math.ceil(sumaPartes(f.partes))
const sePuedeRedondear = (f) => f.partes.length && !Number.isInteger(sumaPartes(f.partes))
function redondear(f, si) {
  f.redondeado = si
  totalizar(f)
}
function quitarParte(f, parte) {
  ponerPartes(f, f.partes.filter((p) => p !== parte))
}

// ───── Cargar a una partida o a un gasto general ─────
const partidas = ref([])
const gastos = ref([])
const cerradas = ref([]) // las que el gerente cerró o dejó para otros
const centros = ref([]) // de costo, adicionales: lo que no está en el presupuesto
const corporativos = ref([]) // partidas de los presupuestos de la oficina central
const conCargo = computed(() => !!lugar.value && (!!corporativos.value.length || lugar.value.usa_partidas || lugar.value.usa_gastos || !!centros.value.length || Object.keys(errores.value).some((k) => k.endsWith('.cargo'))))
const obligaCargo = computed(() => !!(esRestringido.value ? lugar.value?.obliga_cargo_restringido : lugar.value?.obliga_cargo || (lugar.value?.proyecto && centros.value.length)))
// Aviso si su presupuesto sigue en borrador: se puede guardar, no enviar.
const sinConformidad = computed(() => (esRestringido.value ? lugar.value?.sin_conformidad_restringido : lugar.value?.sin_conformidad) || '')
const cargoDe = (f) => (f.corporativo_partida_id ? `k${f.corporativo_partida_id}` : f.centro_adicional_id ? `c${f.centro_adicional_id}` : f.presupuesto_gasto_id ? `g${f.presupuesto_gasto_id}` : f.presupuesto_partida_id ? `p${f.presupuesto_partida_id}` : null)
const opcionesCargo = computed(() => {
  const g = new Map()
  const poner = (grupo, valor, x) => g.set(grupo, [...(g.get(grupo) || []), { valor, texto: `${x.item} ${x.descripcion}${x.reembolsable ? ' (reembolsable)' : ''}`, grupo: x.grupo }])
  for (const x of corporativos.value) poner(`Presupuesto ${x.codigo} ${x.presupuesto} · ${x.grupo}`, `k${x.id}`, x)
  for (const x of partidas.value.filter((p) => p.tym)) poner(`Costo directo · ${x.proyecto} ${x.proyecto_nombre}`, `p${x.id}`, x)
  for (const x of partidas.value.filter((p) => !p.tym)) poner(`Partidas · ${x.proyecto}${x.grupo ? ` · ${x.grupo}` : ''}`, `p${x.id}`, x)
  for (const x of gastos.value) poner(`Gastos generales · ${x.proyecto} ${x.proyecto_nombre}`, `g${x.id}`, x)
  for (const x of centros.value) poner(`Centros de costo adicionales · ${x.proyecto} ${x.proyecto_nombre}`, `c${x.id}`, x)
  return [...g].map(([grupo, lista]) => ({ grupo, lista }))
})
const centroDe = (f) => (f.centro_adicional_id ? centros.value.find((x) => x.id === f.centro_adicional_id) : null)
const gastoDe = (f) => (f.presupuesto_gasto_id ? gastos.value.find((x) => x.id === f.presupuesto_gasto_id) : null)
const corporativaDe = (f) => (f.corporativo_partida_id ? corporativos.value.find((x) => x.id === f.corporativo_partida_id) : null)
/** En cuánto pasa lo pedido (también en este formulario) la cantidad presupuestada, si va en la misma unidad. */
function pasaCorporativo(f) {
  const x = corporativaDe(f)
  if (!x || f.unidad_medida_id !== x.unidad_medida_id || !Number(String(f.cantidad).replace(',', '.'))) return 0
  const aqui = filas.value.filter((y) => y.corporativo_partida_id === x.id && y.unidad_medida_id === x.unidad_medida_id).reduce((s, y) => s + (Number(String(y.cantidad).replace(',', '.')) || 0), 0)
  return Math.max(0, Math.round((x.pedido + aqui - x.cantidad) * 1000) / 1000)
}
/** De qué obra es la partida o el gasto elegido (el administrador corporativo ve los de todas). */
const obraDelGasto = (f) => (lugar.value?.proyecto ? null : f._partida || gastoDe(f) || centroDe(f))
/** En TYM y en los adicionales, el centro de costo de la fila elegida se pone solo y cambia con ella. */
const centroDeTym = (f) => (f._partida ? f._partida.tym && f._partida.centro_costo : (gastoDe(f) || centroDe(f))?.centro_costo) || ''
/** La unidad de medida del centro adicional también se pone sola en lo escrito a mano; la del catálogo es la del material. */
const unidadDeCentro = (f) => corporativaDe(f)?.unidad_medida_id || op.value.unidades?.find((u) => u.abreviatura === centroDe(f)?.unidad)?.id || null
watch(lugar, async (l) => {
  partidas.value = gastos.value = centros.value = cerradas.value = corporativos.value = []
  if (!l) return
  const [p, g, k] = await Promise.all([
    l.usa_partidas ? partidasParaPedir(l.empleado_id, obra.value?.proyecto.id).catch(() => null) : { data: [] },
    l.usa_gastos ? gastosParaPedir(l.empleado_id, obra.value?.proyecto.id).catch(() => null) : { data: [] },
    l.usa_corporativos ? corporativosParaPedir(l.empleado_id).catch(() => null) : { data: [] },
    leerCentros(),
  ])
  if (l !== lugar.value) return
  if (!p || !g || !k) ElMessage.error('No se pudieron cargar las partidas o los gastos. Vuelve a abrir la página.')
  partidas.value = p?.data || []
  gastos.value = g?.data || []
  corporativos.value = k?.data || []
  cerradas.value = [...(p?.cerradas || []), ...(g?.cerradas || [])]
})
/** También al abrir la lista: el administrador puede acabar de crear el que faltaba. */
async function leerCentros() {
  const l = lugar.value
  const r = await centrosParaPedir(l.empleado_id, obra.value?.proyecto.id).catch(() => null)
  if (r && l === lugar.value) centros.value = r.data
}
function cargarA(f, valor) {
  desenlazar(f)
  if (valor?.startsWith('k')) {
    f.corporativo_partida_id = Number(valor.slice(1))
    if (f.modo === 'mano' && !f.unidad_medida_id && (f.unidad_medida_id = unidadDeCentro(f))) delete errores.value[`${f._key}.unidad_medida_id`]
  } else if (valor?.startsWith('c')) {
    f.centro_adicional_id = Number(valor.slice(1))
    f.centro_costo ||= centroDeTym(f)
    if (f.modo === 'mano' && !f.unidad_medida_id && (f.unidad_medida_id = unidadDeCentro(f))) delete errores.value[`${f._key}.unidad_medida_id`]
  } else if (valor?.startsWith('g')) {
    f.presupuesto_gasto_id = Number(valor.slice(1))
    f.centro_costo ||= centroDeTym(f)
  } else if (valor) {
    const p = partidas.value.find((x) => x.id === Number(valor.slice(1)))
    if (!p) return
    Object.assign(f, { presupuesto_partida_id: p.id, _partida: p, centro_costo: f.centro_costo || p.centro_costo || '' })
  }
  delete errores.value[`${f._key}.cargo`]
}
const textoCargo = computed(() => { const t = [lugar.value?.usa_corporativos && 'presupuesto', lugar.value?.usa_partidas && 'partida', lugar.value?.usa_gastos && 'gasto general'].filter(Boolean).join(' o ') || 'centro de costo'; return t[0].toUpperCase() + t.slice(1) })
const enFormulario = (insumo, compra) => pedidoEnFilas(filas.value, insumo, compra)

/** Une la fila con su partida y el insumo (o su complemento) con que se pide. */
function enlazar(f, partida, insumo, compra) {
  Object.assign(f, { presupuesto_partida_id: partida.id, _partida: partida, insumo_clave: insumo.clave, compra_clave: compra.compra_clave })
  f._insumo = { ...insumo, equivale: compra.equivale, compra_unidad: compra.unidad, unidad_medida_id: compra.unidad_medida_id }
}
function desenlazar(f) {
  if (f.centro_costo === centroDeTym(f)) f.centro_costo = ''
  if (f.modo === 'mano' && (f.centro_adicional_id || f.corporativo_partida_id) && f.unidad_medida_id === unidadDeCentro(f)) f.unidad_medida_id = null
  Object.assign(f, { presupuesto_partida_id: null, presupuesto_gasto_id: null, centro_adicional_id: null, corporativo_partida_id: null, insumo_clave: null, compra_clave: null, recurso_clave: null, _partida: null, _insumo: null, partes: [], redondeado: false })
}
/** Agrega filas y junta las que piden un material que ya estaba. */
const ponerNuevas = (nuevas) => {
  const r = juntarIguales([...filas.value.filter((f) => !filaVacia(f)), ...nuevas])
  filas.value = r.filas
  return r.juntados
}
function agregarInsumos(lista, recursos) {
  if (filas.value.filter((f) => !filaVacia(f)).length + lista.length + recursos.length > op.value.maximo_items) return ElMessage.warning(`Máximo ${op.value.maximo_items} ítems.`)
  // En servicios se propone el nombre del recurso; en materiales se elige qué se compra.
  const deRecursos = recursos.map(({ partida, recurso }) => ({
    ...filaNueva(), presupuesto_partida_id: partida.id, _partida: partida, recurso_clave: recurso.clave, centro_costo: partida.centro_costo || '',
    ...(esMaterial.value ? {} : { modo: 'mano', descripcion: recurso.recurso.toUpperCase(), unidad_medida_id: recurso.unidad_medida_id, cantidad: (recurso.previsto ?? recurso.referencia) && !recurso.pedidos.length ? String(quedaPorPedir(null, { cantidad: recurso.previsto ?? recurso.referencia, pedido: 0, equivale: 1 })) : '' }),
  }))
  const juntados = ponerNuevas([...lista.map(({ partida, insumo, fila, cantidad }) => {
    const f = { ...filaNueva(), cantidad, centro_costo: partida.centro_costo || '', unidad_medida_id: fila.unidad_medida_id }
    if (fila.material) Object.assign(f, { material_id: fila.material.id, _material: fila.material, _opciones: [fila.material] })
    else Object.assign(f, { modo: 'mano', descripcion: fila.descripcion.toUpperCase() })
    enlazar(f, partida, insumo, fila)
    return f
  }), ...deRecursos])
  if (juntados) ElMessage.success(juntados === 1 ? 'Un material ya estaba en la lista: se sumó a su ítem.' : `${juntados} materiales ya estaban en la lista: se sumaron a sus ítems.`)
}
function agregarOtro(partida) {
  ponerNuevas([{ ...filaNueva(), modo: esMaterial.value ? 'catalogo' : 'mano', presupuesto_partida_id: partida.id, _partida: partida, centro_costo: partida.centro_costo || '' }])
}
/** Vuelve a leer lo presupuestado y lo pedido de las filas enlazadas (al abrir lo guardado por un digitador). */
async function leerInsumos() {
  const cargas = filas.value.flatMap(partesDe)
  const ids = [...new Set(cargas.map((f) => f.presupuesto_partida_id))]
  await Promise.all(ids.map(async (id) => {
    const r = await insumosParaPedir(empleadoId.value, id, obra.value?.proyecto.id).catch(() => null) // si ya no se puede pedir, lo dice el servidor al enviar
    for (const f of cargas.filter((x) => r && x.presupuesto_partida_id === id)) {
      f._partida = r.partida
      const insumo = r.insumos.find((x) => x.clave === f.insumo_clave)
      const compra = insumo?.filas.find((x) => x.compra_clave === f.compra_clave)
      if (compra) enlazar(f, r.partida, insumo, compra)
    }
  }))
}
/** Si cambia el lugar, las partidas ya no son las mismas. */
function alCambiarLugar() {
  filas.value.forEach(desenlazar)
  if (!tipos.value.some((t) => t.id === tipoId.value)) tipoId.value = null
}
function alCambiarPara() {
  filas.value.forEach(desenlazar)
  delete errores.value.proyecto_id
  if (para.value === 'proyecto' && suLugar.value.obras.length === 1) obraId.value = suLugar.value.obras[0].proyecto.id
}

async function cargar() {
  cargando.value = true
  try {
    op.value = await opcionesRequerimiento()
    if (op.value.lugares.length === 1) empleadoId.value = op.value.lugares[0].empleado_id
    if (esGerente && suLugar.value?.usa_corporativos && !suLugar.value.obras.length) para.value = 'corporativo'
    filas.value = [filaNueva()]
    if (route.query.guardado) await abrirGuardado(Number(route.query.guardado))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el formulario.')
  } finally {
    cargando.value = false
  }
}

/** Carga lo que guardó un digitador en el formulario. */
async function abrirGuardado(id) {
  const g = (await verGuardado(id)).data
  guardadoAbierto.value = g
  empleadoId.value = g.puede.enviar ? g.jefe_empleado_id : g.empleado_id
  tipoId.value = g.tipo_requerimiento_id
  const deItems = g.items.map((i) => ({
    ...filaNueva(),
    modo: i.material_id ? 'catalogo' : 'mano',
    material_id: i.material_id,
    _material: i.material,
    _opciones: i.material ? [i.material] : [],
    descripcion: i.material_id ? '' : i.descripcion || '',
    unidad_medida_id: i.material ? i.material.unidad_medida_id : i.unidad_medida_id,
    cantidad: i.cantidad ?? '',
    centro_costo: i.centro_costo || '',
    observaciones: i.observaciones || '',
    fase_proyecto_id: i.fase_proyecto_id,
    presupuesto_partida_id: i.presupuesto_partida_id || null,
    presupuesto_gasto_id: i.presupuesto_gasto_id || null,
    centro_adicional_id: i.centro_adicional_id || null,
    corporativo_partida_id: i.corporativo_partida_id || null,
    insumo_clave: i.insumo_clave || null,
    compra_clave: i.compra_clave || null,
    recurso_clave: i.recurso_clave || null,
    partes: (i.partes || []).map((p) => ({ ...p, cantidad: p.cantidad ?? '', centro_costo: p.centro_costo || '', _partida: null, _insumo: null })),
    redondeado: !!i.partes?.length && Number(i.cantidad) > sumaPartes(i.partes),
  }))
  filas.value = deItems.length ? deItems : [filaNueva()]
  await leerInsumos()
  firmaAbierta.value = JSON.stringify(paraGuardar())
}

const esDigitador = computed(() => !!lugar.value?.digitador && !guardadoAbierto.value?.puede?.enviar)
const esJefeRevisando = computed(() => !!guardadoAbierto.value?.puede?.enviar)
const soloVer = computed(() => !!guardadoAbierto.value && !guardadoAbierto.value.puede.editar)
const lugaresElegibles = computed(() => (guardadoAbierto.value ? op.value.lugares.filter((l) => l.empleado_id === empleadoId.value) : op.value.lugares))

/** Lo que se guarda (sin revisar): todas las filas con algo escrito. */
const paraGuardar = () => ({ tipo_requerimiento_id: tipoId.value || null, items: filas.value.filter((f) => !filaVacia(f)).map(paraApi) })

async function guardarDigitador() {
  guardando.value = true
  try {
    if (guardadoAbierto.value) await corregirGuardado(guardadoAbierto.value.id, paraGuardar())
    else await crearGuardado({ empleado_id: empleadoId.value, ...paraGuardar() })
    guardado.value = true
    const jefes = lugar.value?.jefes?.length ? lugar.value.jefes.join(' o ') : 'el jefe de tu área'
    ElMessage.success(esJefeRevisando.value ? 'Corrección guardada (todavía no se envió).' : `Requerimiento guardado. Lo revisará y enviará: ${jefes}.`)
    router.push({ name: 'empleado-requerimientos-guardados', query: { vista: esJefeRevisando.value ? 'revisar' : 'mios' } })
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

async function descartar() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Descartar lo que guardó ${guardadoAbierto.value.empleado_nombre}? Escribe el motivo (lo verá).`, 'Descartar', {
      confirmButtonText: 'Descartar',
      cancelButtonText: 'Volver',
      inputValidator: (v) => !!v?.trim() || 'Escribe el motivo.',
    }))
  } catch {
    return
  }
  try {
    await descartarGuardado(guardadoAbierto.value.id, motivo)
    guardado.value = true
    ElMessage.success('Descartado.')
    router.push({ name: 'empleado-requerimientos-guardados', query: { vista: 'revisar' } })
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo descartar.')
  }
}

function agregarItem() {
  if (filas.value.length >= op.value.maximo_items) return ElMessage.warning(`Máximo ${op.value.maximo_items} ítems.`)
  // Varios ítems seguidos suelen ir al mismo gasto general o fila TYM: se propone el de la fila anterior.
  const antes = filas.value.at(-1)
  const nueva = { ...filaNueva(), modo: esMaterial.value || !tipo.value ? 'catalogo' : 'mano' }
  if (antes && (antes.presupuesto_gasto_id || antes._partida?.tym)) cargarA(nueva, cargoDe(antes))
  filas.value.push(nueva)
}
function quitar(fila) {
  filas.value = filas.value.filter((f) => f !== fila)
  if (!filas.value.length) filas.value.push(filaNueva())
}

function cambiarModo(fila, modo) {
  fila.modo = modo
  fila.material_id = null
  fila._material = null
  // Un insumo del presupuesto se pide siempre en su unidad.
  fila.unidad_medida_id = modo === 'mano' ? (insumoDe(fila)?.unidad_medida_id ?? unidadDeCentro(fila)) : null
  const p = partesDe(fila).find((x) => x._insumo)
  if (modo === 'mano' && p) fila.descripcion = p.compra_clave ? p.compra_clave.split('|')[0] : p._insumo.insumo.toUpperCase()
}

async function buscar(fila, texto) {
  fila._buscando = true
  try {
    fila._opciones = (await buscarMateriales(texto)).data
  } catch {
    fila._opciones = []
  } finally {
    fila._buscando = false
  }
}

function elegirMaterial(fila, id) {
  const m = fila._opciones.find((o) => o.id === id)
  fila._material = m || null
  fila.unidad_medida_id = m?.unidad_medida_id || null
}

const unidadTexto = (id) => op.value.unidades.find((u) => u.id === id)?.nombre || ''
/** La del material del catálogo; lo elegido por partida va siempre con la de su APU. */
const unidadDe = (f) => f._material?.unidad || unidadTexto(insumoDe(f) ? insumoDe(f).unidad_medida_id : f.unidad_medida_id) || insumoDe(f)?.compra_unidad || '—'

function alCambiarTipo() {
  // Alimentación y hospedaje son para el personal de una obra.
  if (esRestringido.value && eligePara.value && para.value !== 'proyecto') {
    para.value = 'proyecto'
    alCambiarPara()
  }
  // En servicios todo se escribe a mano.
  if (!esMaterial.value) filas.value.forEach((f) => ((f.insumo_clave || f.partes.length) && desenlazar(f), f.modo === 'catalogo' && cambiarModo(f, 'mano')))
  else filas.value.forEach((f) => !f.descripcion && !f.material_id && (f.modo = 'catalogo'))
}

const filaVacia = (f) => !f.partes.length && !f.recurso_clave && !f.material_id && !f.descripcion.trim() && !String(f.cantidad).trim() && (!f.centro_costo.trim() || f.centro_costo === centroDeTym(f)) && !f.observaciones.trim()
const firmaAbierta = ref(null) // cómo llegó lo guardado: si no se tocó, salir no pregunta
const hayCambios = computed(() => {
  if (guardado.value) return false
  if (guardadoAbierto.value) return guardadoAbierto.value.puede.editar && JSON.stringify(paraGuardar()) !== firmaAbierta.value
  return !!(tipoId.value || filas.value.some((f) => !filaVacia(f)))
})

function paraApi(f) {
  return {
    material_id: f.modo === 'catalogo' ? f.material_id : null,
    descripcion: f.modo === 'mano' ? f.descripcion : null,
    unidad_medida_id: f.unidad_medida_id,
    cantidad: String(f.cantidad).replace(',', '.'),
    centro_costo: f.centro_costo || null,
    observaciones: f.observaciones || null,
    fase_proyecto_id: f.fase_proyecto_id || null,
    presupuesto_partida_id: f.presupuesto_partida_id,
    presupuesto_gasto_id: f.presupuesto_gasto_id,
    centro_adicional_id: f.centro_adicional_id,
    corporativo_partida_id: f.corporativo_partida_id,
    insumo_clave: f.insumo_clave,
    compra_clave: f.compra_clave,
    recurso_clave: f.recurso_clave,
    ...(f.partes.length ? { partes: f.partes.map((p) => ({ presupuesto_partida_id: p.presupuesto_partida_id, insumo_clave: p.insumo_clave, compra_clave: p.compra_clave, recurso_clave: p.recurso_clave, centro_costo: p.centro_costo || null, cantidad: String(p.cantidad).replace(',', '.') })) } : {}),
  }
}

async function guardar() {
  errores.value = {}
  const { filas: juntas, juntados } = juntarIguales(filas.value.filter((f) => !filaVacia(f)))
  if (juntados) {
    filas.value = juntas
    return ElMessageBox.alert('Había ítems con el mismo material para distintas partidas. Los juntamos en un solo ítem, con lo que necesita cada partida: revisa el total y vuelve a enviar.', 'Materiales iguales', { confirmButtonText: 'Revisar' }).catch(() => {})
  }
  if (faltaObra.value) {
    errores.value = { proyecto_id: 'Elige el proyecto.' }
    return ElMessage.warning('Elige para qué proyecto es el requerimiento.')
  }
  const enviar = filas.value.filter((f) => !filaVacia(f))
  if (!enviar.length) {
    errores.value = { items: 'Agrega al menos un ítem.' }
    return
  }
  if (obligaCargo.value) {
    const sinCargo = enviar.filter((f) => !cargoDe(f) && !f.partes.length)
    if (sinCargo.length) {
      errores.value = Object.fromEntries(sinCargo.map((f) => [`${f._key}.cargo`, 'Elige a qué se carga.']))
      return ElMessage.warning('En «Cargar a», elige a qué va cada ítem: sirve para el control del gasto.')
    }
  }
  const aprobador = aprobadores.value.join(' → ')
  const [pasan, fuera] = [enviar.filter((f) => pasaCorporativo(f) > 0 || partesDe(f).some((p) => pasa(p) > 0)).length, enviar.filter((f) => f.centro_adicional_id || partesDe(f).some(fueraDePresupuesto)).length]
  const avisos = [pasan && `${pasan} ${pasan === 1 ? 'ítem pasa' : 'ítems pasan'} lo presupuestado en el presupuesto`, fuera && `${fuera} ${fuera === 1 ? 'está' : 'están'} fuera de presupuesto`].filter(Boolean).join(' y ')
  try {
    await ElMessageBox.confirm(
      `${avisos ? `Atención: ${avisos}. Se puede enviar igual${esGerente ? '' : '; quien aprueba lo verá'}. ` : ''}Se enviará el requerimiento con ${enviar.length} ${enviar.length === 1 ? 'ítem' : 'ítems'}${esGerente ? ' y quedará aprobado. Después ya no podrás cambiarlo ni anularlo.' : `${aprobador ? ` para que lo apruebe: ${aprobador}` : ''}. Después ya no podrás cambiarlo (sí anularlo mientras esté pendiente).`}`,
      'Enviar requerimiento',
      { confirmButtonText: 'Enviar', cancelButtonText: 'Revisar', type: avisos ? 'warning' : 'info' }
    )
  } catch {
    return
  }
  guardando.value = true
  try {
    const { data } = await crearRequerimiento({ empleado_id: empleadoId.value, proyecto_id: obra.value?.proyecto.id, tipo_requerimiento_id: tipoId.value, items: enviar.map(paraApi), ...(guardadoAbierto.value ? { borrador_id: guardadoAbierto.value.id } : {}) })
    guardado.value = true
    ElMessage.success(`Requerimiento ${data.numero} ${esGerente ? 'aprobado' : 'enviado'}.`)
    router.push({ name: misRequerimientos, query: { ver: data.id } })
  } catch (e) {
    if (e?.response?.status === 422) {
      const lista = e.response.data.errors || {}
      const mapa = {}
      for (const [k, v] of Object.entries(lista)) {
        const m = k.match(/^items\.(\d+)\.(\w+)/)
        if (m) {
          const fila = enviar[Number(m[1])]
          if (fila) mapa[`${fila._key}.${m[2]}`] = v[0]
        } else mapa[k] = v[0]
      }
      errores.value = mapa
      if (Object.keys(mapa).some((k) => k.endsWith('.cargo'))) leerCentros()
      ElMessage.error('Hay datos por corregir (marcados en rojo). No se guardó nada.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
    }
  } finally {
    guardando.value = false
  }
}
const err = (fila, campo) => errores.value[`${fila._key}.${campo}`]

onBeforeRouteLeave(async () => {
  if (!hayCambios.value) return true
  try {
    await ElMessageBox.confirm('Tienes un requerimiento sin enviar. ¿Salir de todas formas?', 'Sin enviar', { confirmButtonText: 'Salir', cancelButtonText: 'Quedarme', type: 'warning' })
    return true
  } catch {
    return false
  }
})
const avisar = (e) => hayCambios.value && e.preventDefault()
onMounted(() => {
  window.addEventListener('beforeunload', avisar)
  cargar()
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', avisar))
</script>

<template>
  <component :is="esGerente ? StaffLayout : EmpleadoLayout">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">{{ guardadoAbierto ? (esJefeRevisando ? 'Revisar requerimiento guardado' : 'Requerimiento guardado') : 'Nuevo requerimiento' }}</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          Llena la cabecera y los ítems. El número y la fecha los pone el sistema al enviarlo.
        </p>
      </div>
      <el-button :icon="Back" @click="router.push({ name: misRequerimientos })">Mis requerimientos</el-button>
    </div>

    <div v-loading="cargando" class="space-y-4">
      <el-alert v-if="guardadoAbierto && esJefeRevisando" type="info" show-icon :closable="false" data-aviso="revisar"
        :title="`Lo guardó ${guardadoAbierto.empleado_nombre} (digitador de tu área). Revísalo, corrige lo que haga falta y envíalo, o descártalo.`" />
      <el-alert v-else-if="soloVer" type="info" show-icon :closable="false" data-aviso="cerrado"
        :title="guardadoAbierto.estado === 'enviado' ? `Ya fue enviado por ${guardadoAbierto.revisado_nombre} como requerimiento ${guardadoAbierto.requerimiento?.numero}.` : `Fue descartado por ${guardadoAbierto.revisado_nombre}: ${guardadoAbierto.motivo_descarte}`" />
      <el-alert v-else-if="esDigitador" type="warning" show-icon :closable="false" data-aviso="digitador"
        :title="lugar.jefes.length ? `En este lugar eres DIGITADOR: solo guardas el requerimiento; lo revisa y lo envía: ${lugar.jefes.join(' o ')}.` : 'En este lugar eres DIGITADOR, pero nadie más de tu área puede enviarlo. Avisa al gerente.'" />
      <el-alert v-if="!soloVer && sinConformidad" type="warning" show-icon :closable="false" data-aviso="sin-conformidad" :title="`${sinConformidad} Todavía no puedes enviar este requerimiento.`" />
      <!-- Cabecera -->
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4">
        <div class="grid grid-cols-1 gap-4" :class="eligePara ? 'md:grid-cols-2' : 'md:grid-cols-3'">
          <div>
            <div class="etiqueta">Pido desde (área y lugar)</div>
            <el-select v-model="empleadoId" placeholder="Elige" class="w-full" :disabled="!!guardadoAbierto" :class="{ 'con-error': errores.empleado_id }" @change="alCambiarLugar">
              <el-option v-for="l in lugaresElegibles" :key="l.empleado_id" :label="textoLugar(l)" :value="l.empleado_id" />
            </el-select>
            <div v-if="errores.empleado_id" class="msg-error">{{ errores.empleado_id }}</div>
          </div>
          <el-alert v-if="esGerente && suLugar && !eligePara" type="info" show-icon :closable="false" title="Todavía no hay partidas para ti. Para una obra: en «Quién puede pedir», elige A o B en los grupos que quieras pedir. Para la oficina central: aprueba un presupuesto corporativo." data-aviso="gerente-sin-partidas" />
          <div v-if="eligePara" data-para>
            <div class="etiqueta">Requerimiento para</div>
            <div class="flex flex-wrap items-center gap-2">
              <el-radio-group v-if="!esGerente || (suLugar.usa_corporativos && suLugar.obras.length)" v-model="para" :disabled="soloVer" @change="alCambiarPara">
                <el-radio-button value="corporativo" :disabled="esRestringido" data-para-corporativo>Corporativo</el-radio-button>
                <el-radio-button value="proyecto" data-para-proyecto>Proyecto</el-radio-button>
              </el-radio-group>
              <div v-if="esGerente && !suLugar.obras.length" class="dato">Corporativo (oficina central)</div>
              <el-select v-if="para === 'proyecto'" v-model="obraId" filterable placeholder="Elige el proyecto" class="min-w-[160px] flex-1" :disabled="soloVer" :class="{ 'con-error': errores.proyecto_id }" data-obra @change="alCambiarPara">
                <el-option v-for="o in suLugar.obras" :key="o.proyecto.id" :label="`${o.proyecto.codigo} — ${o.proyecto.nombre}`" :value="o.proyecto.id" />
              </el-select>
            </div>
            <div v-if="errores.proyecto_id" class="msg-error">{{ errores.proyecto_id }}</div>
          </div>
          <div>
            <div class="etiqueta">Tipo de requerimiento</div>
            <el-select v-model="tipoId" placeholder="Elige" class="w-full" :class="{ 'con-error': errores.tipo_requerimiento_id }" @change="alCambiarTipo">
              <el-option v-for="t in tipos" :key="t.id" :label="t.nombre" :value="t.id" />
            </el-select>
            <div v-if="errores.tipo_requerimiento_id" class="msg-error">{{ errores.tipo_requerimiento_id }}</div>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <div class="etiqueta">Número</div>
              <div class="dato font-mono">····-{{ lugar ? formato(lugar.codigo_area) : '····' }}-{{ (op.hoy || '').slice(0, 4) }}</div>
            </div>
            <div>
              <div class="etiqueta">Fecha</div>
              <div class="dato">{{ fechaCorta(op.hoy) }}</div>
            </div>
          </div>
        </div>
        <div v-if="lugar" class="mt-3 text-sm text-gray-600 dark:text-gray-300 flex flex-wrap gap-x-6 gap-y-1">
          <span><strong>Requerimiento:</strong> {{ lugar.proyecto || faltaObra ? 'PROYECTO' : 'CORPORATIVO' }}</span>
          <span v-if="lugar.proyecto"><strong>Proyecto:</strong> {{ lugar.proyecto.codigo }} — {{ lugar.proyecto.nombre }}</span>
          <span><strong>Área:</strong> {{ lugar.area }} ({{ formato(lugar.codigo_area) }})</span>
          <span v-if="guardadoAbierto"><strong>Digitado por:</strong> {{ guardadoAbierto.empleado_nombre }}</span>
          <span v-if="faltaObra && !esRestringido">Elige el proyecto para ver quién aprueba.</span>
          <span v-else-if="esGerente">Queda <strong>aprobado</strong> al enviarlo.</span>
          <span v-else-if="aprobadores.length"><strong>Aprueba:</strong> {{ aprobadores.join(' → ') }}</span>
          <span v-else class="text-red-500">El gerente aún no configuró quién aprueba: no se podrá enviar.</span>
        </div>
        <div v-if="tipo" class="mt-1 text-xs text-gray-500">
          {{ porPartida && !esMaterial ? 'Servicios: usa «Elegir por partida» para los subcontratos y los equipos alquilados que están en el presupuesto. Lo que agregues aparte, dinos en «Cargar a» a qué va.' : porPartida ? 'Materiales: usa «Elegir por partida» para pedir lo que está en el presupuesto. Si el mismo material es para varias partidas, sale en un solo ítem. Lo que agregues aparte, dinos en «Cargar a» a qué va.' : esMaterial ? 'Materiales: elige cada ítem del catálogo o escríbelo a mano si no está.' : esRestringido ? 'Escribe cada ítem a mano y elige en «Cargar a» el gasto general de la obra (o, si es TYM, su fila del costo directo).' : 'Servicios: escribe cada ítem a mano.' }}
        </div>
      </section>

      <!-- Detalle -->
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table :data="filas" row-key="_key" border class="tabla-excel" size="small">
          <el-table-column label="Ítem" width="56" align="center">
            <template #default="{ $index }">{{ $index + 1 }}</template>
          </el-table-column>
          <el-table-column label="Descripción" min-width="320">
            <template #default="{ row }">
              <template v-if="row.modo === 'catalogo' && esMaterial">
                <el-select
                  v-model="row.material_id"
                  filterable
                  remote
                  :remote-method="(t) => buscar(row, t)"
                  :loading="row._buscando"
                  placeholder="Busca en el catálogo (código o nombre)"
                  no-data-text="No se encontró. Usa «escribir a mano»."
                  class="w-full"
                  :class="{ 'con-error': err(row, 'material_id') || err(row, 'descripcion') }"
                  @focus="!row._opciones.length && buscar(row, '')"
                  @change="(id) => elegirMaterial(row, id)"
                >
                  <el-option v-for="m in row._opciones" :key="m.id" :label="m.descripcion" :value="m.id">
                    <span class="font-mono text-xs text-gray-400 mr-2">{{ m.codigo }}</span>{{ m.descripcion }}
                    <span class="text-xs text-gray-400 ml-1">({{ m.unidad }})</span>
                  </el-option>
                </el-select>
                <el-button link type="primary" size="small" @click="cambiarModo(row, 'mano')">No está en el catálogo: escribir a mano</el-button>
              </template>
              <template v-else>
                <el-input
                  v-model="row.descripcion"
                  maxlength="300"
                  :placeholder="esMaterial ? 'Ej.: PALANAS' : 'Ej.: SERVICIO DE TOPOGRAFÍA'"
                  :class="{ 'con-error': err(row, 'descripcion') }"
                  @input="row.descripcion = row.descripcion.toUpperCase()"
                />
                <el-button v-if="esMaterial" link type="primary" size="small" @click="cambiarModo(row, 'catalogo')">Elegir del catálogo</el-button>
              </template>
              <div v-if="err(row, 'material_id') || err(row, 'descripcion')" class="msg-error">{{ err(row, 'material_id') || err(row, 'descripcion') }}</div>
              <div v-if="row._partida" class="text-xs text-gray-500 leading-4 mt-0.5" data-de-partida>
                {{ row._partida.item }} {{ row._partida.descripcion }}<template v-if="row._insumo"> · <b>{{ row._insumo.insumo }}</b>: <template v-if="row._insumo.detalle">detalle del APU</template><template v-else>presupuestado {{ numeroS10(row._insumo.previsto, 4) }} {{ row._insumo.unidad }}</template>, ya pedido {{ numeroS10(row._insumo.pedido, 4) }}</template>
              </div>
              <div v-if="pasa(row) > 0" class="text-xs text-red-600 leading-4" data-aviso-pasa>Pasa lo presupuestado en {{ numeroS10(pasa(row), 4) }} {{ row._insumo.unidad }}. Se puede pedir igual.</div>
              <el-tag v-if="fueraDePresupuesto(row)" size="small" type="warning" data-fuera>Fuera de presupuesto</el-tag>
              <div v-if="row.partes.length" class="mt-1 space-y-1" data-partes>
                <div v-for="p in row.partes" :key="`${p.presupuesto_partida_id}|${p.insumo_clave}|${p.compra_clave}`" class="rounded border border-gray-200 dark:border-gray-700 px-2 py-1" :data-parte="p._partida?.item">
                  <div class="flex items-start gap-2">
                    <div class="flex-1 text-xs text-gray-500 leading-4">
                      <b>{{ p._partida?.item }}</b> {{ p._partida?.descripcion }}<template v-if="p._insumo"> · <b>{{ p._insumo.insumo }}</b>: <template v-if="p._insumo.detalle">detalle del APU</template><template v-else>presupuestado {{ numeroS10(p._insumo.previsto, 4) }} {{ p._insumo.unidad }}</template>, ya pedido {{ numeroS10(p._insumo.pedido, 4) }}</template><template v-if="p.recurso_clave"> · {{ grupoDeRecurso(p.recurso_clave) }}: <b>{{ recursoDe(p)?.recurso }}</b></template>
                    </div>
                    <el-button :icon="Delete" link size="small" type="danger" title="Quitar esta partida" @click="quitarParte(row, p)" />
                  </div>
                  <div class="mt-1 flex items-center gap-2">
                    <el-input v-model="p.cantidad" size="small" inputmode="decimal" placeholder="0" class="!w-24" aria-label="Cantidad para esta partida" @input="(v) => { p.cantidad = v.replace(',', '.').replace(/[^0-9.]/g, ''); totalizar(row) }" />
                    <span class="text-xs text-gray-500">{{ unidadDe(row) }}</span>
                    <el-input v-model="p.centro_costo" size="small" maxlength="50" placeholder="Centro de costo" class="!w-36" @input="(v) => (p.centro_costo = v.toUpperCase())" />
                  </div>
                  <div v-if="pasa(p) > 0" class="text-xs text-red-600 leading-4" data-aviso-pasa>Pasa lo presupuestado en {{ numeroS10(pasa(p), 4) }} {{ p._insumo.unidad }}. Se puede pedir igual.</div>
                  <el-tag v-if="fueraDePresupuesto(p)" size="small" type="warning" data-fuera>Fuera de presupuesto</el-tag>
                </div>
              </div>
              <div v-if="err(row, 'partes')" class="msg-error">{{ err(row, 'partes') }}</div>
              <div v-if="err(row, 'presupuesto_partida_id')" class="msg-error">{{ err(row, 'presupuesto_partida_id') }}</div>
            </template>
          </el-table-column>
          <el-table-column v-if="conCargo" :label="obligaCargo ? 'Cargar a *' : 'Cargar a (opcional)'" min-width="230">
            <template #default="{ row }">
              <span v-if="row.partes.length" class="text-xs text-gray-500">{{ row.partes.length }} partidas</span>
              <span v-else-if="row.insumo_clave" class="text-xs text-gray-500">Partida {{ row._partida?.item }}</span>
              <template v-else>
                <el-select :model-value="cargoDe(row)" filterable clearable :placeholder="textoCargo" :no-match-text="lugar?.usa_corporativos ? 'No está en ningún presupuesto corporativo aprobado.' : 'No está. Llama al administrador corporativo para que cree el centro de costo.'" :class="{ 'con-error': err(row, 'cargo') }" data-cargo @visible-change="(v) => v && leerCentros()" @change="(v) => cargarA(row, v)">
                  <el-option-group v-for="g in opcionesCargo" :key="g.grupo" :label="g.grupo">
                    <el-option v-for="o in g.lista" :key="o.valor" :value="o.valor" :label="o.texto" :title="o.grupo || ''" />
                  </el-option-group>
                </el-select>
                <el-select v-if="row._partida?.recursos?.length" :model-value="row.recurso_clave" clearable placeholder="No está en su APU" class="mt-1" aria-label="A qué recurso del APU va" data-recurso @change="(v) => (row.recurso_clave = v || null)">
                  <el-option v-for="r in row._partida.recursos" :key="r.clave" :value="r.clave" :disabled="r.reemplazado" :label="`${grupoDeRecurso(r.clave)}: ${r.recurso}${r.reemplazado ? ' (se pide por su detalle)' : ''}`" />
                </el-select>
                <template v-if="corporativaDe(row)">
                  <div class="text-xs text-gray-500 leading-4" data-de-corporativo>{{ corporativaDe(row).codigo }} {{ corporativaDe(row).presupuesto }}: presupuestado {{ corporativaDe(row).cantidad }} {{ corporativaDe(row).unidad }}, ya pedido {{ corporativaDe(row).pedido }}</div>
                  <div v-if="pasaCorporativo(row) > 0" class="text-xs text-red-600 leading-4" data-pasa-corporativo>Pasa lo presupuestado en {{ pasaCorporativo(row) }} {{ corporativaDe(row).unidad }}. Se puede pedir igual.</div>
                </template>
                <div v-if="obraDelGasto(row)" class="text-xs text-gray-500 leading-4" data-obra-gasto>Obra {{ obraDelGasto(row).proyecto }} {{ obraDelGasto(row).proyecto_nombre }}</div>
                <div v-if="row._partida?.reembolsable || gastoDe(row)?.reembolsable" class="text-xs text-amber-700 dark:text-amber-400 leading-4" data-reembolsable>Reembolsable: el cliente paga el gasto real, con factura.</div>
                <div v-if="err(row, 'cargo')" class="msg-error" data-error-cargo>{{ err(row, 'cargo') }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column label="Unidad de medida" width="160">
            <template #default="{ row }">
              <span v-if="insumoDe(row) || (row.modo === 'catalogo' && esMaterial)" class="text-gray-500" data-unidad>{{ unidadDe(row) }}</span>
              <template v-else>
                <el-select v-model="row.unidad_medida_id" filterable :placeholder="recursoDe(row)?.unidad || 'Elige'" :class="{ 'con-error': err(row, 'unidad_medida_id') }">
                  <el-option v-for="u in op.unidades" :key="u.id" :label="u.nombre" :value="u.id" />
                </el-select>
                <div v-if="err(row, 'unidad_medida_id')" class="msg-error">{{ err(row, 'unidad_medida_id') }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column label="Cantidad" width="110">
            <template #default="{ row }">
              <div v-if="row.partes.length" class="text-right" data-total>
                <b>{{ row.cantidad || '0' }}</b>
                <div class="text-xs text-gray-500 leading-4">total de {{ row.partes.length }} partidas</div>
                <el-button v-if="sePuedeRedondear(row)" link type="primary" size="small" data-boton="redondear" @click="redondear(row, !row.redondeado)">{{ row.redondeado ? `Volver a ${sumaPartes(row.partes)}` : `Redondear a ${redondeo(row)}` }}</el-button>
              </div>
              <el-input
                v-else
                v-model="row.cantidad"
                inputmode="decimal"
                placeholder="0"
                :class="{ 'con-error': err(row, 'cantidad') }"
                @input="row.cantidad = String(row.cantidad).replace(/[^0-9.,]/g, '')"
              />
              <div v-if="err(row, 'cantidad')" class="msg-error">{{ err(row, 'cantidad') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Centro de costo" width="140">
            <template #default="{ row }">
              <span v-if="row.partes.length" class="text-xs text-gray-500">En cada partida</span>
              <el-input v-else v-model="row.centro_costo" maxlength="50" placeholder="Ej.: M1" :class="{ 'con-error': err(row, 'centro_costo') }" @input="row.centro_costo = row.centro_costo.toUpperCase()" />
              <div v-if="err(row, 'centro_costo')" class="msg-error">{{ err(row, 'centro_costo') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Observaciones" min-width="180">
            <template #default="{ row }">
              <el-input v-model="row.observaciones" maxlength="300" :class="{ 'con-error': err(row, 'observaciones') }" @input="row.observaciones = row.observaciones.toUpperCase()" />
              <div v-if="err(row, 'observaciones')" class="msg-error">{{ err(row, 'observaciones') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Fase" width="150">
            <template #default="{ row }">
              <el-select v-model="row.fase_proyecto_id" clearable placeholder="—" :class="{ 'con-error': err(row, 'fase_proyecto_id') }">
                <el-option v-for="f in op.fases" :key="f.id" :label="`${f.codigo} · ${f.nombre}`" :value="f.id" />
              </el-select>
              <div v-if="err(row, 'fase_proyecto_id')" class="msg-error">{{ err(row, 'fase_proyecto_id') }}</div>
            </template>
          </el-table-column>
          <el-table-column width="52" align="center">
            <template #default="{ row }">
              <el-tooltip content="Quitar ítem" placement="left">
                <el-button :icon="Delete" circle size="small" type="danger" plain @click="quitar(row)" />
              </el-tooltip>
            </template>
          </el-table-column>
        </el-table>
      </section>

      <details v-if="cerradas.length && !soloVer" class="text-sm text-gray-500" data-cerradas>
        <summary class="cursor-pointer">{{ cerradas.length === 1 ? 'Hay 1 partida o gasto que no puedes pedir' : `Hay ${cerradas.length} partidas o gastos que no puedes pedir` }}: mira con quién coordinar</summary>
        <ul class="mt-1 list-disc pl-5"><li v-for="c in cerradas" :key="`${c.item}-${c.id}`">{{ c.proyecto }} · {{ c.item }} {{ c.descripcion }}: {{ c.aviso }}</li></ul>
      </details>
      <p v-if="conCargo && !esGerente && !soloVer && (lugar.proyecto || centros.length)" class="text-sm text-gray-500" data-aviso-centro>En «Cargar a», busca primero en el presupuesto y después en los centros de costo adicionales. ¿No lo encuentras? Llama al administrador corporativo{{ op.administradores?.length ? `, ${op.administradores.join(' o ')},` : '' }} para que lo cree: aparece al volver a abrir la lista.</p>
      <p v-else-if="lugar?.centros_de_otras && !soloVer" class="text-sm text-gray-500" data-aviso-sin-centros>Los centros de costo adicionales de esta obra son de otras áreas. Si lo que pides no está en el presupuesto, coordina con el administrador corporativo{{ op.administradores?.length ? `, ${op.administradores.join(' o ')},` : '' }} para que cree el de tu área.</p>
      <div v-if="errores.items" class="msg-error">{{ errores.items }}</div>
      <div class="flex flex-wrap items-center gap-2">
        <template v-if="!soloVer">
          <el-button v-if="porPartida" type="primary" :icon="List" :disabled="cargando" data-boton="por-partida" @click="eligiendo = true">Elegir por partida</el-button>
          <el-button type="primary" :plain="porPartida" :icon="Plus" :disabled="cargando" @click="agregarItem">Agregar ítem</el-button>
          <template v-if="esDigitador">
            <el-button type="success" :icon="Document" :loading="guardando" :disabled="!suLugar" data-boton="guardar-digitador" @click="guardarDigitador">Guardar</el-button>
            <span class="text-sm text-gray-500">Solo se guarda: todavía no se envía para aprobación.</span>
          </template>
          <template v-else>
            <el-button type="success" :icon="Check" :loading="guardando" :disabled="!suLugar || !tipoId || !!sinConformidad" data-boton="enviar" @click="guardar">Enviar requerimiento</el-button>
            <template v-if="esJefeRevisando">
              <el-button :icon="Document" :loading="guardando" data-boton="guardar-correccion" @click="guardarDigitador">Guardar corrección</el-button>
              <el-button type="danger" plain :icon="CircleClose" data-boton="descartar" @click="descartar">Descartar</el-button>
            </template>
            <span v-if="!suLugar || !tipoId" class="text-sm text-gray-500">Elige el lugar y el tipo para poder enviarlo.</span>
          </template>
        </template>
        <el-button v-else :icon="Back" @click="router.push({ name: 'empleado-requerimientos-guardados' })">Volver a los guardados</el-button>
      </div>
    </div>
    <ElegirInsumos v-model="eligiendo" :empleado-id="empleadoId" :proyecto-id="obra?.proyecto.id" :en-formulario="enFormulario" :servicio="!esMaterial" @agregar="agregarInsumos" @otro="agregarOtro" />
  </component>
</template>

<style scoped>
.etiqueta {
  background: #a6a6a6;
  color: #fff;
  font-weight: 600;
  font-size: 12px;
  padding: 1px 6px;
  margin-bottom: 4px;
}
.dato {
  padding: 4px 6px;
}
.tabla-excel :deep(.el-table__cell) {
  vertical-align: top;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
</style>
