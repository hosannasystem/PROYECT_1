import axios from 'axios'
import { getToken, removeToken } from './auth'

const service = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL,
  timeout: 15000,
})

service.interceptors.request.use(config => {
  const token = getToken()
  if (token) config.headers['Authorization'] = `Bearer ${token}`
  return config
})

service.interceptors.response.use(
  (response) => response.data,
  (error) => {
    // Solo 401 (token inválido/expirado) fuerza logout. Un 403 es "no
    // tenés permiso para ESTO", no "tu sesión es inválida" — tratarlo
    // igual encadenaría un loop de redirect si un rol sin un permiso
    // puntual pisa una pantalla que no le corresponde.
    const { status, data } = error.response || {}

    if (status === 401) {
      // Cuenta o empresa desactivada mientras estaba conectado: el login
      // muestra el motivo en vez de solo volver a pedir los datos.
      if (data?.codigo === 'cuenta_bloqueada') {
        sessionStorage.setItem('aviso_login', data.message)
        // Para abrir el login en la pestaña de quien estaba conectado.
        try {
          sessionStorage.setItem('aviso_login_actor', JSON.parse(localStorage.getItem('auth') || '{}').actor || 'staff')
        } catch {
          /* sin datos: queda la pestaña por defecto */
        }
      }
      removeToken()
      localStorage.removeItem('auth')
      const ruta = window.location.pathname
      window.location.href = ruta.startsWith('/proveedor') ? '/login?actor=proveedor' : ruta.startsWith('/trabajador') ? '/login?actor=trabajador' : '/login'
    }

    // Trabajador: clave temporal sin cambiar o mensajes de RRHH sin aceptar.
    if (status === 403 && window.location.pathname.startsWith('/trabajador')) {
      const destino = { debe_cambiar_password: '/trabajador/cambiar-clave', debe_aceptar_mensajes: '/trabajador/mensajes' }[data?.codigo]
      if (destino && window.location.pathname !== destino) window.location.href = destino
      return Promise.reject(error)
    }

    // El backend exige cambiar la contraseña temporal antes de seguir.
    if (status === 403 && data?.codigo === 'debe_cambiar_password') {
      // (Solo staff y empleados tienen clave temporal; el proveedor crea la suya.)
      if (!window.location.pathname.startsWith('/proveedor')) {
        const destino = window.location.pathname.startsWith('/empleado') ? '/empleado/cambiar-password' : '/staff/cambiar-password'
        if (window.location.pathname !== destino) window.location.href = destino
      }
    }
    return Promise.reject(error)
  }
)

export default service
