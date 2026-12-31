<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { UploadFilled, Check, RefreshLeft, Download } from '@element-plus/icons-vue'
import { importarMovimientos, descargarMovimientos } from '@/api/cuentasEmpresa'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'

/**
 * Subir los movimientos de una cuenta con el modelo de Excel: se elige, el
 * sistema lo revisa y recién entonces se registra. Lo que ya está no se
 * repite; lo que se parece a algo ya registrado lo decide el tesorero.
 */
const props = defineProps({ cuenta: { type: Object, default: null } })
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const ESTADOS = { nuevo: ['Nuevo', 'success'], existe: ['Ya está', 'info'], parecido: ['Parecido', 'warning'], error: ['Error', 'danger'] }
const archivo = ref(null)
const revision = ref(null)
const incluir = ref({}) // fila => sí, es otro
const revisando = ref(false)
const guardando = ref(false)
const error = ref('')
const subida = ref(null)
watch(visible, (abierta) => abierta && otro())

const registrar = computed(() => (revision.value?.resumen.nuevo || 0) + Object.values(incluir.value).filter(Boolean).length)
const nada = computed(() => !registrar.value && !revision.value?.cambios)
const mensaje = (e, otroTexto) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otroTexto

function otro() {
  archivo.value = revision.value = null
  incluir.value = {}
  error.value = ''
}
async function revisar(elegido) {
  otro()
  archivo.value = elegido.raw
  revisando.value = true
  try {
    revision.value = await importarMovimientos(props.cuenta.id, archivo.value)
  } catch (e) {
    error.value = mensaje(e, 'No se pudo revisar el archivo.')
  } finally {
    revisando.value = false
    subida.value?.clearFiles()
  }
}
async function guardar() {
  guardando.value = true
  try {
    const r = await importarMovimientos(props.cuenta.id, archivo.value, true, Object.keys(incluir.value).filter((f) => incluir.value[f]))
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    visible.value = false
    emit('guardado')
  } catch (e) {
    ElMessage.error(mensaje(e, 'No se pudo registrar.'))
  } finally {
    guardando.value = false
  }
}
const bajando = ref(false)
async function modelo() {
  bajando.value = true
  try {
    descargarArchivo(await descargarMovimientos('empleado', props.cuenta.id, { modelo: 1 }), `modelo-movimientos-${props.cuenta.codigo || props.cuenta.numero}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el modelo.')
  } finally {
    bajando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" title="Subir movimientos desde Excel" width="min(1100px, 96vw)" top="4vh" :close-on-click-modal="false" data-subir-movimientos>
    <p v-if="cuenta" class="mb-3 text-sm">Cuenta: <b>{{ cuenta.banco }} {{ cuenta.numero }}</b> · {{ cuenta.moneda_codigo }}</p>
    <div v-if="!revision" class="space-y-4">
      <p class="text-sm text-gray-600 dark:text-gray-300">
        Llena el modelo con lo que salió (<b>cargo</b>) y lo que entró (<b>abono</b>). El sistema lo revisa antes de registrar y no repite lo que ya está.
        Los pagos a proveedores no se suben aquí: se registran en «Pagar a proveedores».
      </p>
      <div class="flex flex-wrap items-center gap-2 text-sm"><span>¿No tienes el archivo?</span><el-button size="small" :icon="Download" :loading="bajando" data-bajar-modelo @click="modelo">Bajar el modelo vacío</el-button></div>
      <el-upload ref="subida" drag :auto-upload="false" :show-file-list="false" accept=".xlsx,.xls" :disabled="revisando" :on-change="revisar" data-subida>
        <div v-loading="revisando" element-loading-text="Revisando el archivo…">
          <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
          <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
          <div class="mt-1 text-xs text-gray-400">.xlsx o .xls · máximo 5 MB y 1000 movimientos</div>
        </div>
      </el-upload>
      <el-alert v-if="error" type="error" show-icon :closable="false" :title="error" data-error-archivo />
    </div>

    <div v-else class="flex flex-col gap-2" data-revision>
      <el-alert v-if="revision.resumen.error" type="error" show-icon :closable="false" title="Hay errores: corrígelos en tu Excel y vuelve a subirlo. No se registró nada." />
      <el-alert v-if="revision.resumen.parecido" type="warning" show-icon :closable="false" title="Hay filas que se parecen a un movimiento ya registrado. Marca «Es otro» solo si de verdad falta; las demás no se registran." />
      <div class="flex flex-wrap items-center gap-2 text-sm" data-resumen-revision>
        <span class="text-gray-500">Archivo: <b>{{ archivo?.name }}</b></span>
        <template v-for="(n, k) in revision.resumen" :key="k"><el-tag v-if="n" size="small" :type="ESTADOS[k][1]">{{ ESTADOS[k][0] }}: {{ n }}</el-tag></template>
      </div>
      <el-table :data="revision.filas" border size="small" max-height="52vh" row-key="fila" data-tabla-revision>
        <el-table-column label="FILA" prop="fila" width="52" align="center" />
        <el-table-column label="ESTADO" width="100" align="center">
          <template #default="{ row }">
            <el-tag size="small" :type="ESTADOS[row.estado][1]">{{ ESTADOS[row.estado][0] }}</el-tag>
            <el-checkbox v-if="row.estado === 'parecido'" v-model="incluir[row.fila]" size="small" label="Es otro" :data-incluir="row.fila" />
          </template>
        </el-table-column>
        <el-table-column label="FECHA" width="92"><template #default="{ row }">{{ row.fecha ? fechaCorta(row.fecha) : '—' }}</template></el-table-column>
        <el-table-column label="CONCEPTO" min-width="240">
          <template #default="{ row }">
            <div class="leading-tight">{{ row.concepto || '—' }}</div>
            <div v-if="row.nota" class="text-xs leading-tight" :class="{ error: 'text-red-600', parecido: 'text-amber-600' }[row.estado] || 'text-gray-500'" data-nota>{{ row.nota }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ORIGEN" width="110" prop="origen" />
        <el-table-column label="OPERACIÓN" width="110" prop="operacion" />
        <el-table-column label="REFERENCIA" width="110" prop="referencia" />
        <el-table-column label="CARGO" width="95" align="right"><template #default="{ row }"><span class="text-red-600">{{ row.cargo ? dinero(row.cargo) : '' }}</span></template></el-table-column>
        <el-table-column label="ABONO" width="95" align="right"><template #default="{ row }"><span class="text-green-600">{{ row.abono ? dinero(row.abono) : '' }}</span></template></el-table-column>
      </el-table>
      <p v-if="nada && !revision.resumen.error" class="text-sm text-gray-500">No hay nada nuevo que registrar.</p>
    </div>

    <template #footer>
      <el-button v-if="revision" :icon="RefreshLeft" @click="otro">Elegir otro archivo</el-button>
      <el-button @click="visible = false">Cerrar</el-button>
      <el-button v-if="revision" type="success" :icon="Check" :disabled="!!revision.resumen.error || nada" :loading="guardando" data-registrar-excel @click="guardar">
        {{ registrar ? `Registrar ${registrar} ${registrar === 1 ? 'movimiento' : 'movimientos'}` : 'Guardar los datos' }}
      </el-button>
    </template>
  </el-dialog>
</template>
