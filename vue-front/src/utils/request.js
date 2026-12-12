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
    if (error.response && error.response.status === 401) {
      removeToken()
      localStorage.removeItem('auth')
      window.location.href = '/login'
    }
    return Promise.reject(error)
  }
)

export default service
