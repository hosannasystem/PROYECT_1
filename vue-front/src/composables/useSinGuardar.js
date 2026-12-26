import { onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessageBox } from 'element-plus'

/**
 * Pregunta antes de perder lo escrito: al salir de la página, al cerrar el
 * navegador o con «seguir()». «cambios» es un ref o computed verdadero
 * cuando hay algo sin guardar.
 */
export function useSinGuardar(cambios, titulo) {
  const seguir = async () => !cambios.value || ElMessageBox.confirm('Hay cambios sin guardar. ¿Descartarlos?', titulo, { confirmButtonText: 'Descartar', cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false)
  const alCerrar = (e) => { if (cambios.value) e.preventDefault() }
  onMounted(() => window.addEventListener('beforeunload', alCerrar))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', alCerrar))
  onBeforeRouteLeave(seguir)
  return { seguir }
}
