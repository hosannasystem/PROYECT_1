export default [
  {
    path: '/staff',
    name: 'staff-dashboard',
    component: () => import('@/views/staff/Home.vue'),
    meta: { actor: 'staff' },
  },
  {
    path: '/staff/usuarios',
    name: 'staff-usuarios',
    component: () => import('@/views/staff/Usuarios.vue'),
    meta: { actor: 'staff' },
  },
  {
    path: '/staff/roles',
    name: 'staff-roles',
    component: () => import('@/views/staff/Roles.vue'),
    meta: { actor: 'staff' },
  },
]
