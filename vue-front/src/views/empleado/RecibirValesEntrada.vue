<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { View, Check, CircleClose, Search, Printer, RefreshRight } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesRecepcion, listarRecepcion, verRecepcion, recibirEntrada, rechazarRecepcion, filasReponer, reponer, pdfRecepcion } from '@/api/valesEntrada'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta } from '@/utils/requerimiento'
import { ESTADO_ENTRADA_TIPO, CONDICION_TIPO, cantidadTexto } from '@/utils/vale'

/**
 * «Vales de entrada por recibir» (almacenero de obra): las herramientas que
 * las áreas devuelven con un vale de entrada. Anota de cada trabajador
 * cuánto llegó, el estado de ingreso, la condición (operativo, inoperativo,
 * malogrado), la ubicación y un comentario: el stock sube. Lo que no llegó
 * operativo queda bloqueado y se puede REPONER con otra herramienta, en el
 * mismo vale de salida. Si no llegó nada, rechaza con motivo.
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
const recibo = ref({}) // vale_entrada_item_id → { cantidad_recibida, estado_material, condicion, ubicacion, comentario }
const errores = ref({}) // vale_entrada_item_id → mensaje
const observaciones = ref('')
const trabajando = ref(false)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarRecepcion({ almacen_id: almacenId.value || undefined, vista: vista.value, buscar: buscar.value.trim() || undefined })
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
  observaciones.value = ''
  // Se propone que llegó todo, usado y operativo, en la ubicación de la que salió.
  recibo.value = Object.fromEntries(d.items.map((i) => [i.id, { cantidad_recibida: cantidadTexto(i.cantidad), estado_material: 'usado', condicion: 'operativo', ubicacion: i.ubicacion_salida || '', comentario: '' }]))
}

async function ver(f) {
  try {
    preparar((await verRecepcion(f.id)).data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el vale.')
  }
}

const hayMalogrado = computed(() => Object.values(recibo.value).some((r) => Number(r.cantidad_recibida) > 0 && r.condicion !== 'operativo'))

async function recibir() {
  const d = abierto.value
  const items = d.items.map((i) => {
    const r = recibo.value[i.id]
    const llego = Number(r.cantidad_recibida) > 0
    return { vale_entrada_item_id: i.id, cantidad_recibida: r.cantidad_recibida, estado_material: llego ? r.estado_material : null, condicion: llego ? r.condicion : null, ubicacion: r.ubicacion || null, comentario: r.comentario || null }
  })
  try {
    await ElMessageBox.confirm(`¿Recibir el vale de entrada ${d.numero}? Lo que llegó vuelve al stock.${hayMalogrado.value ? ' Lo malogrado o inoperativo queda bloqueado (no se entrega con otro vale).' : ''}`,
      'Recibir devolución', { confirmButtonText: 'Recibir', cancelButtonText: 'Volver', type: 'success' })
  } catch {
    return
  }
  trabajando.value = true
  errores.value = {}
  try {
    const r = await recibirEntrada(d.id, { items, observaciones: observaciones.value || null })
    ElMessage.success(r.message)
    preparar(r.data)
    cargar()
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    const porFila = {}
    for (const [k, v] of Object.entries(errs)) {
      const m = k.match(/^items\.(\d+)\./)
      if (m) porFila[d.items[Number(m[1])]?.id] = v[0]
    }
    errores.value = porFila
    ElMessage.error(errs.items?.[0] || errs.vale?.[0] || errs.observaciones?.[0] || (Object.keys(porFila).length ? 'Revisa las filas marcadas en rojo.' : e?.response?.data?.message) || 'No se pudo recibir.')
  } finally {
    trabajando.value = false
  }
}

async function rechazar() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Rechazar el vale de entrada ${abierto.value.numero}? Nada vuelve al stock y las herramientas siguen a cargo de sus responsables. Escribe el motivo (el área lo verá).`,
      'Rechazar vale de entrada', { confirmButtonText: 'Rechazar', cancelButtonText: 'Volver', inputValidator: (v) => !!v?.trim() || 'Escribe el motivo.' }))
  } catch {
    return
  }
  trabajando.value = true
  try {
    const r = await rechazarRecepcion(abierto.value.id, motivo)
    ElMessage.success(r.message)
    preparar(r.data)
    cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.vale?.[0] || e?.response?.data?.errors?.motivo?.[0] || e?.response?.data?.message || 'No se pudo rechazar.')
  } finally {
    trabajando.value = false
  }
}

// ── Reposición ──
const reponiendo = ref(null) // { item, cantidad, filas, motivo }
async function abrirReponer(item) {
  try {
    const r = await filasReponer(abierto.value.id, item.id)
    reponiendo.value = { item, ...r }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo leer el stock.')
  }
}
async function elegirReposicion(f) {
  try {
    await ElMessageBox.confirm(`¿Reponer ${cantidadTexto(reponiendo.value.cantidad)} ${f.unidad} a ${reponiendo.value.item.trabajador_codigo} ${reponiendo.value.item.trabajador_nombre} con ${f.codigo_inventario ? 'el código ' + f.codigo_inventario : 'esta fila'}? Se agrega al vale de salida ${abierto.value.salida.numero} y lo entregas desde «Vales por despachar».`,
      'Reponer', { confirmButtonText: 'Reponer', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  try {
    const r = await reponer(abierto.value.id, reponiendo.value.item.id, { material_id: f.material_id, descripcion: f.descripcion, unidad_medida_id: f.unidad_medida_id, area_id: f.area_id, ubicacion: f.ubicacion, codigo_inventario: f.codigo_inventario })
    ElMessage.success(r.message)
    reponiendo.value = null
    preparar(r.data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.vale?.[0] || e?.response?.data?.errors?.fila?.[0] || e?.response?.data?.message || 'No se pudo reponer.')
  }
}

const imprimir = (d) => abrirPdf(() => pdfRecepcion(d.id), `vale-entrada-${d.numero}.pdf`).catch(() => ElMessage.error('No se pudo abrir el PDF.'))

onMounted(async () => {
  try {
    const o = await opcionesRecepcion()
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
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Vales de entrada por recibir</h2>
        <p class="text-sm text-gray-500">Herramientas que las áreas devuelven con un vale de entrada. Anota lo que llegó de cada responsable y en qué estado; lo malogrado se puede reponer.</p>
      </div>
      <div class="flex-1" />
      <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos mis almacenes" size="small" style="width: 200px" data-filtro="almacen">
        <el-option v-for="a in almacenes" :key="a.id" :label="`${a.codigo} · ${a.proyecto || ''}`" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" size="small" clearable placeholder="N.°, área, solicitante o responsable" style="width: 230px" :prefix-icon="Search" data-filtro="buscar" @keyup.enter="cargar" @clear="cargar" />
      <el-radio-group v-model="vista" size="small">
        <el-radio-button value="pendientes" data-vista="pendientes">Por recibir ({{ pendientes }})</el-radio-button>
        <el-radio-button value="todos" data-vista="todos">Todos</el-radio-button>
      </el-radio-group>
    </div>

    <el-table v-loading="cargando" :data="filas" border stripe size="small" :empty-text="vista === 'pendientes' ? 'No hay vales de entrada por recibir.' : 'Todavía no hay vales de entrada.'" data-tabla="recepcion">
      <el-table-column label="Número" width="115">
        <template #default="{ row }">
          <strong>{{ row.numero }}</strong>
          <div><el-tag size="small" :type="row.tipo === 'total' ? 'success' : 'warning'" effect="plain">{{ row.tipo_texto }}</el-tag></div>
        </template>
      </el-table-column>
      <el-table-column label="Solicitado" width="95">
        <template #default="{ row }">{{ fechaCorta(row.solicitado_en) }}</template>
      </el-table-column>
      <el-table-column label="Vale de salida" width="115" prop="vale_salida" />
      <el-table-column label="Almacén" width="80" prop="almacen" />
      <el-table-column label="Área" min-width="130" prop="area" />
      <el-table-column label="Solicitante" min-width="160">
        <template #default="{ row }">
          {{ row.solicitante_nombre }}
          <div v-if="row.autorizado_nombre" class="text-xs text-gray-500">Autorizó: {{ row.autorizado_nombre }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Filas" prop="items_count" width="60" align="center" />
      <el-table-column label="Estado" width="120">
        <template #default="{ row }"><el-tag :type="ESTADO_ENTRADA_TIPO[row.estado]" size="small">{{ row.estado_texto }}</el-tag></template>
      </el-table-column>
      <el-table-column label="" width="110" align="center">
        <template #default="{ row }">
          <el-button size="small" :type="row.estado === 'por_recibir' ? 'primary' : 'default'" :icon="View" :data-abrir="row.numero" @click="ver(row)">{{ row.estado === 'por_recibir' ? 'Recibir' : 'Ver' }}</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-dialog :model-value="!!abierto" :title="abierto ? `Vale de entrada N.° ${abierto.numero}` : ''" width="1120px" top="4vh" data-dialogo="recepcion" @close="abierto = null">
      <template v-if="abierto">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2 text-sm mb-3">
          <div><span class="text-gray-500">Área:</span> {{ abierto.area }}</div>
          <div><span class="text-gray-500">Obra:</span> {{ abierto.proyecto.codigo }}</div>
          <div><span class="text-gray-500">Vale de salida:</span> <strong>{{ abierto.salida.numero }}</strong></div>
          <div>
            <el-tag :type="ESTADO_ENTRADA_TIPO[abierto.estado]" size="small" data-estado-abierto>{{ abierto.estado_texto }}</el-tag>
            <el-tag size="small" class="ml-1" :type="abierto.tipo === 'total' ? 'success' : 'warning'" effect="plain">{{ abierto.tipo_texto }}</el-tag>
          </div>
          <div><span class="text-gray-500">Solicitante:</span> {{ abierto.solicitante_nombre }}</div>
          <div v-if="abierto.autorizado_nombre"><span class="text-gray-500">Autorizó:</span> {{ abierto.autorizado_nombre }}</div>
          <div><span class="text-gray-500">Debía volver:</span> {{ fechaCorta(abierto.salida.fecha_devolucion) }}</div>
          <div v-if="abierto.fecha_devolucion"><span class="text-gray-500">Devuelto el:</span> <strong>{{ fechaCorta(abierto.fecha_devolucion) }}</strong></div>
          <div class="md:col-span-4" v-if="abierto.observaciones"><span class="text-gray-500">Comentario del área:</span> {{ abierto.observaciones }}</div>
        </div>
        <el-alert v-if="abierto.estado === 'rechazado'" type="error" show-icon :closable="false" class="mb-2" :title="`Rechazado por ${abierto.rechazado_nombre}: ${abierto.motivo_rechazo}`" />
        <el-alert v-if="abierto.estado === 'anulado'" type="info" show-icon :closable="false" class="mb-2" :title="`Anulado por ${abierto.anulado_nombre}: ${abierto.motivo_anulacion}`" />

        <el-table :data="abierto.items" border size="small" data-tabla="items-recepcion">
          <el-table-column label="Ítem" prop="item" width="50" align="center" />
          <el-table-column label="Herramienta" min-width="200">
            <template #default="{ row }">
              <div>{{ row.descripcion }}</div>
              <div class="text-xs text-gray-500"><span v-if="row.codigo">{{ row.codigo }} · </span><span v-if="row.codigo_inventario">Cód. inv. {{ row.codigo_inventario }} · </span>{{ row.stock_area || 'Inventario inicial' }}</div>
            </template>
          </el-table-column>
          <el-table-column label="U.M." prop="unidad" width="55" />
          <el-table-column label="Responsable" min-width="150">
            <template #default="{ row }">
              <strong>{{ row.trabajador_codigo }}</strong> {{ row.trabajador_nombre }}
              <div v-if="row.comentario" class="text-xs text-gray-500">{{ row.comentario }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Devuelve" width="75" align="right">
            <template #default="{ row }"><strong>{{ cantidadTexto(row.cantidad) }}</strong></template>
          </el-table-column>
          <template v-if="abierto.puede.recibir">
            <el-table-column label="Llegó" width="80">
              <template #default="{ row }">
                <el-input v-model="recibo[row.id].cantidad_recibida" size="small" inputmode="decimal" :data-llego="row.trabajador_codigo + '-' + row.item" @input="delete errores[row.id]" />
              </template>
            </el-table-column>
            <el-table-column label="Estado de ingreso · condición · ubicación" min-width="300">
              <template #default="{ row }">
                <div v-if="Number(recibo[row.id].cantidad_recibida) > 0" class="flex gap-1">
                  <el-select v-model="recibo[row.id].estado_material" size="small" style="width: 115px" :data-estado-ingreso="row.trabajador_codigo + '-' + row.item">
                    <el-option v-for="e in estados" :key="e.valor" :value="e.valor" :label="e.texto" />
                  </el-select>
                  <el-select v-model="recibo[row.id].condicion" size="small" style="width: 110px" :data-condicion-ingreso="row.trabajador_codigo + '-' + row.item">
                    <el-option v-for="c in condiciones" :key="c.valor" :value="c.valor" :label="c.texto" />
                  </el-select>
                  <el-input v-model="recibo[row.id].ubicacion" size="small" maxlength="50" placeholder="Ubicación" style="width: 85px" :data-ubicacion="row.trabajador_codigo + '-' + row.item" />
                </div>
                <span v-else class="text-xs text-gray-500">No llegó: sigue a su cargo.</span>
                <div v-if="errores[row.id]" class="text-xs text-red-600 leading-tight mt-0.5" :data-error-recepcion="row.trabajador_codigo + '-' + row.item">{{ errores[row.id] }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Comentario" min-width="150">
              <template #default="{ row }">
                <el-input v-model="recibo[row.id].comentario" size="small" maxlength="300"
                  :placeholder="Number(recibo[row.id].cantidad_recibida) < Number(row.cantidad) ? 'Obligatorio: llegó menos' : 'Opcional'" :data-comentario-recepcion="row.trabajador_codigo + '-' + row.item" />
              </template>
            </el-table-column>
          </template>
          <template v-else-if="abierto.estado === 'recibido'">
            <el-table-column label="Llegó" width="65" align="right">
              <template #default="{ row }"><strong>{{ cantidadTexto(row.cantidad_recibida) }}</strong></template>
            </el-table-column>
            <el-table-column label="Estado de ingreso" min-width="200">
              <template #default="{ row }">
                <template v-if="row.condicion">
                  {{ row.estado_material_texto }} · <el-tag size="small" :type="CONDICION_TIPO[row.condicion]" :data-condicion="row.trabajador_codigo + '-' + row.item">{{ row.condicion_texto }}</el-tag>
                  <span v-if="row.ubicacion" class="text-xs text-gray-500"> · Ubic. {{ row.ubicacion }}</span>
                </template>
                <div v-if="row.comentario_almacen" class="text-xs text-gray-600">{{ row.comentario_almacen }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Reposición" width="170" align="center">
              <template #default="{ row }">
                <span v-if="row.reposicion" class="text-xs text-amber-700" :data-repuesto="row.trabajador_codigo + '-' + row.item">Ítem {{ row.reposicion.item }} del vale de salida{{ row.reposicion.codigo_inventario ? ` (${row.reposicion.codigo_inventario})` : '' }}</span>
                <el-button v-else-if="row.puede_reponer" size="small" type="warning" plain :icon="RefreshRight" :data-reponer="row.trabajador_codigo + '-' + row.item" @click="abrirReponer(row)">Reponer</el-button>
                <span v-else class="text-gray-400">—</span>
              </template>
            </el-table-column>
          </template>
        </el-table>

        <div v-if="abierto.puede.recibir" class="mt-3">
          <el-input v-model="observaciones" maxlength="300" placeholder="Observaciones de la recepción (opcional)" data-campo="observaciones-recepcion" />
          <el-alert v-if="hayMalogrado" type="warning" show-icon :closable="false" class="mt-2" data-aviso="malogrado" title="Lo que llega malogrado o inoperativo vuelve al stock BLOQUEADO: no se entrega con otro vale. Después de recibir puedes reponerlo." />
        </div>
        <div v-if="abierto.observaciones_almacen" class="text-sm mt-2"><span class="text-gray-500">Observaciones del almacén:</span> {{ abierto.observaciones_almacen }}</div>
      </template>
      <template #footer>
        <el-button @click="abierto = null">Cerrar</el-button>
        <template v-if="abierto">
          <el-button :icon="Printer" data-boton="pdf-recepcion" @click="imprimir(abierto)">Vale A5</el-button>
          <el-button v-if="abierto.puede.rechazar" type="danger" plain :icon="CircleClose" :loading="trabajando" data-boton="rechazar-recepcion" @click="rechazar">Rechazar</el-button>
          <el-button v-if="abierto.puede.recibir" type="success" :icon="Check" :loading="trabajando" data-boton="recibir" @click="recibir">Recibir</el-button>
        </template>
      </template>
    </el-dialog>

    <!-- Reponer lo que volvió malogrado -->
    <el-dialog :model-value="!!reponiendo" title="Reponer herramienta" width="780px" data-dialogo="reponer" append-to-body @close="reponiendo = null">
      <template v-if="reponiendo">
        <p class="text-sm mb-2">
          <strong>{{ reponiendo.item.trabajador_codigo }} {{ reponiendo.item.trabajador_nombre }}</strong> devolvió {{ cantidadTexto(reponiendo.cantidad) }} {{ reponiendo.item.unidad }} de {{ reponiendo.item.descripcion }}
          <el-tag size="small" type="danger">{{ reponiendo.item.condicion_texto }}</el-tag>. Elige con qué fila del stock lo repones (otro código):
        </p>
        <el-alert v-if="reponiendo.motivo" type="info" :closable="false" :title="reponiendo.motivo" />
        <el-table v-else :data="reponiendo.filas" border size="small" empty-text="No hay de este material operativo y libre para reponer." data-tabla="filas-reponer">
          <el-table-column label="Descripción" min-width="200" prop="descripcion" />
          <el-table-column label="Cód. inv." width="100">
            <template #default="{ row }">{{ row.codigo_inventario || '—' }}</template>
          </el-table-column>
          <el-table-column label="Ubicación" width="90">
            <template #default="{ row }">{{ row.ubicacion || '—' }}</template>
          </el-table-column>
          <el-table-column label="Origen" width="140">
            <template #default="{ row }">{{ row.area || 'Inventario inicial' }}</template>
          </el-table-column>
          <el-table-column label="Libre" width="70" align="right">
            <template #default="{ row }">{{ cantidadTexto(row.libre) }}</template>
          </el-table-column>
          <el-table-column label="" width="100" align="center">
            <template #default="{ row }">
              <el-button size="small" type="primary" :data-elegir-reposicion="row.codigo_inventario || row.ubicacion || 'fila'" @click="elegirReposicion(row)">Elegir</el-button>
            </template>
          </el-table-column>
        </el-table>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>
