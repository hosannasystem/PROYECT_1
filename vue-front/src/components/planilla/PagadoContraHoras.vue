<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { horasPlanilla } from '@/api/planillas'
import { numeroS10 } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { nombreQuincena, textoCategoria } from '@/utils/planilla'
import { coincideTexto } from '@/utils/texto'

/** «Pagado contra horas»: por cargo, lo pagado contra las horas del tareo y de los reportes diarios aprobados. */
const props = defineProps({
  quien: { type: String, required: true },
  proyectoId: { type: Number, required: true },
  periodo: { type: String, required: true }, // «2026-12» | todo
})
const quincena = ref(0) // 0: todo el mes
const datos = ref(null)
const cargando = ref(false)
const buscar = ref('')
const soloAvisos = ref(false)

const AVISOS = {
  sin_registrar: ['danger', 'Pagado, no está en «Trabajadores de obra»'],
  sin_tareo: ['danger', 'Pagado sin horas en el tareo'],
  solo_permisos: ['warning', 'Pagado solo con días libres o permisos'],
  sin_pago: ['danger', 'Trabajó y no está en la planilla'],
}
const PARTES = [
  ['al_apu', 'Horas en partidas, al precio del APU', 'Las horas de los reportes diarios aprobados por el precio por hora del APU'],
  ['por_sin_partida', 'Horas sin partida', 'Horas del tareo que no están en ningún reporte diario aprobado, a su costo real'],
  ['por_precio', 'La hora costó más (o menos)', 'Horas en partidas por la diferencia entre el costo real y el precio del APU'],
  ['sin_horas', 'Pagado sin horas trabajadas', 'Lo pagado a personas que no tienen horas trabajadas en el tareo'],
  ['sin_pago', 'Trabajaron y no están en la planilla', 'Resta: sus horas están en el tareo, pero su pago no'],
]
const partes = computed(() => PARTES.filter(([c]) => c === 'al_apu' || datos.value?.cargos.some((x) => Number(x[c]))))
const horas = (h) => numeroS10(h)
const dias = (l) => l.map((f) => fechaCorta(f, false)).join(', ')
const conAviso = computed(() => datos.value?.personas.filter((p) => p.avisos.length).length || 0)
const personas = computed(() => (datos.value?.personas || []).filter((p) => (!soloAvisos.value || p.avisos.length) && (!buscar.value.trim() || coincideTexto(`${p.dni || ''} ${p.nombre} ${textoCategoria(p.cargo)}`, buscar.value))))
const diferencia = (x) => (x.costo_hora === null || x.precio_apu === null ? null : (Math.round(x.costo_hora * 100) - Math.round(x.precio_apu * 100)) / 100)
const signo = (n) => `${n > 0 ? '+' : ''}${numeroS10(n)}`
const pie = ({ columns }) => columns.map((c, i) => (i === 0 ? 'Total' : c.columnKey === 'personas' ? datos.value.total.personas : c.columnKey ? numeroS10(datos.value.total[c.columnKey]) : ''))

let pedido = 0
async function cargar() {
  const este = ++pedido
  cargando.value = true
  try {
    const r = await horasPlanilla(props.quien, props.proyectoId, props.periodo === 'todo' ? {} : { mes: props.periodo, quincena: quincena.value || undefined })
    if (este === pedido) datos.value = r
  } catch (e) {
    if (este === pedido) ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las horas.')
  } finally {
    if (este === pedido) cargando.value = false
  }
}
watch(() => props.periodo, () => (quincena.value = 0))
watch(() => [props.proyectoId, props.periodo, quincena.value], cargar, { immediate: true, flush: 'post' })
</script>

<template>
  <div v-loading="cargando" class="min-h-40" data-pagado-horas>
    <el-radio-group v-if="periodo !== 'todo'" v-model="quincena" class="mb-3" size="small" data-quincena>
      <el-radio-button :value="0">Todo el mes</el-radio-button>
      <el-radio-button :value="1">1.ª quincena</el-radio-button>
      <el-radio-button :value="2">2.ª quincena</el-radio-button>
    </el-radio-group>
    <template v-if="datos">
      <el-alert v-if="datos.avisos.sin_planilla.length" class="!mb-3" type="info" show-icon :closable="false" title="Quincenas con horas y sin planilla subida: no entran en este cuadro." data-aviso="sin-planilla">
        <ul class="list-disc pl-4"><li v-for="q in datos.avisos.sin_planilla" :key="q.desde">{{ nombreQuincena(q.desde) }}: {{ horas(q.tareo) }} h en el tareo, {{ horas(q.reporte) }} h en reportes diarios.</li></ul>
      </el-alert>
      <el-empty v-if="!datos.cargos.length" description="No hay planilla subida en este periodo" data-sin-periodo />
      <template v-else>
        <el-alert v-if="datos.avisos.tareo_abierto || datos.avisos.reportes_sin_aprobar.length || datos.avisos.dias_sin_reporte.length" class="!mb-3" type="warning" show-icon :closable="false" title="Los números todavía pueden cambiar:" data-aviso="faltan">
          <ul class="list-disc pl-4">
            <li v-if="datos.avisos.tareo_abierto">El tareo del mes no está cerrado.</li>
            <li v-if="datos.avisos.reportes_sin_aprobar.length">Reportes diarios sin aprobar (sus horas no se cuentan): {{ dias(datos.avisos.reportes_sin_aprobar) }}.</li>
            <li v-if="datos.avisos.dias_sin_reporte.length">Días con gente en el tareo y sin reporte diario aprobado: {{ dias(datos.avisos.dias_sin_reporte) }}.</li>
          </ul>
        </el-alert>

        <h3 class="mb-2 font-semibold">Por cargo</h3>
        <el-table :data="datos.cargos" row-key="cargo" border size="small" show-summary :summary-method="pie" data-horas-cargo>
          <el-table-column label="Cargo" min-width="110"><template #default="{ row }">{{ textoCategoria(row.cargo) }}</template></el-table-column>
          <el-table-column label="Personas" prop="personas" column-key="personas" width="85" align="right" />
          <el-table-column label="Pagado S/" column-key="pagado" min-width="110" align="right"><template #default="{ row }"><b>{{ numeroS10(row.pagado) }}</b></template></el-table-column>
          <el-table-column label="Horas del tareo" column-key="horas_tareo" min-width="105" align="right"><template #default="{ row }">{{ horas(row.horas_tareo) }}<div v-if="Number(row.otras)" class="text-xs text-gray-500">y {{ horas(row.otras) }} de permisos</div></template></el-table-column>
          <el-table-column label="Horas del reporte" column-key="horas_reporte" min-width="110" align="right"><template #default="{ row }">{{ horas(row.horas_reporte) }}</template></el-table-column>
          <el-table-column label="Horas sin partida" column-key="sin_partida" min-width="115" align="right">
            <template #default="{ row }"><span :class="Number(row.sin_partida) < 0 && 'text-red-600 dark:text-red-400'">{{ horas(row.sin_partida) }}</span><div v-if="Number(row.sin_partida) < 0" class="text-xs text-red-600 dark:text-red-400" data-falta-tareo>Falta tareo</div></template>
          </el-table-column>
          <el-table-column label="Costo real por hora" min-width="115" align="right"><template #default="{ row }"><b v-if="row.costo_hora !== null">{{ numeroS10(row.costo_hora) }}</b><span v-else class="text-gray-500">Sin horas</span></template></el-table-column>
          <el-table-column label="Precio APU por hora" min-width="115" align="right"><template #default="{ row }">{{ row.precio_apu === null ? 'Sin precio' : numeroS10(row.precio_apu) }}</template></el-table-column>
          <el-table-column label="Diferencia por hora" min-width="115" align="right"><template #default="{ row }"><span v-if="diferencia(row) !== null" :class="diferencia(row) > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'">{{ signo(diferencia(row)) }}</span></template></el-table-column>
        </el-table>

        <h3 class="mb-1 mt-5 font-semibold">En qué se fue lo pagado</h3>
        <p class="mb-2 text-xs text-gray-500">Las columnas suman lo pagado. Montos en soles; pasa el cursor sobre un título para ver qué es.</p>
        <el-table :data="datos.cargos" row-key="cargo" border size="small" show-summary :summary-method="pie" data-explicacion>
          <el-table-column label="Cargo" min-width="110"><template #default="{ row }">{{ textoCategoria(row.cargo) }}</template></el-table-column>
          <el-table-column v-for="[c, t, ayuda] in partes" :key="c" :column-key="c" min-width="140" align="right">
            <template #header><el-tooltip :content="ayuda" placement="top"><span>{{ t }}</span></el-tooltip></template>
            <template #default="{ row }">{{ numeroS10(row[c]) }}</template>
          </el-table-column>
          <el-table-column label="Pagado" column-key="pagado" min-width="120" align="right"><template #default="{ row }"><b>{{ numeroS10(row.pagado) }}</b></template></el-table-column>
        </el-table>

        <div class="mb-2 mt-5 flex flex-wrap items-center gap-3">
          <h3 class="font-semibold">Por persona</h3>
          <el-input v-model="buscar" clearable placeholder="Buscar DNI, nombre o cargo" class="!w-64" data-buscar-horas />
          <el-switch v-if="conAviso" v-model="soloAvisos" :active-text="`Ver solo las ${conAviso} con aviso`" data-solo-avisos />
        </div>
        <el-table :data="personas" :row-key="(p) => `${p.dni}${p.nombre}${p.cargo}`" border size="small" max-height="60vh" empty-text="Nadie coincide" data-horas-persona>
          <el-table-column label="DNI" width="100"><template #default="{ row }">{{ row.dni }}</template></el-table-column>
          <el-table-column label="Apellidos y nombres" min-width="260">
            <template #default="{ row }">{{ row.nombre }}<div v-if="row.avisos.length"><el-tag v-for="a in row.avisos" :key="a" size="small" :type="AVISOS[a][0]" class="mr-1" :data-aviso-persona="a">{{ AVISOS[a][1] }}</el-tag></div></template>
          </el-table-column>
          <el-table-column label="Cargo" width="110"><template #default="{ row }">{{ textoCategoria(row.cargo) }}</template></el-table-column>
          <el-table-column label="Pagado S/" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.pagado) }}</template></el-table-column>
          <el-table-column label="Horas trabajadas" width="130" align="right"><template #default="{ row }">{{ horas(row.horas) }}</template></el-table-column>
          <el-table-column label="Libres y permisos" width="130" align="right"><template #default="{ row }">{{ Number(row.otras) ? horas(row.otras) : '' }}</template></el-table-column>
          <el-table-column label="Costo por hora" width="120" align="right"><template #default="{ row }">{{ row.costo_hora === null ? '' : numeroS10(row.costo_hora) }}</template></el-table-column>
        </el-table>
      </template>
    </template>
  </div>
</template>
