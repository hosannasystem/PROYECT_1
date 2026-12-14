// `permission`: la ruta solo se abre si el usuario tiene ese permiso
// (si no, vuelve al inicio). El backend lo exige igual en cada pedido.
export default [
  {
    path: '/staff',
    name: 'staff-dashboard',
    component: () => import('@/views/staff/Home.vue'),
    meta: { actor: 'staff' },
  },
  {
    path: '/staff/cambiar-password',
    name: 'staff-cambiar-password',
    component: () => import('@/views/staff/CambiarPassword.vue'),
    meta: { actor: 'staff' },
  },
  {
    path: '/staff/empresas',
    name: 'staff-empresas',
    component: () => import('@/views/staff/Empresas.vue'),
    meta: { actor: 'staff', permission: 'empresas.administrar' },
  },
  // Módulos de la empresa (gerente). Por ahora, pantalla "en construcción".
  {
    path: '/staff/proyectos',
    name: 'staff-proyectos',
    component: () => import('@/views/staff/Proyectos.vue'),
    meta: { actor: 'staff', permission: 'proyectos.administrar' },
  },
  {
    path: '/staff/adicionales',
    name: 'staff-adicionales',
    component: () => import('@/views/staff/Adicionales.vue'),
    meta: { actor: 'staff', permission: 'proyectos.administrar' },
  },
  {
    path: '/staff/areas',
    name: 'staff-areas',
    component: () => import('@/views/staff/EnConstruccion.vue'),
    meta: { actor: 'staff', permission: 'areas.administrar', titulo: 'Áreas' },
  },
  {
    path: '/staff/empleados',
    name: 'staff-empleados',
    component: () => import('@/views/staff/EnConstruccion.vue'),
    meta: { actor: 'staff', permission: 'empleados.administrar', titulo: 'Empleados' },
  },
  {
    path: '/staff/usuarios',
    name: 'staff-usuarios',
    component: () => import('@/views/staff/Usuarios.vue'),
    meta: { actor: 'staff', permission: 'usuarios.administrar' },
  },
  {
    path: '/staff/roles',
    name: 'staff-roles',
    component: () => import('@/views/staff/Roles.vue'),
    meta: { actor: 'staff', permission: 'roles.administrar' },
  },
]
