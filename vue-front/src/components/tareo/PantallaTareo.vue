<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Edit, Brush, Delete, Check, Close, Calendar, Lock, Upload, Download, Document, Promotion, ChatDotRound, CircleCheck } from '@element-plus/icons-vue'
import TablaTareo from './TablaTareo.vue'
import { opcionesTareo, abrirTareo, abrirTareoCorporativo, cerrarTareo, guardarTareo, roosterTareo, importarTareo, excelTareo, pdfTareo, enviarTareo, justificacionesTareo, responderJustificacion } from '@/api/tareos'
import { colorDe, MESES, fechaDe, horasEntre, horasTexto } from '@/utils/tareo'
import { errorDe } from '@/utils/trasladoAlmacen'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { abrirPdf } from '@/utils/abrirPdf'

/**
 * «Tareo» de Recursos Humanos: uno por proyecto, mes y régimen.
 * Se elige el proyecto, el régimen y el mes, y se abre. Con «Editar tareo»
 * se marcan las casillas (con un pincel de letra, o pulsando una casilla
 * para el detalle); los cambios quedan pendientes hasta «Guardar tareo».
 * corporativo: el de la oficina central (sin proyecto, régimen ni rooster);
 * lo llena el administrador corporativo y lo cierra con «Cerrar mes».
 */
const props = defineProps({ corporativo: { type: Boolean, default: false } })
const cargando = ref(true)
const opciones = ref(null)
const proyectoId = ref(null)
const regimen = ref('construccion_civil')
const mesElegido = ref('') // «2026-12»
const abriendo = ref(false)
const datos = ref(null)

const vista = ref('actual') // actual | anterior
const desde = ref(1)
const hasta = ref(31)

const editando = ref(false)
const pincel = ref(null) // id de la leyenda, 'vaciar' o null (abre el detalle)
const pendientes = ref({})
const guardando = ref(false)
const cantidadPendientes = computed(() => Object.keys(pendientes.value).length)

onMounted(async () => {
  try {
    opciones.value = await opcionesTareo(props.corporativo)
    proyectoId.value = opciones.value.proyectos[0]?.id ?? null
    mesElegido.value = opciones.value.hoy.slice(0, 7)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el tareo.'))
  } finally {
    cargando.value = false
  }
})

const sinGuardar = () => cantidadPendientes.value > 0
async function confirmarDescartar() {
  if (!sinGuardar()) return true
  try {
    await ElMessageBox.confirm(`Tienes ${cantidadPendientes.value} casilla(s) sin guardar. ¿Descartarlas?`, 'Cambios sin guardar', { confirmButtonText: 'Descartar', cancelButtonText: 'Seguir editando', type: 'warning' })
    return true
  } catch {
    return false
  }
}
onBeforeRouteLeave(() => confirmarDescartar())

const mesFuturo = (d) => {
  const hoy = opciones.value?.hoy
  if (!hoy) return false
  const m = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
  return m > hoy.slice(0, 7)
}

async function abrir() {
  if ((!props.corporativo && !proyectoId.value) || !mesElegido.value) return ElMessage.warning(props.corporativo ? 'Elige el mes.' : 'Elige el proyecto y el mes.')
  if (!(await confirmarDescartar())) return
  abriendo.value = true
  try {
    const [anio, mes] = mesElegido.value.split('-').map(Number)
    mostrar(await (props.corporativo ? abrirTareoCorporativo(anio, mes) : abrirTareo(proyectoId.value, anio, mes, regimen.value)), true)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir el tareo.'))
  } finally {
    abriendo.value = false
  }
}

/** Pone el tareo en pantalla; al abrir uno nuevo elige la vista de fechas. */
function mostrar(t, nuevo = false) {
  datos.value = t
  pendientes.value = {}
  if (!nuevo) return
  editando.value = false
  pincel.value = null
  soltarTeclado()
  const mesActual = t.hoy.slice(0, 7) === fechaDe(t.anio, t.mes, 1).slice(0, 7)
  vista.value = mesActual ? 'actual' : 'anterior'
  desde.value = 1
  hasta.value = mesActual ? Number(t.hoy.slice(8, 10)) : t.dias_mes
}

/** Último día del mes que ya pasó (o es hoy): los demás aún no se tarean. */
const ultimoTareable = computed(() => {
  const t = datos.value
  if (!t) return 31
  const mes = fechaDe(t.anio, t.mes, 1).slice(0, 7)
  return t.hoy.slice(0, 7) === mes ? Number(t.hoy.slice(8, 10)) : t.dias_mes
})
const esMesActual = computed(() => datos.value && datos.value.hoy.slice(0, 7) === fechaDe(datos.value.anio, datos.value.mes, 1).slice(0, 7))
const rango = computed(() => {
  if (vista.value === 'actual' && esMesActual.value) {
    const d = Number(datos.value.hoy.slice(8, 10))
    return [d, d]
  }
  return [Math.min(desde.value, hasta.value), Math.max(desde.value, hasta.value)]
})

const leyendaActiva = computed(() => (datos.value?.leyenda || []).filter((l) => l.activo))
const leyendaPorId = computed(() => Object.fromEntries((datos.value?.leyenda || []).map((l) => [l.id, l])))
const rcc = computed(() => datos.value?.regimen === 'construccion_civil')

// ── Editar ──

function empezarEdicion() {
  editando.value = true
  pincel.value = null
}
async function cancelarEdicion() {
  if (!(await confirmarDescartar())) return
  pendientes.value = {}
  editando.value = false
  pincel.value = null
  soltarTeclado()
}

const casillaGuardada = (fila, fecha) => fila.dias[fecha]

function poner(fila, fecha, cambio) {
  const clave = `${fila.id}|${fecha}`
  const guardada = casillaGuardada(fila, fecha)
  const copia = { ...pendientes.value }
  if (!cambio.leyenda_id && !guardada) delete copia[clave] // vaciar lo que ya está vacío: nada que hacer
  else copia[clave] = { tareo_trabajador_id: fila.id, fecha, ...cambio }
  pendientes.value = copia
}

function pulsarCelda(fila, fecha) {
  if (!editando.value) return
  // Que el teclado vaya a la tabla aunque antes se escribiera en un campo.
  if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur()
  soltarLetras(false)
  const yaElegida = cursor.value?.filaId === fila.id && cursor.value?.fecha === fecha
  cursor.value = { filaId: fila.id, fecha }
  if (casillaGuardada(fila, fecha)?.bloqueado) {
    return ElMessage.warning('Esa casilla tiene una falta declarada improcedente: ya no se cambia.')
  }
  if (pincel.value) return aplicarPincel(fila, fecha)
  // Pincel «Teclado / detalle»: el primer clic elige la casilla (para escribir
  // con el teclado); otro clic en ella (o doble clic, o Enter) abre el detalle.
  if (yaElegida) abrirDetalle(fila, fecha)
}

/** Pone en la casilla la letra del pincel (o la vacía con «Vaciar»). */
function aplicarPincel(fila, fecha) {
  if (pincel.value === 'vaciar') return poner(fila, fecha, { leyenda_id: null })
  poner(fila, fecha, { leyenda_id: pincel.value, motivo: '', hora_entrada: null, hora_salida: null, horas: null })
}

/** Arrastrar el pincel: pinta todas las casillas del rectángulo menos las bloqueadas. */
function pintarVarias(lista) {
  if (!editando.value || !pincel.value) return
  let bloqueadas = 0
  for (const { fila, fecha } of lista) {
    if (casillaGuardada(fila, fecha)?.bloqueado) bloqueadas++
    else aplicarPincel(fila, fecha)
  }
  if (bloqueadas) ElMessage.warning(`${bloqueadas} casilla(s) con falta declarada improcedente no se cambiaron: están bloqueadas.`)
}

/** La letra del pincel ({ abreviatura, descripcion }) o null si es «Detalle» o «Vaciar». */
const pincelLetra = computed(() => (pincel.value && pincel.value !== 'vaciar' ? leyendaPorId.value[pincel.value] || null : null))

/**
 * Pulsar el número de un día: pone la letra del pincel a TODOS en ese día,
 * solo en las casillas vacías (lo ya marcado, también lo que está sin
 * guardar, no se toca; las bloqueadas siempre tienen letra).
 */
function llenarDia(fecha) {
  if (!editando.value) return
  if (!pincelLetra.value) return ElMessage.warning('Elige primero una letra del pincel (A, F, DL…): esa letra se pone a todos en el día.')
  const dia = Number(fecha.slice(8, 10))
  let puestas = 0
  for (const fila of datos.value.trabajadores) {
    const p = pendientes.value[`${fila.id}|${fecha}`]
    const conLetra = p ? !!p.leyenda_id : !!casillaGuardada(fila, fecha)
    if (conLetra) continue
    poner(fila, fecha, { leyenda_id: pincel.value, motivo: '', hora_entrada: null, hora_salida: null, horas: null })
    puestas++
  }
  if (!datos.value.trabajadores.length) return ElMessage.info('No hay trabajadores en este tareo.')
  if (!puestas) return ElMessage.info(`El día ${dia} ya tiene letra en todos los trabajadores: no se cambió nada.`)
  ElMessage.success(`Se puso «${pincelLetra.value.abreviatura}» a ${puestas} trabajador(es) en el día ${dia}. Pulsa «Guardar tareo» para guardarlo.`)
}

// ── Teclado, como en Excel ──
// Se pulsa una casilla (queda con marco azul) y se escribe la abreviatura:
// se pone y pasa a la casilla de la derecha (al final de la fila, a la
// siguiente fila). Flechas: moverse. Supr / Retroceso: vaciar. Enter: detalle.
// Esc: soltar. Las abreviaturas de varias letras (DL, AU, PNR) se escriben
// seguidas; si una es el comienzo de otra (A / AU) se espera un momento.
const cursor = ref(null) // { filaId, fecha }
const letras = ref('') // lo que se va escribiendo
let espera = null
const ESPERA_MS = 800

const diasTecleables = computed(() => {
  const t = datos.value
  if (!t) return []
  const r = []
  for (let d = rango.value[0]; d <= Math.min(rango.value[1], t.dias_mes, ultimoTareable.value); d++) r.push(fechaDe(t.anio, t.mes, d))
  return r
})
const filaCursor = computed(() => (cursor.value ? datos.value?.trabajadores.find((f) => f.id === cursor.value.filaId) || null : null))
const abreviaturas = computed(() => leyendaActiva.value.map((l) => l.abreviatura.toUpperCase()))

function soltarTeclado() {
  clearTimeout(espera)
  letras.value = ''
  cursor.value = null
}

/** Mueve el cursor; «siguiente» = a la derecha y, al final de la fila, al comienzo de la siguiente. */
function moverCursor(df, dd, siguiente = false) {
  const filas = datos.value?.trabajadores || []
  const dias = diasTecleables.value
  if (!cursor.value) return
  let fi = filas.findIndex((f) => f.id === cursor.value.filaId)
  let di = dias.indexOf(cursor.value.fecha)
  if (fi < 0 || di < 0) return soltarTeclado()
  if (siguiente) {
    di++
    if (di >= dias.length) {
      if (fi + 1 < filas.length) { fi++; di = 0 } else di = dias.length - 1
    }
  } else {
    fi = Math.min(Math.max(fi + df, 0), filas.length - 1)
    di = Math.min(Math.max(di + dd, 0), dias.length - 1)
  }
  cursor.value = { filaId: filas[fi].id, fecha: dias[di] }
}

/** ¿El cursor sigue en una casilla que se ve y se puede marcar? */
const cursorValido = () => !!filaCursor.value && diasTecleables.value.includes(cursor.value.fecha)

function ponerPorTeclado(cambio, mover) {
  if (!cursorValido()) return soltarTeclado()
  const fila = filaCursor.value
  const fecha = cursor.value.fecha
  if (casillaGuardada(fila, fecha)?.bloqueado) ElMessage.warning('Esa casilla tiene una falta declarada improcedente: ya no se cambia.')
  else poner(fila, fecha, cambio)
  if (mover) moverCursor(0, 0, true)
}

/** Pone lo escrito (si es una abreviatura) y, con «mover», pasa a la siguiente casilla. */
function soltarLetras(mover = true) {
  clearTimeout(espera)
  const escrito = letras.value
  letras.value = ''
  if (!escrito) return
  const l = leyendaActiva.value.find((x) => x.abreviatura.toUpperCase() === escrito)
  if (!l) return ElMessage.warning(`No hay ninguna letra «${escrito}» en la leyenda.`)
  ponerPorTeclado({ leyenda_id: l.id, motivo: '', hora_entrada: null, hora_salida: null, horas: null }, mover)
}

function teclear(ch) {
  let escrito = letras.value + ch
  if (!abreviaturas.value.some((a) => a.startsWith(escrito))) {
    soltarLetras(true) // lo anterior ya estaba completo: va a su casilla
    escrito = ch
    if (!abreviaturas.value.some((a) => a.startsWith(escrito))) return ElMessage.warning(`Ninguna letra de la leyenda empieza con «${ch}».`)
  }
  letras.value = escrito
  clearTimeout(espera)
  const exacta = abreviaturas.value.includes(escrito)
  const masLargas = abreviaturas.value.some((a) => a !== escrito && a.startsWith(escrito))
  if (exacta && !masLargas) return soltarLetras(true)
  espera = setTimeout(() => soltarLetras(true), ESPERA_MS)
}

const hayVentanaAbierta = () => [...document.querySelectorAll('.el-overlay')].some((o) => getComputedStyle(o).display !== 'none')

function alTeclear(e) {
  if (!editando.value || !cursor.value || e.ctrlKey || e.metaKey || e.altKey) return
  const activo = document.activeElement
  if (activo && activo.matches('input, textarea, select, [contenteditable="true"]')) return
  if (detalle.value || hayVentanaAbierta()) return
  if (!cursorValido()) return soltarTeclado()
  const mover = { ArrowRight: [0, 1], ArrowLeft: [0, -1], ArrowDown: [1, 0], ArrowUp: [-1, 0] }[e.key]
  if (mover) {
    e.preventDefault()
    soltarLetras(false)
    return moverCursor(...mover)
  }
  if (e.key === 'Enter') {
    e.preventDefault()
    soltarLetras(false)
    return abrirDetalle(filaCursor.value, cursor.value.fecha)
  }
  if (e.key === 'Escape') return soltarTeclado()
  if (e.key === 'Delete' || e.key === 'Backspace') {
    e.preventDefault()
    if (letras.value) {
      letras.value = letras.value.slice(0, -1)
      clearTimeout(espera)
      if (letras.value) espera = setTimeout(() => soltarLetras(true), ESPERA_MS)
      return
    }
    return ponerPorTeclado({ leyenda_id: null }, false)
  }
  if (e.key.length === 1 && /[\p{L}\p{N}]/u.test(e.key)) {
    e.preventDefault()
    teclear(e.key.toUpperCase())
  }
}
onMounted(() => window.addEventListener('keydown', alTeclear))
onBeforeUnmount(() => {
  window.removeEventListener('keydown', alTeclear)
  clearTimeout(espera)
})

// Detalle de una casilla
const detalle = ref(null)
function abrirDetalle(fila, fecha) {
  const p = pendientes.value[`${fila.id}|${fecha}`]
  const g = casillaGuardada(fila, fecha)
  const actual = p || (g ? { leyenda_id: g.leyenda_id, motivo: g.motivo, hora_entrada: g.hora_entrada, hora_salida: g.hora_salida, horas: g.horas_manual ? g.horas : null } : null)
  detalle.value = {
    fila,
    fecha,
    dia: Number(fecha.slice(8, 10)),
    leyenda_id: actual?.leyenda_id ?? leyendaActiva.value[0]?.id ?? null,
    dias: 1,
    motivo: actual?.motivo || '',
    hora_entrada: actual?.hora_entrada || '',
    hora_salida: actual?.hora_salida || '',
    horas: actual?.horas ?? null,
    tenia: !!(g || (p && p.leyenda_id)),
  }
}
const maxDiasSeguidos = computed(() => (detalle.value ? ultimoTareable.value - detalle.value.dia + 1 : 1))
const horasDetalle = computed(() => {
  const d = detalle.value
  if (!d) return null
  if (d.horas !== null && d.horas !== undefined && d.horas !== '') return Number(d.horas)
  if (d.hora_entrada && d.hora_salida) return horasEntre(d.hora_entrada, d.hora_salida, d.fila.turno)
  const l = leyendaPorId.value[d.leyenda_id]
  return l ? Number(rcc.value ? l.horas_rcc : l.horas_comun) : null
})
const origenHoras = computed(() => {
  const d = detalle.value
  if (!d) return ''
  if (d.horas !== null && d.horas !== undefined && d.horas !== '') return 'puestas a mano'
  if (d.hora_entrada && d.hora_salida) return d.fila.turno ? `de la entrada a la salida, sin las pausas del turno «${d.fila.turno.nombre}»` : 'de la entrada a la salida (sin turno asignado)'
  return 'de la leyenda'
})
const horasHueco = computed(() => (detalle.value?.fila.turno ? `${detalle.value.fila.turno.ingreso} a ${detalle.value.fila.turno.salida}` : ''))

function aceptarDetalle() {
  const d = detalle.value
  if (!d.leyenda_id) return ElMessage.warning('Elige la letra.')
  if (!d.hora_entrada !== !d.hora_salida) return ElMessage.warning('Pon la hora de entrada y la de salida (o ninguna).')
  const fechas = []
  for (let i = 0; i < d.dias; i++) fechas.push(fechaDe(datos.value.anio, datos.value.mes, d.dia + i))
  const bloqueada = fechas.find((f) => casillaGuardada(d.fila, f)?.bloqueado)
  if (bloqueada) return ElMessage.warning(`El día ${Number(bloqueada.slice(8, 10))} tiene una falta declarada improcedente: esa casilla ya no se cambia.`)
  const cambio = {
    leyenda_id: d.leyenda_id,
    motivo: d.motivo.trim(),
    hora_entrada: d.hora_entrada || null,
    hora_salida: d.hora_salida || null,
    horas: d.horas === '' ? null : d.horas,
  }
  for (const f of fechas) poner(d.fila, f, cambio)
  detalle.value = null
}
function vaciarDetalle() {
  poner(detalle.value.fila, detalle.value.fecha, { leyenda_id: null })
  detalle.value = null
}

async function guardar() {
  if (!sinGuardar()) return ElMessage.info('No hay cambios por guardar.')
  guardando.value = true
  try {
    const cambios = Object.values(pendientes.value).map((c) => (c.leyenda_id ? c : { tareo_trabajador_id: c.tareo_trabajador_id, fecha: c.fecha, leyenda_id: null }))
    const r = await guardarTareo(datos.value.id, cambios)
    mostrar(r)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error({ message: errorDe(e, 'No se pudo guardar el tareo.'), duration: 6000 })
  } finally {
    guardando.value = false
  }
}

// ── Rooster ──
const roosterDialogo = ref(false)
const roosterLeyenda = ref(null)
const poniendoRooster = ref(false)
function abrirRooster() {
  if (sinGuardar()) return ElMessage.warning('Primero guarda (o cancela) los cambios pendientes.')
  roosterLeyenda.value = leyendaActiva.value.find((l) => l.abreviatura === 'DL')?.id ?? leyendaActiva.value[0]?.id ?? null
  roosterDialogo.value = true
}
async function ponerRooster() {
  if (!roosterLeyenda.value) return ElMessage.warning('Elige la letra del día libre.')
  poniendoRooster.value = true
  try {
    const r = await roosterTareo(datos.value.id, roosterLeyenda.value)
    mostrar(r)
    roosterDialogo.value = false
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron poner los días libres.'))
  } finally {
    poniendoRooster.value = false
  }
}

// ── Descargas (PDF y Excel, de ÍTEM al conteo de días) ──
const descargando = ref('')
const nombreArchivo = computed(() => (datos.value ? `tareo-${datos.value.proyecto.codigo}-${datos.value.anio}-${String(datos.value.mes).padStart(2, '0')}` : 'tareo'))
async function descargarExcel() {
  if (sinGuardar()) ElMessage.info('El Excel trae lo guardado: tus cambios pendientes no salen.')
  descargando.value = 'excel'
  try {
    descargarArchivo(await excelTareo('empleado', datos.value.id), `${nombreArchivo.value}.xlsx`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo descargar el Excel.'))
  } finally {
    descargando.value = ''
  }
}
async function verPdf() {
  descargando.value = 'pdf'
  try {
    await abrirPdf(() => pdfTareo('empleado', datos.value.id), `${nombreArchivo.value}.pdf`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo generar el PDF.'))
  } finally {
    descargando.value = ''
  }
}

// ── Importar Excel: primero la revisión, luego «Importar» ──
const importar = ref(null) // { archivo, revision, cargando }
function abrirImportar() {
  if (sinGuardar()) return ElMessage.warning('Primero guarda (o cancela) los cambios pendientes.')
  importar.value = { archivo: null, revision: null, cargando: false }
}
async function elegirArchivo(ev) {
  const archivo = ev.target.files?.[0]
  ev.target.value = ''
  if (!archivo) return
  importar.value = { archivo, revision: null, cargando: true }
  try {
    importar.value.revision = await importarTareo(datos.value.id, archivo)
  } catch (e) {
    importar.value.archivo = null
    ElMessage.error({ message: errorDe(e, 'No se pudo leer el Excel.'), duration: 6000 })
  } finally {
    importar.value.cargando = false
  }
}
async function confirmarImportar() {
  importar.value.cargando = true
  try {
    const r = await importarTareo(datos.value.id, importar.value.archivo, true)
    mostrar(r)
    importar.value = null
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error({ message: errorDe(e, 'No se pudo importar.'), duration: 6000 })
    importar.value.cargando = false
  }
}

// ── Enviar al residente ──
const enviando = ref(false)
async function enviar() {
  if (sinGuardar()) return ElMessage.warning('Primero guarda (o cancela) los cambios pendientes.')
  try {
    await ElMessageBox.confirm('Se envía al residente de obra para que lo apruebe. Mientras tanto ya no se puede cambiar (salvo que lo devuelva). ¿Enviar?', 'Enviar tareo', { confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  enviando.value = true
  try {
    const r = await enviarTareo(datos.value.id)
    mostrar(r)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo enviar el tareo.'))
  } finally {
    enviando.value = false
  }
}

// ── Cerrar el mes (solo el corporativo) ──
const cerrando = ref(false)
/** Casillas sin letra de los días que ya pasaron: se avisan antes de cerrar. */
function casillasVacias() {
  const t = datos.value
  let n = 0
  for (const f of t.trabajadores) for (let d = 1; d <= ultimoTareable.value; d++) if (!f.dias[fechaDe(t.anio, t.mes, d)]) n++
  return n
}
async function cerrar() {
  if (sinGuardar()) return ElMessage.warning('Primero guarda (o cancela) los cambios pendientes.')
  const t = datos.value
  const avisos = []
  if (ultimoTareable.value < t.dias_mes) avisos.push(`el mes aún no termina (hoy es ${ultimoTareable.value} y el mes tiene ${t.dias_mes} días)`)
  const vacias = casillasVacias()
  if (vacias) avisos.push(`hay ${vacias} casilla(s) sin letra`)
  try {
    await ElMessageBox.confirm(`${avisos.length ? `Ojo: ${avisos.join(' y ')}. ` : ''}Al cerrar el mes ya nadie podrá cambiarlo. ¿Cerrar ${MESES[t.mes - 1]} ${t.anio}?`, 'Cerrar mes', { confirmButtonText: 'Cerrar mes', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  cerrando.value = true
  try {
    const r = await cerrarTareo(t.id)
    mostrar(r)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cerrar el mes.'))
  } finally {
    cerrando.value = false
  }
}
const fechaHora = (en) => new Date(en).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' })
const firma = (q) => (q ? `${q.nombre}${q.cargo ? ` (${q.cargo})` : ''} · ${fechaHora(q.en)}` : '—')

// ── Justificaciones de faltas (el trabajador las pide desde «Mi tareo») ──
const panelJust = ref(false)
const justificaciones = ref([])
const cargandoJust = ref(false)
const respuestas = ref({}) // id → texto
const TIPO_JUST = { abierta: 'warning', aceptada: 'success', improcedente: 'danger' }
async function abrirJustificaciones() {
  panelJust.value = true
  cargandoJust.value = true
  try {
    justificaciones.value = (await justificacionesTareo(datos.value.id)).justificaciones
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar las justificaciones.'))
  } finally {
    cargandoJust.value = false
  }
}
async function responder(j, accion) {
  const textoR = (respuestas.value[j.id] || '').trim()
  if (accion === 'mensaje' && !textoR) return ElMessage.warning('Escribe el mensaje para el trabajador.')
  if (accion !== 'mensaje') {
    const pregunta = accion === 'aceptar'
      ? 'Se acepta la justificación. Después cámbiale la letra a ese día si corresponde (por ejemplo, descanso médico). ¿Aceptar?'
      : 'La falta queda y la casilla se BLOQUEA: ya no se podrá cambiar. ¿Declararla improcedente?'
    try {
      await ElMessageBox.confirm(pregunta, accion === 'aceptar' ? 'Aceptar justificación' : 'Falta improcedente', { confirmButtonText: accion === 'aceptar' ? 'Aceptar' : 'Improcedente', cancelButtonText: 'Cancelar', type: 'warning' })
    } catch {
      return
    }
  }
  cargandoJust.value = true
  try {
    const r = await responderJustificacion(datos.value.id, j.id, accion, textoR)
    justificaciones.value = r.justificaciones
    respuestas.value[j.id] = ''
    mostrar(r)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo responder.'))
  } finally {
    cargandoJust.value = false
  }
}

const tipoEstado = { abierto: 'primary', enviado: 'warning', devuelto: 'danger', cerrado: 'success' }
</script>

<template>
  <div class="space-y-4" data-pantalla-tareo>
    <div>
      <h1 class="text-xl font-semibold text-gray-800 dark:text-gray-100">{{ corporativo ? 'Tareo corporativo' : 'Tareo' }}</h1>
      <p v-if="corporativo" class="text-sm text-gray-500">El personal de la oficina central, un tareo por mes. Lo llenas tú y, cuando esté completo, lo cierras con «Cerrar mes».</p>
      <p v-else class="text-sm text-gray-500">Un tareo por proyecto, mes y régimen. Las horas salen de la leyenda (o de la entrada y salida) y se pueden corregir a mano.</p>
    </div>

    <div v-if="cargando" class="text-gray-500">Cargando…</div>

    <template v-else-if="opciones">
      <!-- Elegir el tareo -->
      <div class="flex flex-wrap items-end gap-3 bg-white dark:bg-gray-900 p-3 rounded border border-gray-200 dark:border-gray-700">
        <div v-if="!corporativo">
          <div class="text-xs text-gray-500 mb-1">Proyecto</div>
          <el-select v-model="proyectoId" filterable style="width: 300px" data-campo="proyecto">
            <el-option v-for="p in opciones.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
          </el-select>
        </div>
        <div v-if="!corporativo">
          <div class="text-xs text-gray-500 mb-1">Régimen</div>
          <el-radio-group v-model="regimen" data-campo="regimen">
            <el-radio-button v-for="r in opciones.regimenes" :key="r.valor" :value="r.valor" :data-regimen="r.valor">{{ r.texto }}</el-radio-button>
          </el-radio-group>
        </div>
        <div>
          <div class="text-xs text-gray-500 mb-1">Mes</div>
          <div data-campo="mes">
            <el-date-picker v-model="mesElegido" type="month" value-format="YYYY-MM" format="MMMM YYYY" :clearable="false" :disabled-date="mesFuturo" style="width: 170px" />
          </div>
        </div>
        <el-button type="primary" :icon="Calendar" :loading="abriendo" data-boton="abrir-tareo" @click="abrir">Abrir tareo</el-button>
      </div>

      <template v-if="datos">
        <!-- Cabecera del tareo -->
        <div class="flex flex-wrap items-center gap-3">
          <div class="font-semibold text-gray-800 dark:text-gray-100" data-titulo-tareo>
            {{ datos.proyecto.texto }} · {{ datos.regimen_texto }} · {{ MESES[datos.mes - 1] }} {{ datos.anio }}
          </div>
          <el-tag :type="tipoEstado[datos.estado]" data-estado-tareo>{{ datos.estado_texto }}</el-tag>
          <span class="text-sm text-gray-500">Horas proyectadas al mes: <b>{{ horasTexto(datos.horas_mes) }}</b></span>
        </div>

        <el-alert v-if="datos.sin_regimen > 0" type="warning" :closable="false" show-icon data-aviso-sin-regimen
          :title="`${datos.sin_regimen} trabajador(es) activo(s) del proyecto no tienen régimen: no salen en ningún tareo. Pónselo en «Trabajadores de obra».`" />
        <el-alert v-if="datos.estado === 'enviado'" type="info" :closable="false" show-icon data-aviso-no-editable
          :title="`Enviado al residente de obra el ${datos.elaborado ? fechaHora(datos.elaborado.en) : ''}: espera que lo apruebe o lo devuelva. Mientras tanto solo se puede ver.`" />
        <el-alert v-else-if="datos.estado === 'cerrado'" type="success" :closable="false" show-icon data-aviso-no-editable
          :title="`${datos.estado_texto} por ${datos.aprobado?.nombre || ''}: ya no se puede cambiar.`" />
        <el-alert v-if="datos.estado === 'devuelto' && datos.devuelto" type="error" :closable="false" show-icon data-aviso-devuelto
          :title="`Devuelto por ${datos.devuelto.nombre} el ${fechaHora(datos.devuelto.en)}: ${datos.devuelto.motivo}`" description="Corrige lo que haga falta y vuelve a enviarlo." />
        <div class="text-xs text-gray-500 flex flex-wrap gap-4" data-firmas>
          <span>ELABORADO POR: <b>{{ firma(datos.elaborado) }}</b></span>
          <span>{{ corporativo ? 'CERRADO POR' : 'APROBADO POR' }}: <b>{{ firma(datos.aprobado) }}</b></span>
        </div>

        <!-- Fechas -->
        <div class="flex flex-wrap items-center gap-3">
          <span class="text-sm text-gray-600 dark:text-gray-300">Fecha:</span>
          <el-radio-group v-model="vista" size="small" data-campo="vista">
            <el-radio-button value="actual" :disabled="!esMesActual" data-vista="actual">Actual (hoy)</el-radio-button>
            <el-radio-button value="anterior" data-vista="anterior">Anterior</el-radio-button>
          </el-radio-group>
          <template v-if="vista === 'anterior' || !esMesActual">
            <span class="text-sm">del día</span>
            <el-input-number v-model="desde" :min="1" :max="datos.dias_mes" size="small" controls-position="right" style="width: 90px" data-campo="desde" />
            <span class="text-sm">al</span>
            <el-input-number v-model="hasta" :min="1" :max="datos.dias_mes" size="small" controls-position="right" style="width: 90px" data-campo="hasta" />
            <el-button size="small" link type="primary" @click="desde = 1; hasta = datos.dias_mes">Todo el mes</el-button>
          </template>
        </div>

        <!-- Barra de edición y descargas -->
        <div class="flex flex-wrap items-center gap-2">
          <template v-if="datos.puede_editar && !editando">
            <el-button type="primary" :icon="Edit" data-boton="editar-tareo" @click="empezarEdicion">Editar tareo</el-button>
            <el-button v-if="!corporativo" :icon="Calendar" data-boton="rooster" @click="abrirRooster">Poner días libres del rooster</el-button>
            <el-button :icon="Upload" data-boton="importar-tareo" @click="abrirImportar">Importar Excel</el-button>
            <el-button v-if="corporativo" type="warning" :icon="CircleCheck" :loading="cerrando" data-boton="cerrar-tareo" @click="cerrar">Cerrar mes</el-button>
            <el-button v-else type="warning" :icon="Promotion" :loading="enviando" data-boton="enviar-tareo" @click="enviar">Enviar al residente</el-button>
          </template>
          <template v-else-if="editando">
            <el-button type="success" :icon="Check" :loading="guardando" data-boton="guardar-tareo" @click="guardar">
              Guardar tareo{{ cantidadPendientes ? ` (${cantidadPendientes})` : "" }}
            </el-button>
            <el-button :icon="Close" data-boton="cancelar-tareo" @click="cancelarEdicion">Cancelar</el-button>
          </template>
          <div class="ml-auto flex gap-2">
            <el-badge :value="datos.justificaciones_abiertas" :hidden="!datos.justificaciones_abiertas" type="danger">
              <el-button :icon="ChatDotRound" data-boton="justificaciones" @click="abrirJustificaciones">Justificaciones</el-button>
            </el-badge>
            <el-button :icon="Document" :loading="descargando === 'pdf'" data-boton="pdf-tareo" @click="verPdf">Descargar PDF</el-button>
            <el-button :icon="Download" :loading="descargando === 'excel'" data-boton="excel-tareo" @click="descargarExcel">Descargar Excel</el-button>
          </div>
        </div>

        <!-- Pinceles -->
        <div v-if="editando" class="flex flex-wrap items-center gap-2 bg-indigo-50 dark:bg-gray-800 p-2 rounded" data-pinceles>
          <span class="text-sm text-gray-600 dark:text-gray-300 flex items-center gap-1"><el-icon><Brush /></el-icon> Pincel:</span>
          <button type="button" class="pincel" :class="{ activo: pincel === null }" data-pincel="detalle" title="Un clic elige la casilla para escribir con el teclado; doble clic (o Enter) abre el detalle: horas, motivo, días seguidos" @click="pincel = null">Teclado / detalle</button>
          <button v-for="l in leyendaActiva" :key="l.id" type="button" class="pincel" :class="{ activo: pincel === l.id }" :style="colorDe(l.abreviatura)" :title="`${l.descripcion} · ${horasTexto(rcc ? l.horas_rcc : l.horas_comun)} h`" :data-pincel="l.abreviatura" @click="pincel = l.id">{{ l.abreviatura }}</button>
          <button type="button" class="pincel" :class="{ activo: pincel === 'vaciar' }" data-pincel="vaciar" @click="pincel = 'vaciar'"><el-icon><Delete /></el-icon> Vaciar</button>
          <span class="text-xs text-gray-500" data-ayuda-pincel>Elige una letra y pulsa una casilla, <b>arrastra</b> con el clic apretado para pintar varias, o pulsa el <b>número del día</b> para ponerla a todos en ese día (solo en las vacías). Las casillas cambiadas se ven con borde naranja hasta que guardes. Los días que aún no pasan no se marcan.</span>
          <div class="w-full text-xs rounded px-2 py-1" :class="cursor ? 'bg-blue-100 text-blue-900 dark:bg-blue-900/40 dark:text-blue-100' : 'text-gray-500'" data-teclado>
            <template v-if="cursor && filaCursor">
              ⌨ <b>{{ filaCursor.codigo }} {{ filaCursor.nombre_completo }} · día {{ Number(cursor.fecha.slice(8, 10)) }}</b>
              <span v-if="letras" class="ml-1 px-1.5 rounded bg-white dark:bg-gray-800 font-bold" data-letras>{{ letras }}…</span>
              — escribe la letra (A, F, DL…) y pasa sola a la siguiente; flechas para moverte, Supr borra, Enter abre el detalle, Esc suelta.
            </template>
            <template v-else>⌨ Con el teclado: pulsa una casilla y escribe la letra (A, F, DL…), como en Excel. Con «Teclado / detalle», el doble clic abre el detalle de la casilla.</template>
          </div>
        </div>

        <TablaTareo :datos="datos" :pendientes="pendientes" :desde="rango[0]" :hasta="rango[1]" :editando="editando" :pincel="pincelLetra" :arrastrar="editando && !!pincel" :cursor="editando ? cursor : null" @celda="pulsarCelda" @dia="llenarDia" @pintar="pintarVarias" />

        <!-- Leyenda -->
        <div class="flex flex-wrap gap-2 text-xs" data-leyenda-tareo>
          <span v-for="l in datos.leyenda.filter((x) => x.activo)" :key="l.id" class="flex items-center gap-1">
            <span class="inline-block px-1.5 py-0.5 rounded font-bold border border-gray-300" :style="colorDe(l.abreviatura)">{{ l.abreviatura }}</span>{{ l.descripcion }}
          </span>
          <span class="flex items-center gap-1"><el-icon><Lock /></el-icon> borde oscuro: falta improcedente (bloqueada)</span>
        </div>
      </template>
    </template>
    <el-empty v-else :description="corporativo ? 'El tareo de la oficina central es del administrador corporativo.' : 'No manejas la lista de trabajadores de ningún proyecto: el tareo lo hace Recursos Humanos del proyecto.'" data-sin-acceso />

    <!-- Detalle de una casilla -->
    <el-dialog :model-value="!!detalle" width="480px" :title="detalle ? `${detalle.fila.codigo} ${detalle.fila.nombre_completo} — día ${detalle.dia}` : ''" data-dialogo="detalle-casilla" @close="detalle = null">
      <div v-if="detalle" class="space-y-3">
        <div>
          <div class="text-sm mb-1">Letra</div>
          <div class="flex flex-wrap gap-1" data-campo="letra">
            <button v-for="l in leyendaActiva" :key="l.id" type="button" class="pincel" :class="{ activo: detalle.leyenda_id === l.id }" :style="colorDe(l.abreviatura)" :title="l.descripcion" :data-letra="l.abreviatura" @click="detalle.leyenda_id = l.id">{{ l.abreviatura }}</button>
          </div>
          <div class="text-xs text-gray-500 mt-1">{{ leyendaPorId[detalle.leyenda_id]?.descripcion }}</div>
        </div>
        <div class="flex items-center gap-2">
          <span class="text-sm">Días seguidos</span>
          <el-input-number v-model="detalle.dias" :min="1" :max="maxDiasSeguidos" size="small" style="width: 120px" data-campo="dias" />
          <span class="text-xs text-gray-500">del día {{ detalle.dia }} al {{ detalle.dia + detalle.dias - 1 }}</span>
        </div>
        <div>
          <div class="text-sm mb-1">Motivo (opcional)</div>
          <el-input v-model="detalle.motivo" type="textarea" :rows="2" maxlength="500" data-campo="motivo" />
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-sm">Entrada</span>
          <el-input v-model="detalle.hora_entrada" type="time" size="small" style="width: 120px" data-campo="hora_entrada" />
          <span class="text-sm">Salida</span>
          <el-input v-model="detalle.hora_salida" type="time" size="small" style="width: 120px" data-campo="hora_salida" />
          <span v-if="horasHueco" class="text-xs text-gray-500">turno: {{ horasHueco }}</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-sm">Horas a mano</span>
          <el-input-number v-model="detalle.horas" :min="0" :max="24" :step="0.5" :precision="2" size="small" style="width: 130px" data-campo="horas" />
          <el-button v-if="detalle.horas !== null" size="small" link @click="detalle.horas = null">quitar</el-button>
        </div>
        <div class="text-sm bg-gray-50 dark:bg-gray-800 p-2 rounded" data-horas-detalle>
          Horas del día: <b>{{ horasTexto(horasDetalle) }}</b> <span class="text-gray-500">({{ origenHoras }})</span>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-between">
          <el-button v-if="detalle?.tenia" type="danger" plain :icon="Delete" data-boton="vaciar-casilla" @click="vaciarDetalle">Vaciar</el-button>
          <span v-else />
          <div>
            <el-button @click="detalle = null">Cancelar</el-button>
            <el-button type="primary" data-boton="poner-casilla" @click="aceptarDetalle">Poner</el-button>
          </div>
        </div>
      </template>
    </el-dialog>

    <!-- Importar Excel -->
    <el-dialog :model-value="!!importar" width="640px" title="Importar Excel" data-dialogo="importar-tareo" @close="importar = null">
      <div v-if="importar" class="space-y-3 text-sm">
        <p>Usa el Excel que se descarga con «Descargar Excel»: se leen el <b>CÓDIGO</b> (o el DNI) y las columnas de los <b>días</b>. En cada casilla va la abreviatura de la leyenda (A, F, DL…). Las casillas vacías no cambian nada y las horas salen de la leyenda.</p>
        <label class="inline-flex items-center gap-2 cursor-pointer text-indigo-600">
          <el-icon><Upload /></el-icon> <span>{{ importar.archivo ? importar.archivo.name : 'Elegir archivo Excel' }}</span>
          <input type="file" accept=".xlsx,.xls" class="hidden" data-campo="archivo-tareo" @change="elegirArchivo">
        </label>
        <div v-if="importar.cargando" class="text-gray-500">Revisando…</div>
        <template v-if="importar.revision">
          <div data-revision-tareo>
            <b>{{ importar.revision.cambios }}</b> casilla(s) por cambiar · {{ importar.revision.iguales }} ya estaban igual
          </div>
          <el-alert v-if="importar.revision.total_errores" type="error" :closable="false" show-icon :title="`${importar.revision.total_errores} error(es): corrige el Excel y vuelve a subirlo.`">
            <ul class="list-disc pl-4 max-h-40 overflow-auto" data-errores-tareo>
              <li v-for="(e, i) in importar.revision.errores" :key="i">{{ e }}</li>
            </ul>
          </el-alert>
          <el-table :data="importar.revision.filas" size="small" max-height="220" data-tabla="importar-tareo">
            <el-table-column prop="fila" label="Fila" width="60" />
            <el-table-column prop="codigo" label="Código" width="80" />
            <el-table-column prop="nombre_completo" label="Nombres y apellidos" />
            <el-table-column prop="cambios" label="Cambios" width="90" />
          </el-table>
        </template>
      </div>
      <template #footer>
        <el-button @click="importar = null">Cancelar</el-button>
        <el-button type="primary" :disabled="!importar?.revision || importar.revision.total_errores > 0 || importar.revision.cambios === 0" :loading="importar?.cargando" data-boton="confirmar-importar" @click="confirmarImportar">Importar</el-button>
      </template>
    </el-dialog>

    <!-- Justificaciones -->
    <el-drawer v-model="panelJust" title="Justificaciones de faltas" size="520px" data-panel="justificaciones">
      <div v-loading="cargandoJust" class="space-y-4">
        <p class="text-sm text-gray-500">El trabajador justifica sus faltas desde «Mi tareo» dentro del plazo. Puedes preguntarle algo, aceptarla (y luego cambiar la letra) o declararla improcedente (la casilla queda bloqueada).</p>
        <el-empty v-if="!justificaciones.length" description="No hay justificaciones en este tareo." :image-size="60" />
        <div v-for="j in justificaciones" :key="j.id" class="rounded-lg border border-gray-200 dark:border-gray-700 p-3 space-y-2" :data-justificacion="`${j.codigo}-${Number(j.fecha.slice(8, 10))}`">
          <div class="flex flex-wrap items-center gap-2 text-sm">
            <b>{{ j.codigo }} {{ j.nombre_completo }}</b>
            <span>· día {{ Number(j.fecha.slice(8, 10)) }}</span>
            <span class="inline-block px-1.5 rounded font-bold border border-gray-300" :style="colorDe(j.letra)">{{ j.letra }}</span>
            <el-tag :type="TIPO_JUST[j.estado]" size="small">{{ j.estado_texto }}</el-tag>
            <span v-if="j.espera_a === 'trabajador'" class="text-xs text-gray-500">(esperando respuesta del trabajador)</span>
          </div>
          <ul class="space-y-1">
            <li v-for="(m, i) in j.mensajes" :key="i" class="rounded p-2 text-sm" :class="m.autor === 'rrhh' ? 'bg-indigo-50 dark:bg-indigo-900/30 ml-6' : 'bg-gray-100 dark:bg-gray-800 mr-6'">
              <div class="text-xs text-gray-500">{{ m.autor === 'rrhh' ? `${corporativo ? 'Administración' : 'Recursos Humanos'} (${m.autor_nombre || ''})` : 'Trabajador' }} · {{ fechaHora(m.en) }}</div>
              <div class="whitespace-pre-line">{{ m.texto }}</div>
            </li>
          </ul>
          <div v-if="j.respondido" class="text-xs text-gray-500">Respondida por {{ j.respondido.nombre }} el {{ fechaHora(j.respondido.en) }}</div>
          <template v-if="j.estado === 'abierta' && datos.estado !== 'cerrado'">
            <el-input v-model="respuestas[j.id]" type="textarea" :rows="2" maxlength="1000" placeholder="Mensaje para el trabajador (opcional al aceptar o declarar improcedente)" data-campo="respuesta-justificacion" />
            <div class="flex flex-wrap gap-2">
              <el-button size="small" :disabled="!j.puede_escribir" data-boton="mensaje-justificacion" @click="responder(j, 'mensaje')">Enviar mensaje</el-button>
              <el-button size="small" type="success" data-boton="aceptar-justificacion" @click="responder(j, 'aceptar')">Aceptar</el-button>
              <el-button size="small" type="danger" plain data-boton="improcedente-justificacion" @click="responder(j, 'improcedente')">Improcedente</el-button>
            </div>
          </template>
        </div>
      </div>
    </el-drawer>

    <!-- Rooster -->
    <el-dialog v-model="roosterDialogo" width="460px" title="Poner días libres del rooster" data-dialogo="rooster">
      <p class="text-sm mb-3">Se pone esta letra en las casillas <b>vacías</b> de los días que los roosters <b>cerrados</b> de este proyecto y régimen marcan como libres (hasta hoy). No cambia lo que ya está marcado.</p>
      <div class="flex flex-wrap gap-1" data-campo="letra-rooster">
        <button v-for="l in leyendaActiva" :key="l.id" type="button" class="pincel" :class="{ activo: roosterLeyenda === l.id }" :style="colorDe(l.abreviatura)" :title="l.descripcion" :data-letra="l.abreviatura" @click="roosterLeyenda = l.id">{{ l.abreviatura }}</button>
      </div>
      <template #footer>
        <el-button @click="roosterDialogo = false">Cancelar</el-button>
        <el-button type="primary" :loading="poniendoRooster" data-boton="poner-rooster" @click="ponerRooster">Poner días libres</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.pincel { border: 1px solid #94a3b8; border-radius: 4px; padding: 2px 8px; font-size: 12px; font-weight: 700; background: #fff; display: inline-flex; align-items: center; gap: 4px; }
.pincel.activo { outline: 3px solid #4f46e5; outline-offset: 1px; }
</style>
