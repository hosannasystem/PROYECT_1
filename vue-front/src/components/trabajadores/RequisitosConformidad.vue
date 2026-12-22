<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { CircleCheck, Warning, Unlock } from '@element-plus/icons-vue'
import {
  requisitosTrabajador, marcarRequisitoTrabajador, observarFichaTrabajador, darConformidadTrabajador, quitarConformidadTrabajador,
} from '@/api/trabajadores'

/**
 * «Requisitos y conformidad» de un trabajador (dentro de su ficha).
 * Recursos Humanos marca los requisitos que entregó EN FÍSICO, observa la
 * ficha (el trabajador ve qué corregir), da la conformidad (ficha completa
 * + todos los requisitos activos) o la quita con un motivo. Con la
 * conformidad la ficha queda cerrada para el trabajador.
 * Administradores y gerente solo ven.
 */
const props = defineProps({
  quien: { type: String, default: 'empleado' },
  trabajadorId: { type: Number, required: true },
})
const emit = defineEmits(['cambio'])

const cargando = ref(true)
const trabajando = ref(false)
const d = ref(null)
const conforme = computed(() => d.value?.revision?.estado === 'conforme')
const puedeEditar = computed(() => !!d.value?.puede_editar)
const TIPO = { pendiente: 'warning', observado: 'danger', conforme: 'success' }

const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')

function aplicar(r) {
  d.value = r
  emit('cambio', r.revision)
}

async function cargar() {
  cargando.value = true
  try {
    aplicar(await requisitosTrabajador(props.quien, props.trabajadorId))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los requisitos.')
  } finally {
    cargando.value = false
  }
}

async function hacer(accion) {
  trabajando.value = true
  try {
    const r = await accion()
    aplicar(r)
    ElMessage.success(r.message)
    return true
  } catch (e) {
    const errs = e?.response?.data?.errors
    ElMessage({ type: 'error', message: (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message || 'No se pudo guardar.', duration: 7000, showClose: true })
    return false
  } finally {
    trabajando.value = false
  }
}

const marcar = (req, recibido) => hacer(() => marcarRequisitoTrabajador(props.trabajadorId, req.id, recibido))

async function conformidad() {
  try {
    await ElMessageBox.confirm('Con la conformidad, el trabajador ya no podrá cambiar su ficha (tú sí). ¿Das la conformidad?', 'Dar conformidad', {
      confirmButtonText: 'Dar conformidad', cancelButtonText: 'Cancelar', type: 'success',
    })
  } catch {
    return
  }
  await hacer(() => darConformidadTrabajador(props.trabajadorId))
}

// Observar o quitar la conformidad: los dos piden un texto que verá el trabajador.
const dialogo = ref(null) // 'observar' | 'quitar'
const texto = ref('')
function abrir(tipo) {
  dialogo.value = tipo
  texto.value = ''
}
async function enviarTexto() {
  const ok = await hacer(() => (dialogo.value === 'observar' ? observarFichaTrabajador(props.trabajadorId, texto.value) : quitarConformidadTrabajador(props.trabajadorId, texto.value)))
  if (ok) dialogo.value = null
}

onMounted(cargar)
</script>

<template>
  <div v-loading="cargando" class="min-h-[200px]" data-requisitos>
    <template v-if="d">
      <!-- Estado de la revisión -->
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <span class="text-sm font-semibold">Revisión de Recursos Humanos:</span>
        <el-tag :type="TIPO[d.revision.estado]" size="large" data-revision>{{ d.revision.estado_texto }}</el-tag>
        <span v-if="d.revision.revisado_nombre" class="text-xs text-gray-500">{{ d.revision.revisado_nombre }} · {{ fechaHora(d.revision.revisado_en) }}</span>
      </div>
      <el-alert v-if="d.revision.observacion" :type="d.revision.estado === 'observado' ? 'error' : 'info'" :closable="false" show-icon class="!mb-3" data-observacion
        :title="d.revision.estado === 'observado' ? 'Observación (el trabajador la ve):' : 'Última observación (el trabajador ya corrigió su ficha):'" :description="d.revision.observacion" />

      <!-- Requisitos -->
      <div class="font-semibold text-sm mb-1">Requisitos entregados en físico</div>
      <p class="text-xs text-gray-500 mb-2">Marca cada requisito cuando el trabajador te entregue la copia. La lista se arma en «Configuración de RRHH».</p>
      <el-empty v-if="!d.requisitos.length" description="No hay requisitos en «Configuración de RRHH»." :image-size="60" />
      <el-table v-else :data="d.requisitos" border size="small" class="mb-4" data-tabla="requisitos">
        <el-table-column label="N.°" prop="numero" width="55" align="center" />
        <el-table-column label="Requisito" min-width="220">
          <template #default="{ row }">
            {{ row.nombre }}
            <el-tag v-if="!row.activo" size="small" type="info" class="ml-1">ya no se pide</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Entregado" width="110" align="center">
          <template #default="{ row }">
            <el-checkbox :model-value="row.recibido" :disabled="!puedeEditar || conforme || trabajando || (!row.activo && !row.recibido)"
              :data-requisito="row.nombre" @change="(v) => marcar(row, v)" />
          </template>
        </el-table-column>
        <el-table-column label="Recibido por" min-width="200">
          <template #default="{ row }"><span v-if="row.recibido" class="text-xs text-gray-500">{{ row.recibido_nombre }} · {{ fechaHora(row.recibido_en) }}</span></template>
        </el-table-column>
      </el-table>

      <!-- Conformidad -->
      <div v-if="!conforme" class="mb-3" data-falta>
        <el-alert v-if="d.falta.length" type="warning" :closable="false" show-icon title="Para dar la conformidad falta:">
          <ul class="list-disc pl-4 mt-1"><li v-for="f in d.falta" :key="f">{{ f }}</li></ul>
        </el-alert>
        <el-alert v-else type="success" :closable="false" show-icon title="La ficha está completa y entregó todos los requisitos: ya puedes dar la conformidad." />
      </div>
      <el-alert v-else type="success" :closable="false" show-icon class="!mb-3" data-conforme
        title="Conforme: la ficha está cerrada para el trabajador." description="Tú puedes seguir corrigiéndola. Para cambiar los requisitos u observarla, quita primero la conformidad." />

      <div v-if="puedeEditar" class="flex flex-wrap gap-2">
        <template v-if="!conforme">
          <el-button type="success" :icon="CircleCheck" :disabled="!d.puede_conformidad" :loading="trabajando" data-boton="dar-conformidad" @click="conformidad">Dar conformidad</el-button>
          <el-button type="danger" plain :icon="Warning" :disabled="trabajando" data-boton="observar" @click="abrir('observar')">Observar la ficha</el-button>
        </template>
        <el-button v-else type="warning" plain :icon="Unlock" :disabled="trabajando" data-boton="quitar-conformidad" @click="abrir('quitar')">Quitar conformidad</el-button>
      </div>
    </template>

    <el-dialog :model-value="!!dialogo" :title="dialogo === 'observar' ? 'Observar la ficha' : 'Quitar la conformidad'" width="460px" append-to-body data-dialogo="texto-revision" @close="dialogo = null">
      <p class="text-sm text-gray-500 mb-2">
        {{ dialogo === 'observar' ? 'Escribe qué debe corregir el trabajador. Lo verá en «Mi ficha» y en «Mis requisitos».' : 'Escribe el motivo. La ficha se vuelve a abrir para el trabajador, que verá el motivo.' }}
      </p>
      <el-input v-model="texto" type="textarea" :rows="3" maxlength="500" show-word-limit
        :placeholder="dialogo === 'observar' ? 'Ej.: Corrige tu dirección: falta el número.' : 'Ej.: Falta corregir el número de cuenta.'" data-campo="texto-revision" />
      <template #footer>
        <el-button @click="dialogo = null">Cancelar</el-button>
        <el-button :type="dialogo === 'observar' ? 'danger' : 'warning'" :loading="trabajando" data-boton="enviar-revision" @click="enviarTexto">
          {{ dialogo === 'observar' ? 'Observar' : 'Quitar conformidad' }}
        </el-button>
      </template>
    </el-dialog>
  </div>
</template>
