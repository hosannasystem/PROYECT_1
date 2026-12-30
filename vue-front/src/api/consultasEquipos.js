import request from '@/utils/request'

// «Consultas de equipos» (solo ver). quien: 'empleado' | 'staff'.
// reporte: 'estado' | 'combustible' | 'horas' | 'km' | 'horometro' | 'engrase' | 'historial'; filtro: { desde, hasta, equipo_id }

/** { hoy, proyectos: [{ id, codigo, nombre, reportes }] } */
export function opcionesConsultas(quien) {
  return request({ url: `/${quien}/consultas-equipos/opciones`, method: 'get' })
}

/** { titulo, columnas: [{ titulo, clase }], filas: [{ celdas, alerta }], totales, resumen, sin_contar, equipos }; en 'horometro', { resumen, equipos } */
export function verConsulta(quien, proyectoId, reporte, filtro) {
  return request({ url: `/${quien}/consultas-equipos/proyecto/${proyectoId}/${reporte}`, method: 'get', params: filtro })
}

/** formato: 'pdf' | 'excel' (Blob) */
export function descargarConsulta(quien, proyectoId, reporte, formato, filtro) {
  return request({ url: `/${quien}/consultas-equipos/proyecto/${proyectoId}/${reporte}/${formato}`, method: 'get', params: filtro, responseType: 'blob', timeout: 120000 })
}
