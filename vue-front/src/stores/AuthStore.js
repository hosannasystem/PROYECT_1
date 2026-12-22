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
  loginProveedor as apiLoginProveedor,
  fetchProveedor,
  logoutProveedor as apiLogoutProveedor,
  cambiarPasswordProveedor as apiCambiarPasswordProveedor,
  loginTrabajador as apiLoginTrabajador,
  fetchTrabajador,
  logoutTrabajador as apiLogoutTrabajador,
  cambiarPasswordTrabajador as apiCambiarPasswordTrabajador,
} from '@/api/auth'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    actor: null, // 'staff' | 'empleado' | 'proveedor' | 'trabajador' | null
    user: null, // staff: { id, name, email, roles: [...] }
    empleado: null, // { id, email, nombre_completo, debe_cambiar_password, empresa, lugares, modulos }
    proveedor: null, // { id, ruc, razon_social, estado, estado_texto, empresa }
    // { id, numero_documento, nombre_completo, nombres, empresa, proyecto, debe_cambiar_password, debe_aceptar_mensajes }
    trabajador: null,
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
    setUserProveedor(proveedor, token) {
      this.actor = 'proveedor'
      this.proveedor = proveedor
      this.roles = []
      this.permissions = []
      if (token) setToken(token)
    },
    setUserTrabajador(trabajador, token) {
      this.actor = 'trabajador'
      this.trabajador = trabajador
      this.roles = []
      this.permissions = []
      if (token) setToken(token)
    },
    /** Igual que el proveedor: null si entró, o las empresas para elegir. */
    async loginTrabajador(credenciales) {
      const { data } = await apiLoginTrabajador(credenciales)
      if (data.elegir_empresa) return data.elegir_empresa
      this.setUserTrabajador(data.trabajador, data.token)
      return null
    },
    async cambiarPasswordTrabajador(datos) {
      const { data } = await apiCambiarPasswordTrabajador(datos)
      this.setUserTrabajador(data)
    },
    /**
     * Devuelve null si entró, o la lista de empresas para elegir cuando el
     * mismo RUC y clave sirven en varias.
     */
    async loginProveedor(credenciales) {
      const { data } = await apiLoginProveedor(credenciales)
      if (data.elegir_empresa) return data.elegir_empresa
      this.setUserProveedor(data.proveedor, data.token)
      return null
    },
    async cambiarPasswordProveedor(datos) {
      const { data } = await apiCambiarPasswordProveedor(datos)
      this.setUserProveedor(data)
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
      } else if (this.actor === 'proveedor') {
        const { data } = await fetchProveedor()
        this.setUserProveedor(data)
      } else if (this.actor === 'trabajador') {
        const { data } = await fetchTrabajador()
        this.setUserTrabajador(data)
      }
    },
    async logout() {
      try {
        if (this.actor === 'staff') await apiLogoutStaff()
        else if (this.actor === 'empleado') await apiLogoutEmpleado()
        else if (this.actor === 'proveedor') await apiLogoutProveedor()
        else if (this.actor === 'trabajador') await apiLogoutTrabajador()
      } catch {
        // si el token ya venció, igual limpiamos el estado local
      }
      this.actor = null
      this.user = null
      this.empleado = null
      this.proveedor = null
      this.trabajador = null
      this.roles = []
      this.permissions = []
      removeToken()
    },
  },
  persist: true,
})
