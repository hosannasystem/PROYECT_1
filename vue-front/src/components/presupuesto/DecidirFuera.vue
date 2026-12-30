<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { destinosFuera, decidirFuera } from '@/api/fueraPresupuesto'
import { decidirCentro } from '@/api/centrosAdicionales'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'

/**
 * De dónde sale el dinero de una o varias compras (de la misma obra) que no están
 * en el presupuesto o, con `centro`, de todo lo que se pida a ese centro adicional.
 */
const props = defineProps({
  compras: { type: Array, default: () => [] },
  centro: { type: Object, default: null }, // { id, item, descripcion, decision, presupuesto_id, moneda }
})
const obra = computed(() => props.centro || props.compras[0])
const emit = defineEmits(['guardado'])
const visible = defineModel({ type: Boolean, default: false })
const destinos = ref(null)
const destino = ref('')
const destinoId = ref(null)
const nota = ref('')
const centroId = ref(null) // centro de costo adicional: qué se compró
const cambioCentro = ref(false)
const guardando = ref(false)
const errores = ref({})

/** Se marcaron compras de centros distintos: si no se elige uno, cada una conserva el suyo. */
const variosCentros = computed(() => new Set(props.compras.map((c) => c.centro_id)).size > 1)
const centros = computed(() => (destinos.value?.centros || []).filter((c) => c.activo || c.id === centroId.value))
watch(visible, async (v) => {
  if (!v) return
  const una = props.centro ? props.centro.decision : props.compras.length === 1 ? props.compras[0].decision : null
  destinos.value = null
  errores.value = {}
  destino.value = una?.destino || ''
  destinoId.value = una?.destino_id ?? null
  nota.value = una?.nota || ''
  cambioCentro.value = false
  centroId.value = props.centro || variosCentros.value ? null : props.compras[0].centro_id
  try {
    destinos.value = await destinosFuera(obra.value.presupuesto_id)
  } catch (e) {
    visible.value = false
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los saldos.')
  }
})
function cambiarDestino() {
  destinoId.value = null
  errores.value = {}
}
const cent = (v) => Math.round(Number(v || 0) * 100)
const total = computed(() => props.compras.reduce((s, c) => s + cent(c.monto), 0) / 100)
const dinero = (v) => `${simboloMoneda(obra.value?.moneda)} ${numeroS10(v)}`
const lista = computed(() => (destino.value === 'partida' ? destinos.value?.partidas : destinos.value?.gastos) || [])
const elegido = computed(() => (destino.value === 'utilidad' ? null : lista.value.find((x) => x.id === destinoId.value)))
/** Lo que ya salía de ahí no se descuenta dos veces. */
const yaSale = computed(() => props.compras.filter((c) => c.decision?.destino === destino.value && (destino.value === 'utilidad' || c.decision.destino_id === destinoId.value)).reduce((s, c) => s + cent(c.monto), 0))
const antes = computed(() => {
  const saldo = destino.value === 'utilidad' ? destinos.value?.utilidad.queda : elegido.value?.saldo
  return saldo === undefined ? null : (cent(saldo) + yaSale.value) / 100
})
const queda = computed(() => (antes.value === null ? null : (cent(antes.value) - cent(total.value)) / 100))
const sinGastar = computed(() => destino.value === 'partida' && elegido.value && !cent(elegido.value.gastado) && !cent(elegido.value.en_tramite))
const noAlcanza = computed(() => destino.value === 'partida' && queda.value !== null && queda.value < 0)

/** Quita la del centro: se vuelve a decidir en cada compra. */
const quitar = () => enviar(() => decidirCentro(props.centro.presupuesto_id, props.centro.id, { destino: null }), 'Ahora se decide en cada compra.')
async function guardar() {
  errores.value = {
    ...(!destino.value ? { destino: 'Elige de dónde sale.' } : {}),
    ...(['partida', 'gasto'].includes(destino.value) && !destinoId.value ? { destino_id: destino.value === 'partida' ? 'Elige la partida.' : 'Elige el gasto general.' } : {}),
    ...(destino.value === 'partida' && !nota.value.trim() ? { nota: 'Escribe por qué le sobra a esa partida.' } : {}),
  }
  if (Object.keys(errores.value).length) return
  const elegidos = { destino: destino.value, destino_id: destinoId.value, nota: nota.value || null }
  if (props.centro) return enviar(() => decidirCentro(props.centro.presupuesto_id, props.centro.id, elegidos), 'Decisión guardada.')
  enviar(() => decidirFuera(obra.value.presupuesto_id, { items: props.compras.map((c) => c.id), ...elegidos, ...(cambioCentro.value ? { centro_id: centroId.value || null } : {}) }), 'Decisión guardada.')
}
async function enviar(pedido, listo) {
  guardando.value = true
  try {
    const r = await pedido()
    ElMessage.success(listo)
    visible.value = false
    emit('guardado', r)
  } catch (e) {
    const lista = e?.response?.data?.errors || {}
    errores.value = Object.fromEntries(Object.entries(lista).map(([k, v]) => [k.split('.')[0], v[0]]))
    ElMessage.error(Object.values(errores.value)[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" :title="centro ? '¿De dónde sale lo que se pida a este centro?' : '¿De dónde sale este gasto?'" width="min(680px, 96vw)" top="6vh" data-decidir-fuera>
    <div v-loading="!destinos" class="min-h-40 space-y-4">
      <div v-if="centro" class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-gray-800" data-centro-decide>
        <b>{{ centro.item }} {{ centro.descripcion }}</b>
        <div class="text-sm text-gray-500">Se aplica sola a sus compras cuando la orden se manda a aprobar, y ahora a las que ya esperan. Si no alcanza el saldo o falta el tipo de cambio, esa compra espera en «Fuera de presupuesto». Las ya decididas no cambian.</div>
      </div>
      <div v-else class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-gray-800">
        <div v-for="c in compras" :key="c.id" class="flex justify-between gap-3"><span>{{ c.descripcion }}</span><span>{{ c.monto === null ? 'Falta tipo de cambio' : dinero(c.monto) }}</span></div>
        <div v-if="compras.length > 1" class="mt-1 flex justify-between gap-3 border-t pt-1 font-semibold"><span>Total</span><span>{{ dinero(total) }}</span></div>
      </div>
      <template v-if="destinos">
        <div v-if="!centro">
          <div class="mb-1 text-sm">Centro de costo adicional <span class="text-gray-500">· qué se compró{{ compras.some((c) => c.centro_del_area) ? '' : ' (opcional)' }}</span></div>
          <el-select v-model="centroId" filterable :clearable="!compras.some((c) => c.centro_del_area)" :placeholder="variosCentros ? 'Cada compra conserva el suyo' : 'Elige el centro'" no-data-text="Esta obra todavía no tiene centros" class="w-full" data-elegir-centro @change="() => { cambioCentro = true; delete errores.centro_id }">
            <el-option v-for="c in centros" :key="c.id" :value="c.id" :label="`${c.item} ${c.descripcion}`" />
          </el-select>
          <div v-if="errores.centro_id" class="mt-1 text-xs text-red-600">{{ errores.centro_id }}</div>
          <div v-else class="mt-1 text-xs text-gray-500">¿No está? Créalo en «Centros de costo adicionales» y vuelve a abrir esta ventana.</div>
        </div>
        <div class="text-sm">¿De dónde sale el dinero?</div>
        <el-radio-group v-model="destino" class="!flex !flex-col !items-start gap-2" @change="cambiarDestino">
          <el-radio value="utilidad" class="!mr-0" data-destino="utilidad">De la <b>utilidad</b> <span class="text-gray-500">· quedan {{ dinero(destinos.utilidad.queda) }}</span></el-radio>
          <el-radio value="partida" class="!mr-0" data-destino="partida">Del <b>saldo de una partida</b> <span class="text-gray-500">· solo si ya terminó y le sobró</span></el-radio>
          <el-radio value="gasto" class="!mr-0" data-destino="gasto">De un <b>gasto general</b> <span class="text-gray-500">· si sí corresponde a uno</span></el-radio>
        </el-radio-group>
        <div v-if="errores.destino" class="text-xs text-red-600">{{ errores.destino }}</div>
        <div v-if="destino === 'partida' || destino === 'gasto'">
          <el-select v-model="destinoId" filterable :placeholder="destino === 'partida' ? 'Elige la partida' : 'Elige el gasto general'" class="w-full" data-elegir-destino @change="delete errores.destino_id">
            <el-option v-for="x in lista" :key="x.id" :value="x.id" :label="`${x.item} ${x.descripcion}`">
              <div class="flex justify-between gap-4"><span class="truncate">{{ x.item }} {{ x.descripcion }}</span><span class="text-gray-500">saldo {{ numeroS10(x.saldo) }}</span></div>
            </el-option>
          </el-select>
          <div v-if="errores.destino_id" class="mt-1 text-xs text-red-600">{{ errores.destino_id }}</div>
        </div>
        <div v-if="queda !== null" class="rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700" data-queda>
          Queda ahora {{ dinero(antes) }}<template v-if="!centro">. Después de esto: <b :class="{ 'text-red-600': queda < 0 }">{{ dinero(queda) }}</b></template>
        </div>
        <el-alert v-if="noAlcanza" type="error" show-icon :closable="false" title="A esa partida no le alcanza el saldo: elige otra o cárgalo a la utilidad." data-aviso-no-alcanza />
        <el-alert v-else-if="sinGastar" type="warning" show-icon :closable="false" title="Esta partida todavía no tiene ningún gasto: su saldo puede hacer falta cuando se ejecute." data-aviso-sin-gastar />
        <div v-if="destino">
          <div class="mb-1 text-sm">{{ destino === 'partida' ? '¿Por qué le sobra a esa partida?' : 'Nota (opcional)' }}</div>
          <el-input v-model="nota" type="textarea" autosize maxlength="300" data-nota-fuera @input="(v) => { nota = v.toUpperCase(); delete errores.nota }" />
          <div v-if="errores.nota" class="mt-1 text-xs text-red-600">{{ errores.nota }}</div>
        </div>
      </template>
    </div>
    <template #footer>
      <el-button v-if="centro?.decision" type="danger" plain class="float-left" :loading="guardando" data-quitar-decision @click="quitar">Quitar la decisión</el-button>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" :disabled="!destinos || noAlcanza" data-guardar-fuera @click="guardar">Guardar decisión</el-button>
    </template>
  </el-dialog>
</template>
