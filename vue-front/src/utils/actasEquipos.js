import { ElMessageBox } from 'element-plus'

/** Copia para editar: cada sección con sus filas, y vacío ('') en vez de null para las casillas. */
export function copiarContenido(secciones, contenido) {
  return Object.fromEntries(secciones.map((s) => [s.clave, (contenido[s.clave] || []).map((f) => ({
    ...(s.titulos ? { titulo: !!f.titulo } : {}),
    ...Object.fromEntries(s.columnas.map((c) => [c.clave, f[c.clave] === null || f[c.clave] === undefined ? '' : String(f[c.clave])])),
  }))]))
}

/** Elimina una fila (o un ítem con sus subítems). Pregunta si se perdería algo más que una fila vacía. */
export async function quitarFilas({ filas, desde, cuantas }) {
  const suyas = filas.slice(desde, desde + cuantas)
  const nombre = suyas[0].descripcion || suyas[0].marca
  if (nombre || cuantas > 1) {
    const texto = cuantas > 1 ? `¿Eliminar «${nombre || 'sin nombre'}» y ${cuantas === 2 ? 'su subítem' : `sus ${cuantas - 1} subítems`}?` : `¿Eliminar «${nombre}»?`
    if (!(await ElMessageBox.confirm(texto, 'Eliminar ítem', { confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false))) return false
  }
  filas.splice(desde, cuantas)
  return true
}

/** Texto y color de cada situación. */
export const SITUACIONES = {
  borrador: { texto: 'Borrador', tipo: 'info' },
  devuelta: { texto: 'Devuelta: por corregir', tipo: 'danger' },
  por_aprobar: { texto: 'Por aprobar', tipo: 'warning' },
  aprobada: { texto: 'Aprobada', tipo: 'success' },
}
