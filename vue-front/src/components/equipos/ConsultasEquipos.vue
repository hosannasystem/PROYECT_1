<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { opcionesConsultas, verConsulta, descargarConsulta } from '@/api/consultasEquipos'
import ResumenHorometro from '@/components/equipos/ResumenHorometro.vue'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Consultas de equipos» (solo ver): estado de hoy, combustible, horas, km e
 * historial de un equipo, y resumen de horómetro, con filtro por fechas y equipo, y Excel y PDF.
 */
const props = defineProps({
  quien: { type: String, required: true }, // 'empleado' | 'staff'
  // Un solo reporte de un proyecto, dentro de otra pantalla (Puntos de engrase).
  solo: { type: String, default: null },
  proyecto: { type: Number, default: null },
})
const REPORTES = [['estado', 'Estado de equipos'], ['combustible', 'Combustible'], ['horas', 'Horas trabajadas'], ['horometro', 'Resumen de horómetro'], ['km', 'Km recorridos'], ['engrase', 'Puntos de engrase'], ['historial', 'Historial del equipo']]
const cargando = ref(true)
const bajando = ref('')
const proyectos = ref([])
const proyectoId = ref(null)
const reporte = ref(props.solo || 'estado')
const equipoId = ref(null)
const equipos = ref([])
const fechas = ref(null)
const hoy = ref('')
const d = ref(null)
const aviso = ref('')
const conFechas = computed(() => reporte.value !== 'estado')
// Estos reportes son de un solo equipo.
const deUno = computed(() => ['historial', 'horometro'].includes(reporte.value))
// El Residente solo ve el resumen de horómetro.
const reportes = computed(() => REPORTES.filter(([r]) => proyectos.value.find((p) => p.id === proyectoId.value)?.reportes.includes(r)))
const hayDatos = computed(() => (reporte.value === 'horometro' ? !!d.value?.resumen : !!d.value?.filas.length))
// En horas y horómetro solo hay pesados y en km, livianos.
const delReporte = computed(() => {
  const tipo = { horas: 'pesado', horometro: 'pesado', km: 'liviano' }[reporte.value]
  return equipos.value.filter((e) => !tipo || e.tipo === tipo)
})
const filtro = () => ({
  equipo_id: equipoId.value || undefined,
  ...(conFechas.value && fechas.value ? { desde: fechas.value[0], hasta: fechas.value[1] } : {}),
})

let pedido = 0 // si cambia el filtro antes de que llegue la respuesta, vale la última
async function cargar() {
  const n = ++pedido
  d.value = null
  aviso.value = ''
  if (reporte.value === 'historial' && !equipoId.value) return (cargando.value = false)
  cargando.value = true
  try {
    const r = await verConsulta(props.quien, proyectoId.value, reporte.value, filtro())
    if (n !== pedido) return
    d.value = r
    equipos.value = r.equipos
    // El resumen es de un equipo: se abre con el primero.
    if (reporte.value === 'horometro' && !equipoId.value && delReporte.value.length) {
      equipoId.value = (delReporte.value.find((e) => e.activo) || delReporte.value[0]).id
      await cargar()
    }
  } catch (e) {
    if (n === pedido) aviso.value = Object.values(e?.response?.data?.errors || {})[0]?.[0] || errorDe(e, 'No se pudo cargar el reporte.')
  } finally {
    if (n === pedido) cargando.value = false
  }
}
function cambiarProyecto() {
  equipoId.value = null
  equipos.value = []
  if (reporte.value === 'historial') reporte.value = 'estado'
  if (!reportes.value.some(([r]) => r === reporte.value)) reporte.value = reportes.value[0][0]
  cargar()
}
function cambiarReporte(r) {
  reporte.value = r
  if (r !== 'historial' && !fechas.value) fechas.value = [`${hoy.value.slice(0, 8)}01`, hoy.value]
  if (!delReporte.value.some((e) => e.id === equipoId.value)) equipoId.value = null
  cargar()
}
const nombreArchivo = () => (reporte.value === 'horometro' ? `resumen-horometro-${d.value.resumen.codigo}-${d.value.resumen.desde}-${d.value.resumen.hasta}` : `equipos-${reporte.value}`)
async function descargar(formato) {
  bajando.value = formato
  try {
    descargarArchivo(await descargarConsulta(props.quien, proyectoId.value, reporte.value, formato, filtro()), `${nombreArchivo()}.${formato === 'pdf' ? 'pdf' : 'xlsx'}`)
  } catch (e) {
    // El motivo llega dentro del archivo (Blob).
    let motivo = ''
    try {
      motivo = Object.values(JSON.parse(await e.response.data.text()).errors)[0][0]
    } catch { /* sin motivo */ }
    ElMessage.error(motivo || 'No se pudo descargar.')
  } finally {
    bajando.value = ''
  }
}
onMounted(async () => {
  try {
    const r = await opcionesConsultas(props.quien)
    proyectos.value = r.proyectos
    proyectoId.value = props.proyecto || r.proyectos[0].id
    hoy.value = r.hoy
    fechas.value = [`${r.hoy.slice(0, 8)}01`, r.hoy]
    if (!props.solo) reporte.value = reportes.value[0][0]
    await cargar()
  } catch (e) {
    cargando.value = false
    aviso.value = errorDe(e, 'No se pudieron cargar las consultas.')
  }
})
const BOTON = 'rounded-lg border px-4 py-2 text-sm font-medium'
const CELDA = 'border border-gray-200 dark:border-gray-700 px-2 py-1.5'
const aLaDerecha = (c) => (['numero', 'minutos'].includes(c.clase) ? 'text-right' : 'text-left')
</script>

<template>
  <div data-consultas>
    <div v-if="!solo" class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Consultas de equipos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Salen de lo que ya se digitó: partes diarios, paradas, engrases y mantenimientos. Solo para ver.</p>
    </div>
    <el-select v-if="proyectos.length && !solo" v-model="proyectoId" class="!w-full sm:!w-96 mb-3" data-proyecto @change="cambiarProyecto">
      <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
    </el-select>
    <div v-if="proyectoId && !solo" class="flex flex-wrap gap-2 mb-3">
      <button v-for="[r, x] in reportes" :key="r" type="button" :class="[BOTON, reporte === r ? 'bg-[#002060] border-[#002060] text-white' : 'border-gray-300 dark:border-gray-700']" :data-reporte="r" @click="cambiarReporte(r)">{{ x }}</button>
    </div>
    <div v-if="proyectoId" class="flex flex-wrap items-center gap-2 mb-3 [&_.el-button]:!ml-0">
      <el-select v-model="equipoId" :clearable="!deUno" filterable :placeholder="deUno ? 'Elige un equipo' : 'Todos los equipos'" class="!w-full sm:!w-72" data-campo="equipo" @change="cargar">
        <el-option v-for="e in delReporte" :key="e.id" :value="e.id" :label="`${e.codigo} — ${e.nombre}${e.activo ? '' : ' (ya no está activo)'}`" />
      </el-select>
      <div v-if="conFechas" class="w-full sm:w-72" data-campo="fechas">
        <el-date-picker v-model="fechas" type="daterange" single-panel format="DD/MM/YYYY" value-format="YYYY-MM-DD" start-placeholder="Desde" end-placeholder="Hasta" :clearable="reporte === 'historial'" unlink-panels class="!w-full" @change="cargar" />
      </div>
      <template v-if="hayDatos">
        <el-button type="success" plain :loading="bajando === 'pdf'" :disabled="!!bajando" data-boton="pdf" @click="descargar('pdf')">Descargar en PDF</el-button>
        <el-button type="success" plain :loading="bajando === 'excel'" :disabled="!!bajando" data-boton="excel" @click="descargar('excel')">Descargar en Excel</el-button>
      </template>
    </div>

    <div v-loading="cargando" class="min-h-40 space-y-3">
      <p v-if="aviso" class="text-sm text-red-600" data-aviso>{{ aviso }}</p>
      <p v-else-if="!cargando && proyectoId && !d" class="text-sm text-gray-500" data-elige>Elige un equipo para ver todo lo que pasó con él.</p>
      <template v-else-if="reporte === 'horometro'">
        <ResumenHorometro v-if="d?.resumen" :r="d.resumen" />
        <p v-else-if="d && !cargando" class="text-sm text-gray-500" data-vacio>No hay equipos pesados en este proyecto.</p>
      </template>
      <template v-else-if="d">
        <div v-if="d.totales.length" class="rounded-xl bg-[#0070c0] text-white px-4 py-3 font-semibold" data-totales>{{ d.totales.join(' · ') }}</div>
        <p v-if="d.aviso" class="text-sm text-amber-600" data-sin-contar>{{ d.aviso }}</p>
        <p v-if="!d.filas.length" class="text-sm text-gray-500" data-vacio>{{ reporte === 'estado' ? 'No hay equipos en este proyecto.' : 'No hay datos en esas fechas.' }}</p>
        <div v-if="d.resumen.length > 1" class="overflow-x-auto">
          <table class="border-collapse text-xs sm:text-sm bg-white dark:bg-gray-900" data-resumen>
            <thead><tr><th v-for="t in ['CÓDIGO', 'EQUIPO', 'PARTES', 'TOTAL']" :key="t" class="bg-[#00b0f0] text-white px-2 py-1.5 text-left">{{ t }}</th></tr></thead>
            <tbody><tr v-for="(x, i) in d.resumen" :key="i"><td :class="CELDA"><b>{{ x.codigo }}</b></td><td :class="CELDA">{{ x.equipo }}</td><td :class="CELDA" class="text-right">{{ x.partes }}</td><td :class="CELDA">{{ x.total }}</td></tr></tbody>
          </table>
        </div>
        <div v-if="d.filas.length" class="overflow-auto max-h-[75vh]">
          <table class="w-full border-collapse text-xs bg-white dark:bg-gray-900" data-tabla>
            <thead class="sticky top-0"><tr><th v-for="c in d.columnas" :key="c.titulo" class="bg-[#002060] text-white px-2 py-1.5 font-medium" :class="aLaDerecha(c)">{{ c.titulo }}</th></tr></thead>
            <tbody>
              <tr v-for="(f, i) in d.filas" :key="i" :class="f.alerta ? 'bg-red-50 dark:bg-red-950/40' : ''" :data-fila="i + 1" :data-alerta="f.alerta || undefined">
                <td v-for="(v, j) in f.celdas" :key="j" :class="[CELDA, aLaDerecha(d.columnas[j]), d.columnas[j].clase !== 'texto' ? 'whitespace-nowrap' : 'min-w-20', d.columnas[j].titulo === 'DETALLE' ? 'min-w-64' : '']">{{ v }}</td>
              </tr>
              <tr v-for="(t, i) in d.total" :key="`t${i}`" class="bg-[#ffff00] text-black font-bold" data-total>
                <td v-for="(v, j) in t" :key="j" :class="[CELDA, j ? aLaDerecha(d.columnas[j]) : 'text-left']">{{ v }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </div>
  </div>
</template>
