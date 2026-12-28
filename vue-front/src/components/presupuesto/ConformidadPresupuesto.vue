<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { CircleCheck } from '@element-plus/icons-vue'
import { fijarBase, verGastos } from '@/api/presupuestos'
import { numeroS10, nombreProyecto, simboloMoneda, errorPresupuesto } from '@/utils/presupuesto'

/**
 * «Dar conformidad»: antes de confirmar muestra el total y lo que falta (no
 * impide seguir: hay partidas que van sin APU o sin centro de costo). Emite
 * `guardado` con los datos nuevos del presupuesto.
 */
const props = defineProps({
  proyecto: { type: Object, default: null },
  presupuesto: { type: Object, default: null },
  partidas: { type: Array, default: () => [] },
  tym: { type: Boolean, default: false },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const gastos = ref(null) // lo que devuelve verGastos
const conGastos = ref(false)
const cargando = ref(false)
const guardando = ref(false)
const error = ref('')

const simbolo = computed(() => simboloMoneda(props.presupuesto?.moneda))
const hayGastos = computed(() => (gastos.value?.gastos.length || 0) > 0)
const gastosConformes = computed(() => !!gastos.value?.fijados_en)
const sinUtilidad = computed(() => gastos.value?.resumen.utilidad_porcentaje == null)
const puedeGastos = computed(() => hayGastos.value && !gastosConformes.value && !sinUtilidad.value)

watch(visible, async (abierta) => {
  if (!abierta) return
  error.value = ''
  gastos.value = null
  conGastos.value = false
  cargando.value = true
  try {
    gastos.value = await verGastos('empleado', props.proyecto.id)
    conGastos.value = puedeGastos.value
  } catch (e) {
    error.value = errorPresupuesto(e, 'No se pudieron revisar los gastos generales. Cierra la ventana y vuelve a abrirla.')
  } finally {
    cargando.value = false
  }
})

const sueltas = computed(() => props.partidas.filter((p) => !p.es_titulo))
/** Lo que falta: { texto, items } */
const faltas = computed(() => {
  const f = []
  const agregar = (texto, filas) => filas.length && f.push({ texto: `${filas.length} ${texto}`, items: filas.slice(0, 6).map((p) => p.item).join(', ') + (filas.length > 6 ? '…' : '') })
  agregar('partida(s) sin precio o sin metrado', sueltas.value.filter((p) => !(Number(p.precio) > 0) || !(Number(p.metrado) > 0)))
  if (!props.tym) agregar('partida(s) sin APU: no se podrán elegir sus insumos', sueltas.value.filter((p) => !p.tiene_apu))
  agregar('partida(s) sin centro de costo', sueltas.value.filter((p) => !p.centro_costo))
  if (gastos.value && !hayGastos.value) f.push({ texto: 'No hay gastos generales', items: '' })
  else if (gastos.value && !gastosConformes.value && sinUtilidad.value) f.push({ texto: 'Falta el porcentaje de utilidad en el resumen de gastos generales', items: '' })
  return f
})

async function dar() {
  guardando.value = true
  error.value = ''
  try {
    emit('guardado', await fijarBase(props.proyecto.id, conGastos.value && !props.tym))
    ElMessage.success('Presupuesto conforme: las áreas ya pueden usarlo.')
    visible.value = false
  } catch (e) {
    error.value = errorPresupuesto(e, 'No se pudo dar la conformidad.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" title="Dar conformidad al presupuesto" width="min(620px, 96vw)" :close-on-click-modal="false">
    <div v-loading="cargando" class="space-y-4 text-sm" data-conformidad>
      <div>
        <p>{{ nombreProyecto(proyecto) }}</p>
        <p>
          {{ sueltas.length }} partidas · Costo directo: <b class="text-base">{{ simbolo }} {{ numeroS10(presupuesto?.total ?? 0) }}</b>
          <template v-if="hayGastos"> · Gastos generales: <b>{{ simbolo }} {{ numeroS10(gastos.resumen.gastos_generales) }}</b></template>
        </p>
      </div>
      <el-alert v-if="faltas.length" type="warning" show-icon :closable="false" title="Revisa esto antes. Puedes dar la conformidad igual, si está bien así:" data-faltas>
        <ul class="list-disc pl-4 mt-1">
          <li v-for="f in faltas" :key="f.texto">{{ f.texto }}<template v-if="f.items">: {{ f.items }}</template></li>
        </ul>
      </el-alert>
      <el-alert v-else-if="!cargando && gastos" type="success" show-icon :closable="false" title="Está completo: no falta nada." data-completo />
      <el-checkbox v-if="puedeGastos && !tym" v-model="conGastos" data-con-gastos>Dar conformidad también a los gastos generales y la utilidad</el-checkbox>
      <div>
        <p class="font-semibold">Con la conformidad:</p>
        <ul class="list-disc pl-5">
          <li>Las áreas ya pueden usarlo en sus requerimientos y vales de salida.</li>
          <li>Queda como presupuesto base: cada cambio se hará partida por partida, con su motivo, y quedará en el historial.</li>
          <li>Ya no se puede eliminar ni subir otro encima.</li>
        </ul>
      </div>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-conformidad />
    </div>
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="success" :icon="CircleCheck" :disabled="cargando || !gastos" :loading="guardando" data-boton="confirmar-conformidad" @click="dar">Dar conformidad</el-button>
    </template>
  </el-dialog>
</template>
