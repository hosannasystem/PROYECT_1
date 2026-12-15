import request from '@/utils/request'

// Tipo de cambio de la empresa: soles por 1 dólar, uno por día.
// `actor`: 'staff' (gerente) o 'empleado' (área con Logística o
// Contabilidad): la misma lista, cada uno por su ruta. `mes` = 'AAAA-MM'.

/**
 * { mes, data: [{ id, fecha, valor }] del mes por fecha,
 *   anterior: último antes del mes | null, ultimo: último de todos | null }
 * (valor llega como texto con 3 decimales, ej. "3.270").
 */
export function listarTiposCambio(mes, actor = 'staff') {
  return request({ url: `/${actor}/tipos-cambio`, method: 'get', params: { mes } })
}

/**
 * Guarda juntas las filas nuevas (sin id) y las corregidas (con id). Todo
 * o nada: si una fila tiene error no se guarda ninguna (errores con claves
 * `filas.N.campo`). Devuelve el mes al día, con la misma forma que listar.
 */
export function guardarLoteTiposCambio(filas, mes, actor = 'staff') {
  return request({ url: `/${actor}/tipos-cambio/lote`, method: 'put', data: { mes, filas } })
}
