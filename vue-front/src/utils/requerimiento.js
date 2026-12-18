// Ayudas para mostrar requerimientos (fechas en hora de Perú, estados).

export const ZONA = 'America/Lima'

/** «16/12/2026» desde 'YYYY-MM-DD' (sin cambiar de día por la zona). */
export const fechaCorta = (f) => (f ? String(f).slice(0, 10).split('-').reverse().join('/') : '')

/** «16/12/2026 07:30 p. m.» desde una fecha y hora ISO (UTC) del backend. */
export function fechaHora(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  const fecha = d.toLocaleDateString('es-PE', { timeZone: ZONA, day: '2-digit', month: '2-digit', year: 'numeric' })
  const hora = d.toLocaleTimeString('es-PE', { timeZone: ZONA, hour: '2-digit', minute: '2-digit', hour12: true })
  return { fecha, hora, texto: `${fecha} ${hora}` }
}

export const ESTADO_TIPO = {
  pendiente: 'warning',
  aprobado: 'success',
  enviado: 'primary',
  observado: 'danger',
  parcial: 'primary', // con la clase tag-parcial (celeste)
  atendido: 'success',
  almacen: 'primary', // con la clase tag-almacen (morado)
  rechazado: 'danger',
  anulado: 'info',
}

export const ESTADO_TEXTO = {
  pendiente: 'Pendiente de aprobación',
  aprobado: 'Aprobado',
  enviado: 'Enviado a proveedor',
  observado: 'Observado por proveedor',
  parcial: 'Atendido parcialmente',
  atendido: 'Atendido',
  almacen: 'Ingresado a almacén',
  rechazado: 'Rechazado',
  anulado: 'Anulado',
}

/** Clase extra del estado (color propio, en style.css). */
export const ESTADO_CLASE = { parcial: 'tag-parcial', almacen: 'tag-almacen' }

/**
 * Estado a mostrar: el del requerimiento, o «almacen» si ya está atendido
 * y todo ingresó conforme al almacén (lo calcula el backend en `seguimiento`).
 */
export const estadoVer = (r) => (r?.seguimiento === 'almacen' ? 'almacen' : r?.estado)

/**
 * «1 de 3 atendidos»: productos con OK del proveedor sobre el total.
 * Vacío si el requerimiento aún no se envía a ningún proveedor.
 */
export function avance(r) {
  if (r?.items_atendidos === undefined || r.items_atendidos === null || !r.items_count) return ''
  if (!['enviado', 'observado', 'parcial', 'atendido'].includes(r.estado) && !r.items_atendidos) return ''
  return `${r.items_atendidos} de ${r.items_count} atendidos`
}

/** Nombre corto de las pestañas, como el seguimiento de las hojas del usuario. */
export const PESTANA_SEGUIMIENTO = {
  pendiente: 'Por aprobar',
  aprobado: 'Por enviar a proveedor',
  enviado: 'Enviado a proveedor',
  observado: 'Observado por proveedor',
  parcial: 'Atendido parcialmente',
  atendido: 'Atendido',
  rechazado: 'Rechazado',
  anulado: 'Anulado',
}

/** Respuesta del proveedor por producto. */
export const RESPUESTA_TIPO = { enviado: 'primary', atendido: 'success', observado: 'danger', retirado: 'info' }

/** Cantidad sin ceros de más: 2.000 → 2; 1.500 → 1.5 */
export const cantidad = (c) => (c === null || c === undefined ? '' : String(Number(c)))
