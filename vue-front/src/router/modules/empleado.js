export default [
  {
    path: '/empleado',
    name: 'empleado-home',
    component: () => import('@/views/empleado/Home.vue'),
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado/cambiar-password',
    name: 'empleado-cambiar-password',
    component: () => import('@/views/empleado/CambiarPassword.vue'),
    meta: { actor: 'empleado' },
  },
]
