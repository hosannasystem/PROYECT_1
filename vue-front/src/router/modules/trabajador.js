// Pantallas del trabajador (actor «trabajador»: entra con DNI + clave).
// Antes de cualquier otra cosa: cambiar la clave temporal (si RRHH le dio
// una) y aceptar los mensajes de condiciones (router/index.js lo revisa).
export default [
  {
    path: '/trabajador',
    name: 'trabajador-home',
    component: () => import('@/views/trabajador/Inicio.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/mi-ficha',
    name: 'trabajador-mi-ficha',
    component: () => import('@/views/trabajador/MiFicha.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/mis-requisitos',
    name: 'trabajador-mis-requisitos',
    component: () => import('@/views/trabajador/MisRequisitos.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/mi-tareo',
    name: 'trabajador-mi-tareo',
    component: () => import('@/views/trabajador/MiTareo.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/mi-rooster',
    name: 'trabajador-mi-rooster',
    component: () => import('@/views/trabajador/MiRooster.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    // Operadores y conductores: trabajando o parado.
    path: '/trabajador/mi-estado',
    name: 'trabajador-mi-estado',
    component: () => import('@/views/trabajador/MiEstado.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    // Operadores y conductores: reciben y entregan su equipo.
    path: '/trabajador/mis-equipos',
    name: 'trabajador-mis-equipos',
    component: () => import('@/views/trabajador/MisEquipos.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    // Parte de equipo diario del operador o conductor.
    path: '/trabajador/partes-diarios',
    name: 'trabajador-partes',
    component: () => import('@/views/trabajador/PartesDiarios.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    // Cronograma de mantenimiento de su equipo y reporte en trabajo.
    path: '/trabajador/mantenimiento',
    name: 'trabajador-mantenimiento',
    component: () => import('@/views/trabajador/Mantenimiento.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    // Hoja de parada del equipo que maneja.
    path: '/trabajador/paradas-equipo',
    name: 'trabajador-paradas',
    component: () => import('@/views/trabajador/ParadasEquipo.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/paradas-equipo/:id(\\d+)',
    name: 'trabajador-parada',
    component: () => import('@/views/trabajador/ParadaEquipo.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/partes-diarios/:id(\\d+)',
    name: 'trabajador-parte',
    component: () => import('@/views/trabajador/ParteDiario.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/mis-herramientas',
    name: 'trabajador-mis-herramientas',
    component: () => import('@/views/trabajador/MisHerramientas.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/mensajes',
    name: 'trabajador-mensajes',
    component: () => import('@/views/trabajador/Mensajes.vue'),
    meta: { actor: 'trabajador' },
  },
  {
    path: '/trabajador/cambiar-clave',
    name: 'trabajador-cambiar-clave',
    component: () => import('@/views/trabajador/CambiarClave.vue'),
    meta: { actor: 'trabajador' },
  },
]
