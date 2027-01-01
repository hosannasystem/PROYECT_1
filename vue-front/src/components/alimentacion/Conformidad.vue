<script setup>
import { ref, computed } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { guardarConformidad } from '@/api/pedidosAlimentacion'
import { fechaCorta } from '@/utils/requerimiento'

/** «Conformidad» de un pedido de alimentación, comida por comida. Con `editar` la escribe el responsable; los demás y el proveedor la ven. */
const props = defineProps({ pedido: { type: Object, default: null }, editar: { type: Boolean, default: false } })
const emit = defineEmits(['guardado'])
const visible = defineModel({ type: Boolean, required: true })

const COMIDAS = { desayuno: 'Desayuno', almuerzo: 'Almuerzo', cena: 'Cena' }
const NOMBRE_DIA = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
const nombreDia = (f) => NOMBRE_DIA[new Date(`${f}T00:00:00Z`).getUTCDay()]
const filas = ref([])
const guardando = ref(false)

const copia = () => (props.pedido?.conformidad.filas || []).map((f) => ({ ...f, conforme: f.conforme ?? undefined, comentario: f.comentario || '' }))
const abrir = () => { filas.value = copia() }
const clave = (f) => JSON.stringify([f.conforme ?? null, f.comentario.trim(), f.valorizar])
const cambiadas = computed(() => {
  const antes = copia()
  return filas.value.filter((f, i) => antes[i] && clave(f) !== clave(antes[i]))
})
// La fecha sale una sola vez por día.
const grupo = (i) => (i && filas.value[i - 1].fecha === filas.value[i].fecha ? 0 : filas.value.filter((f) => f.fecha === filas.value[i].fecha).length)
const dada = (f) => f.conforme !== undefined && f.conforme !== null
const porValorizar = computed(() => filas.value.reduce((s, f) => s + (dada(f) && f.valorizar ? f.conforme : 0), 0))
const conformes = computed(() => filas.value.reduce((s, f) => s + (f.conforme || 0), 0))
const pedidos = computed(() => filas.value.reduce((s, f) => s + f.cantidad, 0))
const faltaMotivo = (f) => dada(f) && !f.valorizar && !f.comentario.trim()
const porMarcar = computed(() => filas.value.filter((f) => f.llego && !dada(f)))
const todoConforme = () => porMarcar.value.forEach((f) => { f.conforme = f.cantidad })
/** Sin conformidad no hay comentario ni «no valorizar». */
function alCambiar(f) {
  if (dada(f)) return
  f.comentario = ''
  f.valorizar = true
}
async function guardar() {
  guardando.value = true
  try {
    ElMessage.success((await guardarConformidad(props.pedido.id, cambiadas.value.map((f) => ({ fecha: f.fecha, comida: f.comida, cantidad: f.cantidad, conforme: f.conforme ?? null, comentario: f.comentario, valorizar: f.valorizar })))).message)
    visible.value = false
    emit('guardado')
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}
async function cerrar(listo) {
  if (props.editar && cambiadas.value.length) {
    try {
      await ElMessageBox.confirm('Lo que marcaste no se guardó.', '¿Salir sin guardar?', { confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Seguir marcando', type: 'warning' })
    } catch { return }
  }
  listo()
}
</script>

<template>
  <el-dialog v-model="visible" :title="pedido ? `Conformidad · pedido ${pedido.numero}` : ''" width="min(960px, 96vw)" top="4vh" :close-on-click-modal="!editar" :before-close="cerrar" @open="abrir">
    <template v-if="pedido">
      <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-500">{{ editar ? 'Escribe cuántos platos llegaron conformes. Con «Valorizar NO» no se paga nada de esa comida: explica por qué en el comentario.' : 'Cuántos platos llegaron conformes y cuáles se pagan.' }}</p>
        <el-button v-if="editar && porMarcar.length" size="small" data-todo-conforme @click="todoConforme">Lo que falta, todo conforme</el-button>
      </div>
      <div class="max-h-[58vh] overflow-auto">
        <table class="conf w-full min-w-[760px] text-sm" data-conformidad>
          <thead><tr><th class="w-24">FECHA</th><th>COMIDA</th><th class="w-20">PEDIDO</th><th class="w-24">CONFORME</th><th class="w-64">COMENTARIO</th><th class="w-24">VALORIZAR</th></tr></thead>
          <tbody>
            <tr v-for="(f, i) in filas" :key="f.fecha + f.comida" :class="{ 'bg-gray-50 text-gray-400 dark:bg-gray-800': !f.llego }" :data-fila="`${f.fecha}-${f.comida}`">
              <td v-if="grupo(i)" :rowspan="grupo(i)" class="leading-tight">{{ nombreDia(f.fecha) }}<div class="text-xs text-gray-500">{{ fechaCorta(f.fecha) }}</div></td>
              <td class="leading-tight">{{ COMIDAS[f.comida] }}<div v-if="f.plato" class="text-xs text-gray-500">{{ f.plato }}</div><div v-if="f.valorizada" class="text-xs text-blue-700 dark:text-blue-400" data-valorizada>Ya está en una valorización</div></td>
              <td class="text-center">{{ f.cantidad }}</td>
              <template v-if="!f.llego"><td colspan="3" class="text-center text-xs">Todavía no llega el día</td></template>
              <template v-else-if="editar && !f.valorizada">
                <td class="text-center"><el-input-number v-model="f.conforme" :min="0" :max="f.cantidad" :precision="0" :controls="false" :value-on-clear="null" placeholder="—" size="small" class="!w-16" :aria-label="`Conformes ${COMIDAS[f.comida]} ${fechaCorta(f.fecha)}`" data-conforme @change="alCambiar(f)" /></td>
                <td><el-input v-model="f.comentario" size="small" maxlength="200" :disabled="!dada(f)" :placeholder="faltaMotivo(f) ? 'Escribe por qué no se paga' : 'Opcional'" :class="{ falta: faltaMotivo(f) }" data-comentario /></td>
                <td class="text-center"><el-switch v-model="f.valorizar" style="--el-switch-off-color: #dc2626" inline-prompt active-text="SI" inactive-text="NO" :disabled="!dada(f)" data-valorizar /></td>
              </template>
              <template v-else>
                <td class="text-center"><b v-if="dada(f)">{{ f.conforme }}</b><span v-else class="text-xs text-amber-600">Falta</span></td>
                <td>{{ f.comentario }}</td>
                <td class="text-center"><b v-if="dada(f)" :class="f.valorizar ? 'text-green-700' : 'text-red-600'">{{ f.valorizar ? 'SI' : 'NO' }}</b></td>
              </template>
            </tr>
          </tbody>
          <tfoot><tr><td colspan="2">TOTAL</td><td class="text-center">{{ pedidos }}</td><td class="text-center">{{ conformes }}</td><td colspan="2" data-por-valorizar>Platos por valorizar: {{ porValorizar }}</td></tr></tfoot>
        </table>
      </div>
    </template>
    <template #footer>
      <el-button @click="cerrar(() => (visible = false))">Cerrar</el-button>
      <el-button v-if="editar" type="primary" :loading="guardando" :disabled="!cambiadas.length || filas.some(faltaMotivo)" data-guardar-conformidad @click="guardar">Guardar conformidad</el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
.conf { border-collapse: collapse; }
.conf th { background: #002060; color: #fff; font-size: 12px; padding: 5px 8px; position: sticky; top: 0; z-index: 1; }
.conf td { border: 1px solid #cbd5e1; padding: 4px 8px; overflow-wrap: anywhere; }
.conf tfoot td { background: #ffff00; color: #111; font-weight: 700; position: sticky; bottom: 0; }
.falta :deep(.el-input__wrapper) { box-shadow: 0 0 0 1px #ef4444 inset; }
</style>
