<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Back, Document, Promotion, Search, Close, ChatDotRound, Message, User, Box } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import RepartoPartidas from '@/components/RepartoPartidas.vue'
import OrdenMomento from '@/components/OrdenMomento.vue'
import { verEnvioRequerimiento, proveedoresParaEnviar, enviarRequerimiento, whatsappEnvio, correoEnvio, pdfRequerimiento } from '@/api/requerimientos'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora, cantidad, ESTADO_TIPO, ESTADO_CLASE, estadoVer, RESPUESTA_TIPO } from '@/utils/requerimiento'
import { TRASLADO_TIPO } from '@/utils/trasladoAlmacen'

/**
 * «Proceso para el envío de requerimiento a proveedor» (hoja del usuario):
 * 2) ver los productos; 3-4) «Seleccionar proveedor» de cada producto (o de
 * varios marcados), buscando por RUC; la columna ATENDER muestra OK en los
 * productos designados; 5) enviar: sale un correo a cada proveedor con el
 * PDF de sus productos (si el gerente configuró el «Correo de envío») y se
 * avisa por WhatsApp.
 * Un producto observado o sin respuesta se puede enviar a otro proveedor.
 * «Atender desde almacén»: en vez de un proveedor, se pide llevar el
 * material desde el stock de un almacén (abre «Movimiento entre almacenes»).
 */
const route = useRoute()
const router = useRouter()
const id = computed(() => Number(route.params.id))
const d = ref(null)
const cargando = ref(true)
const enviando = ref(false)
const elegidos = ref({}) // item_id → proveedor elegido (aún sin enviar)
const marcados = ref([]) // filas marcadas con la casilla
const tabla = ref(null)

// Ventana «Seleccionar proveedor»
const dlgProv = ref(false)
const paraItems = ref([]) // ids de los productos a los que se asigna
const buscar = ref('')
const proveedores = ref([])
const rubros = ref([])
const rubroId = ref(null)
const buscando = ref(false)

// Ventana «Avisar a los proveedores» (después de enviar)
const dlgAviso = ref(false)
const recienEnviados = ref([])
const abriendoWa = ref(null)
const enviandoCorreo = ref(null)
const avisoCorreo = ref(null) // { configurado, enviados, errores } del último envío

const pendientes = computed(() => Object.keys(elegidos.value).length)
const porProveedor = computed(() => {
  const g = {}
  for (const [itemId, p] of Object.entries(elegidos.value)) {
    g[p.id] ??= { proveedor: p, items: [] }
    g[p.id].items.push(d.value.items.find((i) => i.id === Number(itemId))?.item)
  }
  return Object.values(g)
})

async function cargar() {
  cargando.value = true
  try {
    d.value = (await verEnvioRequerimiento(id.value)).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el requerimiento.')
    router.replace({ name: 'empleado-requerimientos' })
  } finally {
    cargando.value = false
  }
}

const sePuede = (it) => d.value?.se_puede_enviar && it.se_puede_enviar
const desdeAlmacen = (it) => router.push({ name: 'empleado-traslado-nuevo', query: { item: it.id } })

function abrirProveedores(ids) {
  paraItems.value = ids
  buscar.value = ''
  rubroId.value = null
  dlgProv.value = true
  cargarProveedores()
}
let espera = null
watch([buscar, rubroId], () => {
  clearTimeout(espera)
  espera = setTimeout(cargarProveedores, 300)
})
let pedido = 0 // si llega tarde una búsqueda vieja, no tapa a la nueva
async function cargarProveedores() {
  const n = ++pedido
  buscando.value = true
  try {
    const r = await proveedoresParaEnviar(buscar.value.trim(), rubroId.value)
    if (n !== pedido) return
    proveedores.value = r.data
    rubros.value = r.rubros
  } catch {
    if (n === pedido) ElMessage.error('No se pudo cargar la lista de proveedores.')
  } finally {
    if (n === pedido) buscando.value = false
  }
}

function elegir(p) {
  const nuevos = { ...elegidos.value }
  let iguales = 0
  for (const itemId of paraItems.value) {
    const it = d.value.items.find((i) => i.id === itemId)
    if (it.asignacion?.proveedor.id === p.id) {
      iguales++ // ya está enviado a ese mismo proveedor
      delete nuevos[itemId]
    } else {
      nuevos[itemId] = p
    }
  }
  elegidos.value = nuevos
  dlgProv.value = false
  tabla.value?.clearSelection()
  if (iguales) ElMessage.info(iguales === 1 ? 'Ese producto ya está enviado a ese proveedor.' : `${iguales} productos ya están enviados a ese proveedor.`)
}
function quitar(itemId) {
  const nuevos = { ...elegidos.value }
  delete nuevos[itemId]
  elegidos.value = nuevos
}

/** Marca todos los productos que aún no tienen proveedor ni uno elegido (atajo: «todos»). */
function marcarSinProveedor() {
  tabla.value?.clearSelection()
  d.value.items.filter((i) => !i.asignacion && !elegidos.value[i.id] && sePuede(i)).forEach((i) => tabla.value?.toggleRowSelection(i, true))
}

async function enviar() {
  const lista = porProveedor.value.map((g) => `${g.proveedor.razon_social}: ${g.items.length === 1 ? 'producto' : 'productos'} ${g.items.join(', ')}`)
  try {
    await ElMessageBox.confirm(
      `<p>Se enviará el requerimiento ${d.value.numero}:</p><ul class="list-disc pl-5 mt-1">${lista.map((l) => `<li>${l}</li>`).join('')}</ul><p class="mt-2">Cada proveedor lo verá en su portal.</p>`,
      'Enviar a proveedores',
      { confirmButtonText: 'Enviar', cancelButtonText: 'Volver', type: 'info', dangerouslyUseHTMLString: true }
    )
  } catch {
    return
  }
  enviando.value = true
  try {
    const asignaciones = Object.entries(elegidos.value).map(([itemId, p]) => ({ item_id: Number(itemId), proveedor_id: p.id }))
    const r = await enviarRequerimiento(id.value, asignaciones)
    d.value = r.data
    elegidos.value = {}
    ElMessage.success(r.message)
    avisoCorreo.value = r.correo || null
    recienEnviados.value = d.value.envios.filter((e) => r.envios.includes(e.id))
    dlgAviso.value = recienEnviados.value.length > 0
  } catch (e) {
    const errs = e?.response?.data?.errors
    ElMessage.error(errs ? Object.values(errs)[0][0] : e?.response?.data?.message || 'No se pudo enviar.')
    if (e?.response?.status === 409) cargar()
  } finally {
    enviando.value = false
  }
}

async function reenviarCorreo(envio) {
  enviandoCorreo.value = envio.id
  try {
    const r = await correoEnvio(id.value, envio.id)
    d.value = r.data
    recienEnviados.value = recienEnviados.value.map((e) => d.value.envios.find((x) => x.id === e.id) || e)
    ElMessage.success(r.message)
  } catch (e) {
    const errs = e?.response?.data?.errors
    ElMessage.error(errs ? Object.values(errs)[0][0] : e?.response?.data?.message || 'No se pudo enviar el correo.')
    if (e?.response?.status === 422) cargar()
  } finally {
    enviandoCorreo.value = null
  }
}

async function avisarWhatsapp(envio) {
  // Se abre la pestaña antes de esperar al servidor (si no, el navegador la bloquea).
  const ventana = window.open('', '_blank')
  abriendoWa.value = envio.id
  try {
    const r = await whatsappEnvio(id.value, envio.id)
    if (ventana) ventana.location.href = r.url
    else window.location.href = r.url
    envio.whatsapp_en = r.whatsapp_en
    const enLista = d.value.envios.find((e) => e.id === envio.id)
    if (enLista) enLista.whatsapp_en = r.whatsapp_en
  } catch (e) {
    ventana?.close()
    const errs = e?.response?.data?.errors
    ElMessage.error(errs ? Object.values(errs)[0][0] : 'No se pudo abrir WhatsApp.')
  } finally {
    abriendoWa.value = null
  }
}

async function pdf() {
  try {
    await abrirPdf(() => pdfRequerimiento('empleado', id.value), `requerimiento-${d.value.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  }
}

onBeforeRouteLeave(async () => {
  if (!pendientes.value) return true
  try {
    await ElMessageBox.confirm('Elegiste proveedores que aún no enviaste. Si sales, se pierden.', 'Sin enviar', {
      confirmButtonText: 'Salir sin enviar',
      cancelButtonText: 'Quedarme',
      type: 'warning',
    })
    return true
  } catch {
    return false
  }
})
watch(id, cargar)
onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div v-loading="cargando" class="min-h-[300px]">
      <template v-if="d">
        <div class="mb-3 flex flex-wrap items-center gap-3">
          <el-button :icon="Back" @click="router.push({ name: 'empleado-requerimientos' })">Requerimientos</el-button>
          <h2 class="text-lg font-semibold text-brand-primary dark:text-white">
            Enviar requerimiento <span class="font-mono">{{ d.numero }}</span> a proveedor
          </h2>
          <el-tag :type="ESTADO_TIPO[estadoVer(d)]" :class="ESTADO_CLASE[estadoVer(d)]" data-seguimiento>{{ d.seguimiento_texto }}</el-tag>
          <div class="flex-1" />
          <el-button :icon="Document" @click="pdf">PDF</el-button>
        </div>

        <div class="mb-3 grid gap-x-6 gap-y-1 text-sm text-gray-600 dark:text-gray-300 sm:grid-cols-2 lg:grid-cols-4">
          <div><span class="text-gray-400">Área:</span> {{ d.area_nombre }}</div>
          <div><span class="text-gray-400">Proyecto:</span> {{ d.proyecto ? `${d.proyecto.codigo} — ${d.proyecto.nombre}` : 'CORPORATIVO' }}</div>
          <div><span class="text-gray-400">Solicitante:</span> {{ d.solicitante_nombre }}</div>
          <div><span class="text-gray-400">Fecha:</span> {{ fechaCorta(d.fecha) }} · {{ d.tipo_requerimiento?.nombre }}</div>
        </div>

        <OrdenMomento :req="d" @cambiado="(x) => (d = x)" />

        <!-- Comentarios del gerente y del administrador corporativo -->
        <div v-if="d.comentarios.length" class="mb-3 rounded-xl bg-amber-50 dark:bg-amber-900/20 ring-1 ring-amber-200 dark:ring-amber-800 p-3" data-comentarios>
          <div class="mb-1 flex items-center gap-1 text-sm font-semibold text-amber-800 dark:text-amber-300"><el-icon><ChatDotRound /></el-icon> Comentarios</div>
          <div v-for="c in d.comentarios" :key="c.id" class="text-sm">
            <span class="font-semibold">{{ c.cargo }}</span> ({{ c.nombre }}, {{ fechaHora(c.created_at).texto }}): {{ c.texto }}
          </div>
        </div>

        <el-alert v-if="!d.se_puede_enviar" type="success" :closable="false" show-icon class="mb-3" title="Todos los productos ya fueron atendidos por sus proveedores." />
        <el-alert v-else type="info" :closable="false" show-icon class="mb-3">
          Marca los productos (o presiona «Marcar los que no tienen proveedor»), presiona <strong>Seleccionar proveedor</strong> y luego <strong>Enviar a proveedores</strong>.
          Para cambiar de proveedor un producto observado o sin respuesta, elige otro proveedor en esa fila.
        </el-alert>

        <div v-if="d.se_puede_enviar" class="mb-2 flex flex-wrap items-center gap-2">
          <el-button @click="marcarSinProveedor">Marcar los que no tienen proveedor</el-button>
          <el-button type="primary" plain :icon="User" :disabled="!marcados.length" data-elegir-marcados @click="abrirProveedores(marcados.map((i) => i.id))">
            Seleccionar proveedor para los marcados ({{ marcados.length }})
          </el-button>
        </div>

        <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
          <el-table ref="tabla" :data="d.items" row-key="id" border class="tabla-excel" @selection-change="(s) => (marcados = s)">
            <el-table-column v-if="d.se_puede_enviar" type="selection" width="42" :selectable="sePuede" />
            <el-table-column label="ITEM" prop="item" width="58" align="center" />
            <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="160" />
            <el-table-column label="UNIDAD DE MEDIDA" width="95"><template #default="{ row }">{{ row.unidad_medida?.nombre }}</template></el-table-column>
            <el-table-column label="CANTIDAD" width="102" align="right"><template #default="{ row }">{{ cantidad(row.cantidad) }}</template></el-table-column>
            <el-table-column label="CENTRO DE COSTO" min-width="230"><template #default="{ row }"><span class="whitespace-pre-line" data-centro-costo>{{ row.centro_costo }}</span><RepartoPartidas v-if="row.repartos?.length" :repartos="row.repartos" :total="row.cantidad" :con-obra="!d.proyecto" /></template></el-table-column>
            <el-table-column label="OBSERVACIONES" prop="observaciones" min-width="145" />
            <el-table-column label="FASE" width="62" align="center"><template #default="{ row }">{{ row.fase?.codigo }}</template></el-table-column>
            <el-table-column label="ATENDER" width="98" align="center" class-name="col-atender">
              <template #default="{ row }">
                <span v-if="elegidos[row.id] || (row.asignacion && row.asignacion.estado !== 'observado')" class="font-bold" :data-atender="row.item">OK</span>
              </template>
            </el-table-column>
            <el-table-column label="PROVEEDOR" min-width="240">
              <template #default="{ row }">
                <div v-if="elegidos[row.id]" class="flex items-center gap-1" :data-elegido="row.item">
                  <el-tag type="warning" size="small">Sin enviar</el-tag>
                  <span class="font-medium">{{ elegidos[row.id].razon_social }}</span>
                  <el-button :icon="Close" link size="small" title="Quitar" @click="quitar(row.id)" />
                </div>
                <div v-else-if="row.asignacion" :data-proveedor="row.item">
                  <span class="font-medium">{{ row.asignacion.proveedor.razon_social }}</span>
                  <span class="text-xs text-gray-400 ml-1">RUC {{ row.asignacion.proveedor.ruc }}</span>
                </div>
                <div v-for="a in row.anteriores" :key="a.id" class="text-xs text-gray-400">
                  Antes: {{ a.proveedor.razon_social }}<span v-if="a.comentario"> («{{ a.comentario }}»)</span>
                </div>
                <el-button v-if="sePuede(row)" size="small" link type="primary" :data-seleccionar="row.item" @click="abrirProveedores([row.id])">
                  {{ row.asignacion || elegidos[row.id] ? 'Cambiar proveedor' : 'Seleccionar proveedor' }}
                </el-button>
              </template>
            </el-table-column>
            <el-table-column label="ALMACÉN" min-width="150">
              <template #default="{ row }">
                <div v-for="t in row.traslados" :key="t.id" class="text-xs" :data-traslado="row.item">
                  {{ t.origen }} → {{ t.destino }}: {{ cantidad(t.cantidad) }} <el-tag :type="TRASLADO_TIPO[t.estado]" size="small">{{ t.estado_texto }}</el-tag>
                </div>
                <el-button v-if="d.se_puede_enviar" size="small" link type="primary" :icon="Box" :data-desde-almacen="row.item" @click="desdeAlmacen(row)">Atender desde almacén</el-button>
              </template>
            </el-table-column>
            <el-table-column label="RESPUESTA DEL PROVEEDOR" min-width="150">
              <template #default="{ row }">
                <template v-if="row.asignacion">
                  <el-tag :type="RESPUESTA_TIPO[row.asignacion.estado]" size="small">
                    {{ row.asignacion.estado === 'enviado' ? 'Sin respuesta' : row.asignacion.estado === 'atendido' ? (row.asignacion.reingreso ? 'OK (reingreso)' : 'OK') : row.asignacion.estado_texto }}
                  </el-tag>
                  <div v-if="row.asignacion.estado === 'observado'" class="text-xs text-red-600 dark:text-red-400 mt-0.5">{{ row.asignacion.comentario }}</div>
                </template>
              </template>
            </el-table-column>
          </el-table>
        </div>

        <!-- Lo elegido y aún no enviado -->
        <div v-if="pendientes" class="mt-3 rounded-xl bg-blue-50 dark:bg-blue-900/20 ring-1 ring-blue-200 dark:ring-blue-800 p-3 flex flex-wrap items-center gap-3" data-por-enviar>
          <div class="text-sm">
            <div class="font-semibold mb-0.5">Por enviar</div>
            <div v-for="g in porProveedor" :key="g.proveedor.id">
              {{ g.proveedor.razon_social }}: {{ g.items.length === 1 ? 'producto' : 'productos' }} {{ g.items.join(', ') }}
            </div>
          </div>
          <div class="flex-1" />
          <el-button @click="elegidos = {}">Deshacer</el-button>
          <el-button type="primary" :icon="Promotion" :loading="enviando" data-enviar-proveedores @click="enviar">Enviar a proveedores</el-button>
        </div>

        <!-- Proveedores a los que ya se envió -->
        <h3 v-if="d.envios.length" class="mt-5 mb-2 font-semibold text-brand-primary dark:text-white">Proveedores a los que se envió</h3>
        <div class="grid gap-3 md:grid-cols-2">
          <div v-for="e in d.envios" :key="e.id" class="rounded-xl bg-white dark:bg-gray-900 ring-1 ring-gray-200 dark:ring-gray-800 p-3 text-sm" :data-envio="e.proveedor.ruc">
            <div class="font-semibold">{{ e.proveedor.razon_social }} <span class="text-xs text-gray-400 font-normal">{{ e.proveedor.codigo_texto }} · RUC {{ e.proveedor.ruc }}</span></div>
            <div class="text-gray-500">
              {{ e.productos }} {{ e.productos === 1 ? 'producto' : 'productos' }}:
              <span class="text-green-700 dark:text-green-400">{{ e.atendidos }} con OK</span><template v-if="e.observados">, <span class="text-red-600">{{ e.observados }} observado(s)</span></template>
            </div>
            <div class="text-xs text-gray-400">
              Enviado el {{ fechaHora(e.enviado_en).texto }}<template v-if="e.reenviado_en"> · último envío {{ fechaHora(e.reenviado_en).texto }}</template> · por {{ e.logistico }}
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-2">
              <el-button size="small" class="btn-wa" :loading="abriendoWa === e.id" :disabled="!e.whatsapp_valido" @click="avisarWhatsapp(e)">WhatsApp</el-button>
              <el-tooltip :disabled="d.correo_configurado" content="El gerente aún no configuró el «Correo de envío»" placement="top">
                <span><el-button size="small" :icon="Message" :disabled="!d.correo_configurado" :loading="enviandoCorreo === e.id" :data-correo-envio="e.proveedor.ruc" @click="reenviarCorreo(e)">{{ e.correo_enviado_en ? 'Reenviar correo' : 'Correo' }}</el-button></span>
              </el-tooltip>
              <span v-if="!e.whatsapp_valido" class="text-xs text-red-500">Celular no válido: {{ e.proveedor.celular }}</span>
              <span v-else-if="e.whatsapp_en" class="text-xs text-gray-400">WhatsApp abierto el {{ fechaHora(e.whatsapp_en).texto }}</span>
            </div>
            <div class="mt-1 text-xs" :data-estado-correo="e.proveedor.ruc">
              <span v-if="e.correo_error" class="text-red-600 dark:text-red-400">Correo no enviado: {{ e.correo_error }}</span>
              <span v-else-if="e.correo_enviado_en" class="text-green-700 dark:text-green-400">Correo enviado a {{ e.proveedor.correo }} el {{ fechaHora(e.correo_enviado_en).texto }}</span>
            </div>
          </div>
        </div>
      </template>
    </div>

    <!-- Paso 3-4: seleccionar el proveedor -->
    <el-dialog v-model="dlgProv" width="640px" :title="paraItems.length === 1 ? 'Seleccionar proveedor' : `Seleccionar proveedor para ${paraItems.length} productos`">
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar por RUC, nombre o código (PRO001)" class="mb-2" data-buscar-ruc />
      <el-select v-model="rubroId" clearable placeholder="Todos los rubros" class="mb-2 w-full" data-filtro-rubro><el-option v-for="r in rubros" :key="r.id" :label="r.nombre" :value="r.id" /></el-select>
      <el-table :data="proveedores" v-loading="buscando" border max-height="380" class="tabla-excel" empty-text="No hay proveedores aprobados con ese dato." @row-click="elegir">
        <el-table-column label="ITEM" type="index" width="60" align="center" />
        <el-table-column label="NOMBRE O RAZÓN SOCIAL" min-width="220"><template #default="{ row }">{{ row.razon_social }}<div class="text-[11px] leading-tight text-gray-500">{{ row.rubros.map((r) => r.nombre).join(', ') }}</div></template></el-table-column>
        <el-table-column label="RUC" prop="ruc" width="125" />
        <el-table-column label="CÓDIGO" prop="codigo_texto" width="90" />
        <el-table-column width="85" align="center">
          <template #default="{ row }"><el-button size="small" type="primary" :data-elegir="row.ruc" @click.stop="elegir(row)">Elegir</el-button></template>
        </el-table-column>
      </el-table>
      <p class="mt-2 text-xs text-gray-400">Solo aparecen los proveedores aprobados por Logística.</p>
    </el-dialog>

    <!-- Paso 5: avisar a los proveedores -->
    <el-dialog v-model="dlgAviso" width="560px" title="Avisar a los proveedores">
      <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">El requerimiento ya está en el portal de cada proveedor. Avísales por WhatsApp: se abre con el mensaje ya escrito y solo presionas «Enviar».</p>
      <el-alert v-if="avisoCorreo && avisoCorreo.configurado && !avisoCorreo.errores.length" type="success" :closable="false" show-icon class="mb-3" data-aviso-correo
        :title="avisoCorreo.enviados === 1 ? 'Se envió 1 correo con el PDF.' : `Se enviaron ${avisoCorreo.enviados} correos con el PDF.`" />
      <el-alert v-else-if="avisoCorreo && avisoCorreo.configurado" type="error" :closable="false" show-icon class="mb-3" data-aviso-correo title="Algún correo no salió (puedes reintentar con «Reenviar correo»):">
        <div v-for="(m, i) in avisoCorreo.errores" :key="i" class="text-xs">{{ m }}</div>
      </el-alert>
      <el-alert v-else-if="avisoCorreo" type="warning" :closable="false" show-icon class="mb-3" data-aviso-correo
        title="No salió ningún correo: el gerente aún no configuró el «Correo de envío». Avisa por WhatsApp." />
      <div v-for="e in recienEnviados" :key="e.id" class="mb-2 flex items-center gap-2 rounded-lg ring-1 ring-gray-200 dark:ring-gray-700 p-2 text-sm">
        <div class="flex-1">
          <div class="font-medium">{{ e.proveedor.razon_social }}</div>
          <div class="text-xs text-gray-400">Celular {{ e.proveedor.celular }} · {{ e.proveedor.correo }}</div>
          <div v-if="e.correo_error" class="text-xs text-red-600">Correo no enviado</div>
          <div v-else-if="e.correo_enviado_en" class="text-xs text-green-700">Correo enviado</div>
        </div>
        <el-button size="small" class="btn-wa" :loading="abriendoWa === e.id" :disabled="!e.whatsapp_valido" :data-wa="e.proveedor.ruc" @click="avisarWhatsapp(e)">
          {{ e.whatsapp_en ? 'Abrir otra vez' : 'WhatsApp' }}
        </el-button>
      </div>
      <template #footer><el-button type="primary" @click="dlgAviso = false">Listo</el-button></template>
    </el-dialog>
  </EmpleadoLayout>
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
.btn-wa {
  background-color: #25d366;
  border-color: #25d366;
  color: #fff;
}
.btn-wa:hover {
  background-color: #1ebe5b;
  border-color: #1ebe5b;
  color: #fff;
}
</style>
