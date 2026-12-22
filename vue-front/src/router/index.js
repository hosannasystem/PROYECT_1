import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/AuthStore'
import staffRoutes from './modules/staff'
import empleadoRoutes from './modules/empleado'
import proveedorRoutes from './modules/proveedor'
import trabajadorRoutes from './modules/trabajador'

const routes = [
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/auth/Login.vue'),
    meta: { public: true },
  },
  {
    // Registro del proveedor con el link de Logística: se abre sin usuario
    // (y aunque haya alguien conectado en este navegador).
    path: '/registro-proveedor/:token',
    name: 'registro-proveedor',
    component: () => import('@/views/proveedor/Registro.vue'),
    meta: { libre: true },
  },
  {
    // Registro del trabajador con el link de Recursos Humanos (sin usuario).
    path: '/registro-trabajador/:token',
    name: 'registro-trabajador',
    component: () => import('@/views/trabajador/Registro.vue'),
    meta: { libre: true },
  },
  ...staffRoutes,
  ...empleadoRoutes,
  ...proveedorRoutes,
  ...trabajadorRoutes,
  { path: '/', redirect: '/login' },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.beforeEach((to) => {
  const authStore = useAuthStore()

  if (to.meta.libre) return true

  if (to.meta.public) {
    if (authStore.isLoggedIn) {
      const inicio = { staff: authStore.staffHomeRoute, empleado: 'empleado-home', proveedor: 'proveedor-home', trabajador: 'trabajador-home' }
      return { name: inicio[authStore.actor] || 'empleado-home' }
    }
    return true
  }

  if (!authStore.isLoggedIn) return { name: 'login' }
  if (to.meta.actor && to.meta.actor !== authStore.actor) return { name: 'login' }

  if (authStore.actor === 'staff') {
    // Contraseña temporal: no se puede ir a ningún otro lado hasta cambiarla.
    if (authStore.user?.debe_cambiar_password && to.name !== 'staff-cambiar-password') {
      return { name: 'staff-cambiar-password' }
    }
    // Pantalla sin permiso (p. ej. un gerente escribiendo /staff/empresas).
    if (to.meta.permission && !authStore.hasPermission(to.meta.permission)) {
      return { name: authStore.staffHomeRoute }
    }
  }

  if (authStore.actor === 'empleado') {
    // Contraseña temporal: primero debe crear la suya.
    if (authStore.empleado?.debe_cambiar_password && to.name !== 'empleado-cambiar-password') {
      return { name: 'empleado-cambiar-password' }
    }
    // Pantalla de un módulo que su área no tiene. `meta.modulo` puede ser
    // uno ('logistica') o varios (['logistica', 'contabilidad']): basta uno.
    if (to.meta.modulo) {
      const permitidos = [].concat(to.meta.modulo)
      if (!(authStore.empleado?.modulos || []).some((m) => permitidos.includes(m.valor))) {
        return { name: 'empleado-home' }
      }
    }
    // Pantalla que depende de un dato de su perfil (p. ej. 've_stock').
    if (to.meta.perfil && !authStore.empleado?.[to.meta.perfil]) {
      return { name: 'empleado-home' }
    }
  }

  if (authStore.actor === 'trabajador') {
    // 1) Clave temporal que le dio RRHH: primero crea la suya.
    if (authStore.trabajador?.debe_cambiar_password) {
      return to.name === 'trabajador-cambiar-clave' ? true : { name: 'trabajador-cambiar-clave' }
    }
    // 2) Mensajes de condiciones sin aceptar: primero los lee y los acepta.
    if (authStore.trabajador?.debe_aceptar_mensajes && to.name !== 'trabajador-mensajes') {
      return { name: 'trabajador-mensajes' }
    }
  }

  return true
})

export default router
