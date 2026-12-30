<script setup>
import { ref, computed } from 'vue'
import CabeceraReporte from './CabeceraReporte.vue'
import ColumnasTiempo from './ColumnasTiempo.vue'
import { useReporte } from '@/composables/useReporte'
import { verReporteValorizado } from '@/api/reportesObra'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { nombreQuincena } from '@/utils/planilla'

/** Reporte de lo valorizado entre dos fechas: las cuentas de «Valorización», contra lo programado y lo gastado. */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyecto: { type: Object, required: true } })
const { datos, cargando, cargar, dinero } = useReporte(props, verReporteValorizado)
const ver = ref('hechas') // hechas | faltan
const todas = ref(false)
const PRIMERAS = 10
const ESTADOS = { abierta: ['Abierta', 'info'], observada: ['Observada', 'warning'], cerrada: ['Cerrada', 'primary'], conforme: ['Conforme', 'success'] }
/** clave => [título, signo] */
const PAGO = { valorizacion: ['Valorizado', 1], reajustes: ['Reajustes', 1], directo: ['Adelanto directo', -1], materiales: ['Adelanto materiales', -1], deductivos: ['Deductivos', -1], neta: ['Neta sin IGV', 1], igv: ['IGV', 1], total: ['Total con IGV', 1], retencion: ['Retención', -1], cancelar: ['A cancelar', 1] }

const pct = (n) => (n === null || n === undefined ? '—' : `${numeroS10(n)} %`)
const rojo = (v) => ({ 'text-red-600 dark:text-red-400': Number(v) < 0 })
const vals = computed(() => datos.value.valorizaciones)
const tarjetas = computed(() => {
  const t = datos.value.total
  return [
    { clave: 'contrato', texto: 'Contrato sin IGV', valor: t.contrato },
    { clave: 'periodo', texto: 'Valorizado en estas fechas', valor: t.periodo },
    { clave: 'acumulado', texto: `Valorizado hasta el ${fechaCorta(datos.value.hasta)}`, valor: t.acumulado, nota: t.avance === null ? '' : `${pct(t.avance)} del contrato` },
    { clave: 'saldo', texto: 'Saldo por valorizar', valor: t.saldo },
    { clave: 'resultado', texto: 'Resultado: valorizado neto menos gastado', valor: t.resultado, nota: datos.value.avisos.corte ? (Number(t.resultado) < 0 ? 'La obra va perdiendo' : 'La obra va ganando') : 'Todavía sin valorizaciones' },
  ]
})
const base = (v) => ({ clave: v.id, etiqueta: `Valorización ${v.numero}: ${fechaCorta(v.desde)} al ${fechaCorta(v.hasta)}`, corta: `Val. ${v.numero}` })
const contraGasto = computed(() => vals.value.map((v) => ({ ...base(v), valores: [v.neto, v.gastado], detalle: [`Resultado: ${dinero(v.resultado)}`, `Resultado acumulado: ${dinero(v.resultado_acumulado)}`] })))
const avance = computed(() => vals.value.filter((v) => v.programado).map((v) => ({ ...base(v), valores: [v.programado.acumulado, v.ejecutado.acumulado], detalle: [`Diferencia: ${pct(v.diferencia)}`] })))
const avisos = computed(() => {
  const a = datos.value.avisos
  return [
    a.sin_cerrar.length && `Sin cerrar, todavía ${a.sin_cerrar.length === 1 ? 'puede' : 'pueden'} cambiar: ${a.sin_cerrar.map((n) => `Val. ${n}`).join(', ')}.`,
    (Number(a.gasto_espera) || Number(a.avance_espera)) && `Todavía no entra en ninguna valorización: ${dinero(a.gasto_espera)} gastados y ${dinero(a.avance_espera)} de avance a costo directo${a.corte ? `, después del ${fechaCorta(a.corte)}` : ''}.`,
    a.sin_gastos && 'La obra todavía no tiene gastos generales en su presupuesto: solo se valoriza el costo directo.',
    a.sin_planilla.length && `En lo gastado, mano de obra estimada con el precio del APU, porque falta la planilla: ${a.sin_planilla.map(nombreQuincena).join('; ')}.`,
    a.sin_cambio && `En lo gastado ${a.sin_cambio === 1 ? 'falta 1 compra' : `faltan ${a.sin_cambio} compras`} en otra moneda sin tipo de cambio.`,
  ].filter(Boolean)
})
const listas = computed(() => ({
  hechas: datos.value.partidas.filter((p) => Number(p.acumulado)),
  faltan: datos.value.partidas.filter((p) => Number(p.saldo) > 0).sort((a, b) => Number(b.saldo) - Number(a.saldo)),
}))
const partidas = computed(() => listas.value[ver.value])
const totalPago = ({ columns }) => columns.map((c, i) => (i === 0 ? 'Total' : c.columnKey in PAGO ? numeroS10(PAGO[c.columnKey][1] * Number(datos.value.pago[c.columnKey]) || 0) : ''))
</script>

<template>
  <div v-loading="cargando" class="min-h-40">
    <template v-if="datos">
      <CabeceraReporte :quien="quien" :proyecto="proyecto" cual="valorizado" :datos="datos" @cambio="cargar" />
      <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div v-for="t in tarjetas" :key="t.clave" class="tarjeta">
          <div class="text-xs text-gray-500">{{ t.texto }}</div>
          <div class="text-lg font-semibold" :class="rojo(t.valor)" :data-cifra="t.clave">{{ dinero(t.valor) }}</div>
          <div v-if="t.nota" class="text-xs text-gray-500">{{ t.nota }}</div>
        </div>
      </div>
      <el-alert v-if="avisos.length" class="!mb-4" type="info" show-icon :closable="false" data-avisos-reporte><template #title><div v-for="a in avisos" :key="a">{{ a }}</div></template></el-alert>
      <el-empty v-if="!vals.length" :description="datos.avisos.hay ? 'Ninguna valorización cierra en estas fechas' : 'Esta obra todavía no tiene valorizaciones'" :image-size="80" data-sin-valorizaciones />
      <template v-else>
        <div class="mb-4 grid gap-4 xl:grid-cols-2">
          <section class="tarjeta">
            <h3>Valorizado contra gastado</h3>
            <p class="-mt-1 mb-1 text-xs text-gray-500">Lo gastado es el de las mismas fechas de cada valorización. El neto suma los reajustes y resta los deductivos.</p>
            <ColumnasTiempo :filas="contraGasto" :dinero="dinero" :series="[{ texto: 'Valorizado neto', color: 'valorizado' }, { texto: 'Gastado', color: 'gastado' }]" descripcion="Valorizado neto y gastado de cada valorización. Las cifras están en el cuadro de abajo." data-grafico-resultado />
            <el-table :data="vals" border size="small" max-height="320" class="mt-3" data-tabla-resultado>
              <el-table-column label="Val." width="50" prop="numero" align="center" />
              <el-table-column label="Cierra" width="90"><template #default="{ row }">{{ fechaCorta(row.hasta) }}</template></el-table-column>
              <el-table-column label="Estado" width="90"><template #default="{ row }"><el-tag size="small" :type="ESTADOS[row.estado][1]">{{ ESTADOS[row.estado][0] }}</el-tag></template></el-table-column>
              <el-table-column v-for="[c, t] in [['neto', 'Neto'], ['gastado', 'Gastado'], ['resultado', 'Resultado'], ['resultado_acumulado', 'Resultado acumulado']]" :key="c" :label="t" min-width="84" align="right"><template #default="{ row }"><span :class="rojo(row[c])">{{ numeroS10(row[c]) }}</span></template></el-table-column>
            </el-table>
          </section>
          <section class="tarjeta">
            <h3>Programado contra ejecutado, acumulado</h3>
            <el-empty v-if="datos.avisos.sin_cronograma" description="Para comparar, la obra necesita un cronograma con la conformidad del residente" :image-size="60" />
            <template v-else>
              <ColumnasTiempo :filas="avance" :dinero="pct" :series="[{ texto: 'Programado', color: 'previsto' }, { texto: 'Ejecutado', color: 'valorizado' }]" descripcion="Porcentaje programado y ejecutado al cerrar cada valorización. Las cifras están en el cuadro de abajo." data-grafico-avance />
              <el-table :data="vals" border size="small" max-height="320" class="mt-3" data-tabla-avance>
                <el-table-column label="Val." width="50" prop="numero" align="center" />
                <el-table-column label="Cierra" width="90"><template #default="{ row }">{{ fechaCorta(row.hasta) }}</template></el-table-column>
                <el-table-column label="Programado" min-width="85" align="right"><template #default="{ row }">{{ pct(row.programado.acumulado) }}</template></el-table-column>
                <el-table-column label="Ejecutado" min-width="80" align="right"><template #default="{ row }">{{ pct(row.ejecutado.acumulado) }}</template></el-table-column>
                <el-table-column label="Diferencia" min-width="80" align="right"><template #default="{ row }"><b :class="rojo(row.diferencia)">{{ pct(row.diferencia) }}</b></template></el-table-column>
                <el-table-column :label="`Ejecutado ${simboloMoneda(datos.moneda)}`" min-width="90" align="right"><template #default="{ row }">{{ numeroS10(row.ejecutado.monto_acumulado) }}</template></el-table-column>
              </el-table>
            </template>
          </section>
        </div>
        <section class="tarjeta mb-4">
          <h3>De lo valorizado a lo que se cobra ({{ simboloMoneda(datos.moneda) }})</h3>
          <el-table :data="vals" border size="small" show-summary :summary-method="totalPago" data-tabla-pago>
            <el-table-column label="Val." width="60" prop="numero" align="center" />
            <el-table-column v-for="([t, signo], c) in PAGO" :key="c" :label="t" :column-key="c" min-width="100" align="right"><template #default="{ row }"><component :is="['neta', 'total', 'cancelar'].includes(c) ? 'b' : 'span'">{{ numeroS10(signo * Number(row.pago[c]) || 0) }}</component></template></el-table-column>
          </el-table>
          <p v-for="a in datos.adelantos" :key="a.clave" class="mt-2 text-sm">{{ a.clave === 'directo' ? 'Adelanto directo' : 'Adelanto de materiales' }}: recibido {{ dinero(a.recibido) }}, descontado {{ dinero(a.descontado) }}, <b>falta descontar {{ dinero(a.saldo) }}</b>.</p>
        </section>
      </template>
      <section v-if="datos.partidas.length" class="tarjeta">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
          <h3 class="!mb-0">Partidas, a costo directo</h3>
          <el-radio-group v-model="ver" size="small" data-ver-partidas>
            <el-radio-button value="hechas">Valorizadas ({{ listas.hechas.length }})</el-radio-button>
            <el-radio-button value="faltan">Lo que más falta ({{ listas.faltan.length }})</el-radio-button>
          </el-radio-group>
        </div>
        <el-table :data="todas ? partidas : partidas.slice(0, PRIMERAS)" border size="small" empty-text="Todavía no hay partidas valorizadas" data-tabla-partidas>
          <el-table-column label="Ítem" prop="item" width="110" />
          <el-table-column label="Descripción" prop="descripcion" min-width="260" />
          <el-table-column label="Presupuesto" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.presupuesto) }}</template></el-table-column>
          <el-table-column label="En estas fechas" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.periodo) }}</template></el-table-column>
          <el-table-column label="Acumulado" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.acumulado) }}</template></el-table-column>
          <el-table-column label="Falta valorizar" width="130" align="right"><template #default="{ row }">{{ numeroS10(row.saldo) }}</template></el-table-column>
          <el-table-column label="% avance" width="100" align="right"><template #default="{ row }">{{ pct(row.avance) }}</template></el-table-column>
        </el-table>
        <el-button v-if="partidas.length > PRIMERAS" link type="primary" class="mt-2" @click="todas = !todas">{{ todas ? `Ver solo las ${PRIMERAS} primeras` : `Ver las ${partidas.length}` }}</el-button>
      </section>
    </template>
  </div>
</template>

<style scoped>
@reference 'tailwindcss';
.tarjeta { @apply min-w-0 rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70; }
html.dark .tarjeta { @apply bg-gray-900 ring-gray-800/70; }
h3 { @apply mb-2 font-semibold; }
</style>
