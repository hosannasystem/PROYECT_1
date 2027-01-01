/** Cómo se lee el estado del rol de comidas: [para la empresa, para el proveedor, color]. */
export const ESTADO_ROL = {
  por_llenar: ['Falta el rol', 'Por escribir', 'info'],
  enviado: ['Por aprobar', 'Enviado', 'warning'],
  aprobado: ['Aprobado', 'Aprobado', 'success'],
  observado: ['Observado', 'Observado', 'danger'],
}

/** Cómo va la conformidad de un pedido: [texto, color]. */
export function estadoConformidad(c) {
  if (c.dadas === c.total) return ['Completa', 'success']
  if (!c.dadas && !c.filas.some((f) => f.llego)) return ['Aún no llega', 'info']
  return [`${c.dadas} de ${c.total}`, c.atrasadas ? 'warning' : 'primary']
}
