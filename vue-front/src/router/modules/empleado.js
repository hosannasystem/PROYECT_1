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
    path: '/empleado/cambiar-password',
    name: 'empleado-cambiar-password',
    component: () => import('@/views/empleado/CambiarPassword.vue'),
    meta: { actor: 'empleado' },
  },
]
