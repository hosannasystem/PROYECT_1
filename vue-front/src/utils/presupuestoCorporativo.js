export const TIPO_ESTADO = { borrador: 'info', por_aprobar: 'warning', aprobado: 'success' }

export const soles = (n) => `S/ ${Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`

/** Cantidad × precio al céntimo, igual que el servidor (PresupuestosCorporativos::multiplicar). */
export const multiplicar = (cantidad, precio) => (cantidad && precio ? Math.floor((Math.round(cantidad * 1000) * Math.round(precio * 100) + 500) / 1000) / 100 : 0)
