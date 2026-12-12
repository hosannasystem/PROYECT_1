export default [
  {
    path: '/empleado',
    name: 'empleado-home',
    component: () => import('@/views/empleado/Home.vue'),
    meta: { actor: 'empleado' },
  },
]
