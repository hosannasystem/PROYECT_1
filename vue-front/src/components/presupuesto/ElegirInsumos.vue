<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { partidasParaPedir, insumosParaPedir } from '@/api/misRequerimientos'
import { numeroS10, grupoDeRecurso } from '@/utils/presupuesto'
import { quedaPorPedir } from '@/utils/pedidoPartida'

/**
 * Elegir por partida (Producción y Residente; administración, en las que tiene para ella): los insumos de su APU o su
 * complemento, con lo previsto, lo ya pedido y lo que queda; y sus subcontratos,
 * equipos y herramientas, que se controlan por monto. En un requerimiento de
 * servicios (`servicio`) no salen los materiales. Solo cantidades. `enFormulario(clave, compra?)`: lo que ya está en las filas sin enviar.
 */
const props = defineProps({
  empleadoId: { type: Number, default: null },
  proyectoId: { type: Number, default: null }, // la obra que eligió administración
  enFormulario: { type: Function, required: true },
  servicio: { type: Boolean, default: false },
})
const emit = defineEmits(['agregar', 'otro'])
const visible = defineModel({ type: Boolean, default: false })
const partidas = ref([])
const partidaId = ref(null)
const datos = ref(null)
const filas = ref([])
const recursos = ref([])
const cargando = ref(false)
let cargadasDe = null

async function abrir() {
  const de = `${props.empleadoId}|${props.proyectoId}`
  if (cargadasDe === de) return partidaId.value && elegir()
  partidaId.value = datos.value = null
  filas.value = recursos.value = partidas.value = []
  cargando.value = true
  try {
    partidas.value = (await partidasParaPedir(props.empleadoId, props.proyectoId)).data.filter((p) => !p.tym) // las TYM no tienen APU
    cargadasDe = de
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las partidas.')
  } finally {
    cargando.value = false
  }
}
watch(visible, (v) => v && abrir())

/** Cada material seguido de sus detalles. */
const conDetalles = (insumos) => {
  const de = (x) => insumos.filter((d) => d.detalle && d.detalle_de === x.insumo)
  const sueltos = insumos.filter((d) => d.detalle && !insumos.some((x) => x.reemplazado && x.insumo === d.detalle_de))
  return [...insumos.filter((x) => !x.detalle).flatMap((x) => (x.reemplazado ? [x, ...de(x)] : [x])), ...sueltos]
}
const claseFila = ({ row }) => (row.insumo.reemplazado ? 'fila-reemplazada' : row.insumo.detalle ? 'fila-detalle' : '')

async function elegir() {
  const id = partidaId.value
  datos.value = null
  filas.value = recursos.value = []
  if (!id) return
  cargando.value = true
  try {
    const r = await insumosParaPedir(props.empleadoId, id, props.proyectoId)
    if (id !== partidaId.value) return
    datos.value = r
    recursos.value = r.partida.recursos.map((x) => ({ ...x, elegida: false }))
    filas.value = conDetalles(props.servicio ? [] : r.insumos).flatMap((insumo) => insumo.filas.map((f, i) => {
      // De un detalle queda lo que dice su cantidad; un material con detalles ya no se pide.
      const queda = insumo.reemplazado ? 0 : quedaPorPedir(insumo, insumo.detalle ? { ...f, cantidad: insumo.referencia } : f, props.enFormulario(insumo, f.compra_clave))
      return { insumo, f, primera: i === 0, cuantas: insumo.filas.length, elegida: false, queda, cantidad: queda > 0 ? String(queda) : '' }
    }))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los insumos.')
  } finally {
    cargando.value = false
  }
}
/** Se busca por número, nombre o grupo de partida, sin importar tildes ni mayúsculas. */
const busca = ref('')
const simple = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
const grupos = computed(() => {
  const palabras = simple(busca.value).split(/\s+/).filter(Boolean)
  const g = new Map()
  for (const p of partidas.value) {
    const texto = simple(`${p.item} ${p.descripcion} ${p.grupo || ''}`)
    if (!palabras.every((x) => texto.includes(x))) continue
    const titulo = [p.proyecto, p.grupo].filter(Boolean).join(' · ')
    g.set(titulo, [...(g.get(titulo) || []), p])
  }
  return [...g].map(([titulo, lista]) => ({ titulo, lista }))
})
const grupoElegido = computed(() => partidas.value.find((p) => p.id === partidaId.value)?.grupo)
const elegidas = computed(() => filas.value.filter((x) => x.elegida))
const recursosElegidos = computed(() => recursos.value.filter((x) => x.elegida))
const cuantas = computed(() => elegidas.value.length + recursosElegidos.value.length)
const unir = ({ row, columnIndex }) => (columnIndex >= 1 && columnIndex <= 3 ? (row.primera ? [row.cuantas, 1] : [0, 0]) : [1, 1])
const pedidoTotal = (insumo) => Number(insumo.pedido) + props.enFormulario(insumo)

function agregar() {
  emit('agregar', elegidas.value.map((x) => ({ partida: datos.value.partida, insumo: x.insumo, fila: x.f, cantidad: x.cantidad })), recursosElegidos.value.map((recurso) => ({ partida: datos.value.partida, recurso })))
  visible.value = false
}
function otro() {
  emit('otro', datos.value.partida)
  visible.value = false
}
</script>

<template>
  <el-dialog v-model="visible" title="Elegir por partida" width="min(1050px, 96vw)" top="5vh" append-to-body data-elegir-insumos>
    <el-select v-model="partidaId" filterable :filter-method="(t) => (busca = t)" no-match-text="Ninguna partida coincide" no-data-text="Ninguna partida coincide" placeholder="Busca por número, nombre o grupo de partida" class="w-full" popper-class="lista-por-grupo" data-partida @change="elegir" @visible-change="busca = ''">
      <el-option-group v-for="g in grupos" :key="g.titulo" :label="g.titulo">
        <el-option v-for="p in g.lista" :key="p.id" :value="p.id" :label="`${p.item} ${p.descripcion}`">
          <b>{{ p.item }}</b> {{ p.descripcion }} <span class="text-xs text-gray-400">{{ p.tiene_apu ? '' : '(sin APU)' }}</span>
        </el-option>
      </el-option-group>
    </el-select>

    <div v-loading="cargando" class="mt-3 min-h-24">
      <template v-if="datos">
        <p class="mb-2 text-sm text-gray-600 dark:text-gray-300"><span v-if="grupoElegido" data-grupo-partida>Grupo: <b>{{ grupoElegido }}</b>. </span>Metrado de la partida: <b>{{ numeroS10(datos.partida.metrado, 4) }} {{ datos.partida.unidad }}</b>. Las cantidades son para toda la partida.</p>
        <el-table v-if="filas.length" :data="filas" :span-method="unir" :row-class-name="claseFila" border size="small" max-height="52vh" data-tabla-insumos>
          <el-table-column width="44" align="center"><template #default="{ row }"><el-checkbox v-model="row.elegida" :disabled="row.insumo.reemplazado" :data-elegir="row.f.descripcion" /></template></el-table-column>
          <el-table-column label="Insumo del APU" min-width="170"><template #default="{ row }">
              <template v-if="row.insumo.detalle">↳ </template>{{ row.insumo.insumo }}
              <div v-if="row.insumo.reemplazado" class="text-xs" data-reemplazado>No se pide: usa su detalle</div>
              <div v-else-if="row.insumo.detalle_de" class="text-xs text-green-700 dark:text-green-400">Detalle de {{ row.insumo.detalle_de }}</div>
            </template></el-table-column>
          <el-table-column label="Cantidad presupuestada" width="120" align="right"><template #default="{ row }"><span v-if="row.insumo.detalle" class="text-gray-500" data-detalle-insumo>Detalle<template v-if="Number(row.insumo.referencia)">: {{ numeroS10(row.insumo.referencia, 4) }} {{ row.insumo.unidad }}</template></span><template v-else>{{ numeroS10(row.insumo.necesita, 4) }} {{ row.insumo.unidad }}</template></template></el-table-column>
          <el-table-column label="Cantidad ya pedida" width="120" align="right">
            <template #default="{ row }"><span :data-pedido="row.insumo.insumo" :class="{ 'text-red-600 font-semibold': !row.insumo.detalle && pedidoTotal(row.insumo) > Number(row.insumo.previsto) }">{{ numeroS10(pedidoTotal(row.insumo), 4) }} {{ row.insumo.unidad }}</span></template>
          </el-table-column>
          <el-table-column label="Se pide como" min-width="200">
            <template #default="{ row }">
              {{ row.f.descripcion }}
              <div v-if="row.f.compra_clave" class="text-xs text-gray-500">1 {{ row.f.unidad }} = {{ numeroS10(row.f.equivale, 4) }} {{ row.insumo.unidad }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Queda" width="120" align="right"><template #default="{ row }">{{ row.insumo.reemplazado || (row.insumo.detalle && !Number(row.insumo.referencia)) ? '—' : `${numeroS10(row.queda, 4)} ${row.f.unidad}` }}</template></el-table-column>
          <el-table-column label="Cantidad a pedir" width="130">
            <template #default="{ row }">
              <el-input v-model="row.cantidad" :disabled="row.insumo.reemplazado" inputmode="decimal" :placeholder="row.insumo.reemplazado ? '—' : '0'" :data-cantidad="row.f.descripcion" @input="(v) => { row.cantidad = v.replace(',', '.').replace(/[^0-9.]/g, ''); row.elegida = !!row.cantidad }" />
            </template>
          </el-table-column>
        </el-table>
        <template v-if="recursos.length">
          <h4 class="mb-1 font-semibold" :class="{ 'mt-4': filas.length }">Subcontratos, equipos y herramientas</h4>
          <p class="mb-1 text-xs text-gray-500">Marca a cuál va lo que pides. Después escribes en el requerimiento qué es y cuánto. Si un recurso tiene detalle, se pide el detalle.{{ servicio ? '' : ' Si es un servicio o un alquiler, pídelo con un requerimiento de servicios.' }}</p>
          <el-table :data="recursos" border size="small" max-height="40vh" :row-class-name="({ row }) => claseFila({ row: { insumo: row } })" data-tabla-recursos>
            <el-table-column width="44" align="center"><template #default="{ row }"><el-checkbox v-model="row.elegida" :disabled="row.reemplazado" :data-elegir-recurso="row.recurso" /></template></el-table-column>
            <el-table-column label="Grupo" width="170"><template #default="{ row }">{{ grupoDeRecurso(row.clave) }}</template></el-table-column>
            <el-table-column label="Recurso del APU" min-width="200">
              <template #default="{ row }">
                <template v-if="row.detalle_de">↳ </template>{{ row.recurso }}
                <div v-if="row.reemplazado" class="text-xs" data-recurso-reemplazado>No se pide: usa su detalle</div>
                <div v-else-if="row.detalle_de" class="text-xs text-green-700 dark:text-green-400">Detalle de {{ row.detalle_de }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Cantidad presupuestada" width="130" align="right"><template #default="{ row }">{{ row.detalle ? (row.referencia ? `${numeroS10(row.referencia, 4)} ${row.unidad}` : 'Detalle') : row.previsto === null ? 'Por monto' : `${numeroS10(row.previsto, 4)} ${row.unidad}` }}</template></el-table-column>
            <el-table-column label="Ya pedido" min-width="230">
              <template #default="{ row }">
                <div v-for="(x, i) in row.pedidos" :key="i" class="leading-4" data-recurso-pedido>{{ x.requerimiento }}: {{ numeroS10(x.cantidad, 3) }} {{ x.unidad }} · {{ x.descripcion }}</div>
                <span v-if="!row.pedidos.length" class="text-gray-400">Nada todavía</span>
              </template>
            </el-table-column>
          </el-table>
        </template>
        <el-alert v-if="!filas.length && !recursos.length" type="info" show-icon :closable="false" :title="servicio ? 'El APU de esta partida no tiene subcontratos, equipos ni herramientas.' : 'El APU de esta partida no tiene nada que pedir.'" />
        <el-button link type="primary" class="mt-2" data-boton="otro-material" @click="otro">{{ servicio ? 'Pedir otro servicio que no está en este APU' : 'Pedir otro material que no está en este APU' }}</el-button>
      </template>
      <el-empty v-else-if="!cargando" :image-size="60" :description="partidas.length ? 'Elige una partida para ver qué puedes pedir' : 'No hay partidas para pedir'" />
    </div>
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="primary" :disabled="!cuantas" data-boton="agregar-insumos" @click="agregar">Agregar al requerimiento{{ cuantas ? ` (${cuantas})` : '' }}</el-button>
    </template>
  </el-dialog>
</template>

<style>
/* La lista se dibuja fuera del componente: por eso sin «scoped». */
.lista-por-grupo .el-select-group__title {
  font-size: 13px;
  font-weight: 700;
  color: var(--el-color-primary);
  background: var(--el-fill-color-light);
}
:is([data-tabla-insumos], [data-elegir-insumos] [data-tabla-recursos]) .el-table__body tr.fila-reemplazada > td.el-table__cell {
  background: var(--el-fill-color) !important;
  color: var(--el-text-color-placeholder);
}
:is([data-tabla-insumos], [data-elegir-insumos] [data-tabla-recursos]) .el-table__body tr.fila-detalle > td.el-table__cell {
  background: rgb(22 163 74 / 0.1) !important;
}
</style>
