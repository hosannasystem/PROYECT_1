import request from '@/utils/request'

// «Mi estado» del operador o conductor (entra con su DNI).
// Todas devuelven: { operador, leyenda, trabajando, actual, paradas, dias_atras, desde, ahora }
// Una parada: { id, estado: { codigo, nombre }, inicio, fin, motivo, minutos, dias, abierta, varios_dias, cerrado_por_sistema, … }
// Las horas van como «2026-12-24 10:30» (hora de Perú).

export function verMiEstado() {
  return request({ url: '/trabajador/estado', method: 'get' })
}

/** datos: { rrhh_leyenda_estado_id, inicio, fin?, motivo, varios_dias? } */
export function anotarParada(datos) {
  return request({ url: '/trabajador/estado', method: 'post', data: datos })
}

export function terminarParada(id, fin) {
  return request({ url: `/trabajador/estado/${id}/fin`, method: 'put', data: { fin } })
}

export function marcarVariosDias(id, variosDias) {
  return request({ url: `/trabajador/estado/${id}/varios-dias`, method: 'put', data: { varios_dias: variosDias } })
}
