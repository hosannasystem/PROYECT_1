// Ayudas del «Presupuesto base» (formato S10).

/** Tipos de contrato de la hoja. TYM lleva otro modelo de presupuesto: sin APUs, con cantidad × horas × meses. */
export const CONTRATOS = [
  { valor: 'suma_alzada', texto: 'Suma alzada' },
  { valor: 'precios_unitarios', texto: 'Precios unitarios' },
  { valor: 'epc_llave_mano', texto: 'Llave a mano (EPC)' },
  { valor: 'tym', texto: 'TYM (tiempo y mat.)' },
]
export const esTym = (contrato) => contrato === 'tym'
export const textoContrato = (valor) => CONTRATOS.find((c) => c.valor === valor)?.texto || ''

export const MONEDAS = [
  { valor: 'USD', texto: 'USD (dólares)', simbolo: 'US$' },
  { valor: 'PEN', texto: 'PEN (soles)', simbolo: 'S/' },
]
export const simboloMoneda = (valor) => (valor === 'USD' ? 'US$' : 'S/')

/** Secciones del APU, en el orden de la hoja. */
export const TIPOS_RECURSO = [
  { valor: 'mano_obra', texto: '1. Mano de obra' },
  { valor: 'material', texto: '2. Insumos materiales' },
  { valor: 'herramienta', texto: '3. Herramientas manuales' },
  { valor: 'equipo', texto: '4. Equipos' },
  { valor: 'subcontrato', texto: '5. Subcontratos' },
]

/** Las mismas secciones, como grupos del control del gasto. */
export const GRUPOS_COSTO = [
  { valor: 'subcontrato', texto: 'Subcontratos' },
  { valor: 'equipo', texto: 'Equipos' },
  { valor: 'mano_obra', texto: 'Mano de obra' },
  { valor: 'material', texto: 'Insumos materiales' },
  { valor: 'herramienta', texto: 'Herramientas manuales' },
]
/** Suma montos en céntimos exactos. */
export const sumarMontos = (montos) => montos.reduce((s, m) => s + Math.round(Number(m || 0) * 100), 0) / 100
/** «Subcontratos», de la clave de un recurso del APU («subcontrato|FLETE|GLOBAL»). */
export const grupoDeRecurso = (clave) => GRUPOS_COSTO.find((g) => g.valor === clave?.split('|')[0])?.texto || ''

// ───── Cálculo del APU (las mismas reglas del servidor, Apu::calcular; aquí solo para mostrar mientras se escribe) ─────
export const esPorcentaje = (unidad) => (unidad || '').trim().startsWith('%')
const UNIDADES_HORA = ['HH', 'HM', 'HE', 'H', 'HR', 'HORA', 'HORAS']
const redondeo = (n, d) => Number(`${Math.round(Number(`${n.toFixed(12)}e${d}`))}e-${d}`)
const num = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0)

/** ¿La cantidad de ese recurso sale de la cuadrilla y el rendimiento? */
export function porCuadrilla(r, rendimiento) {
  return (
    ['mano_obra', 'equipo'].includes(r.tipo) &&
    UNIDADES_HORA.includes((r.unidad || '').trim().replace(/\.+$/, '').toUpperCase()) &&
    r.cuadrilla !== '' && r.cuadrilla !== null && r.cuadrilla !== undefined && num(rendimiento) > 0
  )
}

/** Solo detalle: el material sin precio y, en las demás secciones, el que se agregó como detalle. No suma y su cantidad no se multiplica por el metrado. */
export const esDetalle = (r) => (r.tipo === 'material' ? !esPorcentaje(r.unidad) && String(r.precio ?? '').trim() === '' : !!r.sinPrecio)

const primeraPalabra = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toUpperCase().split(/\s+/)[0]
/** Los recursos de esa sección del APU que pueden tener detalles. */
export const originales = (recursos, tipo) => recursos.filter((r) => r.tipo === tipo && !(tipo === 'material' && esPorcentaje(r.unidad)) && !esDetalle(r))
/** El único de su sección que empieza con la misma palabra (ESMALTE VERDE → ESMALTE) o, si no es material, el único que hay (PALA → HERRAMIENTAS MANUALES); si no, undefined. */
export function originalParecido(detalle, recursos) {
  const p = primeraPalabra(detalle.descripcion)
  const suyos = originales(recursos, detalle.tipo)
  if (detalle.tipo !== 'material' && suyos.length === 1) return suyos[0]
  const hay = p.length > 2 ? suyos.filter((r) => primeraPalabra(r.descripcion) === p) : []
  return hay.length === 1 ? hay[0] : undefined
}

/** { recursos: [{ …, cantidad, precio, parcial }], precio } */
export function calcularApu(recursos, rendimientoMo, rendimientoEq, jornada) {
  const r = recursos.map((x) => {
    const rend = x.tipo === 'mano_obra' ? rendimientoMo : rendimientoEq
    const cantidad = !esDetalle(x) && porCuadrilla(x, rend) ? redondeo((num(x.cuadrilla) * jornada) / num(rend), 8) : num(x.cantidad)
    return { ...x, cantidad, precio: num(x.precio), parcial: redondeo(cantidad * num(x.precio), 6) }
  })
  const manoObra = redondeo(r.filter((x) => x.tipo === 'mano_obra' && !esPorcentaje(x.unidad)).reduce((s, x) => s + x.parcial, 0), 6)
  for (const x of r) {
    if (esPorcentaje(x.unidad) && !esDetalle(x)) {
      x.precio = manoObra
      x.parcial = redondeo(x.cantidad * manoObra, 6)
    }
  }
  return { recursos: r, precio: redondeo(r.reduce((s, x) => s + x.parcial, 0), 4) }
}

const formato2 = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const formato4 = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 4 })

/** 4000 → «4,000.00» (como el S10). Vacío si no hay número. */
export function numeroS10(valor, decimales = 2) {
  if (valor === null || valor === undefined || valor === '') return ''
  const n = Number(valor)
  if (Number.isNaN(n)) return String(valor)
  return (decimales === 4 ? formato4 : formato2).format(n)
}

// ───── Complementar materiales ─────
/** Peso de la varilla corrugada, kg por metro. */
export const VARILLAS = [
  { diametro: '6 mm', kg: 0.222 },
  { diametro: '8 mm', kg: 0.395 },
  { diametro: '3/8"', kg: 0.56 },
  { diametro: '12 mm', kg: 0.888 },
  { diametro: '1/2"', kg: 0.994 },
  { diametro: '5/8"', kg: 1.552 },
  { diametro: '3/4"', kg: 2.235 },
  { diametro: '1"', kg: 3.973 },
  { diametro: '1 3/8"', kg: 7.907 },
]
const unidadSimple = (u) => (u || '').toUpperCase().replace(/[\s.²]/g, (c) => (c === '²' ? '2' : ''))
export const enKilos = (u) => ['KG', 'KGS', 'KILO', 'KILOS', 'KILOGRAMO'].includes(unidadSimple(u))
export const enPies = (u) => ['P2', 'PT', 'PIE2', 'PIES2', 'PIE', 'PIES', 'FT2'].includes(unidadSimple(u))
/** Pies cuadrados (tablares) de una pieza: espesor y ancho en pulgadas, largo en pies. */
export const piesDeMadera = (espesor, ancho, largo) => redondeo((num(espesor) * num(ancho) * num(largo)) / 12, 4)
export const kilosDeVarilla = (kgPorMetro, metros) => redondeo(num(kgPorMetro) * num(metros), 4)
export const enGalones = (u) => ['GALON', 'GALÓN', 'GALONES', 'GAL', 'GLN'].includes(unidadSimple(u))
export const LITROS_GALON = 3.785412
export const galonesDeEnvase = (contenido, medida) => redondeo(medida === 'LITROS' ? num(contenido) / LITROS_GALON : num(contenido), 4)
/** Cuántas unidades enteras hay que comprar para cubrir esa cantidad. */
export const unidadesParaCubrir = (cantidad, equivale) => (num(equivale) > 0 && num(cantidad) > 0 ? Math.ceil(redondeo(num(cantidad) / num(equivale), 6)) : 0)

// ───── Contrato TYM ─────
/** Las columnas que multiplican al precio: [campo, título]. 'gg' = gastos generales; TYM: 'horas' = costo directo, 'dias' = gasto general. */
export const COLUMNAS_FACTOR = {
  gg: [['incidencia', 'Incidencia'], ['cantidad', 'Cantidad'], ['duracion', 'Duración']],
  horas: [['cantidad', 'Cantidad'], ['horas', 'HH / HM'], ['meses', 'Meses']],
  dias: [['cantidad', 'Cantidad'], ['incidencia', 'Días'], ['duracion', 'Meses']],
}
/** Multiplica esos campos por el precio; lo vacío no multiplica. Sin precio, 0. */
export const parcialDe = (fila, campos) => campos.reduce((t, c) => (String(fila[c] ?? '').trim() === '' ? t : t * num(fila[c])), num(fila.precio))

// ───── Modificatoria ─────
const igual = (a, b) => (a ?? '') === (b ?? '') || (a !== null && b !== null && a !== '' && b !== '' && Number(a) === Number(b))

/** Qué campos de una partida son distintos del presupuesto base (nueva: todos). */
export function camposCambiados(f, campos = ['descripcion', 'unidad', 'metrado', 'precio', 'parcial']) {
  const c = new Set(f.base ? campos.filter((x) => !igual(f[x], f.base[x])) : campos)
  if (!f.valoriza) c.add('valoriza')
  return c
}

/** Lo mismo que diferenciasCambio, para un gasto general o para la utilidad y otros costos. */
export function diferenciasGasto({ antes, despues }) {
  const tym = 'centro_costo' in despues // solo lo llevan los de un presupuesto TYM
  const n4 = (v) => numeroS10(v, 4) || '—'
  const campos = [
    ['descripcion', 'Descripción', (v) => v],
    ['unidad', 'Unidad', (v) => v || '—'],
    ['incidencia', tym ? 'Días' : 'Incidencia', n4],
    ['cantidad', 'Cantidad', n4],
    ['duracion', tym ? 'Meses' : 'Duración', n4],
    ['precio', 'Precio', n4],
    ['parcial', 'Parcial', (v) => numeroS10(v)],
    ['centro_costo', 'Centro de costo', (v) => v || '—'],
    ['utilidad_porcentaje', 'Utilidad', (v) => (v === null ? '—' : `${n4(v)} %`)],
    ['otros_costos', 'Otros costos', (v) => numeroS10(v)],
  ]
  return campos
    .filter(([c]) => c in despues && !(despues.es_titulo && c === 'parcial') && (antes ? !igual(antes[c], despues[c]) : c !== 'descripcion' && (despues[c] ?? '') !== ''))
    .map(([c, campo, ver]) => ({ campo, antes: antes ? ver(antes[c]) : null, despues: ver(despues[c]) }))
}

/** Un cambio del historial, campo por campo: [{ campo, antes, despues }]. antes = null en lo nuevo. */
export function diferenciasCambio({ antes, despues }) {
  const r = []
  const pon = (campo, a, d, ver = (v) => (v === null || v === '' ? '—' : v)) => {
    if (antes ? !igual(a, d) : d !== null && d !== '') r.push({ campo, antes: antes ? ver(a ?? null) : null, despues: ver(d ?? null) })
  }
  const n4 = (v) => numeroS10(v, 4) || '—'
  if (antes) pon('Descripción', antes.descripcion, despues.descripcion)
  pon('Unidad', antes?.unidad, despues.unidad)
  if ('horas' in despues) for (const [c, texto] of COLUMNAS_FACTOR.horas) pon(texto, antes?.[c], despues[c], n4)
  else pon('Metrado', antes?.metrado, despues.metrado, n4)
  pon('Precio', antes?.precio, despues.precio, n4)
  if (!despues.es_titulo) pon('Parcial', antes?.parcial, despues.parcial, (v) => numeroS10(v))
  pon('Centro de costo', antes?.centro_costo, despues.centro_costo)
  if (antes ? antes.valoriza !== despues.valoriza : !despues.valoriza) r.push({ campo: 'Valoriza', antes: antes ? (antes.valoriza ? 'Sí' : 'No') : null, despues: despues.valoriza ? 'Sí' : 'No' })
  if (!antes || JSON.stringify(antes.apu) === JSON.stringify(despues.apu)) return r

  // APU: rendimientos y recursos (se emparejan por sección y nombre, en orden).
  const a = antes.apu, d = despues.apu
  if (!a || !d) return [...r, { campo: 'APU', antes: a ? 'tenía' : 'no tenía', despues: d ? `${d.recursos.length} recursos` : 'sin APU' }]
  pon('Rendimiento MO', a.rendimiento_mo, d.rendimiento_mo, n4)
  pon('Rendimiento EQ', a.rendimiento_eq, d.rendimiento_eq, n4)
  const quedan = [...a.recursos]
  for (const x of d.recursos) {
    const i = quedan.findIndex((y) => y.tipo === x.tipo && y.descripcion === x.descripcion)
    if (i < 0) {
      r.push({ campo: 'Recurso agregado', antes: null, despues: `${x.descripcion}: ${n4(x.cantidad)} ${x.unidad} × ${n4(x.precio)}` })
      continue
    }
    const [y] = quedan.splice(i, 1)
    pon(`${x.descripcion}, unidad`, y.unidad, x.unidad)
    pon(`${x.descripcion}, cuadrilla`, y.cuadrilla, x.cuadrilla, n4)
    pon(`${x.descripcion}, cantidad`, y.cantidad, x.cantidad, n4)
    pon(`${x.descripcion}, precio`, y.precio, x.precio, n4)
    pon(`${x.descripcion}, detalle de`, y.detalle_de, x.detalle_de, (v) => v?.split('|')[0])
  }
  for (const y of quedan) r.push({ campo: 'Recurso quitado', antes: null, despues: y.descripcion })
  return r
}

/** Color del S10 por nivel: 1 rojo, 2 azul, 3 fucsia; los demás, normal. */
export function claseNivel(nivel) {
  return (
    {
      1: 'text-red-600 dark:text-red-400',
      2: 'text-blue-700 dark:text-blue-400',
      3: 'text-fuchsia-600 dark:text-fuchsia-400',
    }[nivel] || ''
  )
}

/** «01.01.02» → «01.01»; «01» → null. */
export function padreDe(item) {
  const i = item.lastIndexOf('.')
  return i < 0 ? null : item.slice(0, i)
}

/** ¿b está debajo de a? («01.01.03» está debajo de «01» y de «01.01»). */
export function estaDebajo(a, b) {
  return b.startsWith(`${a}.`)
}

/** El siguiente número con los mismos dígitos: «02» → «03»; «9» → «10»; en gastos generales, «G8» → «G9». */
const numeroDe = (parte) => Number(parte.replace(/\D/g, ''))
function siguiente(parte) {
  const letra = parte.replace(/\d+$/, '')
  return letra + String(numeroDe(parte) + 1).padStart(parte.length - letra.length, '0')
}

/**
 * Ítem sugerido para una fila nueva, según la fila elegida:
 * - un título → la primera libre debajo de él (01.01 → 01.01.0N);
 * - una partida → la siguiente libre a su lado (01.01.02 → 01.01.03);
 * - nada elegido → el siguiente título de primer nivel (02, 03…).
 */
export function itemSugerido(elegida, items) {
  const usados = new Set(items)
  if (!elegida) {
    const primeros = items.filter((i) => !i.includes('.'))
    let candidato = primeros.length ? siguiente(primeros.reduce((a, b) => (numeroDe(b) > numeroDe(a) ? b : a))) : '01'
    while (usados.has(candidato)) candidato = siguiente(candidato)
    return candidato
  }
  if (elegida.es_titulo) {
    const hijas = items.filter((i) => padreDe(i) === elegida.item).map((i) => i.slice(elegida.item.length + 1))
    let parte = hijas.length ? siguiente(hijas.reduce((a, b) => (Number(b) > Number(a) ? b : a))) : /^[A-Z]/.test(elegida.item) ? '1' : '01'
    while (usados.has(`${elegida.item}.${parte}`)) parte = siguiente(parte)
    return `${elegida.item}.${parte}`
  }
  const padre = padreDe(elegida.item)
  const ultima = elegida.item.slice(padre ? padre.length + 1 : 0)
  let parte = siguiente(ultima)
  while (usados.has(padre ? `${padre}.${parte}` : parte)) parte = siguiente(parte)
  return padre ? `${padre}.${parte}` : parte
}

/** Nombre del proyecto en las listas: «PR1 — OBRA…» o «AD1 — … (adicional de PR1)». */
export function nombreProyecto(p) {
  if (!p) return ''
  return `${p.codigo} — ${p.nombre}${p.es_adicional ? ` (adicional de ${p.padre_codigo})` : ''}`
}

/** Primer mensaje de error de una respuesta (422), o el texto por defecto. */
export function errorPresupuesto(e, porDefecto) {
  const errs = e?.response?.data?.errors
  if (errs) return Object.values(errs).flat().slice(0, 5).join(' · ')
  return e?.response?.data?.message || porDefecto
}
