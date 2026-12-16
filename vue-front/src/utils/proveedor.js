// Ayudas compartidas por el registro del proveedor y sus pantallas.

/** Los datos generales vacíos (hoja «Datos generales»). */
export function datosVacios() {
  return {
    ruc: '',
    razon_social: '',
    direccion: '',
    distrito: '',
    provincia: '',
    departamento: '',
    celular: '',
    correo: '',
    fecha_inicio_actividad: '',
    actividad_1: '',
    ciiu_1: '',
    actividad_2: '',
    ciiu_2: '',
    actividad_3: '',
    ciiu_3: '',
    comentario: '',
  }
}

let clave = 0

/** Una fila nueva de «Datos bancarios» (moneda: la primera de la lista, PEN). */
export function cuentaNueva(listas) {
  return { _k: `n${++clave}`, banco: '', nomenclatura: '', numero_cuenta: '', cci: '', moneda_id: listas?.monedas?.[0]?.id ?? null }
}

/** Una cuenta que vino del servidor, lista para editarse. */
export function cuentaDesdeApi(c) {
  return { _k: `c${c.id}`, id: c.id, banco: c.banco, nomenclatura: c.nomenclatura, numero_cuenta: c.numero_cuenta, cci: c.cci || '', moneda_id: c.moneda_id }
}

/** Lo que viaja al servidor (sin la clave interna de la fila). */
export function cuentaParaApi({ _k, ...c }) { // eslint-disable-line no-unused-vars
  return c
}

/** Quita los errores de las cuentas (al quitar una fila cambian las posiciones). */
export function sinErroresDeCuentas(errores) {
  return Object.fromEntries(Object.entries(errores).filter(([k]) => !k.startsWith('cuentas')))
}
