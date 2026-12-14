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
      if (data?.codigo === 'cuenta_bloqueada') sessionStorage.setItem('aviso_login', data.message)
      removeToken()
      localStorage.removeItem('auth')
      window.location.href = '/login'
    }

    // El backend exige cambiar la contraseña temporal antes de seguir.
    if (status === 403 && data?.codigo === 'debe_cambiar_password' && window.location.pathname !== '/staff/cambiar-password') {
      window.location.href = '/staff/cambiar-password'
    }
    return Promise.reject(error)
  }
)

export default service
