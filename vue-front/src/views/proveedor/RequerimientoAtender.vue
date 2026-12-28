<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Back, Document, CircleCheck, ChatLineSquare } from '@element-plus/icons-vue'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'
import {
  verRequerimientoProveedor,
  atenderRequerimientoProveedor,
  observarRequerimientoProveedor,
  pdfRequerimientoProveedor,
} from '@/api/requerimientosProveedor'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora, cantidad } from '@/utils/requerimiento'

/**
 * Un requerimiento que Logística le envió al proveedor (hoja del usuario):
 * solo sus productos, con las columnas ATENDER (OK), COMENTARIO (si no
 * puede atenderlo) y REINGRESO DE ATENCIÓN (OK después de un comentario).
 * Se puede responder producto por producto, varios marcados o «Atender todo».
 * Un producto con OK ya no cambia.
 */
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const id = computed(() => Number(route.params.id))
const d = ref(null)
const cargando = ref(true)
const guardando = ref(false)
const marcados = ref([])
const tabla = ref(null)

// Ventana del comentario
const dlgComentario = ref(false)
const paraItems = ref([])
const comentario = ref('')

const aprobado = computed(() => authStore.proveedor?.estado === 'aprobado')
const puedeResponder = computed(() => d.value?.abierto && aprobado.value)
const faltan = computed(() => (d.value?.items || []).filter((i) => i.estado !== 'atendido'))
const marcadosObservados = computed(() => marcados.value.filter((i) => i.estado === 'observado').length)
const sePuedeMarcar = (it) => puedeResponder.value && it.estado !== 'atendido'

async function cargar() {
  cargando.value = true
  try {
    d.value = (await verRequerimientoProveedor(id.value)).data
  } catch (e) {
    ElMessage.error(e?.response?.status === 404 ? 'Ese requerimiento ya no está a tu cargo.' : e?.response?.data?.message || 'No se pudo abrir.')
    router.replace({ name: 'proveedor-requerimientos-atender' })
  } finally {
    cargando.value = false
  }
}

function error(e, texto) {
  const errs = e?.response?.data?.errors
  ElMessage.error(errs ? Object.values(errs)[0][0] : e?.response?.data?.message || texto)
  if ([404, 409, 422].includes(e?.response?.status)) cargar()
}

async function atender(items, titulo) {
  const todos = items === null
  const lista = todos ? faltan.value : items
  const reingresos = lista.filter((i) => i.estado === 'observado').length
  const nombres = lista.map((i) => `${i.item}. ${i.descripcion}`)
  try {
    await ElMessageBox.confirm(
      `<p>Confirmas que <b>atenderás</b> ${lista.length === 1 ? 'este producto' : `estos ${lista.length} productos`} del requerimiento ${d.value.numero}:</p>` +
        `<ul class="list-disc pl-5 mt-1">${nombres.map((n) => `<li>${n}</li>`).join('')}</ul>` +
        (reingresos ? `<p class="mt-2">${reingresos === 1 ? 'Uno tenía comentario: queda como «reingreso de atención».' : `${reingresos} tenían comentario: quedan como «reingreso de atención».`}</p>` : '') +
        '<p class="mt-2">Después del OK ya no se puede cambiar.</p>',
      titulo,
      { confirmButtonText: 'OK, atender', cancelButtonText: 'Volver', type: 'info', dangerouslyUseHTMLString: true }
    )
  } catch {
    return
  }
  guardando.value = true
  try {
    const r = await atenderRequerimientoProveedor(id.value, todos ? null : items.map((i) => i.id))
    d.value = r.data
    ElMessage.success(r.message)
    tabla.value?.clearSelection()
  } catch (e) {
    error(e, 'No se pudo guardar el OK.')
  } finally {
    guardando.value = false
  }
}

function abrirComentario(items) {
  paraItems.value = items
  comentario.value = items.length === 1 && items[0].comentario ? items[0].comentario : ''
  dlgComentario.value = true
}

async function observar() {
  if (!comentario.value.trim()) {
    ElMessage.warning('Escribe el comentario: por qué no puedes atenderlo.')
    return
  }
  guardando.value = true
  try {
    const r = await observarRequerimientoProveedor(id.value, paraItems.value.map((i) => i.id), comentario.value)
    d.value = r.data
    dlgComentario.value = false
    ElMessage.success(r.message)
    tabla.value?.clearSelection()
  } catch (e) {
    error(e, 'No se pudo guardar el comentario.')
  } finally {
    guardando.value = false
  }
}

async function pdf() {
  try {
    await abrirPdf(() => pdfRequerimientoProveedor(id.value), `requerimiento-${d.value.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  }
}

watch(id, cargar)
onMounted(() => {
  cargar()
  authStore.fetchUser().catch(() => {}) // por si Logística cambió su estado
})
</script>

<template>
  <ProveedorLayout>
    <div v-loading="cargando" class="min-h-[300px]">
      <template v-if="d">
        <div class="mb-3 flex flex-wrap items-center gap-3">
          <el-button :icon="Back" @click="router.push({ name: 'proveedor-requerimientos-atender' })">Mis requerimientos</el-button>
          <h2 class="text-lg font-semibold text-brand-primary dark:text-white">
            Requerimiento <span class="font-mono">{{ d.numero }}</span>
          </h2>
          <el-tag v-if="!faltan.length" type="success" data-estado>Atendido</el-tag>
          <el-tag v-else type="warning" data-estado>{{ faltan.length }} {{ faltan.length === 1 ? 'producto' : 'productos' }} por atender</el-tag>
          <div class="flex-1" />
          <el-button :icon="Document" data-pdf @click="pdf">Descargar PDF</el-button>
        </div>

        <div class="mb-3 grid gap-x-6 gap-y-1 text-sm text-gray-600 dark:text-gray-300 sm:grid-cols-2 lg:grid-cols-3">
          <div><span class="text-gray-400">Empresa:</span> {{ d.empresa?.razon_social }}</div>
          <div><span class="text-gray-400">Área:</span> {{ d.area_nombre }}</div>
          <div><span class="text-gray-400">Proyecto:</span> {{ d.proyecto ? `${d.proyecto.codigo} — ${d.proyecto.nombre}` : 'CORPORATIVO' }}</div>
          <div><span class="text-gray-400">Fecha:</span> {{ fechaCorta(d.fecha) }} · {{ d.tipo }}</div>
          <div><span class="text-gray-400">Recibido:</span> {{ fechaHora(d.recibido_en).texto }}</div>
          <div v-if="d.actualizado_en"><span class="text-gray-400">Último envío:</span> {{ fechaHora(d.actualizado_en).texto }}</div>
        </div>

        <el-alert v-if="!aprobado && d.abierto" type="warning" :closable="false" show-icon class="mb-3"
          title="Tu cuenta está pendiente de aprobación por Logística: puedes ver y descargar, pero responderás cuando la aprueben." />
        <el-alert v-else-if="!faltan.length" type="success" :closable="false" show-icon class="mb-3" title="Ya diste OK a todos tus productos de este requerimiento. ¡Gracias!" />
        <el-alert v-else-if="puedeResponder" type="info" :closable="false" show-icon class="mb-3">
          Presiona <b>OK</b> en ATENDER si atenderás el producto. Si no puedes, presiona <b>Comentar</b> y explica por qué.
          Si después sí puedes atenderlo, presiona <b>OK</b> en REINGRESO DE ATENCIÓN. También puedes marcar varios productos.
        </el-alert>

        <div v-if="puedeResponder && faltan.length" class="mb-2 flex flex-wrap items-center gap-2">
          <el-button type="success" :icon="CircleCheck" :loading="guardando" data-atender-todo @click="atender(null, 'Atender todo')">
            Atender todo ({{ faltan.length }})
          </el-button>
          <el-button type="primary" plain :disabled="!marcados.length" data-ok-marcados @click="atender(marcados, 'Atender los marcados')">
            OK a los marcados ({{ marcados.length }})
          </el-button>
          <el-button type="danger" plain :icon="ChatLineSquare" :disabled="!marcados.length" data-comentar-marcados @click="abrirComentario(marcados)">
            Comentario a los marcados ({{ marcados.length }})
          </el-button>
          <span v-if="marcadosObservados" class="text-xs text-gray-500">{{ marcadosObservados }} marcado(s) ya tienen comentario.</span>
        </div>

        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
          <!-- key: al quitar la columna de casillas, la tabla se rehace (si no, los colores de columna quedan corridos) -->
          <el-table ref="tabla" :key="puedeResponder && faltan.length ? 'responder' : 'ver'" :data="d.items" row-key="id" border class="tabla-excel" @selection-change="(s) => (marcados = s)">
            <el-table-column v-if="puedeResponder && faltan.length" type="selection" width="42" :selectable="sePuedeMarcar" />
            <el-table-column label="ITEM" prop="item" width="58" align="center" />
            <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="170" />
            <el-table-column label="UNIDAD DE MEDIDA" width="100"><template #default="{ row }">{{ row.unidad_medida?.nombre }}</template></el-table-column>
            <el-table-column label="CANTIDAD" width="100" align="right"><template #default="{ row }">{{ cantidad(row.cantidad) }}</template></el-table-column>
            <el-table-column label="CENTRO DE COSTO" min-width="170"><template #default="{ row }"><span class="whitespace-pre-line" data-centro-costo>{{ row.centro_costo }}</span></template></el-table-column>
            <el-table-column label="OBSERVACIONES" prop="observaciones" min-width="140" />
            <el-table-column label="FASE" width="62" align="center"><template #default="{ row }">{{ row.fase?.codigo }}</template></el-table-column>
            <el-table-column label="ATENDER" width="100" align="center" class-name="col-atender">
              <template #default="{ row }">
                <span v-if="row.estado === 'atendido' && !row.reingreso" class="font-bold" :data-ok="row.item">OK</span>
                <el-button v-else-if="row.estado === 'enviado' && puedeResponder" size="small" type="primary" :loading="guardando" :data-atender="row.item" @click="atender([row], 'Atender')">OK</el-button>
              </template>
            </el-table-column>
            <el-table-column label="COMENTARIO" min-width="200">
              <template #default="{ row }">
                <div v-if="row.comentario" class="text-xs" :class="row.estado === 'observado' ? 'text-red-600 dark:text-red-400' : 'text-gray-400'" :data-comentario="row.item">
                  {{ row.comentario }}
                </div>
                <el-button v-if="row.estado !== 'atendido' && puedeResponder" size="small" link type="danger" :data-comentar="row.item" @click="abrirComentario([row])">
                  {{ row.comentario ? 'Cambiar comentario' : 'Comentar' }}
                </el-button>
              </template>
            </el-table-column>
            <el-table-column label="REINGRESO DE ATENCIÓN" width="130" align="center" class-name="col-reingreso">
              <template #default="{ row }">
                <span v-if="row.estado === 'atendido' && row.reingreso" class="font-bold" :data-reingreso-ok="row.item">OK</span>
                <el-button v-else-if="row.estado === 'observado' && puedeResponder" size="small" type="success" :loading="guardando" :data-reingreso="row.item" @click="atender([row], 'Reingreso de atención')">OK</el-button>
              </template>
            </el-table-column>
          </el-table>
        </div>
      </template>
    </div>

    <el-dialog v-model="dlgComentario" width="520px" :title="paraItems.length === 1 ? `Comentario del producto ${paraItems[0]?.item}` : `Comentario para ${paraItems.length} productos`">
      <p class="mb-2 text-sm text-gray-600 dark:text-gray-300">
        {{ paraItems.map((i) => `${i.item}. ${i.descripcion}`).join(' · ') }}
      </p>
      <el-input v-model="comentario" type="textarea" :rows="3" maxlength="300" show-word-limit
        placeholder="Ej.: NO CONTAMOS CON ESE MATERIAL POR EL MOMENTO" class="comentario-mayus" data-texto-comentario />
      <p class="mt-2 text-xs text-gray-400">Logística verá tu comentario y podrá enviar el producto a otro proveedor.</p>
      <template #footer>
        <el-button @click="dlgComentario = false">Volver</el-button>
        <el-button type="danger" :loading="guardando" data-guardar-comentario @click="observar">Guardar comentario</el-button>
      </template>
    </el-dialog>
  </ProveedorLayout>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-excel :deep(th.col-atender.el-table__cell),
.tabla-excel :deep(td.col-atender) {
  background-color: #00b0f0 !important;
  color: #000;
}
.tabla-excel :deep(th.col-reingreso.el-table__cell) {
  background-color: #00b050 !important;
}
.comentario-mayus :deep(textarea) {
  text-transform: uppercase;
}
</style>
