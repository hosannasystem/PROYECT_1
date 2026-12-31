<script setup>
import { ref, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import ResumenValorizacionEquipos from '@/components/equipos/ResumenValorizacionEquipos.vue'
import ConsideracionesEquipo from '@/components/equipos/ConsideracionesEquipo.vue'
import { responderValorizacion } from '@/api/misValorizaciones'

/** Una valorización vista por el proveedor: el detalle de sus equipos y su respuesta (aprobada u observada, con comentario). */
const props = defineProps({ v: { type: Object, required: true } })
const emit = defineEmits(['respondida'])

const respuesta = ref(null)
const comentario = ref('')
const errores = ref({})
const enviando = ref(false)
watch(() => props.v.id, () => {
  respuesta.value = null
  comentario.value = ''
  errores.value = {}
}, { immediate: true })
watch([respuesta, comentario], () => (errores.value = {}))

async function responder() {
  errores.value = {}
  if (!respuesta.value) return (errores.value = { respuesta: 'Elige si la apruebas o la observas.' })
  if (respuesta.value === 'observada' && !comentario.value.trim()) return (errores.value = { comentario: 'Escribe qué observas.' })
  if (respuesta.value === 'aprobada') {
    const si = await ElMessageBox.confirm(`Apruebas el total de ${props.v.simbolo} ${num(props.v.pagar)} (inc. IGV). Después no podrás cambiar tu respuesta.`, '¿Aprobar la valorización?', { confirmButtonText: 'Sí, aprobar', cancelButtonText: 'No', type: 'warning' }).then(() => true, () => false)
    if (!si) return
  }
  enviando.value = true
  try {
    const r = await responderValorizacion(props.v.id, respuesta.value, comentario.value)
    ElMessage.success(r.situacion === 'aprobada' ? 'Valorización aprobada.' : 'Observación enviada. Cuando la corrijan, te llegará de nuevo.')
    respuesta.value = null
    comentario.value = ''
    emit('respondida', r)
  } catch (e) {
    errores.value = Object.fromEntries(Object.entries(e?.response?.data?.errors || {}).map(([k, x]) => [k, x[0]]))
    if (!Object.keys(errores.value).length) ElMessage.error(e?.response?.data?.message || 'No se pudo enviar tu respuesta.')
  } finally {
    enviando.value = false
  }
}
const num = (x) => (x === null || x === undefined ? '—' : Number(x).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }))
const fecha = (f) => f.split('-').reverse().join('/')
const cuando = (iso) => new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
const datos = (e) => [
  ['Horómetro inicial', num(e.inicial)], ['Horómetro final', num(e.final)], ['Horas de horómetro', `${num(e.horometro)} h`],
  ['No se considera: calentamiento', `${num(e.calentamiento)} h`], ['No se considera: mantenimiento y otros', `${num(e.mantenimiento)} h`], ['Horas trabajadas', `${num(e.trabajadas)} h`],
  ['Días no disponibles', num(e.dias_no_disponibles)], ['Disponibilidad física', `${num(e.disponibilidad)}%`], ['Tarifa (sin IGV)', `${props.v.simbolo} ${num(e.precio)} por hora`],
]
const CAJA = 'rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900'
</script>

<template>
  <div class="space-y-4 text-sm" data-mi-valorizacion>
    <el-alert v-if="v.situacion === 'anulada'" type="error" show-icon :closable="false" title="Esta valorización fue anulada: ya no vale. No la factures." data-anulada />
    <el-alert v-else-if="v.situacion === 'aprobada'" type="success" show-icon :closable="false" :title="`La aprobaste el ${cuando(v.respondio_en)}.`" :description="v.comentario || ''" data-respuesta />
    <el-alert v-else-if="v.situacion === 'observada'" type="warning" show-icon :closable="false" :title="`La observaste el ${cuando(v.respondio_en)}. La empresa la está revisando.`" :description="v.comentario" data-respuesta />

    <div :class="CAJA" class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-1">
      <div>Proyecto: <b>{{ v.proyecto }}</b></div>
      <div>Contrato: <b>{{ v.contrato }}</b></div>
      <div>Periodo: <b>del {{ fecha(v.desde) }} al {{ fecha(v.hasta) }}</b> ({{ v.hoja.dias }} días)</div>
      <div>Total a pagar (inc. IGV): <b data-total>{{ v.simbolo }} {{ num(v.pagar) }}</b></div>
    </div>

    <div v-for="e in v.hoja.equipos" :key="e.item_id" :class="CAJA" class="overflow-hidden" :data-equipo="e.codigo">
      <div class="bg-[#002060] text-white px-4 py-2 font-semibold">{{ e.codigo }} — {{ e.equipo }}</div>
      <dl class="p-4 grid grid-cols-1 md:grid-cols-3 gap-x-8 gap-y-1">
        <div v-for="[t, x] in datos(e)" :key="t" class="flex justify-between gap-3"><dt class="text-gray-500 dark:text-gray-400">{{ t }}</dt><dd class="font-medium text-right">{{ x }}</dd></div>
      </dl>
      <div v-if="e.consideraciones?.length || e.observacion" class="px-4 pb-4 space-y-2">
        <ConsideracionesEquipo v-if="e.consideraciones?.length" :model-value="e.consideraciones" :simbolo="v.simbolo" campo="" />
        <p v-if="e.observacion" class="text-gray-600 dark:text-gray-300">Observación: {{ e.observacion }}</p>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-4 border-t border-gray-200 dark:border-gray-700 text-black">
        <div class="bg-[#ffe699] px-4 py-2">Horas a pagar<div class="font-bold">{{ num(e.horas) }} h</div></div>
        <div class="bg-[#bdd7ee] px-4 py-2">Monto valorizado<div class="font-bold">{{ v.simbolo }} {{ num(e.monto) }}</div></div>
        <div class="bg-[#f8cbad] px-4 py-2">Penalidad ({{ e.penalidad_pct }}%)<div class="font-bold">{{ v.simbolo }} {{ num(e.penalidad) }}</div></div>
        <div class="bg-[#c6e0b4] px-4 py-2">Neto (sin IGV)<div class="font-bold">{{ v.simbolo }} {{ num(e.neto) }}</div></div>
      </div>
    </div>

    <ResumenValorizacionEquipos :hoja="v.hoja" />

    <div v-if="v.puede_responder" :class="CAJA" class="p-4 space-y-3" data-responder>
      <div class="font-semibold">{{ v.situacion === 'observada' ? 'Cambiar tu respuesta' : 'Tu respuesta' }}</div>
      <div>
        <el-radio-group v-model="respuesta" data-campo="respuesta">
          <el-radio value="aprobada" border data-opcion="aprobada">Aprobada</el-radio>
          <el-radio value="observada" border data-opcion="observada">Observada</el-radio>
        </el-radio-group>
        <p v-if="errores.respuesta" class="text-xs text-red-600 mt-1" data-error>{{ errores.respuesta }}</p>
      </div>
      <label class="block">Comentario {{ respuesta === 'observada' ? '(obligatorio)' : '(opcional)' }}
        <el-input v-model="comentario" type="textarea" :rows="3" maxlength="500" show-word-limit :placeholder="respuesta === 'observada' ? 'Escribe qué no te cuadra: horas, tarifa, descuentos…' : ''" data-campo="comentario" />
        <span v-if="errores.comentario" class="text-xs text-red-600" data-error>{{ errores.comentario }}</span>
      </label>
      <el-button type="primary" :loading="enviando" data-boton="responder" @click="responder">Enviar respuesta</el-button>
    </div>
  </div>
</template>
