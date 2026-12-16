// Pantallas del proveedor (actor «proveedor»: entra con RUC + clave).
export default [
  {
    path: '/proveedor',
    name: 'proveedor-home',
    component: () => import('@/views/proveedor/Inicio.vue'),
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
