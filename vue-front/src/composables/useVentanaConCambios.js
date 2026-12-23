import { ElMessageBox } from 'element-plus'

/**
 * Para una ventana con formulario: pregunta antes de cerrarla si hay algo
 * escrito sin guardar. datos: función que devuelve lo escrito.
 * marcar() al abrirla; alCerrar va en :before-close.
 */
export function useVentanaConCambios(datos) {
  let original = ''
  const marcar = () => (original = JSON.stringify(datos()))
  async function alCerrar(cerrar) {
    if (JSON.stringify(datos()) !== original) {
      try {
        await ElMessageBox.confirm('Hay datos sin guardar. ¿Descartarlos?', 'Cambios sin guardar', { confirmButtonText: 'Descartar', cancelButtonText: 'Seguir editando', type: 'warning' })
      } catch {
        return
      }
    }
    cerrar()
  }
  return { marcar, alCerrar }
}
