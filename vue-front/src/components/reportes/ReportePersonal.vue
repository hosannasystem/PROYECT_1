<script setup>
import { ref, computed } from 'vue'
import CabeceraReporte from './CabeceraReporte.vue'
import ColumnasTiempo from './ColumnasTiempo.vue'
import { useReporte } from '@/composables/useReporte'
import { verReportePersonal } from '@/api/reportesObra'
import { numeroS10 } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { mesTexto } from '@/utils/horasObra'
import { nombreQuincena } from '@/utils/planilla'

/** Reporte del personal entre dos fechas: tareo, reportes diarios aprobados y planillas. */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyecto: { type: Object, required: true } })
const { datos, cargando, cargar, dinero } = useReporte(props, verReportePersonal)
const buscar = ref('')
const todas = ref(false)
const PRIMERAS = 10

const pct = (n) => (n === null ? '—' : `${n} %`)
const monto = (n) => (n === null ? '—' : numeroS10(n))
const horas = (n) => `${numeroS10(n)} h`
const personas = (n) => `${n} ${Number(n) === 1 ? 'persona' : 'personas'}`
const rojo = (v) => ({ 'font-semibold text-red-600 dark:text-red-400': Number(v) > 0 })
const cuando = (k) => (k.length === 10 ? fechaCorta(k) : mesTexto(k))
const tarjetas = computed(() => {
  const t = datos.value.total
  return [
    { clave: 'personas', texto: 'Personas que trabajaron', valor: t.personas, nota: t.en_tareo > t.personas ? `${t.en_tareo} en el tareo` : '' },
    { clave: 'promedio', texto: 'Promedio de personas por día', valor: t.promedio ?? '—', nota: t.dias ? `${t.dias} ${t.dias === 1 ? 'día' : 'días'} con gente` : '' },
    { clave: 'horas', texto: 'Horas trabajadas', valor: numeroS10(t.horas) },
    { clave: 'asistencia', texto: 'Asistencia', valor: pct(t.porcentaje), nota: `${t.faltas} ${t.faltas === 1 ? 'falta' : 'faltas'}${t.justificadas ? ` y ${t.justificadas} ${t.justificadas === 1 ? 'justificada' : 'justificadas'}` : ''}` },
    { clave: 'costo', texto: datos.value.con_mensual ? 'Costo de planillas' : 'Costo de planilla quincenal', valor: t.costo === null ? '—' : dinero(t.costo) },
  ]
})
const avisos = computed(() => {
  const a = datos.value.avisos
  const abiertos = datos.value.meses.filter((m) => m.abierto)
  const dias = (n) => `${n} ${n === 1 ? 'día' : 'días'}`
  return [
    abiertos.length && `Tareo sin cerrar, todavía puede cambiar: ${abiertos.map((m) => mesTexto(m.mes)).join(', ')}.`,
    a.sin_planilla.length && `Falta la planilla: ${a.sin_planilla.map(nombreQuincena).join('; ')}.`,
    a.sin_reporte && `Hay ${dias(a.sin_reporte)} con tareo y sin reporte diario aprobado: sus horas no están en la comparación con el APU.`,
    a.sin_tareo && `Hay ${dias(a.sin_tareo)} con reporte diario aprobado y sin tareo: su gente no está en la asistencia.`,
    !datos.value.con_mensual && 'La planilla mensual del régimen general no está incluida: la ven solo el gerente y el administrador corporativo.',
  ].filter(Boolean)
})
const porTiempo = computed(() => datos.value.tiempo.map((x) => ({
  clave: x.clave, monto: x.personas, etiqueta: cuando(x.clave), corta: x.clave.length === 10 ? fechaCorta(x.clave, false) : `${x.clave.slice(5)}/${x.clave.slice(2, 4)}`,
  detalle: [...datos.value.columnas.map((c, i) => [c, x.cargos[i]]).filter(([, n]) => n).map(([c, n]) => `${c}: ${n}`), horas(x.horas)],
})))
const contraApu = computed(() => datos.value.horas_cargos.map((x) => ({ clave: x.cargo, etiqueta: x.cargo, corta: x.cargo.length > 12 ? `${x.cargo.slice(0, 11)}…` : x.cargo, valores: [x.apu, x.reales], detalle: [`Diferencia: ${horas(x.diferencia)}`, `Usado: ${pct(x.uso)}`] })))
const planillas = computed(() => [
  { clave: 'quincenas', titulo: 'Quincena', filas: datos.value.planilla.quincenas, nombre: (x) => nombreQuincena(x.desde) },
  { clave: 'cargos', titulo: 'Cargo, en esas quincenas', filas: datos.value.planilla.cargos, nombre: (x) => x.cargo },
  { clave: 'mensual', titulo: 'Régimen general, por mes', filas: datos.value.planilla.mensual, nombre: (x) => mesTexto(x.mes) },
].filter((l) => l.filas.length))
const limpio = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase()
const gente = computed(() => datos.value.personas.filter((p) => limpio(`${p.nombre} ${p.dni} ${p.cargo}`).includes(limpio(buscar.value.trim()))))
</script>

<template>
  <div v-loading="cargando" class="min-h-40">
    <template v-if="datos">
      <CabeceraReporte :quien="quien" :proyecto="proyecto" cual="personal" :datos="datos" @cambio="cargar" />
      <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div v-for="t in tarjetas" :key="t.clave" class="tarjeta">
          <div class="text-xs text-gray-500">{{ t.texto }}</div>
          <div class="text-lg font-semibold" :data-cifra="t.clave">{{ t.valor }}</div>
          <div v-if="t.nota" class="text-xs text-gray-500">{{ t.nota }}</div>
        </div>
      </div>
      <el-alert v-if="avisos.length" class="!mb-4" type="info" show-icon :closable="false" data-avisos-reporte><template #title><div v-for="a in avisos" :key="a">{{ a }}</div></template></el-alert>

      <div class="mb-4 grid gap-4 xl:grid-cols-2">
        <section class="tarjeta">
          <h3>{{ datos.por === 'dia' ? 'Personas por día' : 'Promedio de personas por día, mes a mes' }}</h3>
          <el-empty v-if="!datos.total.personas" description="Nadie trabajó en estas fechas, según el tareo" :image-size="60" data-sin-personal />
          <template v-else>
            <ColumnasTiempo :filas="porTiempo" :dinero="personas" descripcion="Personas que trabajaron. Las cifras están en el cuadro de abajo." data-grafico-personas />
            <el-table :data="datos.tiempo" border size="small" max-height="260" class="mt-3" data-tabla-tiempo>
              <el-table-column :label="datos.por === 'dia' ? 'Día' : 'Mes'" min-width="100"><template #default="{ row }">{{ cuando(row.clave) }}</template></el-table-column>
              <el-table-column label="Personas" prop="personas" min-width="78" align="right" />
              <el-table-column label="Horas" min-width="78" align="right"><template #default="{ row }">{{ numeroS10(row.horas) }}</template></el-table-column>
              <el-table-column v-for="(c, i) in datos.columnas" :key="c" :label="c" min-width="96" align="right"><template #default="{ row }">{{ row.cargos[i] }}</template></el-table-column>
            </el-table>
          </template>
        </section>
        <section class="tarjeta">
          <h3>Horas usadas contra las del APU, por cargo</h3>
          <el-empty v-if="!datos.horas_cargos.length" description="No hay reportes diarios aprobados en estas fechas" :image-size="60" />
          <template v-else>
            <p class="-mt-1 mb-1 text-xs text-gray-500">Las horas de los reportes diarios aprobados contra las que pide el APU para ese mismo avance.</p>
            <ColumnasTiempo :filas="contraApu" :dinero="horas" :series="[{ texto: 'APU', color: 'previsto' }, { texto: 'Usadas', color: 'gastado' }]" descripcion="Horas del APU y horas usadas por cargo. Las cifras están en el cuadro de abajo." data-grafico-apu />
            <el-table :data="[...datos.horas_cargos, { cargo: 'TOTAL', ...datos.horas_total }]" border size="small" class="mt-3" data-tabla-apu>
              <el-table-column label="Cargo" prop="cargo" min-width="110" />
              <el-table-column label="Usadas" min-width="80" align="right"><template #default="{ row }">{{ numeroS10(row.reales) }}</template></el-table-column>
              <el-table-column label="APU" min-width="80" align="right"><template #default="{ row }">{{ numeroS10(row.apu) }}</template></el-table-column>
              <el-table-column label="Diferencia" min-width="84" align="right"><template #default="{ row }"><span :class="rojo(row.diferencia)">{{ numeroS10(row.diferencia) }}</span></template></el-table-column>
              <el-table-column label="% usado" min-width="76" align="right"><template #default="{ row }">{{ pct(row.uso) }}</template></el-table-column>
            </el-table>
          </template>
        </section>
      </div>

      <section v-if="datos.partidas.length" class="tarjeta mb-4">
        <h3>Horas por partida: primero, la que más usó de más</h3>
        <el-table :data="todas ? datos.partidas : datos.partidas.slice(0, PRIMERAS)" border size="small" data-tabla-partidas>
          <el-table-column label="Ítem" width="130"><template #default="{ row }">{{ row.obra ? `${row.obra} · ` : '' }}{{ row.item }}</template></el-table-column>
          <el-table-column label="Descripción" prop="descripcion" min-width="260" />
          <el-table-column label="Usadas" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.reales) }}</template></el-table-column>
          <el-table-column label="APU" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.apu) }}</template></el-table-column>
          <el-table-column label="Diferencia" width="110" align="right"><template #default="{ row }"><span :class="rojo(row.diferencia)">{{ numeroS10(row.diferencia) }}</span></template></el-table-column>
          <el-table-column label="% usado" width="100" align="right"><template #default="{ row }">{{ pct(row.uso) }}</template></el-table-column>
        </el-table>
        <el-button v-if="datos.partidas.length > PRIMERAS" link type="primary" class="mt-2" @click="todas = !todas">{{ todas ? `Ver solo las ${PRIMERAS} primeras` : `Ver las ${datos.partidas.length}` }}</el-button>
      </section>

      <section v-if="datos.meses.length" class="tarjeta mb-4">
        <h3>Asistencia y faltas por mes, en días de todas las personas</h3>
        <el-table :data="datos.meses" border size="small" data-tabla-asistencia>
          <el-table-column label="Mes" min-width="120"><template #default="{ row }">{{ mesTexto(row.mes) }}</template></el-table-column>
          <el-table-column label="Personas" prop="personas" min-width="80" align="right" />
          <el-table-column label="% asistencia" min-width="96" align="right"><template #default="{ row }"><b>{{ pct(row.porcentaje) }}</b></template></el-table-column>
          <el-table-column v-for="l in datos.letras" :key="l.id" :label="`${l.abreviatura}: ${l.descripcion}`" min-width="104" align="right"><template #default="{ row }">{{ row.letras[l.id] || 0 }}</template></el-table-column>
        </el-table>
        <p class="mt-2 text-xs text-gray-500">Asistencia: días trabajados entre días trabajados más faltas sin justificar. Los permisos, descansos y días libres no cuentan.</p>
      </section>

      <section v-if="planillas.length" class="tarjeta mb-4">
        <h3>Costo de planillas (S/)</h3>
        <p class="-mt-1 mb-2 text-xs text-gray-500">Una planilla entra entera si su quincena o su mes toca estas fechas.</p>
        <div class="grid items-start gap-4 lg:grid-cols-3">
          <el-table v-for="l in planillas" :key="l.clave" :data="l.filas" border size="small" :data-tabla-planilla="l.clave">
            <el-table-column :label="l.titulo" min-width="150"><template #default="{ row }">{{ l.nombre(row) }}</template></el-table-column>
            <el-table-column label="Personas" prop="personas" width="80" align="right" />
            <el-table-column label="Monto" width="100" align="right"><template #default="{ row }">{{ monto(row.monto) }}</template></el-table-column>
          </el-table>
        </div>
      </section>

      <div class="mb-4 grid gap-4 xl:grid-cols-2">
        <section v-for="[c, t, campo] in [['ingresos', 'Ingresos', 'ingreso'], ['salidas', 'Salidas', 'salida']]" :key="c" class="tarjeta">
          <h3>{{ t }} en estas fechas: {{ datos[c].length }}</h3>
          <el-table :data="datos[c]" border size="small" max-height="300" :empty-text="c === 'ingresos' ? 'Nadie ingresó en estas fechas' : 'Nadie salió en estas fechas'" :data-tabla-movimientos="c">
            <el-table-column label="Fecha" width="95"><template #default="{ row }">{{ fechaCorta(row[campo]) }}</template></el-table-column>
            <el-table-column label="Nombre" prop="nombre" min-width="170" />
            <el-table-column label="Cargo" prop="cargo" min-width="100" />
          </el-table>
          <p class="mt-2 text-xs text-gray-500">{{ c === 'ingresos' ? 'Es su primer día en el tareo de la obra.' : 'Es el día en que el tareo lo marcó como liquidado, si después no volvió.' }}</p>
        </section>
      </div>

      <section v-if="datos.personas.length" class="tarjeta">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
          <h3 class="!mb-0">Personas ({{ datos.personas.length }})</h3>
          <el-input v-model="buscar" placeholder="Buscar por nombre, DNI o cargo" clearable class="!w-72 max-w-full" data-buscar-persona />
        </div>
        <el-table :data="gente" border size="small" max-height="460" empty-text="Nadie con ese dato" data-tabla-personas>
          <el-table-column label="Nombre" min-width="220"><template #default="{ row }">{{ row.nombre }} <el-tag v-if="!row.en_tareo" size="small" type="warning">Sin tareo</el-tag></template></el-table-column>
          <el-table-column label="DNI" prop="dni" width="95" />
          <el-table-column label="Cargo" prop="cargo" min-width="120" />
          <el-table-column label="Horas" width="90" align="right"><template #default="{ row }">{{ numeroS10(row.horas) }}</template></el-table-column>
          <el-table-column label="Trabajó" prop="asistio" width="80" align="right" />
          <el-table-column label="Faltó" width="70" align="right"><template #default="{ row }"><span :class="rojo(row.faltas)">{{ row.faltas }}</span></template></el-table-column>
          <el-table-column label="Justificadas" prop="justificadas" width="100" align="right" />
          <el-table-column label="% asistencia" width="105" align="right"><template #default="{ row }">{{ pct(row.porcentaje) }}</template></el-table-column>
          <el-table-column v-if="datos.con_pagos" label="Pagado (S/)" width="110" align="right"><template #default="{ row }">{{ monto(row.pagado) }}</template></el-table-column>
        </el-table>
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
