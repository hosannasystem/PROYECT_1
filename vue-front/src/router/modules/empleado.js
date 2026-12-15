export default [
  {
    path: '/empleado',
    name: 'empleado-home',
    component: () => import('@/views/empleado/Home.vue'),
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado/almacenes',
    name: 'empleado-almacenes',
    component: () => import('@/views/empleado/MisAlmacenes.vue'),
    // Solo si alguna de sus áreas tiene el módulo Almacén.
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/tipos-orden',
    name: 'empleado-tipos-orden',
    component: () => import('@/views/empleado/TiposOrden.vue'),
    // Solo si alguna de sus áreas tiene el módulo Logística.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/correos-recepcion',
    name: 'empleado-correos-recepcion',
    component: () => import('@/views/empleado/CorreosRecepcion.vue'),
    // Solo si alguna de sus áreas tiene el módulo Logística.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/cambiar-password',
    name: 'empleado-cambiar-password',
    component: () => import('@/views/empleado/CambiarPassword.vue'),
    meta: { actor: 'empleado' },
  },
]
