<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Calendar, CircleCheck } from '@element-plus/icons-vue'
import { abrirRegularizacion, terminarRegularizacion } from '@/api/reportesDiarios'
import { numeroS10 } from '@/utils/presupuesto'
import { fechaCorta, sumarDias } from '@/utils/cronograma'
import { fechaHora } from '@/utils/reporteDiario'

/** «Regularizar días anteriores»: Control de proyecto abre unas fechas pasadas para llenarlas o corregirlas, ve lo que falta y la termina. Los demás solo ven que está abierta. */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  mes: { type: String, required: true },
  hoy: { type: String, required: true },
  inicio: { type: String, required: true }, // de la obra, según su cronograma
  regularizacion: { type: Object, required: true }, // { activa, anteriores, puede }, de mesReportes
})
const emit = defineEmits(['cambio', 'abierta']) // cambio: el mes como quedó; abierta: su primer día
const activa = computed(() => props.regularizacion.activa)
const ayer = computed(() => sumarDias(props.hoy, -1))
const visible = ref(false)
const historial = ref(false)
const desde = ref('')
const hasta = ref('')
const motivo = ref('')
const error = ref('')
const ocupado = ref(false)
watch(visible, (v) => {
  if (!v) return
  desde.value = props.inicio
  hasta.value = ayer.value
  motivo.value = error.value = ''
})
const fuera = (d) => {
  const f = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  return f < props.inicio || f > ayer.value
}
const rango = (r) => `del ${fechaCorta(r.desde)} al ${fechaCorta(r.hasta)}`
const lista = (dias) => dias.slice(0, 6).map((f) => fechaCorta(f, false)).join(', ') + (dias.length > 6 ? ` y ${dias.length - 6} más` : '')
const mensaje = (e) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar. Inténtalo otra vez.'

async function abrir() {
  error.value = !desde.value || !hasta.value ? 'Elige las dos fechas.' : hasta.value < desde.value ? 'La fecha final es antes que la inicial.' : !motivo.value.trim() ? 'Escribe el motivo.' : ''
  if (error.value) return
  ocupado.value = true
  try {
    await abrirRegularizacion(props.proyectoId, { mes: props.mes, desde: desde.value, hasta: hasta.value, motivo: motivo.value })
    visible.value = false
    ElMessage.success('Regularización abierta: Producción ya puede llenar esos días.')
    emit('abierta', desde.value)
  } catch (e) {
    error.value = mensaje(e)
  } finally {
    ocupado.value = false
  }
}
async function terminar() {
  const a = activa.value
  const excesos = a.excesos.length ? ` Hay partidas que pasan de su metrado base (${a.excesos.map((x) => x.item).join(', ')}): revisa que no estén contadas dos veces.` : ''
  try {
    await ElMessageBox.confirm(`Los días ${rango(a)} vuelven a quedar cerrados.${excesos} ¿Terminar?`, 'Terminar regularización', { confirmButtonText: 'Terminar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  ocupado.value = true
  try {
    emit('cambio', await terminarRegularizacion(props.proyectoId, a.id, props.mes))
    ElMessage.success('Regularización terminada.')
  } catch (e) {
    ElMessage.error(mensaje(e))
  } finally {
    ocupado.value = false
  }
}
</script>

<template>
  <div>
    <el-alert v-if="activa" class="!mb-3" type="warning" :closable="false" data-regularizacion>
      <template #title><b>Regularizando los días {{ rango(activa) }}</b></template>
      <div class="space-y-1 text-sm">
        <p>Motivo: {{ activa.motivo }} · La abrió {{ activa.abierto_nombre }}, {{ fechaHora(activa.abierto_en) }}</p>
        <p>Producción puede llenar o corregir esos días; las horas y el consumo son opcionales. Lo aprobado pasa solo a «Resumen de metrados» y «Valorización».</p>
        <p v-for="v in activa.valorizaciones" :key="v.numero" class="font-semibold" :data-bloquea="v.numero">
          Los días del {{ fechaCorta(v.desde) }} al {{ fechaCorta(v.hasta) }} siguen cerrados por la valorización {{ v.numero }}: {{ v.conforme ? 'el residente debe retirar su conformidad' : 'Control de proyecto debe reabrirla' }} en «Resumen de metrados».
        </p>
        <p v-if="activa.excesos.length" class="font-semibold" data-excesos-regularizacion>
          Pasan de su metrado base, revisa que no estén contadas dos veces: {{ activa.excesos.map((x) => `${x.item} (${numeroS10(x.reportado, 4)} de ${numeroS10(x.metrado, 4)} ${x.unidad})`).join(', ') }}.
        </p>
        <p>Aprobados: {{ activa.aprobados }} · Por terminar: {{ activa.pendientes.length }}<template v-if="activa.pendientes.length"> ({{ lista(activa.pendientes) }})</template></p>
        <el-button v-if="regularizacion.puede" type="success" size="small" :icon="CircleCheck" :disabled="!!activa.pendientes.length" :loading="ocupado" data-boton="terminar-regularizacion" @click="terminar">Terminar regularización</el-button>
        <span v-if="regularizacion.puede && activa.pendientes.length" class="ml-2 text-xs">Se termina cuando todos esos reportes estén aprobados.</span>
      </div>
    </el-alert>
    <div v-if="(regularizacion.puede && !activa && inicio <= ayer) || regularizacion.anteriores.length" class="mb-3 flex flex-wrap items-center gap-2">
      <el-button v-if="regularizacion.puede && !activa && inicio <= ayer" :icon="Calendar" data-boton="regularizar" @click="visible = true">Regularizar días anteriores</el-button>
      <el-button v-if="regularizacion.anteriores.length" class="!ml-0" link type="primary" data-boton="historial-regularizacion" @click="historial = !historial">{{ historial ? 'Ocultar' : 'Ver' }} regularizaciones anteriores ({{ regularizacion.anteriores.length }})</el-button>
    </div>
    <ul v-if="historial" class="mb-3 space-y-1 text-sm text-gray-600 dark:text-gray-300" data-historial-regularizacion>
      <li v-for="x in regularizacion.anteriores" :key="x.id"><b>{{ rango(x) }}</b>: {{ x.motivo }}. La abrió {{ x.abierto_nombre }}, {{ fechaHora(x.abierto_en) }}; la terminó {{ x.cerrado_nombre }}, {{ fechaHora(x.cerrado_en) }}.</li>
    </ul>

    <el-dialog v-model="visible" title="Regularizar días anteriores" width="min(560px, 96vw)" data-regularizar>
      <p class="mb-4 text-sm">Producción podrá llenar o corregir los reportes diarios de estas fechas, y tú los apruebas como siempre. Los días que no se trabajó se dejan sin reporte.</p>
      <div class="space-y-4">
        <div class="flex flex-wrap gap-4">
          <div data-desde><div class="mb-1 text-sm font-semibold">Desde</div><el-date-picker v-model="desde" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :disabled-date="fuera" class="!w-52" /></div>
          <div data-hasta><div class="mb-1 text-sm font-semibold">Hasta</div><el-date-picker v-model="hasta" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :disabled-date="fuera" class="!w-52" /></div>
        </div>
        <p class="text-xs text-gray-500">La obra empieza el {{ fechaCorta(inicio) }} según su cronograma. Incluye también los días ya aprobados que haya que corregir.</p>
        <div><div class="mb-1 text-sm font-semibold">Motivo</div><el-input v-model="motivo" type="textarea" :rows="2" maxlength="500" placeholder="Ejemplo: falta registrar los reportes desde el inicio de obra" data-motivo-regularizar /></div>
        <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-regularizar />
      </div>
      <template #footer>
        <el-button @click="visible = false">Volver</el-button>
        <el-button type="primary" :loading="ocupado" data-boton="abrir-regularizacion" @click="abrir">Abrir</el-button>
      </template>
    </el-dialog>
  </div>
</template>
