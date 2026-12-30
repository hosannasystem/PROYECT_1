<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Download, Printer } from '@element-plus/icons-vue'
import FechasReporte from './FechasReporte.vue'
import ColumnasTiempo from './ColumnasTiempo.vue'
import ContraPresupuesto from './ContraPresupuesto.vue'
import { verReporteGastos, descargarReporteGastos } from '@/api/reportesObra'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { mesTexto } from '@/utils/horasObra'
import { nombreQuincena } from '@/utils/planilla'
import { descargarArchivo } from '@/utils/descargarArchivo'

/** Reporte de gastos entre dos fechas: las cuentas de «Control del gasto», con la fecha de cada gasto. */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyecto: { type: Object, required: true } })
const datos = ref(null)
const cargando = ref(false)
const bajando = ref('')
const todas = ref(false)
const PRIMERAS = 10

let pedido = 0
async function cargar(fechas = {}) {
  const n = ++pedido
  cargando.value = true
  try {
    const r = await verReporteGastos(props.quien, props.proyecto.id, fechas)
    if (n === pedido) datos.value = r
  } catch (e) {
    if (n === pedido) ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el reporte.')
  } finally {
    if (n === pedido) cargando.value = false
  }
}
watch(() => props.proyecto.id, () => { datos.value = null; todas.value = false; cargar() }, { immediate: true })

async function bajar(formato) {
  bajando.value = formato
  const { desde, hasta } = datos.value
  try {
    descargarArchivo(await descargarReporteGastos(props.quien, props.proyecto.id, formato, { desde, hasta }), `reporte-gastos-${props.proyecto.codigo}-${desde}-al-${hasta}.${formato === 'pdf' ? 'pdf' : 'xlsx'}`)
  } catch {
    ElMessage.error('No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = ''
  }
}

const dinero = (v) => `${simboloMoneda(datos.value.moneda)} ${numeroS10(v)}`
const rojo = (v) => ({ 'text-red-600 dark:text-red-400': Number(v) < 0 })
const tarjetas = computed(() => {
  const t = datos.value.total
  return [
    { clave: 'presupuesto', texto: 'Presupuesto (costo directo y gastos generales)', valor: t.presupuesto },
    { clave: 'periodo', texto: 'Gastado en estas fechas', valor: t.periodo },
    { clave: 'acumulado', texto: `Gastado hasta el ${fechaCorta(datos.value.hasta)}`, valor: t.acumulado },
    { clave: 'tramite', texto: 'En trámite (por aprobar o recibido sin orden)', valor: t.tramite },
    { clave: 'saldo', texto: 'Saldo', valor: t.saldo },
  ]
})
const cuando = (k) => (k.length === 10 ? fechaCorta(k) : mesTexto(k))
const columnas = computed(() => datos.value.tiempo.map((x) => ({
  clave: x.clave, monto: x.monto, etiqueta: cuando(x.clave), corta: x.clave.length === 10 ? fechaCorta(x.clave, false) : `${x.clave.slice(5)}/${x.clave.slice(2, 4)}`,
  detalle: [...datos.value.grupos.filter((g) => x.grupos[g.clave]).map((g) => `${g.texto}: ${dinero(x.grupos[g.clave])}`), `Acumulado: ${dinero(x.acumulado)}`],
})))
const avisos = computed(() => {
  const a = datos.value.avisos
  return [
    a.sin_cambio && `Falta el tipo de cambio de ${a.sin_cambio} ${a.sin_cambio === 1 ? 'compra' : 'compras'} en otra moneda: no se ${a.sin_cambio === 1 ? 'suma' : 'suman'}.`,
    a.sin_planilla.length && `Mano de obra estimada con el precio del APU, porque falta la planilla: ${a.sin_planilla.map(nombreQuincena).join('; ')}.`,
    a.sin_enlazar && 'Hay horas de cargos o equipos que todavía no van a ningún recurso del APU: no se suman. El administrador corporativo lo arregla en «Control del gasto», pestaña «Horas».',
    a.personal_en_total && 'El pago del personal de las planillas mensuales está en el total de gastos generales y no en sus líneas.',
  ].filter(Boolean)
})
const pasadas = computed(() => [...datos.value.partidas, ...datos.value.gastos].filter((p) => p.pasada))
const listas = computed(() => [
  { clave: 'partidas', titulo: 'Partidas que más gastaron', filas: datos.value.partidas },
  { clave: 'gastos', titulo: 'Gastos generales', filas: datos.value.gastos },
].filter((l) => l.filas.length))
</script>

<template>
  <div v-loading="cargando" class="min-h-40">
    <template v-if="datos">
      <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <FechasReporte :desde="datos.desde" :hasta="datos.hasta" @cambio="cargar" />
        <div>
          <el-button :icon="Download" :loading="bajando === 'excel'" data-bajar="excel" @click="bajar('excel')">Excel</el-button>
          <el-button :icon="Printer" :loading="bajando === 'pdf'" data-bajar="pdf" @click="bajar('pdf')">PDF</el-button>
        </div>
      </div>
      <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div v-for="t in tarjetas" :key="t.clave" class="tarjeta">
          <div class="text-xs text-gray-500">{{ t.texto }}</div>
          <div class="text-lg font-semibold" :class="rojo(t.valor)" :data-cifra="t.clave">{{ dinero(t.valor) }}</div>
        </div>
      </div>
      <el-alert v-if="avisos.length" class="!mb-4" type="info" show-icon :closable="false" data-avisos-reporte><template #title><div v-for="a in avisos" :key="a">{{ a }}</div></template></el-alert>
      <el-alert v-if="pasadas.length" class="!mb-4" type="warning" show-icon :closable="false" data-pasadas
        :title="`${pasadas.length === 1 ? 'Se pasó de su presupuesto' : `Se pasaron de su presupuesto ${pasadas.length}`}: ${pasadas.slice(0, 6).map((p) => `${p.item} ${p.descripcion}`).join('; ')}${pasadas.length > 6 ? '…' : ''}`" />

      <div class="mb-4 grid gap-4 xl:grid-cols-2">
        <section class="tarjeta">
          <h3>Gasto por {{ datos.por === 'dia' ? 'día' : 'mes' }}</h3>
          <p class="-mt-1 mb-1 text-xs text-gray-500">Las compras van en la fecha de su orden. Las planillas se reparten por igual entre los días de su quincena o mes.</p>
          <ColumnasTiempo :filas="columnas" :dinero="dinero" :descripcion="`Gasto por ${datos.por === 'dia' ? 'día' : 'mes'} del ${fechaCorta(datos.desde)} al ${fechaCorta(datos.hasta)}: ${dinero(datos.total.periodo)} en total. Las cifras están en el cuadro de abajo.`" />
          <el-table :data="datos.tiempo" border size="small" max-height="240" class="mt-3" data-tabla-tiempo>
            <el-table-column :label="datos.por === 'dia' ? 'Día' : 'Mes'"><template #default="{ row }">{{ cuando(row.clave) }}</template></el-table-column>
            <el-table-column label="Gastado" align="right"><template #default="{ row }">{{ numeroS10(row.monto) }}</template></el-table-column>
            <el-table-column label="Acumulado" align="right"><template #default="{ row }">{{ numeroS10(row.acumulado) }}</template></el-table-column>
          </el-table>
        </section>
        <section class="tarjeta">
          <h3>Presupuesto contra gastado</h3>
          <ContraPresupuesto :grupos="datos.grupos" :dinero="dinero" />
          <el-table :data="datos.grupos" border size="small" class="mt-3" data-tabla-grupos>
            <el-table-column label="Grupo" prop="texto" min-width="112" />
            <el-table-column label="Presupuesto" min-width="88" align="right"><template #default="{ row }">{{ numeroS10(row.presupuesto) }}</template></el-table-column>
            <el-table-column label="En estas fechas" min-width="80" align="right"><template #default="{ row }">{{ numeroS10(row.periodo) }}</template></el-table-column>
            <el-table-column label="Acumulado" min-width="82" align="right"><template #default="{ row }">{{ numeroS10(row.acumulado) }}</template></el-table-column>
            <el-table-column label="En trámite" min-width="74" align="right"><template #default="{ row }">{{ numeroS10(row.tramite) }}</template></el-table-column>
            <el-table-column label="Saldo" min-width="88" align="right"><template #default="{ row }"><b :class="rojo(row.saldo)">{{ numeroS10(row.saldo) }}</b></template></el-table-column>
          </el-table>
        </section>
      </div>

      <section v-for="l in listas" :key="l.clave" class="tarjeta mb-4">
        <h3>{{ l.titulo }}</h3>
        <el-table :data="todas ? l.filas : l.filas.slice(0, PRIMERAS)" border size="small" :data-tabla-lista="l.clave">
          <el-table-column label="Ítem" prop="item" width="110" />
          <el-table-column label="Descripción" min-width="260"><template #default="{ row }">{{ row.descripcion }} <el-tag v-if="row.pasada" type="danger" size="small">Pasado</el-tag></template></el-table-column>
          <el-table-column label="Presupuesto" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.presupuesto) }}</template></el-table-column>
          <el-table-column label="En estas fechas" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.periodo) }}</template></el-table-column>
          <el-table-column label="Acumulado" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.acumulado) }}</template></el-table-column>
          <el-table-column label="En trámite" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.tramite) }}</template></el-table-column>
          <el-table-column label="Saldo" width="120" align="right"><template #default="{ row }"><b :class="rojo(row.saldo)">{{ numeroS10(row.saldo) }}</b></template></el-table-column>
          <el-table-column label="% gastado" width="95" align="right"><template #default="{ row }">{{ row.avance === null ? '—' : `${numeroS10(row.avance)} %` }}</template></el-table-column>
        </el-table>
        <el-button v-if="l.filas.length > PRIMERAS" link type="primary" class="mt-2" @click="todas = !todas">{{ todas ? `Ver solo las ${PRIMERAS} primeras` : `Ver las ${l.filas.length}` }}</el-button>
      </section>

      <div class="grid gap-4 xl:grid-cols-2">
        <section class="tarjeta">
          <h3>Compras por proveedor en estas fechas</h3>
          <el-table :data="datos.proveedores" border size="small" max-height="360" empty-text="No hay compras en estas fechas" data-tabla-proveedores>
            <el-table-column label="Proveedor" prop="proveedor" min-width="180" />
            <el-table-column label="Órdenes" prop="ordenes" width="80" align="right" />
            <el-table-column label="Gastado" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.gastado) }}</template></el-table-column>
            <el-table-column label="En trámite" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.tramite) }}</template></el-table-column>
          </el-table>
        </section>
        <section class="tarjeta">
          <h3>Compras fuera de presupuesto en estas fechas</h3>
          <el-table :data="datos.fuera" border size="small" empty-text="No hay compras fuera de presupuesto en estas fechas" data-tabla-fuera>
            <el-table-column label="De dónde sale" prop="texto" min-width="180" />
            <el-table-column label="Compras" prop="compras" width="80" align="right" />
            <el-table-column label="Gastado" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.gastado) }}</template></el-table-column>
            <el-table-column label="En trámite" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.tramite) }}</template></el-table-column>
          </el-table>
        </section>
      </div>
    </template>
  </div>
</template>

<style scoped>
@reference 'tailwindcss';
.tarjeta { @apply min-w-0 rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70; }
html.dark .tarjeta { @apply bg-gray-900 ring-gray-800/70; }
h3 { @apply mb-2 font-semibold; }
</style>
