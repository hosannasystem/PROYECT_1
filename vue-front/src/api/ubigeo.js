import request from '@/utils/request'

// Ubigeo INEI: departamento → provincias → distritos (para desplegables en cascada).

export function listarDepartamentos() {
  return request({ url: '/ubigeo/departamentos', method: 'get' })
}

export function listarProvincias(departamentoId) {
  return request({ url: `/ubigeo/departamentos/${departamentoId}/provincias`, method: 'get' })
}

export function listarDistritos(provinciaId) {
  return request({ url: `/ubigeo/provincias/${provinciaId}/distritos`, method: 'get' })
}
