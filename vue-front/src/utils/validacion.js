export function requerido(mensaje = 'Este campo es obligatorio.', trigger = 'blur') {
  return { required: true, message: mensaje, trigger }
}
