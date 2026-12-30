<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Download } from '@element-plus/icons-vue'
import { verInsumos, excelInsumos } from '@/api/presupuestos'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { numeroS10, simboloMoneda, TIPOS_RECURSO } from '@/utils/presupuesto'
import { useFiltrosColumna } from '@/composables/useFiltrosColumna'
import FiltroColumna from '@/components/presupuesto/FiltroColumna.vue'
import ResumenInsumos from '@/components/presupuesto/ResumenInsumos.vue'
import ComprasInsumos from '@/components/presupuesto/ComprasInsumos.vue'

/**
 * «Insumos por partida»: los recursos de todos los APUs por el metrado de su
 * partida, con filtro en cada columna. Los totales de arriba son los de lo
 * filtrado. Las partidas que no valorizan se ven en gris y no suman.
 * Las otras listas: «Resumen», cada insumo una sola vez (ResumenInsumos.vue), y
 * «Presupuestado y comprado» (ComprasInsumos.vue).
 */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyectoId: { type: Number, required: true }, codigo: { type: String, default: '' } })
const datos = ref(null)
const cargando = ref(false)
const lista = ref('partidas') // partidas | resumen | compras

const COLUMNAS = [
  { clave: 'grupo', titulo: 'Grupo de partida', minimo: 118 },
  { clave: 'item', titulo: 'Partida', ancho: 92 },
  { clave: 'partida', titulo: 'Nombre de la partida', ordenar: true, minimo: 150 },
  { clave: 'tipo', titulo: 'Tipo de recurso', ancho: 102 },
  { clave: 'recurso', titulo: 'Recurso', ordenar: true, minimo: 135 },
  { clave: 'cantidad', titulo: 'Cantidad', ancho: 98, numero: true, decimales: 4 },
  { clave: 'unidad', titulo: 'Unidad', ordenar: true, ancho: 88 },
  { clave: 'cuadrilla', titulo: 'Cuadrillas', ancho: 104, numero: true, decimales: 4 },
  { clave: 'horas_cuadrilla', titulo: 'HH por cuadrilla', ancho: 94, numero: true, decimales: 2 },
  { clave: 'precio', titulo: 'Precio', ancho: 88, numero: true, decimales: 4 },
  { clave: 'parcial', titulo: 'Parcial', ancho: 100, numero: true, decimales: 2 },
]
const TIPO = Object.fromEntries(TIPOS_RECURSO.map((t) => [t.valor, t.texto.replace(/^\d+\. /, '')]))

async function cargar() {
  const id = props.proyectoId
  datos.value = null
  quitarFiltros()
  cargando.value = true
  try {
    const r = await verInsumos(props.quien, id)
    if (id === props.proyectoId) datos.value = r
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los insumos.')
  } finally {
    cargando.value = false
  }
}

const bajando = ref(false)
async function bajarExcel() {
  bajando.value = true
  try {
    descargarArchivo(await excelInsumos(props.quien, props.proyectoId), `insumos-${props.codigo}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el Excel de los insumos.')
  } finally {
    bajando.value = false
  }
}

const partidas = computed(() => Object.fromEntries((datos.value?.partidas || []).map((p) => [p.id, p])))
const todas = computed(() =>
  (datos.value?.insumos || []).map((x) => {
    const p = partidas.value[x.partida_id]
    return { ...x, clase: x.tipo, tipo: TIPO[x.tipo] || x.tipo, grupo: p.grupo || '', item: p.item, partida: p.descripcion, valoriza: p.valoriza }
  })
)

const { filtros, filtradas, enPagina, pagina, porPagina, opciones, filtrar, quitarFiltros, cuantosFiltros } = useFiltrosColumna(todas, COLUMNAS)
watch(() => props.proyectoId, cargar, { immediate: true })

// ───── Cuadro de arriba ─────
const cuentan = computed(() => filtradas.value.filter((x) => x.valoriza))
const sumar = (filas, campo) => filas.reduce((s, x) => s + Number(x[campo] || 0), 0)
const dinero = (v) => `${simboloMoneda(datos.value?.moneda)} ${numeroS10(v)}`
const subtotal = computed(() => sumar(cuentan.value, 'parcial'))
const porTipo = computed(() => TIPOS_RECURSO.map((t) => ({ clave: t.valor, texto: TIPO[t.valor], monto: sumar(cuentan.value.filter((x) => x.clase === t.valor), 'parcial') })))
const horas = computed(() => ({
  hh: sumar(cuentan.value.filter((x) => x.en_horas && x.clase === 'mano_obra'), 'cantidad'),
  hm: sumar(cuentan.value.filter((x) => x.en_horas && x.clase === 'equipo'), 'cantidad'),
}))
/** La partida, si todo lo filtrado es de una sola. */
const unica = computed(() => {
  const id = filtradas.value[0]?.partida_id
  return id && filtradas.value.every((x) => x.partida_id === id) ? partidas.value[id] : null
})
const datosPartida = computed(() => [
  ['Rendimiento MO', unica.value.rendimiento_mo === null ? '—' : numeroS10(unica.value.rendimiento_mo, 4)],
  ['Rendimiento EQ', unica.value.rendimiento_eq === null ? '—' : numeroS10(unica.value.rendimiento_eq, 4)],
  ['Unidad del rendimiento', unica.value.rendimiento_unidad || '—'],
  ['Meta que cumplir', `${numeroS10(unica.value.metrado, 4)} ${unica.value.unidad || ''}`],
])
const hayGrises = computed(() => filtradas.value.some((x) => !x.valoriza))
const redondeo = computed(() => {
  if (cuantosFiltros.value || !datos.value) return 0
  return Math.abs(Number(datos.value.total) - Number(datos.value.sin_apu.monto) - subtotal.value)
})
</script>

<template>
  <div v-loading="cargando" class="min-h-40" data-insumos>
    <template v-if="datos">
      <el-alert v-if="datos.sin_apu.cuantas" class="!mb-3" type="warning" show-icon :closable="false" data-sin-apu
        :title="`${datos.sin_apu.cuantas === 1 ? '1 partida todavía no tiene APU' : `${datos.sin_apu.cuantas} partidas todavía no tienen APU`}: sus insumos no salen aquí (${dinero(datos.sin_apu.monto)}).`" />

      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <el-radio-group v-model="lista" size="small" data-lista-insumos>
          <el-radio-button value="partidas">Por partida</el-radio-button>
          <el-radio-button value="resumen">Resumen: cada insumo una vez</el-radio-button>
          <el-radio-button value="compras">Presupuestado y comprado</el-radio-button>
        </el-radio-group>
        <el-button size="small" :icon="Download" :loading="bajando" data-boton="excel-insumos" @click="bajarExcel">Descargar insumos en Excel</el-button>
      </div>
      <ResumenInsumos v-if="lista === 'resumen'" :filas="datos.resumen" :partidas="partidas" :moneda="datos.moneda" />
      <ComprasInsumos v-else-if="lista === 'compras'" :quien="quien" :proyecto-id="proyectoId" />
      <template v-else>
        <div class="mb-3 grid gap-3 lg:grid-cols-3">
          <section class="rounded-xl bg-white p-3 text-sm shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70" data-datos-partida>
            <h3 class="mb-1 font-semibold">{{ unica ? `Partida ${unica.item}` : 'Datos de la partida' }}</h3>
            <template v-if="unica">
              <p class="mb-1 text-gray-600 dark:text-gray-300">{{ unica.descripcion }}</p>
              <div v-for="[t, v] in datosPartida" :key="t" class="flex justify-between gap-3"><span class="text-gray-500">{{ t }}</span><b>{{ v }}</b></div>
            </template>
            <p v-else class="text-gray-500">Filtra una sola partida para ver su rendimiento y su meta.</p>
          </section>
          <section class="rounded-xl bg-white p-3 text-sm shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
            <h3 class="mb-1 font-semibold">Por tipo de recurso</h3>
            <div v-for="t in porTipo" :key="t.clave" class="flex justify-between gap-3"><span class="text-gray-500">{{ t.texto }}</span><b :data-total-tipo="t.clave">{{ dinero(t.monto) }}</b></div>
          </section>
          <section class="rounded-xl bg-white p-3 text-sm shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
            <h3 class="mb-1 font-semibold">{{ cuantosFiltros ? 'Subtotal de lo filtrado' : 'Total de insumos' }}</h3>
            <div class="text-xl font-semibold text-indigo-600" data-subtotal-insumos>{{ dinero(subtotal) }}</div>
            <div class="mt-1 flex justify-between gap-3"><span class="text-gray-500">Horas hombre (HH)</span><b data-total-hh>{{ numeroS10(horas.hh) }}</b></div>
            <div class="flex justify-between gap-3"><span class="text-gray-500">Horas máquina (HM)</span><b data-total-hm>{{ numeroS10(horas.hm) }}</b></div>
            <p v-if="redondeo >= 0.005" class="mt-1 text-xs text-gray-500" data-redondeo>Difiere en {{ dinero(redondeo) }} del presupuesto por el redondeo de cada partida.</p>
          </section>
        </div>

        <div class="mb-2 flex flex-wrap items-center gap-3 text-sm text-gray-500">
          <span data-cuantos-insumos>{{ filtradas.length === todas.length ? `${todas.length} filas` : `${filtradas.length} de ${todas.length} filas` }}</span>
          <el-button v-if="cuantosFiltros" size="small" data-boton="quitar-filtros" @click="quitarFiltros">Quitar filtros ({{ cuantosFiltros }})</el-button>
          <span class="text-xs">Se calcula desde los APUs: cambia sola al modificar un APU o un metrado. En herramientas (%MO), el precio es la mano de obra de la partida.<template v-if="hayGrises"> En gris, las partidas que no valorizan: no suman.</template></span>
        </div>
        <el-table :data="enPagina" border size="small" row-key="id" :row-class-name="({ row }) => (row.valoriza ? '' : 'fila-sin-valorizar')" empty-text="Ningún insumo con esos filtros" data-tabla-insumos>
          <el-table-column v-for="c in COLUMNAS" :key="c.clave" :width="c.ancho" :min-width="c.minimo" :align="c.numero ? 'right' : 'left'">
            <template #header>
              <FiltroColumna :titulo="c.titulo" :clave="c.clave" :numero="!!c.numero" :model-value="filtros[c.clave] || null" :opciones="() => opciones(c)" @update:model-value="(v) => filtrar(c.clave, v)" />
            </template>
            <template #default="{ row }"><span :data-col="c.clave">{{ c.numero ? numeroS10(row[c.clave], c.decimales) : row[c.clave] }}</span></template>
          </el-table-column>
        </el-table>
        <el-pagination v-if="filtradas.length > 50" v-model:current-page="pagina" v-model:page-size="porPagina" class="mt-3" :page-sizes="[50, 100, 200]" :total="filtradas.length" layout="total, sizes, prev, pager, next" background />
      </template>
    </template>
  </div>
</template>

<style scoped>
:deep(.fila-sin-valorizar td) {
  color: #9ca3af;
  font-style: italic;
}
</style>
