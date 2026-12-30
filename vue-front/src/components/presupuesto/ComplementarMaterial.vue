<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Plus, Delete, Check } from '@element-plus/icons-vue'
import { guardarComplemento, equivalenciasCompra } from '@/api/presupuestos'
import { numeroS10, errorPresupuesto, enKilos, enPies, enGalones, VARILLAS, piesDeMadera, kilosDeVarilla, galonesDeEnvase, unidadesParaCubrir } from '@/utils/presupuesto'

/**
 * «Complementar datos de material»: cómo se compra en el mercado un insumo del
 * APU que está en otra unidad. Se puede repartir en varias filas (esmalte
 * verde, azul y rojo). Con la equivalencia, el sistema propone la cantidad a
 * comprar, redondeada hacia arriba. No cambia el APU. También se escribe a
 * mano: sin precio, y sin equivalencia si la cantidad cubre lo que falta.
 * Emite `guardado` con los datos nuevos del APU (como verApu).
 */
const props = defineProps({
  proyecto: { type: Object, default: null },
  partida: { type: Object, default: null },
  insumo: { type: Object, default: null }, // { insumo, unidad, necesita, costo_apu, items }
  simbolo: { type: String, default: 'S/' },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const filas = ref([])
const sugeridas = ref([])
const guardando = ref(false)
const error = ref('')
let clave = 0

const n = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0)
const limpio = (v) => (v === null || v === undefined || v === '' ? '' : String(Number(v)))
const nueva = (x = {}) => ({ clave: ++clave, descripcion: '', unidad_compra: '', equivale: '', cantidad: '', precio: '', ...x })
const parcial = (f) => n(f.cantidad) * n(f.precio)
const cubre = computed(() => {
  const conocido = filas.value.reduce((s, f) => s + n(f.cantidad) * n(f.equivale), 0)
  return filas.value.some(sinEquivalencia) ? Math.max(conocido, n(props.insumo?.necesita)) : conocido
})
/** Se escribió la cantidad pero no a cuánto equivale: el servidor entiende que cubre lo que falta. */
const sinEquivalencia = (f) => n(f.cantidad) > 0 && String(f.equivale).trim() === ''
const costo = computed(() => filas.value.reduce((s, f) => s + parcial(f), 0))
const falta = computed(() => n(props.insumo?.necesita) - cubre.value)
const pasa = computed(() => costo.value - n(props.insumo?.costo_apu))
const ayuda = computed(() => (enKilos(props.insumo?.unidad) ? 'varilla' : enPies(props.insumo?.unidad) ? 'madera' : enGalones(props.insumo?.unidad) ? 'pintura' : null))

watch(visible, async (abierta) => {
  if (!abierta) return
  error.value = ''
  filas.value = props.insumo.items.map((i) => nueva({ descripcion: i.descripcion, unidad_compra: i.unidad_compra, equivale: limpio(i.equivale), cantidad: limpio(i.cantidad), precio: Number(i.precio) ? limpio(i.precio) : '' }))
  if (!filas.value.length) filas.value = [nueva({ descripcion: props.insumo.insumo })]
  sugeridas.value = []
  try {
    sugeridas.value = (await equivalenciasCompra(props.proyecto.id, props.insumo.insumo, props.insumo.unidad)).equivalencias
  } catch {
    // Sin sugerencias se puede escribir igual.
  }
})

watch(filas, () => (error.value = ''), { deep: true })

/** Lo que falta cubrir sin contar esa fila → unidades enteras. */
function proponer(f) {
  const otras = filas.value.filter((x) => x !== f).reduce((s, x) => s + n(x.cantidad) * n(x.equivale), 0)
  const cuantas = unidadesParaCubrir(n(props.insumo.necesita) - otras, f.equivale)
  if (cuantas) f.cantidad = String(cuantas)
}
const siVacia = (f) => !n(f.cantidad) && proponer(f)

const buscar = (texto, listo) => {
  const t = (texto || '').trim().toUpperCase()
  const hay = sugeridas.value.filter((s) => s.descripcion.toUpperCase().includes(t))
  // Al abrir, la fila trae el nombre del insumo: se muestran todas.
  listo((hay.length && t !== props.insumo.insumo.toUpperCase() ? hay : sugeridas.value).map((s) => ({ ...s, value: s.descripcion })))
}
function usar(f, s) {
  Object.assign(f, { descripcion: s.descripcion, unidad_compra: s.unidad_compra, equivale: limpio(s.equivale), precio: Number(s.precio) ? limpio(s.precio) : '' })
  proponer(f)
}

// ───── Calcular la equivalencia de una varilla, una pieza de madera o un envase de pintura ─────
const calculo = ref({ diametro: '1/2"', metros: '9', espesor: '2', ancho: '4', largo: '10', envase: 'BALDE', contenido: '4', medida: 'LITROS' })
const resultado = computed(() => {
  const c = calculo.value
  if (ayuda.value === 'pintura') return galonesDeEnvase(c.contenido, c.medida)
  return ayuda.value === 'varilla' ? kilosDeVarilla(VARILLAS.find((v) => v.diametro === c.diametro)?.kg, c.metros) : piesDeMadera(c.espesor, c.ancho, c.largo)
})
function agregarCalculada() {
  const c = calculo.value
  const f = nueva(
    ayuda.value === 'pintura'
      ? { descripcion: `${props.insumo.insumo} DE ${c.contenido} ${c.medida}`, unidad_compra: c.envase.trim().toUpperCase(), equivale: String(resultado.value) }
    : ayuda.value === 'varilla'
      ? { descripcion: `VARILLA ${c.diametro} X ${c.metros} M`, unidad_compra: 'VARILLA', equivale: String(resultado.value) }
      : { descripcion: `MADERA ${c.espesor}" X ${c.ancho}" X ${c.largo}'`, unidad_compra: 'PIEZA', equivale: String(resultado.value) }
  )
  // La primera fila, si sigue sin llenar, se reemplaza.
  if (filas.value.length === 1 && !filas.value[0].unidad_compra && !filas.value[0].equivale) filas.value = []
  filas.value.push(f)
  proponer(filas.value.at(-1))
}

async function guardar() {
  error.value = ''
  guardando.value = true
  try {
    const items = filas.value.map(({ descripcion, unidad_compra, equivale, cantidad, precio }) => ({ descripcion, unidad_compra, equivale, cantidad, precio }))
    emit('guardado', await guardarComplemento(props.proyecto.id, props.partida.id, { insumo: props.insumo.insumo, unidad: props.insumo.unidad, items }))
    ElMessage.success(items.length ? 'Datos de compra guardados. El APU no cambió.' : 'Datos de compra quitados.')
    visible.value = false
  } catch (e) {
    error.value = errorPresupuesto(e, 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" title="Complementar datos de material" width="min(1080px, 96vw)" top="8vh" append-to-body :close-on-click-modal="false">
    <div v-if="insumo" data-complemento>
      <div class="flex flex-wrap gap-x-8 gap-y-1 rounded bg-gray-100 dark:bg-gray-800 p-3 mb-3 text-sm">
        <div><span class="text-gray-500">Insumo del APU</span><br /><b>{{ insumo.insumo }}</b></div>
        <div><span class="text-gray-500">Necesita toda la partida</span><br /><b data-necesita>{{ numeroS10(insumo.necesita, 4) }} {{ insumo.unidad }}</b></div>
        <div><span class="text-gray-500">Costo presupuestado en el APU</span><br /><b>{{ simbolo }} {{ numeroS10(insumo.costo_apu) }}</b></div>
      </div>

      <div v-if="ayuda" class="flex flex-wrap items-end gap-2 mb-3 text-xs" data-calculo>
        <template v-if="ayuda === 'varilla'">
          <label>Varilla<br /><el-select v-model="calculo.diametro" size="small" class="!w-24" data-c="diametro"><el-option v-for="v in VARILLAS" :key="v.diametro" :label="v.diametro" :value="v.diametro" /></el-select></label>
          <label>Largo (m)<br /><el-input v-model="calculo.metros" size="small" class="!w-20" data-c="metros" /></label>
        </template>
        <template v-else-if="ayuda === 'pintura'">
          <label>Envase<br /><el-input v-model="calculo.envase" size="small" maxlength="20" class="!w-24" data-c="envase" /></label>
          <label>Contenido<br /><el-input v-model="calculo.contenido" size="small" class="!w-20" data-c="contenido" /></label>
          <label>Medida<br /><el-select v-model="calculo.medida" size="small" class="!w-28" data-c="medida"><el-option label="LITROS" value="LITROS" /><el-option label="GALONES" value="GALONES" /></el-select></label>
        </template>
        <template v-else>
          <label>Espesor (pulg.)<br /><el-input v-model="calculo.espesor" size="small" class="!w-24" data-c="espesor" /></label>
          <label>Ancho (pulg.)<br /><el-input v-model="calculo.ancho" size="small" class="!w-24" data-c="ancho" /></label>
          <label>Largo (pies)<br /><el-input v-model="calculo.largo" size="small" class="!w-24" data-c="largo" /></label>
        </template>
        <span class="pb-1">= <b data-resultado>{{ numeroS10(resultado, 4) }} {{ insumo.unidad }}</b> cada una</span>
        <el-button size="small" type="primary" plain :icon="Plus" :disabled="!resultado || (ayuda === 'pintura' && !calculo.envase.trim())" data-boton="agregar-calculada" @click="agregarCalculada">Agregar {{ { varilla: 'varilla', madera: 'pieza', pintura: 'envase' }[ayuda] }}</el-button>
      </div>

      <div class="overflow-x-auto">
        <table class="compra w-full min-w-[860px] text-xs">
          <thead>
            <tr>
              <th class="!text-left">Descripción</th><th style="width: 105px">U.M. de compra</th><th style="width: 150px">1 equivale a ({{ insumo.unidad }})</th><th style="width: 135px">Cantidad</th><th style="width: 105px">Precio {{ simbolo }} <span class="font-normal">(opcional)</span></th><th style="width: 100px">Parcial {{ simbolo }}</th><th style="width: 44px" />
            </tr>
          </thead>
          <tbody>
            <tr v-for="f in filas" :key="f.clave" data-fila-compra>
              <td><el-autocomplete v-model="f.descripcion" :fetch-suggestions="buscar" size="small" maxlength="300" class="!w-full" placeholder="Ej. ESMALTE COLOR VERDE" data-f="descripcion" @select="(s) => usar(f, s)">
                <template #default="{ item }"><b>{{ item.descripcion }}</b> <span class="text-xs text-gray-500">1 {{ item.unidad_compra }} = {{ numeroS10(item.equivale, 4) }} {{ insumo.unidad }}</span></template>
              </el-autocomplete></td>
              <td><el-input v-model="f.unidad_compra" size="small" maxlength="20" placeholder="BALDE" data-f="unidad_compra" /></td>
              <td><el-input v-model="f.equivale" size="small" inputmode="decimal" :placeholder="sinEquivalencia(f) ? 'Automática' : 'Opcional'" data-f="equivale" @change="siVacia(f)" /></td>
              <td><el-input v-model="f.cantidad" size="small" inputmode="decimal" data-f="cantidad"><template #append><el-button title="Calcular cuántas faltan para cubrir lo que necesita la partida" aria-label="Calcular cantidad" data-f="calcular" @click="proponer(f)">Calc.</el-button></template></el-input></td>
              <td><el-input v-model="f.precio" size="small" inputmode="decimal" data-f="precio" /></td>
              <td class="text-right" data-f="parcial">{{ parcial(f) ? numeroS10(parcial(f)) : '' }}</td>
              <td class="text-center"><el-button size="small" type="danger" text :icon="Delete" aria-label="Quitar fila" data-f="quitar" @click="filas = filas.filter((x) => x !== f)" /></td>
            </tr>
            <tr v-if="!filas.length"><td colspan="7" class="text-center text-gray-500">Sin datos de compra: el insumo se pedirá como está en el APU.</td></tr>
          </tbody>
          <tfoot v-if="filas.length">
            <tr class="font-semibold"><td colspan="3" class="text-right">Total que cubre y cuesta</td><td data-cubre>{{ numeroS10(cubre, 4) }} {{ insumo.unidad }}</td><td /><td class="text-right" data-costo>{{ costo ? numeroS10(costo) : '' }}</td><td /></tr>
          </tfoot>
        </table>
      </div>
      <el-button class="mt-2" type="success" size="small" :icon="Plus" data-boton="agregar-compra" @click="filas.push(nueva())">Agregar manual</el-button>
      <p class="mt-2 text-xs text-gray-500">A mano basta con descripción, unidad y cantidad. Sin equivalencia, se entiende que esa cantidad cubre lo que falta de la partida. El precio es solo referencia: el APU y el presupuesto no cambian.</p>

      <div v-if="filas.length" class="space-y-2 mt-3">
        <el-alert v-if="cubre && falta > 0.00005" type="warning" show-icon :closable="false" :title="`No alcanza: faltan ${numeroS10(falta, 4)} ${insumo.unidad} de los ${numeroS10(insumo.necesita, 4)} que necesita la partida. Puedes guardarlo igual.`" data-aviso="falta" />
        <el-alert v-if="pasa > 0.005" type="warning" show-icon :closable="false" :title="`Cuesta ${simbolo} ${numeroS10(pasa)} más que lo presupuestado en el APU. Puedes guardarlo igual.`" data-aviso="pasa" />
      </div>
      <el-alert v-if="error" :title="error" type="error" show-icon :closable="false" class="mt-3" data-error-complemento />
    </div>
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="success" :icon="Check" :loading="guardando" data-boton="guardar-complemento" @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
.compra td,
.compra th {
  border: 1px solid rgb(209 213 219);
  padding: 4px 6px;
}
:global(.dark) .compra td,
:global(.dark) .compra th {
  border-color: rgb(55 65 81);
}
.compra th {
  background: #ffc000;
  color: #3a2c00;
  font-weight: 600;
}
.compra :deep(.el-input-group__append) {
  padding: 0 10px;
}
</style>
