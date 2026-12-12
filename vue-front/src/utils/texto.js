function normalizar(valor) {
  return (valor ?? '')
    .toString()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
}

export function coincideTexto(valor, busqueda) {
  if (!busqueda?.trim()) return true
  return normalizar(valor).includes(normalizar(busqueda))
}
