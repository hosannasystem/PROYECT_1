<script setup>
import { computed } from 'vue'
import { numeroS10, simboloMoneda, TIPOS_RECURSO } from '@/utils/presupuesto'
import { useFiltrosColumna } from '@/composables/useFiltrosColumna'
import FiltroColumna from '@/components/presupuesto/FiltroColumna.vue'

/** Cada insumo una sola vez, sumando las partidas que valorizan. Al abrir una fila se ve en qué partidas va. */
const props = defineProps({ filas: { type: Array, required: true }, partidas: { type: Object, required: true }, moneda: { type: String, default: 'PEN' } })
const COLUMNAS = [
  { clave: 'tipo', titulo: 'Tipo de recurso', ancho: 135 },
  { clave: 'recurso', titulo: 'Recurso', minimo: 220, ordenar: true },
  { clave: 'unidad', titulo: 'Unidad', ancho: 95, ordenar: true },
  { clave: 'cantidad', titulo: 'Cantidad total', ancho: 125, numero: true, decimales: 4 },
  { clave: 'precio', titulo: 'Precio', ancho: 150, numero: true, decimales: 4 },
  { clave: 'parcial', titulo: 'Parcial', ancho: 125, numero: true, decimales: 2 },
  { clave: 'cuantas', titulo: 'Partidas', ancho: 100, numero: true },
  { clave: 'aviso', titulo: 'Aviso', ancho: 165 },
]
const TIPO = Object.fromEntries(TIPOS_RECURSO.map((t) => [t.valor, t.texto.replace(/^\d+\. /, '')]))
const todas = computed(() =>
  props.filas.map((x) => ({
    ...x,
    tipo: TIPO[x.tipo] || x.tipo,
    cuantas: new Set(x.partidas.map((p) => p.partida_id)).size,
    aviso: x.precios_distintos ? 'Precios distintos' : x.otras_unidades.length ? 'Otra unidad' : '',
  }))
)
const { filtros, filtradas, enPagina, pagina, porPagina, opciones, filtrar, quitarFiltros, cuantosFiltros } = useFiltrosColumna(todas, COLUMNAS)
const dinero = (v) => `${simboloMoneda(props.moneda)} ${numeroS10(v)}`
const subtotal = computed(() => filtradas.value.reduce((s, x) => s + Number(x.parcial), 0))
const conPrecios = computed(() => todas.value.filter((x) => x.precios_distintos).length)
const viendoPrecios = computed(() => filtros.value.aviso?.length === 1 && filtros.value.aviso[0] === 'Precios distintos')
</script>

<template>
  <div data-resumen-insumos>
    <el-alert v-if="conPrecios" class="!mb-3" type="warning" show-icon :closable="false" data-aviso-precios>
      <template #title>
        {{ conPrecios === 1 ? '1 insumo tiene precios distintos' : `${conPrecios} insumos tienen precios distintos` }} entre partidas. Revisa si es correcto o si hay que corregir algún APU.
        <el-button v-if="!viendoPrecios" link type="primary" size="small" data-boton="ver-precios" @click="filtros = { aviso: ['Precios distintos'] }">Ver cuáles</el-button>
      </template>
    </el-alert>
    <div class="mb-2 flex flex-wrap items-center gap-3 text-sm text-gray-500">
      <span data-cuantos-resumen>{{ filtradas.length === todas.length ? `${todas.length} insumos` : `${filtradas.length} de ${todas.length} insumos` }}</span>
      <el-button v-if="cuantosFiltros" size="small" data-boton="quitar-filtros" @click="quitarFiltros">Quitar filtros ({{ cuantosFiltros }})</el-button>
      <span>{{ cuantosFiltros ? 'Subtotal de lo filtrado' : 'Total' }}: <b class="text-base text-indigo-600" data-subtotal-resumen>{{ dinero(subtotal) }}</b></span>
      <span class="text-xs">Abre la flecha para ver en qué partidas va. No suma las partidas que no valorizan.</span>
    </div>
    <el-table :data="enPagina" border size="small" row-key="clave" empty-text="Ningún insumo con esos filtros" data-tabla-resumen>
      <el-table-column type="expand">
        <template #default="{ row }">
          <div class="px-4 py-2">
            <el-table :data="row.partidas" border size="small" class="max-w-4xl" data-partidas-insumo>
              <el-table-column label="Partida" width="110"><template #default="{ row: p }">{{ partidas[p.partida_id]?.item }}</template></el-table-column>
              <el-table-column label="Nombre de la partida" min-width="240"><template #default="{ row: p }">{{ partidas[p.partida_id]?.descripcion }}</template></el-table-column>
              <el-table-column label="Cantidad" width="110" align="right"><template #default="{ row: p }">{{ numeroS10(p.cantidad, 4) }}</template></el-table-column>
              <el-table-column label="Precio" width="110" align="right"><template #default="{ row: p }"><span :class="{ 'font-semibold text-red-600': row.precios_distintos }">{{ row.cantidad === null ? '' : numeroS10(p.precio, 4) }}</span></template></el-table-column>
              <el-table-column label="Parcial" width="115" align="right"><template #default="{ row: p }">{{ numeroS10(p.parcial) }}</template></el-table-column>
            </el-table>
          </div>
        </template>
      </el-table-column>
      <el-table-column v-for="c in COLUMNAS" :key="c.clave" :width="c.ancho" :min-width="c.minimo" :align="c.numero ? 'right' : 'left'">
        <template #header>
          <FiltroColumna :titulo="c.titulo" :clave="`r-${c.clave}`" :numero="!!c.numero" :model-value="filtros[c.clave] || null" :opciones="() => opciones(c)" @update:model-value="(v) => filtrar(c.clave, v)" />
        </template>
        <template #default="{ row }">
          <template v-if="c.clave === 'aviso'">
            <el-tag v-if="row.precios_distintos" size="small" type="warning">Precios distintos</el-tag>
            <el-tag v-if="row.otras_unidades.length" size="small" type="info" title="Con otra unidad no se puede sumar: va en su propia fila">También en {{ row.otras_unidades.join(', ') }}</el-tag>
          </template>
          <span v-else :data-res="c.clave">
            {{ c.clave === 'cuantas' ? row.cuantas : c.numero ? numeroS10(row[c.clave], c.decimales) : row[c.clave] }}
            <span v-if="c.clave === 'precio' && row.precios_distintos" class="block text-xs text-gray-500">de {{ numeroS10(row.precio_minimo) }} a {{ numeroS10(row.precio_maximo) }}</span>
          </span>
        </template>
      </el-table-column>
    </el-table>
    <el-pagination v-if="filtradas.length > 50" v-model:current-page="pagina" v-model:page-size="porPagina" class="mt-3" :page-sizes="[50, 100, 200]" :total="filtradas.length" layout="total, sizes, prev, pager, next" background />
  </div>
</template>
