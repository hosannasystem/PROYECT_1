<script setup>
import { reactive, ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { numeroS10 } from '@/utils/presupuesto'
import { avanceDe, horasPersona, metradoEscrito, sumaHoras } from '@/utils/reporteDiario'

/** Pasa a un trabajador, o parte de sus horas, de una partida a otra del mismo día. Escribe en el mismo sitio que «Horas»: se guarda con el reporte. */
const props = defineProps({
  partidas: { type: Array, required: true },
  escrito: { type: Object, required: true }, // el de DiaReporte
  otros: { type: Array, default: () => [] },
})
const emit = defineEmits(['listo'])
const visible = ref(false)
const de = ref(null) // { partida, clave, cargo, persona }
const f = reactive({ partida: null, clave: null, horas: '', metrado: '' })
function abrir(origen) {
  de.value = origen
  Object.assign(f, { partida: null, clave: null, horas: String(origen.persona.horas ?? '').trim(), metrado: '' })
  visible.value = true
}
defineExpose({ abrir })

const conMetrado = (p) => metradoEscrito(props.escrito[p.id].metrado) > 0
/** Primero las que ya tienen metrado hoy. */
const destinos = computed(() => {
  const ps = props.partidas.filter((p) => p.id !== de.value?.partida.id)
  return [...ps.filter(conMetrado), ...ps.filter((p) => !conMetrado(p))]
})
const destino = computed(() => props.partidas.find((p) => p.id === f.partida))
const suyos = (p) => [...p.recursos, ...props.escrito[p.id].otros].filter((x) => x.tipo === 'mano_obra')
const cargos = computed(() => {
  if (!destino.value) return []
  const propios = suyos(destino.value)
  return [...propios, ...props.otros.filter((o) => o.tipo === 'mano_obra' && !propios.some((x) => x.clave === o.clave))]
})
function elegir() {
  f.clave = cargos.value.some((x) => x.clave === de.value.clave) ? de.value.clave : null
  f.metrado = ''
}
const cargo = computed(() => cargos.value.find((x) => x.clave === f.clave))
const seAgrega = computed(() => cargo.value && !suyos(destino.value).some((x) => x.clave === f.clave))
const faltaMetrado = computed(() => destino.value && !conMetrado(destino.value))
const gente = computed(() => (destino.value && props.escrito[destino.value.id].personal[f.clave]) || [])
/** Horas del cargo escritas sin nombres: al poner uno, valen solo las de los nombres. */
const sinNombres = computed(() => (cargo.value && !gente.value.length ? Number(props.escrito[destino.value.id].horas[f.clave]) || 0 : 0))
const tiene = computed(() => horasPersona(de.value?.persona.horas))
const redondo = (n) => Math.round(n * 100) / 100
const queda = computed(() => (tiene.value > 0 && horasPersona(f.horas) > 0 ? redondo(tiene.value - horasPersona(f.horas)) : 0))
const error = computed(() => {
  const h = horasPersona(f.horas)
  if (!destino.value) return 'Elige la partida.'
  if (!cargo.value) return 'Elige el cargo.'
  if (!(h > 0)) return 'Escribe las horas: un número mayor que 0 y hasta 24.'
  if (tiene.value > 0 && h > tiene.value) return `Solo tiene ${tiene.value} h en la ${de.value.partida.item}.`
  if ((horasPersona(gente.value.find((x) => x.trabajador_id === de.value.persona.trabajador_id)?.horas) || 0) + h > 24) return 'Pasaría de 24 horas en esa partida.'
  if (faltaMetrado.value && !(metradoEscrito(f.metrado) > 0)) return `Escribe cuánto se hizo hoy en la ${destino.value.item}.`
  return ''
})

function pasar() {
  const { partida, clave, cargo: nombreCargo, persona } = de.value
  const [origen, llega] = [props.escrito[partida.id], props.escrito[f.partida]]
  if (faltaMetrado.value) llega.metrado = f.metrado.trim()
  if (seAgrega.value) llega.otros.push(cargo.value)
  llega.personal[f.clave] ||= []
  const ya = llega.personal[f.clave].find((x) => x.trabajador_id === persona.trabajador_id)
  if (ya) ya.horas = String(redondo((horasPersona(ya.horas) || 0) + horasPersona(f.horas)))
  else llega.personal[f.clave].push({ trabajador_id: persona.trabajador_id, nombre: persona.nombre, horas: f.horas.trim() })
  llega.horas[f.clave] = sumaHoras(llega.personal[f.clave])
  if (queda.value > 0) origen.personal[clave].find((x) => x.trabajador_id === persona.trabajador_id).horas = String(queda.value)
  else origen.personal[clave] = origen.personal[clave].filter((x) => x.trabajador_id !== persona.trabajador_id)
  origen.horas[clave] = sumaHoras(origen.personal[clave])
  const vacio = !origen.personal[clave].length
  visible.value = false
  ElMessage({ type: vacio ? 'warning' : 'success', duration: vacio ? 8000 : 4000, message: `${persona.nombre} pasó ${f.horas.trim()} h a la ${destino.value.item}.${vacio ? ` En la ${partida.item}, ${nombreCargo} quedó sin nadie: si no trabajó otra persona, escribe 0 en sus horas.` : ''} Falta guardar el reporte.` })
  emit('listo', [partida.id, f.partida])
}
</script>

<template>
  <el-dialog v-model="visible" title="Pasar a otra partida" width="min(520px, 94vw)" append-to-body data-pasar-personal>
    <template v-if="de">
      <p class="mb-3 text-sm"><b>{{ de.persona.nombre }}</b> está en la <b>{{ de.partida.item }}</b> como {{ de.cargo }}{{ tiene > 0 ? ` con ${tiene} h` : ', sin horas' }}.</p>
      <el-form label-position="top" @submit.prevent>
        <el-form-item label="¿A qué partida pasó?">
          <el-select v-model="f.partida" filterable placeholder="Búscala por ítem o nombre" data-pasar-partida @change="elegir">
            <el-option v-for="p in destinos" :key="p.id" :value="p.id" :label="`${p.item} ${p.descripcion}`">{{ p.item }} {{ p.descripcion }}<span v-if="!conMetrado(p)" class="ml-2 text-xs text-gray-500">sin metrado hoy</span></el-option>
          </el-select>
        </el-form-item>
        <template v-if="destino">
          <el-form-item v-if="faltaMetrado" :label="`¿Cuánto se hizo hoy en la ${destino.item}? (${destino.unidad})`">
            <el-input v-model="f.metrado" inputmode="decimal" maxlength="14" class="!w-40" data-pasar-metrado />
            <span class="ml-2 text-xs text-gray-500">Quedan {{ numeroS10(-avanceDe(destino, '').sobra, 4) }}</span>
          </el-form-item>
          <el-form-item label="¿Con qué cargo?">
            <el-select v-model="f.clave" filterable placeholder="Elige el cargo" class="!w-64" data-pasar-cargo><el-option v-for="c in cargos" :key="c.clave" :value="c.clave" :label="c.descripcion" /></el-select>
            <div v-if="seAgrega" class="w-full text-xs text-gray-500">El APU de esa partida no tiene {{ cargo.descripcion }}: se agregará.</div>
          </el-form-item>
        </template>
        <el-form-item label="¿Cuántas horas trabajó ahí?">
          <el-input v-model="f.horas" inputmode="decimal" maxlength="5" class="!w-40" data-pasar-horas />
          <span v-if="queda >= 0 && tiene > 0" class="ml-2 text-xs text-gray-500" data-pasar-queda>{{ queda ? `Le quedan ${queda} h en la ${de.partida.item}` : `Sale de la ${de.partida.item}` }}</span>
        </el-form-item>
      </el-form>
      <p v-if="sinNombres" class="text-sm text-amber-600 dark:text-amber-400" data-pasar-sin-nombres>En la {{ destino.item }} hay {{ sinNombres }} h de {{ cargo.descripcion }} escritas sin nombres. Al pasar a esta persona contarán solo las horas de los que tengan nombre: agrega también a los demás.</p>
    </template>
    <template #footer>
      <span v-if="error && f.partida" class="mr-3 text-sm text-gray-500" data-pasar-error>{{ error }}</span>
      <el-button @click="visible = false">Volver</el-button>
      <el-button type="primary" :disabled="!!error" data-boton="pasar" @click="pasar">Pasar</el-button>
    </template>
  </el-dialog>
</template>
