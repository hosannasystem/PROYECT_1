<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { verComprasInsumos } from '@/api/presupuestos'
import { numeroS10 } from '@/utils/presupuesto'
import { useFiltrosColumna } from '@/composables/useFiltrosColumna'
import FiltroColumna from '@/components/presupuesto/FiltroColumna.vue'

/** Cada material del presupuesto: lo presupuestado contra lo pedido y lo comprado, y cuánto falta. Solo cantidades, en la unidad del APU. */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyectoId: { type: Number, required: true } })
const ESTADOS = [
  { valor: 'pasa', texto: 'Pasa lo presupuestado', tipo: 'danger' },
  { valor: 'sin_pedir', texto: 'Sin pedir', tipo: 'info' },
  { valor: 'falta_pedir', texto: 'Falta pedir', tipo: 'warning' },
  { valor: 'falta_comprar', texto: 'Falta comprar', tipo: 'primary' },
  { valor: 'completo', texto: 'Completo', tipo: 'success' },
]
const ESTADO = Object.fromEntries(ESTADOS.map((e) => [e.valor, e]))
const COLUMNAS = [
  { clave: 'insumo', titulo: 'Material', minimo: 220, ordenar: true },
  { clave: 'unidad', titulo: 'Unidad', ancho: 95, ordenar: true },
  { clave: 'previsto', titulo: 'Cantidad presupuestada', ancho: 135, numero: true },
  { clave: 'pedido', titulo: 'Cantidad pedida', ancho: 110, numero: true },
  { clave: 'comprado', titulo: 'Comprado', ancho: 120, numero: true },
  { clave: 'falta_pedir', titulo: 'Falta pedir', ancho: 120, numero: true },
  { clave: 'falta_comprar', titulo: 'Pedido sin comprar', ancho: 130, numero: true },
  { clave: 'estado_texto', titulo: 'Estado', ancho: 160 },
]
const datos = ref(null)
const cargando = ref(false)
const todas = computed(() => (datos.value?.filas || []).map((x) => ({ ...x, estado_texto: ESTADO[x.estado].texto })))
const { filtros, filtradas, enPagina, pagina, porPagina, opciones, filtrar, quitarFiltros, cuantosFiltros } = useFiltrosColumna(todas, COLUMNAS)

async function cargar() {
  const id = props.proyectoId
  datos.value = null
  quitarFiltros()
  cargando.value = true
  try {
    const r = await verComprasInsumos(props.quien, id)
    if (id === props.proyectoId) datos.value = r
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar lo pedido y lo comprado.')
  } finally {
    cargando.value = false
  }
}
watch(() => props.proyectoId, cargar, { immediate: true })

const cuantos = computed(() => Object.fromEntries(ESTADOS.map((e) => [e.valor, todas.value.filter((x) => x.estado === e.valor).length])))
const elegido = (texto) => filtros.value.estado_texto?.length === 1 && filtros.value.estado_texto[0] === texto
/** Un cero en «falta» no dice nada: se deja vacío. */
const celda = (row, clave) => (clave.startsWith('falta') && Number(row[clave]) === 0 ? '' : numeroS10(row[clave], 4))
const fecha = (f) => f.split('-').reverse().join('/')
</script>

<template>
  <div v-loading="cargando" class="min-h-32" data-compras-insumos>
    <template v-if="datos">
      <div class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
        <button v-for="e in ESTADOS" :key="e.valor" type="button" class="cursor-pointer rounded-xl bg-white p-3 text-left shadow-sm ring-1 dark:bg-gray-900" :class="elegido(e.texto) ? 'ring-2 ring-indigo-600' : 'ring-gray-200/70 dark:ring-gray-800/70'" :data-estado-insumos="e.valor" @click="filtrar('estado_texto', elegido(e.texto) ? null : [e.texto])">
          <span class="block text-xs text-gray-500">{{ e.texto }}</span>
          <b class="text-lg" :class="{ 'text-red-600': e.valor === 'pasa' && cuantos[e.valor] }">{{ cuantos[e.valor] }}</b>
        </button>
      </div>
      <div class="mb-2 flex flex-wrap items-center gap-3 text-sm text-gray-500">
        <span data-cuantas-compras>{{ filtradas.length === todas.length ? `${todas.length} materiales` : `${filtradas.length} de ${todas.length} materiales` }}</span>
        <el-button v-if="cuantosFiltros" size="small" data-boton="quitar-filtros" @click="quitarFiltros">Quitar filtros ({{ cuantosFiltros }})</el-button>
        <span class="text-xs">Cantidades en la unidad del APU. Cuenta lo pedido con «Elegir por partida»; comprado es lo que ya tiene una orden aprobada o enviada al proveedor. Abre la flecha para ver las partidas y los requerimientos.</span>
      </div>
      <el-table :data="enPagina" border size="small" row-key="clave" empty-text="Ningún material con esos filtros" data-tabla-compras>
        <el-table-column type="expand">
          <template #default="{ row }">
            <div class="max-w-5xl space-y-3 px-4 py-2">
              <el-table :data="row.partidas" border size="small" data-compras-partidas>
                <el-table-column label="Partida" prop="item" width="110" />
                <el-table-column label="Nombre de la partida" prop="descripcion" min-width="220" />
                <el-table-column label="Cantidad presupuestada" width="115" align="right"><template #default="{ row: p }">{{ numeroS10(p.previsto, 4) }}</template></el-table-column>
                <el-table-column label="Cantidad pedida" width="110" align="right"><template #default="{ row: p }"><span :class="{ 'font-semibold text-red-600': p.pasa }">{{ numeroS10(p.pedido, 4) }}</span></template></el-table-column>
                <el-table-column label="Comprado" width="110" align="right"><template #default="{ row: p }">{{ numeroS10(p.comprado, 4) }}</template></el-table-column>
              </el-table>
              <el-table v-if="row.pedidos.length" :data="row.pedidos" border size="small" data-compras-pedidos>
                <el-table-column label="Requerimiento" prop="requerimiento" width="130" />
                <el-table-column label="Fecha" width="95"><template #default="{ row: p }">{{ fecha(p.fecha) }}</template></el-table-column>
                <el-table-column label="Partida" prop="item" width="100" />
                <el-table-column label="Lo que se pidió" min-width="190"><template #default="{ row: p }">{{ numeroS10(p.cantidad, 4) }} {{ p.unidad }} de {{ p.descripcion }}<div v-if="p.de" class="text-gray-500" data-parte-pedido>De un ítem de {{ numeroS10(p.de, 4) }} {{ p.unidad }} para varias partidas</div></template></el-table-column>
                <el-table-column label="Orden" min-width="180"><template #default="{ row: p }"><template v-if="p.orden">{{ p.orden.numero }} <el-tag size="small" :type="p.orden.aprobada ? 'success' : 'warning'">{{ p.orden.estado_texto }}</el-tag></template><span v-else class="text-gray-500">Todavía sin orden</span></template></el-table-column>
              </el-table>
              <p v-else class="text-gray-500">Todavía nadie lo pidió.</p>
            </div>
          </template>
        </el-table-column>
        <el-table-column v-for="c in COLUMNAS" :key="c.clave" :width="c.ancho" :min-width="c.minimo" :align="c.numero ? 'right' : 'left'">
          <template #header>
            <FiltroColumna :titulo="c.titulo" :clave="`c-${c.clave}`" :numero="!!c.numero" :model-value="filtros[c.clave] || null" :opciones="() => opciones(c)" @update:model-value="(v) => filtrar(c.clave, v)" />
          </template>
          <template #default="{ row }">
            <template v-if="c.clave === 'estado_texto'">
              <el-tag size="small" :type="ESTADO[row.estado].tipo">{{ row.estado_texto }}</el-tag>
              <div v-if="row.pasa_partida && row.estado !== 'pasa'" class="mt-1 text-xs text-red-600">Pasa en una partida</div>
            </template>
            <span v-else :data-compra="c.clave" :class="{ 'font-semibold text-red-600': c.clave === 'pedido' && row.estado === 'pasa' }">{{ c.numero ? celda(row, c.clave) : row[c.clave] }}</span>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination v-if="filtradas.length > 50" v-model:current-page="pagina" v-model:page-size="porPagina" class="mt-3" :page-sizes="[50, 100, 200]" :total="filtradas.length" layout="total, sizes, prev, pager, next" background />

      <section v-if="datos.fuera.length" class="mt-5" data-compras-fuera>
        <h3 class="mb-1 font-semibold">Pedido para una partida, pero no está en su APU</h3>
        <el-table :data="datos.fuera" border size="small" class="max-w-5xl">
          <el-table-column label="Partida" prop="item" width="100" />
          <el-table-column label="Requerimiento" prop="requerimiento" width="130" />
          <el-table-column label="Fecha" width="95"><template #default="{ row }">{{ fecha(row.fecha) }}</template></el-table-column>
          <el-table-column label="Lo que se pidió" min-width="200"><template #default="{ row }">{{ numeroS10(row.cantidad, 4) }} {{ row.unidad }} de {{ row.descripcion }}<div v-if="row.de" class="text-gray-500">De un ítem de {{ numeroS10(row.de, 4) }} {{ row.unidad }} para varias partidas</div></template></el-table-column>
          <el-table-column label="Orden" min-width="180"><template #default="{ row }">{{ row.orden ? `${row.orden.numero} · ${row.orden.estado_texto}` : 'Todavía sin orden' }}</template></el-table-column>
        </el-table>
      </section>
    </template>
  </div>
</template>
