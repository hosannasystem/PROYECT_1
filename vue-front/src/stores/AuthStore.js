import { defineStore } from 'pinia'
import { setToken, removeToken } from '@/utils/auth'
import {
  loginStaff as apiLoginStaff,
  fetchStaffUser,
  logoutStaff as apiLogoutStaff,
  actualizarPerfilStaff,
  loginEmpleado as apiLoginEmpleado,
  fetchEmpleado,
  logoutEmpleado as apiLogoutEmpleado,
  cambiarPasswordEmpleado as apiCambiarPasswordEmpleado,
} from '@/api/auth'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    actor: null, // 'staff' | 'empleado' | null
    user: null, // staff: { id, name, email, roles: [...] }
    empleado: null, // { id, email, nombre_completo, debe_cambiar_password, empresa, lugares, modulos }
    roles: [],
    permissions: [],
  }),
  getters: {
    isLoggedIn: (state) => !!state.actor,
    hasRole: (state) => (rol) => state.roles.includes(rol),
    hasPermission: (state) => (permiso) => state.permissions.includes(permiso),
    // Todo staff cae siempre en el dashboard de inicio tras login — desde
    // ahí cada quien ve y navega solo a lo que tenga permiso.
    staffHomeRoute: () => 'staff-dashboard',
  },
  actions: {
    setUserStaff(user, token) {
      this.actor = 'staff'
      this.user = user
      this.roles = (user.roles || []).map((r) => r.name)
      this.permissions = (user.roles || []).flatMap((r) => (r.permissions || []).map((p) => p.name))
      if (token) setToken(token)
    },
    setUserEmpleado(empleado, token) {
      this.actor = 'empleado'
      this.empleado = empleado
      this.roles = []
      this.permissions = []
      if (token) setToken(token)
    },
    async loginStaff(credenciales) {
      const { data } = await apiLoginStaff(credenciales)
      this.setUserStaff(data.user, data.token)
    },
    async loginEmpleado(credenciales) {
      const { data } = await apiLoginEmpleado(credenciales)
      this.setUserEmpleado(data.empleado, data.token)
    },
    async cambiarPasswordEmpleado(datos) {
      const { data } = await apiCambiarPasswordEmpleado(datos)
      this.setUserEmpleado(data)
    },
    async actualizarPerfil(datos) {
      const { data } = await actualizarPerfilStaff(datos)
      this.setUserStaff(data)
    },
    async fetchUser() {
      if (this.actor === 'staff') {
        const { data } = await fetchStaffUser()
        this.setUserStaff(data)
      } else if (this.actor === 'empleado') {
        const { data } = await fetchEmpleado()
        this.setUserEmpleado(data)
      }
    },
    async logout() {
      try {
        if (this.actor === 'staff') await apiLogoutStaff()
        else if (this.actor === 'empleado') await apiLogoutEmpleado()
      } catch {
        // si el token ya venció, igual limpiamos el estado local
      }
      this.actor = null
      this.user = null
      this.empleado = null
      this.roles = []
      this.permissions = []
      removeToken()
    },
  },
  persist: true,
})
