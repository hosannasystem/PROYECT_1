import request from '@/utils/request'

// Ubigeo INEI: departamento → provincias → distritos (para desplegables en cascada).
// quien: 'staff' (por defecto) | 'empleado' | 'trabajador'.
const base = (quien) => ({ empleado: '/empleado/ubigeo', trabajador: '/trabajador/ubigeo' })[quien] || '/ubigeo'

export function listarDepartamentos(quien = 'staff') {
  return request({ url: `${base(quien)}/departamentos`, method: 'get' })
}

export function listarProvincias(departamentoId, quien = 'staff') {
  return request({ url: `${base(quien)}/departamentos/${departamentoId}/provincias`, method: 'get' })
}

export function listarDistritos(provinciaId, quien = 'staff') {
  return request({ url: `${base(quien)}/provincias/${provinciaId}/distritos`, method: 'get' })
}
