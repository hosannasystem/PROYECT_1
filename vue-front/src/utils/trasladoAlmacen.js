// Textos y colores del «Movimiento entre almacenes».

export const TRASLADO_TEXTO = {
  solicitado: 'Solicitado',
  aprobado: 'Aprobado',
  rechazado: 'Rechazado',
  en_ruta: 'En ruta',
  conforme: 'Conforme',
  observado: 'Observado',
  anulado: 'Anulado',
}

export const TRASLADO_TIPO = {
  solicitado: 'info',
  aprobado: 'primary',
  rechazado: 'danger',
  en_ruta: 'warning',
  conforme: 'success',
  observado: 'danger',
  anulado: 'info',
}

/** «AP1 — ALMACEN PRINCIPAL (Almacén sede central)». */
export const nombreAlmacen = (a) => (a ? `${a.codigo} — ${a.nombre}${a.tipo_texto ? ` (${a.tipo_texto})` : ''}` : '')

/** Primer mensaje de error de una respuesta del servidor. */
export function errorDe(e, porDefecto) {
  const errs = e?.response?.data?.errors
  return errs ? Object.values(errs)[0][0] : e?.response?.data?.message || porDefecto
}

// Salida / entrada de material entre almacenes (devolución de lo prestado).
export const DEVOLUCION_TEXTO = { en_ruta: 'En ruta', conforme: 'Conforme', observado: 'Observado', anulado: 'Anulado' }
export const DEVOLUCION_TIPO = { en_ruta: 'warning', conforme: 'success', observado: 'danger', anulado: 'info' }
