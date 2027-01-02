<script setup>
import { ref, computed } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { guardarConformidad } from '@/api/pedidosHospedaje'
import { fechaCorta } from '@/utils/requerimiento'

/** «Conformidad» de un pedido de hospedaje, por noche y tipo de habitación. Con `editar` la escribe el responsable; los demás y el hotel la ven. */
const props = defineProps({ pedido: { type: Object, default: null }, editar: { type: Boolean, default: false } })
const emit = defineEmits(['guardado'])
const visible = defineModel({ type: Boolean, required: true })

const NOMBRE_DIA = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
const nombreDia = (f) => NOMBRE_DIA[new Date(`${f}T00:00:00Z`).getUTCDay()]
const filas = ref([])
const guardando = ref(false)

const copia = () => (props.pedido?.conformidad.filas || []).map((f) => ({ ...f, conforme: f.conforme ?? undefined, comentario: f.comentario || '', no_conformes: [...f.no_conformes] }))
const abrir = () => { filas.value = copia() }
const clave = (f) => JSON.stringify([f.conforme ?? null, f.comentario.trim(), f.valorizar, f.no_conformes])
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
// Si no todas estuvieron conformes y el hotel ya puso sus números, se marca cuáles fallaron.
const pideCuales = (f) => dada(f) && f.conforme < f.cantidad && f.cuartos.length > 0
const faltaCual = (f) => pideCuales(f) && f.valorizar && f.conforme > 0 && f.cuartos.length === f.cantidad && f.no_conformes.length < f.cantidad - f.conforme
const porMarcar = computed(() => filas.value.filter((f) => f.llego && !dada(f)))
const todoConforme = () => porMarcar.value.forEach((f) => { f.conforme = f.cantidad })
/** Sin conformidad no hay comentario ni «no valorizar». */
function alCambiar(f) {
  f.no_conformes = pideCuales(f) ? f.no_conformes.slice(0, f.cantidad - f.conforme) : []
  if (dada(f)) return
  f.comentario = ''
  f.valorizar = true
}
async function guardar() {
  guardando.value = true
  try {
    ElMessage.success((await guardarConformidad(props.pedido.id, cambiadas.value.map((f) => ({ fecha: f.fecha, tipo: f.tipo, cantidad: f.cantidad, conforme: f.conforme ?? null, comentario: f.comentario, valorizar: f.valorizar, no_conformes: f.no_conformes })))).message)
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
        <p class="text-sm text-gray-500">{{ editar ? 'Escribe cuántas habitaciones estuvieron conformes cada noche. Con «Valorizar NO» no se paga ese tipo esa noche: explica por qué en el comentario. Si alguna no estuvo conforme, marca cuál.' : 'Cuántas habitaciones estuvieron conformes cada noche y cuáles se pagan.' }}</p>
        <el-button v-if="editar && porMarcar.length" size="small" data-todo-conforme @click="todoConforme">Lo que falta, todo conforme</el-button>
      </div>
      <div class="max-h-[58vh] overflow-auto">
        <table class="conf w-full min-w-[760px] text-sm" data-conformidad>
          <thead><tr><th class="w-28">NOCHE DEL</th><th>HABITACIÓN</th><th class="w-20">PEDIDAS</th><th class="w-24">CONFORME</th><th class="w-64">COMENTARIO</th><th class="w-24">VALORIZAR</th></tr></thead>
          <tbody>
            <tr v-for="(f, i) in filas" :key="f.fecha + f.tipo" :class="{ 'bg-gray-50 text-gray-400 dark:bg-gray-800': !f.llego }" :data-fila="`${f.fecha}-${f.tipo}`">
              <td v-if="grupo(i)" :rowspan="grupo(i)" class="leading-tight">{{ nombreDia(f.fecha) }}<div class="text-xs text-gray-500">{{ fechaCorta(f.fecha) }}</div></td>
              <td>{{ f.tipo_nombre }}</td>
              <td class="text-center">{{ f.cantidad }}</td>
              <template v-if="!f.llego"><td colspan="3" class="text-center text-xs">Todavía no pasa la noche</td></template>
              <template v-else-if="editar && !f.valorizada">
                <td class="text-center"><el-input-number v-model="f.conforme" :min="0" :max="f.cantidad" :precision="0" :controls="false" :value-on-clear="null" placeholder="—" size="small" class="!w-16" :aria-label="`Conformes ${f.tipo_nombre} ${fechaCorta(f.fecha)}`" data-conforme @change="alCambiar(f)" /></td>
                <td><el-input v-model="f.comentario" size="small" maxlength="200" :disabled="!dada(f)" :placeholder="faltaMotivo(f) ? 'Escribe por qué no se paga' : 'Opcional'" :class="{ falta: faltaMotivo(f) }" data-comentario />
                  <el-select v-if="pideCuales(f)" v-model="f.no_conformes" multiple size="small" :multiple-limit="f.cantidad - f.conforme" :placeholder="f.cantidad - f.conforme === 1 ? '¿Cuál no estuvo conforme?' : `¿Cuáles ${f.cantidad - f.conforme} no estuvieron conformes?`" class="mt-1 w-full" :class="{ falta: faltaCual(f) }" data-cuales><el-option v-for="n in f.cuartos" :key="n" :value="n" :label="n" /></el-select>
                </td>
                <td class="text-center"><el-switch v-model="f.valorizar" style="--el-switch-off-color: #dc2626" inline-prompt active-text="SI" inactive-text="NO" :disabled="!dada(f)" data-valorizar /></td>
              </template>
              <template v-else>
                <td class="text-center"><b v-if="dada(f)">{{ f.conforme }}</b><span v-else class="text-xs text-amber-600">Falta</span></td>
                <td>{{ f.comentario }}<div v-if="f.no_conformes.length" class="text-xs text-red-600">No conforme: {{ f.no_conformes.join(', ') }}</div></td>
                <td class="text-center"><b v-if="dada(f)" :class="f.valorizar ? 'text-green-700' : 'text-red-600'">{{ f.valorizar ? 'SI' : 'NO' }}</b><div v-if="f.valorizada" class="text-[10px] leading-tight text-gray-500">Ya valorizada</div></td>
              </template>
            </tr>
          </tbody>
          <tfoot><tr><td colspan="2">TOTAL</td><td class="text-center">{{ pedidos }}</td><td class="text-center">{{ conformes }}</td><td colspan="2" data-por-valorizar>Noches de habitación por valorizar: {{ porValorizar }}</td></tr></tfoot>
        </table>
      </div>
    </template>
    <template #footer>
      <el-button @click="cerrar(() => (visible = false))">Cerrar</el-button>
      <el-button v-if="editar" type="primary" :loading="guardando" :disabled="!cambiadas.length || filas.some((f) => !f.valorizada && (faltaMotivo(f) || (faltaCual(f) && cambiadas.includes(f))))" data-guardar-conformidad @click="guardar">Guardar conformidad</el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
.conf { border-collapse: collapse; }
.conf th { background: #002060; color: #fff; font-size: 12px; padding: 5px 8px; position: sticky; top: 0; z-index: 1; }
.conf td { border: 1px solid #cbd5e1; padding: 4px 8px; overflow-wrap: anywhere; }
.conf tfoot td { background: #ffff00; color: #111; font-weight: 700; position: sticky; bottom: 0; }
.falta :deep(.el-input__wrapper), .falta :deep(.el-select__wrapper) { box-shadow: 0 0 0 1px #ef4444 inset; }
</style>
