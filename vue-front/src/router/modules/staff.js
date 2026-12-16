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
    component: () => import('@/views/staff/Areas.vue'),
    meta: { actor: 'staff', permission: 'areas.administrar' },
  },
  {
    path: '/staff/empleados',
    name: 'staff-empleados',
    component: () => import('@/views/staff/EmpleadosCorporativos.vue'),
    meta: { actor: 'staff', permission: 'empleados.administrar' },
  },
  {
    path: '/staff/empleados-proyecto',
    name: 'staff-empleados-proyecto',
    component: () => import('@/views/staff/EmpleadosProyecto.vue'),
    meta: { actor: 'staff', permission: 'empleados.administrar' },
  },
  {
    path: '/staff/almacenes-proyecto',
    name: 'staff-almacenes-proyecto',
    component: () => import('@/views/staff/AlmacenesProyecto.vue'),
    meta: { actor: 'staff', permission: 'almacenes.administrar' },
  },
  {
    path: '/staff/almacenes-sede-central',
    name: 'staff-almacenes-sede-central',
    component: () => import('@/views/staff/AlmacenesSedeCentral.vue'),
    meta: { actor: 'staff', permission: 'almacenes.administrar' },
  },
  {
    path: '/staff/almacenes-transito',
    name: 'staff-almacenes-transito',
    component: () => import('@/views/staff/AlmacenesTransito.vue'),
    meta: { actor: 'staff', permission: 'almacenes.administrar' },
  },
  {
    path: '/staff/tipos-orden',
    name: 'staff-tipos-orden',
    component: () => import('@/views/staff/TiposOrden.vue'),
    meta: { actor: 'staff', permission: 'tipos_orden.administrar' },
  },
  {
    path: '/staff/tipos-comprobante',
    name: 'staff-tipos-comprobante',
    component: () => import('@/views/staff/TiposComprobante.vue'),
    meta: { actor: 'staff', permission: 'tipos_comprobante.administrar' },
  },
  {
    path: '/staff/monedas',
    name: 'staff-monedas',
    component: () => import('@/views/staff/Monedas.vue'),
    meta: { actor: 'staff', permission: 'monedas.administrar' },
  },
  {
    path: '/staff/correos-recepcion',
    name: 'staff-correos-recepcion',
    component: () => import('@/views/staff/CorreosRecepcion.vue'),
    meta: { actor: 'staff', permission: 'correos_recepcion.administrar' },
  },
  {
    path: '/staff/fases-proyecto',
    name: 'staff-fases-proyecto',
    component: () => import('@/views/staff/FasesProyecto.vue'),
    meta: { actor: 'staff', permission: 'fases_proyecto.administrar' },
  },
  {
    path: '/staff/tipos-cambio',
    name: 'staff-tipos-cambio',
    component: () => import('@/views/staff/TiposCambio.vue'),
    meta: { actor: 'staff', permission: 'tipos_cambio.administrar' },
  },
  {
    path: '/staff/tipos-requerimiento',
    name: 'staff-tipos-requerimiento',
    component: () => import('@/views/staff/TiposRequerimiento.vue'),
    meta: { actor: 'staff', permission: 'tipos_requerimiento.administrar' },
  },
  {
    path: '/staff/tipos-compra',
    name: 'staff-tipos-compra',
    component: () => import('@/views/staff/TiposCompra.vue'),
    meta: { actor: 'staff', permission: 'tipos_compra.administrar' },
  },
  {
    path: '/staff/materiales',
    name: 'staff-materiales',
    component: () => import('@/views/staff/Materiales.vue'),
    meta: { actor: 'staff', permission: 'materiales.ver' },
  },
  {
    path: '/staff/proveedores',
    name: 'staff-proveedores',
    component: () => import('@/views/staff/Proveedores.vue'),
    meta: { actor: 'staff', permission: 'proveedores.ver' },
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
