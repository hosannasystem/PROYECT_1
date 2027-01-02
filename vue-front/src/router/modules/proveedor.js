// Pantallas del proveedor (actor «proveedor»: entra con RUC + clave).
export default [
  {
    path: '/proveedor',
    name: 'proveedor-home',
    component: () => import('@/views/proveedor/Inicio.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/precios-cotizar',
    name: 'proveedor-precios-cotizar',
    component: () => import('@/views/proveedor/PreciosCotizar.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/precios-cotizar/:id(\\d+)',
    name: 'proveedor-precio-cotizar',
    component: () => import('@/views/proveedor/PrecioCotizar.vue'),
    meta: { actor: 'proveedor', menu: '/proveedor/precios-cotizar' },
  },
  {
    path: '/proveedor/requerimientos',
    name: 'proveedor-requerimientos-atender',
    component: () => import('@/views/proveedor/RequerimientosAtender.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/requerimientos/:id(\\d+)',
    name: 'proveedor-requerimiento-atender',
    component: () => import('@/views/proveedor/RequerimientoAtender.vue'),
    meta: { actor: 'proveedor', menu: '/proveedor/requerimientos' },
  },
  {
    path: '/proveedor/ordenes',
    name: 'proveedor-ordenes',
    component: () => import('@/views/proveedor/Ordenes.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/alimentacion',
    name: 'proveedor-alimentacion',
    component: () => import('@/views/proveedor/Alimentacion.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/hospedaje',
    name: 'proveedor-hospedaje',
    component: () => import('@/views/proveedor/Hospedaje.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/valorizaciones',
    name: 'proveedor-valorizaciones',
    component: () => import('@/views/proveedor/Valorizaciones.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/conformidad',
    name: 'proveedor-conformidad',
    component: () => import('@/views/proveedor/Conformidad.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/comprobantes',
    name: 'proveedor-comprobantes',
    component: () => import('@/views/proveedor/Comprobantes.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/datos-generales',
    name: 'proveedor-datos-generales',
    component: () => import('@/views/proveedor/DatosGenerales.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/cuentas-bancarias',
    name: 'proveedor-cuentas-bancarias',
    component: () => import('@/views/proveedor/CuentasBancarias.vue'),
    meta: { actor: 'proveedor' },
  },
  {
    path: '/proveedor/cambiar-clave',
    name: 'proveedor-cambiar-clave',
    component: () => import('@/views/proveedor/CambiarClave.vue'),
    meta: { actor: 'proveedor' },
  },
]
