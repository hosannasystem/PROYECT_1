<script setup>
import { ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { responderValorizacionHospedaje, documentoValorizacion } from '@/api/valorizacionHospedaje'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'
import { abrirPdf } from '@/utils/abrirPdf'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { errorDe } from '@/utils/trasladoAlmacen'
import HojaValorizacion from './HojaValorizacion.vue'

/** El hotel revisa lo que le pagarán por las noches de un periodo: lo aprueba o lo observa. */
defineProps({ filas: { type: Array, required: true }, cargando: { type: Boolean, default: false } })
const emit = defineEmits(['respondida'])
const SITUACION = { por_responder: ['Por responder', 'warning'], aprobada: ['La aprobaste', 'success'], observada: ['La observaste: la están corrigiendo', 'danger'], anulada: ['Anulada', 'info'] }

const visible = ref(false)
const abierta = ref(null)
const ocupado = ref(false)
function abrir(v) {
  abierta.value = v
  visible.value = true
}
async function responder(respuesta) {
  const v = abierta.value
  let motivo = null
  try {
    if (respuesta === 'aprobar') await ElMessageBox.confirm(`Del ${fechaCorta(v.desde)} al ${fechaCorta(v.hasta)}: ${v.simbolo} ${dinero(v.total)}. Después de aprobarla ya no la podrás observar.`, '¿Apruebas la valorización?', { confirmButtonText: 'Aprobar', cancelButtonText: 'Cancelar', type: 'success' })
    else {
      motivo = (await ElMessageBox.prompt('¿Qué no te cuadra? La empresa lo corregirá y te la enviará otra vez.', 'Observar valorización', {
        confirmButtonText: 'Observar', cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
        inputValidator: (t) => ((t || '').trim().length < 3 ? 'Escribe qué observas.' : t.trim().length > 300 ? 'Máximo 300 letras.' : true),
      })).value.trim()
    }
  } catch { return }
  ocupado.value = true
  try {
    ElMessage.success((await responderValorizacionHospedaje(v.id, { version: v.version, respuesta, motivo })).message)
    visible.value = false
    emit('respondida')
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo responder.'))
  } finally {
    ocupado.value = false
  }
}
async function documento(v, formato) {
  const pedir = () => documentoValorizacion('proveedor', v.id, formato)
  try {
    if (formato === 'pdf') await abrirPdf(pedir, `valorizacion-hospedaje-${v.numero}.pdf`)
    else descargarArchivo(await pedir(), `valorizacion-hospedaje-${v.numero}.xlsx`)
  } catch {
    ElMessage.error('No se pudo abrir el documento. Inténtalo otra vez.')
  }
}
</script>

<template>
  <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
    <el-table :data="filas" row-key="id" class="tabla-excel" size="small" border empty-text="Aún no tienes valorizaciones de hospedaje." data-tabla-valorizaciones>
      <el-table-column label="N.º" width="56" align="center"><template #default="{ row }"><b>{{ row.numero }}</b></template></el-table-column>
      <el-table-column label="OBRA" min-width="160" prop="obra" />
      <el-table-column label="PERIODO" width="140"><template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</template></el-table-column>
      <el-table-column label="NOCHES DE HABITACIÓN" width="110" align="center" prop="noches" />
      <el-table-column label="TOTAL" width="120" align="right"><template #default="{ row }"><b>{{ row.simbolo }} {{ dinero(row.total) }}</b></template></el-table-column>
      <el-table-column label="ESTADO" min-width="180"><template #default="{ row }"><el-tag size="small" :type="SITUACION[row.situacion][1]" :data-situacion="row.numero">{{ SITUACION[row.situacion][0] }}</el-tag><div v-if="row.motivo" class="mt-0.5 text-[11px] leading-tight text-gray-500">{{ row.motivo }}</div><div v-if="row.orden" class="mt-0.5 text-[11px] leading-tight text-green-700">Orden {{ row.orden }}: ya puedes facturar en «Mis comprobantes»</div></template></el-table-column>
      <el-table-column label="" width="200" align="center"><template #default="{ row }"><el-button size="small" type="primary" :plain="row.situacion !== 'por_responder'" :data-abrir-valorizacion="row.numero" @click="abrir(row)">{{ row.situacion === 'por_responder' ? 'Revisar' : 'Ver' }}</el-button><el-link type="primary" class="ml-2 !text-xs" @click="documento(row, 'pdf')">PDF</el-link><el-link type="primary" class="ml-2 !text-xs" @click="documento(row, 'excel')">Excel</el-link></template></el-table-column>
    </el-table>
    <el-dialog v-model="visible" :title="abierta ? `Valorización de hospedaje N.º ${abierta.numero} · del ${fechaCorta(abierta.desde)} al ${fechaCorta(abierta.hasta)}` : ''" width="min(1180px, 96vw)" top="5vh">
      <template v-if="abierta"><p class="mb-2 text-sm">{{ abierta.obra }}</p><HojaValorizacion :hoja="abierta.hoja" /></template>
      <template #footer>
        <el-button @click="visible = false">Cerrar</el-button>
        <template v-if="abierta?.situacion === 'por_responder'">
          <el-button type="danger" plain :disabled="ocupado" data-observar @click="responder('observar')">Observar</el-button>
          <el-button type="primary" :loading="ocupado" data-aprobar @click="responder('aprobar')">Aprobar</el-button>
        </template>
      </template>
    </el-dialog>
  </section>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) { background-color: #002060 !important; color: #fff; font-weight: 600; font-size: 11px; line-height: 1.2; }
</style>
