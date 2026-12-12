import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/AuthStore'
import staffRoutes from './modules/staff'
import empleadoRoutes from './modules/empleado'

const routes = [
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/auth/Login.vue'),
    meta: { public: true },
  },
  ...staffRoutes,
  ...empleadoRoutes,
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
      return { name: authStore.actor === 'staff' ? authStore.staffHomeRoute : 'empleado-home' }
    }
    return true
  }

  if (!authStore.isLoggedIn) return { name: 'login' }
  if (to.meta.actor && to.meta.actor !== authStore.actor) return { name: 'login' }

  return true
})

export default router
