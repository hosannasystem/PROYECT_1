<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { View, Check, CircleClose, Lock, Search } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import PartidaVale from '@/components/vales/PartidaVale.vue'
import PdfVale from '@/components/vales/PdfVale.vue'
import EntregasVale from '@/components/vales/EntregasVale.vue'
import { opcionesDespacho, listarDespacho, verDespacho, despacharVale, rechazarEnAlmacen, cerrarSaldoVale, pdfValeDespacho, pdfSalidaDespacho } from '@/api/valesDespacho'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta } from '@/utils/requerimiento'
import { ESTADO_TIPO, cantidadTexto } from '@/utils/vale'

/**
 * «Vales por despachar» (almacenero de obra): los vales de salida que las
 * áreas pidieron a sus almacenes. Verifica y entrega todo o una parte
 * (salida 1, salida 2…: el stock baja) e imprime cada salida en A5. Puede
 * rechazar con motivo un vale del que no entregó nada, o cerrar con motivo
 * lo que falta de un vale entregado en parte. En un vale RETORNABLE entrega
 * a cada responsable (trabajador o staff) y anota el estado y la condición.
 */
const almacenes = ref([])
const estados = ref([])
const condiciones = ref([])
const almacenId = ref(null)
const vista = ref('pendientes')
const buscar = ref('')
const filas = ref([])
const pendientes = ref(0)
const cargando = ref(false)

const abierto = ref(null)
const entregar = ref({}) // vale_salida_item_id → cantidad (texto)
const entregarResp = ref({}) // vale_salida_responsable_id → cantidad (retornable)
const estadoItem = ref({}) // vale_salida_item_id → estado del material (retornable)
const condicionItem = ref({}) // vale_salida_item_id → condición (retornable)
const esRetornable = computed(() => abierto.value?.tipo === 'retornable')
const errores = ref({}) // vale_salida_item_id → mensaje
const recibe = ref('')
const observaciones = ref('')
const trabajando = ref(false)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarDespacho({ almacen_id: almacenId.value || undefined, vista: vista.value, buscar: buscar.value.trim() || undefined })
    filas.value = r.data
    pendientes.value = r.pendientes
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}
watch([vista, almacenId], cargar)

function preparar(d) {
  abierto.value = d
  errores.value = {}
  recibe.value = ''
  observaciones.value = ''
  // Lo que se puede entregar ahora: lo que falta, sin pasar lo que hay en su fila.
  entregar.value = Object.fromEntries(d.items.map((i) => [i.id, cantidadTexto(Math.max(0, Math.min(Number(i.pendiente), Number(i.stock))))]))
  // Retornable: a cada responsable lo que le falta, mientras alcance el stock.
  const resp = {}
  for (const i of d.items) {
    let queda = Number(i.stock)
    for (const r of i.responsables || []) {
      const c = Math.max(0, Math.min(Number(r.pendiente), queda))
      resp[r.id] = Number(r.pendiente) > 0 ? cantidadTexto(c) : ''
      queda -= c
    }
  }
  entregarResp.value = resp
  estadoItem.value = Object.fromEntries(d.items.map((i) => [i.id, i.estado_material || 'nuevo']))
  condicionItem.value = Object.fromEntries(d.items.map((i) => [i.id, 'operativo']))
}

async function ver(f) {
  try {
    preparar((await verDespacho(f.id)).data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el vale.')
  }
}

const totalEntrega = computed(() => Object.values(esRetornable.value ? entregarResp.value : entregar.value).reduce((s, v) => s + (Number(v) || 0), 0))

async function despachar() {
  const d = abierto.value
  const items = esRetornable.value
    ? d.items.map((i) => ({
        vale_salida_item_id: i.id,
        estado_material: estadoItem.value[i.id],
        condicion: condicionItem.value[i.id],
        responsables: (i.responsables || []).map((r) => ({ vale_salida_responsable_id: r.id, cantidad: entregarResp.value[r.id] === '' ? null : entregarResp.value[r.id] })),
      }))
    : d.items.map((i) => ({ vale_salida_item_id: i.id, cantidad: entregar.value[i.id] === '' ? null : entregar.value[i.id] }))
  try {
    await ElMessageBox.confirm(`¿Entregar ahora (salida ${d.despachos.length + 1})? El stock bajará con lo que escribiste.`, `Vale ${d.numero}`, { confirmButtonText: 'Entregar', cancelButtonText: 'Volver', type: 'success' })
  } catch {
    return
  }
  trabajando.value = true
  errores.value = {}
  try {
    const r = await despacharVale(d.id, { items, recibe_nombre: recibe.value || null, observaciones: observaciones.value || null })
    ElMessage.success(r.message)
    preparar(r.data)
    cargar()
    // Imprimir la salida que se acaba de entregar.
    abrirPdf(() => pdfSalidaDespacho(d.id, r.despacho), `vale-salida-${d.numero}-salida-${r.despacho}.pdf`).catch(() => ElMessage.error('No se pudo abrir el PDF.'))
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    const porItem = {}
    for (const [k, v] of Object.entries(errs)) {
      const m = k.match(/^items\.(\d+)\.(cantidad|responsables|estado_material|condicion)$/)
      if (m) porItem[d.items[Number(m[1])]?.id] = v[0]
    }
    errores.value = porItem
    ElMessage.error(errs.items?.[0] || errs.vale?.[0] || errs.recibe_nombre?.[0] || errs.observaciones?.[0] || (Object.keys(porItem).length ? 'Revisa las cantidades marcadas en rojo.' : e?.response?.data?.message) || 'No se pudo entregar.')
  } finally {
    trabajando.value = false
  }
}

async function conMotivo(titulo, texto, boton, accion) {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(texto, titulo, { confirmButtonText: boton, cancelButtonText: 'Volver', inputValidator: (v) => !!v?.trim() || 'Escribe el motivo.' }))
  } catch {
    return
  }
  trabajando.value = true
  try {
    const r = await accion(motivo)
    ElMessage.success(r.message)
    preparar(r.data)
    cargar()
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    ElMessage.error(errs.vale?.[0] || errs.motivo?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    trabajando.value = false
  }
}
const rechazar = () => conMotivo('Rechazar vale', `¿Rechazar el vale ${abierto.value.numero}? No se entregará nada. Escribe el motivo (el área lo verá).`, 'Rechazar', (m) => rechazarEnAlmacen(abierto.value.id, m))
const cerrar = () => conMotivo('Cerrar lo que falta', `¿Cerrar el vale ${abierto.value.numero}? Lo que falta ya no se entregará. Escribe el motivo (el área lo verá).`, 'Cerrar vale', (m) => cerrarSaldoVale(abierto.value.id, m))

onMounted(async () => {
  try {
    const o = await opcionesDespacho()
    almacenes.value = o.almacenes
    estados.value = o.estados_material
    condiciones.value = o.condiciones
  } catch {
    /* la lista igual se carga */
  }
  cargar()
})
</script>

<template>
  <EmpleadoLayout>
    <div class="flex flex-wrap items-center gap-3 mb-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Vales por despachar</h2>
        <p class="text-sm text-gray-500">Vales de salida que las áreas pidieron a tu almacén. Verifica y entrega todo o una parte; cada entrega se imprime en A5.</p>
      </div>
      <div class="flex-1" />
      <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos mis almacenes" size="small" style="width: 200px" data-filtro="almacen">
        <el-option v-for="a in almacenes" :key="a.id" :label="`${a.codigo} · ${a.proyecto || ''}`" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" size="small" clearable placeholder="N.°, área, solicitante o material" style="width: 230px" :prefix-icon="Search" data-filtro="buscar" @keyup.enter="cargar" @clear="cargar" />
      <el-radio-group v-model="vista" size="small">
        <el-radio-button value="pendientes" data-vista="pendientes">Por despachar ({{ pendientes }})</el-radio-button>
        <el-radio-button value="todos" data-vista="todos">Todos</el-radio-button>
      </el-radio-group>
    </div>

    <el-table v-loading="cargando" :data="filas" border stripe size="small" :empty-text="vista === 'pendientes' ? 'No hay vales por despachar.' : 'Todavía no hay vales.'" data-tabla="despacho">
      <el-table-column label="Número" width="115">
        <template #default="{ row }">
          <strong>{{ row.numero }}</strong>
          <div v-if="row.tipo === 'retornable'"><el-tag size="small" type="warning" effect="plain">Retornable</el-tag></div>
        </template>
      </el-table-column>
      <el-table-column label="Solicitado" width="95">
        <template #default="{ row }">{{ fechaCorta(row.solicitado_en) }}</template>
      </el-table-column>
      <el-table-column label="Almacén" width="80" prop="almacen" />
      <el-table-column label="Área" min-width="130" prop="area" />
      <el-table-column label="Solicitante" min-width="160">
        <template #default="{ row }">
          {{ row.solicitante_nombre }}
          <div v-if="row.autorizado_nombre" class="text-xs text-gray-500">Autorizó: {{ row.autorizado_nombre }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Ítems" prop="items_count" width="60" align="center" />
      <el-table-column label="Salidas" prop="despachos_count" width="70" align="center" />
      <el-table-column label="Estado" width="130">
        <template #default="{ row }"><el-tag :type="ESTADO_TIPO[row.estado]" size="small">{{ row.estado_texto }}</el-tag></template>
      </el-table-column>
      <el-table-column label="" width="110" align="center">
        <template #default="{ row }">
          <el-button size="small" :type="['por_despachar', 'parcial'].includes(row.estado) ? 'primary' : 'default'" :icon="View" :data-abrir="row.numero" @click="ver(row)">{{ ['por_despachar', 'parcial'].includes(row.estado) ? 'Atender' : 'Ver' }}</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-dialog :model-value="!!abierto" :title="abierto ? `Vale de salida N.° ${abierto.numero}` : ''" width="1080px" top="4vh" data-dialogo="despacho" @close="abierto = null">
      <template v-if="abierto">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 text-sm mb-3">
          <div><span class="text-gray-500">Área:</span> {{ abierto.area }}</div>
          <div><span class="text-gray-500">Obra:</span> {{ abierto.proyecto.codigo }}</div>
          <div><span class="text-gray-500">Almacén:</span> {{ abierto.almacen.codigo }}</div>
          <div><el-tag :type="ESTADO_TIPO[abierto.estado]" size="small" data-estado-abierto>{{ abierto.estado_texto }}</el-tag></div>
          <div><span class="text-gray-500">Solicitante:</span> {{ abierto.solicitante_nombre }}</div>
          <div v-if="abierto.autorizado_nombre"><span class="text-gray-500">Autorizó:</span> {{ abierto.autorizado_nombre }}</div>
          <div><span class="text-gray-500">Solicitado:</span> {{ fechaCorta(abierto.solicitado_en) }}</div>
          <div v-if="esRetornable" data-retornable><el-tag size="small" type="warning">Retornable</el-tag> <span class="text-gray-500">devolver el</span> <strong>{{ fechaCorta(abierto.fecha_devolucion) }}</strong></div>
          <div class="md:col-span-4" v-if="abierto.observaciones"><span class="text-gray-500">Observaciones:</span> {{ abierto.observaciones }}</div>
        </div>
        <el-alert v-if="abierto.estado === 'rechazado'" type="error" show-icon :closable="false" class="mb-2" :title="`Rechazado por ${abierto.rechazado_nombre}: ${abierto.motivo_rechazo}`" />
        <el-alert v-if="abierto.estado === 'anulado'" type="info" show-icon :closable="false" class="mb-2" :title="`Anulado por ${abierto.anulado_nombre}: ${abierto.motivo_anulacion}`" />
        <el-alert v-if="abierto.estado === 'cerrado'" type="info" show-icon :closable="false" class="mb-2" data-aviso="cerrado" :title="`Cerrado por ${abierto.cerrado_nombre}: ${abierto.motivo_cierre}`" />

        <el-table :data="abierto.items" border size="small" data-tabla="items-despacho">
          <el-table-column label="Ítem" prop="item" width="50" align="center" />
          <el-table-column label="Material" min-width="230">
            <template #default="{ row }">
              <div>{{ row.descripcion }} <el-tag v-if="row.es_reposicion" size="small" type="warning" effect="plain" :data-reposicion="row.item">Reposición</el-tag></div>
              <div class="text-xs text-gray-500"><span v-if="row.codigo">{{ row.codigo }} · </span><span v-if="row.codigo_inventario">Cód. inv. {{ row.codigo_inventario }} · </span>Ubic. {{ row.ubicacion || '—' }} · {{ row.stock_area || 'Inventario inicial' }}</div>
              <div v-if="row.es_reposicion && row.observaciones" class="text-xs text-amber-700">{{ row.observaciones }}</div>
            </template>
          </el-table-column>
          <el-table-column label="U.M." prop="unidad" width="55" />
          <el-table-column label="Partida" min-width="160">
            <template #default="{ row }">
              <PartidaVale :item="row" />
            </template>
          </el-table-column>
          <el-table-column label="Pedido" width="70" align="right">
            <template #default="{ row }">{{ cantidadTexto(row.cantidad) }}</template>
          </el-table-column>
          <el-table-column label="Entregado" width="80" align="right">
            <template #default="{ row }">{{ cantidadTexto(row.cantidad_entregada) }}</template>
          </el-table-column>
          <el-table-column label="Falta" width="65" align="right">
            <template #default="{ row }"><strong>{{ cantidadTexto(row.pendiente) }}</strong></template>
          </el-table-column>
          <el-table-column label="En stock" width="75" align="right">
            <template #default="{ row }"><span :class="Number(row.stock) < Number(row.pendiente) ? 'text-red-600 font-semibold' : ''">{{ cantidadTexto(row.stock) }}</span></template>
          </el-table-column>
          <el-table-column v-if="abierto.puede.despachar && esRetornable" label="Entregar ahora (por responsable)" min-width="270">
            <template #default="{ row }">
              <template v-if="Number(row.pendiente) > 0">
                <div v-for="r in row.responsables" :key="r.id" class="flex items-center gap-1 mb-1">
                  <span class="text-xs flex-1"><strong>{{ r.codigo }}</strong> {{ r.nombre }} <span class="text-gray-500">(falta {{ cantidadTexto(r.pendiente) }})</span></span>
                  <el-input v-if="Number(r.pendiente) > 0" v-model="entregarResp[r.id]" size="small" style="width: 64px" :data-entregar-resp="r.codigo" @input="delete errores[row.id]" />
                  <span v-else class="text-xs text-green-700">Recibió</span>
                </div>
                <div class="flex gap-1">
                  <el-select v-model="estadoItem[row.id]" size="small" placeholder="Estado" :data-estado-item="row.item">
                    <el-option v-for="e in estados" :key="e.valor" :value="e.valor" :label="e.texto" />
                  </el-select>
                  <el-select v-model="condicionItem[row.id]" size="small" placeholder="Condición" :data-condicion-item="row.item">
                    <el-option v-for="c in condiciones" :key="c.valor" :value="c.valor" :label="c.texto" />
                  </el-select>
                </div>
              </template>
              <span v-else class="text-xs text-green-700">Completo</span>
              <div v-if="errores[row.id]" class="text-xs text-red-600 leading-tight mt-0.5" :data-error-item="row.item">{{ errores[row.id] }}</div>
            </template>
          </el-table-column>
          <el-table-column v-if="abierto.puede.despachar && !esRetornable" label="Entregar ahora" width="125">
            <template #default="{ row }">
              <el-input v-if="Number(row.pendiente) > 0" v-model="entregar[row.id]" size="small" :class="errores[row.id] ? 'is-error' : ''" :data-entregar="row.item" @input="delete errores[row.id]" />
              <span v-else class="text-xs text-green-700">Completo</span>
              <div v-if="errores[row.id]" class="text-xs text-red-600 leading-tight mt-0.5" :data-error-item="row.item">{{ errores[row.id] }}</div>
            </template>
          </el-table-column>
        </el-table>

        <div v-if="abierto.puede.despachar" class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-3">
          <el-input v-model="recibe" maxlength="200" placeholder="Quién recoge el material (opcional)" data-campo="recibe" />
          <el-input v-model="observaciones" maxlength="300" placeholder="Observaciones de esta entrega (opcional)" data-campo="observaciones" />
        </div>

        <div class="mt-3">
          <EntregasVale :numero-vale="abierto.numero" :despachos="abierto.despachos" :items="abierto.items" :pedir-pdf="(n) => pdfSalidaDespacho(abierto.id, n)" />
        </div>
      </template>
      <template #footer>
        <el-button @click="abierto = null">Cerrar</el-button>
        <template v-if="abierto">
          <PdfVale :numero="abierto.numero" :pedir-pdf="() => pdfValeDespacho(abierto.id)" />
          <el-button v-if="abierto.puede.rechazar" type="danger" plain :icon="CircleClose" :loading="trabajando" data-boton="rechazar" @click="rechazar">Rechazar</el-button>
          <el-button v-if="abierto.puede.cerrar" type="warning" plain :icon="Lock" :loading="trabajando" data-boton="cerrar-saldo" @click="cerrar">Cerrar lo que falta</el-button>
          <el-button v-if="abierto.puede.despachar" type="success" :icon="Check" :loading="trabajando" :disabled="totalEntrega <= 0" data-boton="entregar" @click="despachar">Entregar</el-button>
        </template>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>
