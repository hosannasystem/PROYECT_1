<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Search, Download, Printer } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import { opcionesConsultaVales, listarConsultaVales, excelConsultaVales, pdfValeConsulta, pdfSalidaConsulta, pdfEntradaConsulta, porDevolverConsulta } from '@/api/valesConsulta'
import { fechaCorta } from '@/utils/requerimiento'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { abrirPdf } from '@/utils/abrirPdf'
import { ESTADO_TIPO, ESTADO_ENTRADA_TIPO, CONDICION_TIPO, cantidadTexto } from '@/utils/vale'
import EntregasVale from '@/components/vales/EntregasVale.vue'
import PartidaVale from '@/components/vales/PartidaVale.vue'
import PdfVale from '@/components/vales/PdfVale.vue'
import HerramientasPorDevolver from '@/components/vales/HerramientasPorDevolver.vue'

/**
 * «Consulta de vales» (solo ver): vales de salida, vales de entrada y
 * herramientas por devolver de los almacenes que ve, con filtros, detalle,
 * PDF de cada vale y Excel. quien: 'empleado' (residente, administradores,
 * logístico, Control de proyecto) | 'staff' (gerente).
 */
const props = defineProps({ quien: { type: String, required: true } })

const pestana = ref('salidas')
const op = ref({ almacenes: [], estados_salida: [], estados_entrada: [], tipos_salida: [], tipos_entrada: [] })
const porPagina = 20

// Estado de cada lista (salidas y entradas), con sus filtros.
const nueva = () => reactive({ filas: [], total: 0, porEstado: {}, pagina: 1, cargando: true, descargando: false, almacenId: null, estado: '', tipo: '', partida: '', fechas: null, buscar: '' })
const listas = { salidas: nueva(), entradas: nueva() }
const L = computed(() => listas[pestana.value])

const filtros = (l) => ({
  almacen_id: l.almacenId || undefined,
  estado: l.estado || undefined,
  tipo: l.tipo || undefined,
  partida: l.partida || undefined,
  desde: l.fechas?.[0] || undefined,
  hasta: l.fechas?.[1] || undefined,
  buscar: l.buscar.trim() || undefined,
})

async function cargar(clase) {
  const l = listas[clase]
  l.cargando = true
  try {
    const r = await listarConsultaVales(props.quien, clase, { ...filtros(l), page: l.pagina, por_pagina: porPagina })
    l.filas = r.data
    l.total = r.total
    l.porEstado = r.por_estado || {}
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    l.cargando = false
  }
}
for (const clase of ['salidas', 'entradas']) {
  const l = listas[clase]
  const primera = () => {
    l.pagina = 1
    cargar(clase)
  }
  watch(() => l.buscar, useDebounceFn(primera, 400))
  watch(() => [l.almacenId, l.estado, l.tipo, l.partida, l.fechas], primera)
}
const todas = (l) => Object.values(l.porEstado).reduce((s, n) => s + n, 0)

async function descargar(clase) {
  const l = listas[clase]
  l.descargando = true
  try {
    descargarArchivo(await excelConsultaVales(props.quien, clase, filtros(l)), clase === 'salidas' ? 'vales-de-salida.xlsx' : 'vales-de-entrada.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    l.descargando = false
  }
}

async function pdfEntrada(v) {
  try {
    await abrirPdf(() => pdfEntradaConsulta(props.quien, v.id), `vale-entrada-${v.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF.')
  }
}

const estados = computed(() => (pestana.value === 'salidas' ? op.value.estados_salida : op.value.estados_entrada))
const tipos = computed(() => (pestana.value === 'salidas' ? op.value.tipos_salida : op.value.tipos_entrada))
const listo = ref(false)

onMounted(async () => {
  cargar('salidas')
  cargar('entradas')
  try {
    op.value = await opcionesConsultaVales(props.quien)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los filtros.')
  } finally {
    listo.value = true
  }
})
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Consulta de vales</h2>
        <p class="text-sm text-gray-500">Vales de salida y de entrada de los almacenes de obra, y las herramientas que cada persona tiene por devolver. Con PDF y Excel.</p>
      </div>
      <el-tag type="info" size="small">Solo ver</el-tag>
    </div>

    <el-tabs v-model="pestana" data-pestanas>
      <el-tab-pane name="salidas"><template #label><span data-pestana="salidas">Vales de salida ({{ todas(listas.salidas) }})</span></template></el-tab-pane>
      <el-tab-pane name="entradas"><template #label><span data-pestana="entradas">Vales de entrada ({{ todas(listas.entradas) }})</span></template></el-tab-pane>
      <el-tab-pane name="por-devolver"><template #label><span data-pestana="por-devolver">Herramientas por devolver</span></template></el-tab-pane>
    </el-tabs>

    <!-- Filtros de salidas y entradas -->
    <template v-if="pestana !== 'por-devolver'">
      <div class="mb-3 flex flex-wrap items-center gap-3">
        <el-select v-model="L.almacenId" clearable filterable placeholder="Todos los almacenes" style="width: 220px" data-filtro-almacen>
          <el-option v-for="a in op.almacenes" :key="a.id" :value="a.id" :label="`${a.codigo} — ${a.nombre}`" />
        </el-select>
        <el-select v-model="L.tipo" clearable placeholder="Todos los tipos" style="width: 210px" data-filtro-tipo>
          <el-option v-for="t in tipos" :key="t.valor" :value="t.valor" :label="t.texto" />
        </el-select>
        <el-select v-if="pestana === 'salidas'" v-model="L.partida" clearable placeholder="Todas las partidas" style="width: 210px" data-filtro-partida>
          <el-option value="sin" label="Con material sin partida" />
          <el-option value="otra" label="En otra partida u otro fin" />
        </el-select>
        <el-date-picker v-model="L.fechas" type="daterange" value-format="YYYY-MM-DD" format="DD/MM/YYYY" range-separator="a" start-placeholder="Desde" end-placeholder="Hasta" style="width: 250px" data-filtro-fechas />
        <el-input v-model="L.buscar" :prefix-icon="Search" clearable :placeholder="pestana === 'salidas' ? 'N.° de vale, área, material, responsable…' : 'N.° de vale (entrada o salida), responsable…'" style="width: 270px" data-buscar-vale />
        <div class="flex-1" />
        <el-button :icon="Download" :loading="L.descargando" :data-excel="pestana" @click="descargar(pestana)">Excel</el-button>
      </div>
      <el-radio-group v-model="L.estado" size="small" class="mb-3">
        <el-radio-button value="" data-estado-filtro="">Todos ({{ todas(L) }})</el-radio-button>
        <el-radio-button v-for="e in estados" :key="e.valor" :value="e.valor" :data-estado-filtro="e.valor">{{ e.texto }} ({{ L.porEstado[e.valor] || 0 }})</el-radio-button>
      </el-radio-group>
    </template>

    <!-- Vales de salida -->
    <div v-show="pestana === 'salidas'">
      <el-table v-loading="listas.salidas.cargando" :data="listas.salidas.filas" row-key="id" border size="small" empty-text="No hay vales de salida." data-tabla="consulta-salidas">
        <el-table-column type="expand">
          <template #default="{ row: v }">
            <div class="px-3 py-2 space-y-3" :data-detalle-salida="v.numero">
              <el-table :data="v.items" border size="small">
                <el-table-column label="Ítem" prop="item" width="55" align="center" />
                <el-table-column label="Material" min-width="200">
                  <template #default="{ row: i }">
                    <span v-if="i.codigo" class="text-xs text-gray-500">{{ i.codigo }} · </span>{{ i.descripcion }}
                    <el-tag v-if="i.es_reposicion" size="small" type="warning" effect="plain" class="ml-1">Reposición</el-tag>
                    <div v-if="i.codigo_inventario" class="text-xs text-gray-500">Código: {{ i.codigo_inventario }}</div>
                  </template>
                </el-table-column>
                <el-table-column label="U.M." prop="unidad" width="60" />
                <el-table-column label="Requerimiento" width="140"><template #default="{ row: i }">{{ i.requerimiento || 'Inventario inicial' }}</template></el-table-column>
                <el-table-column label="Partida" min-width="180"><template #default="{ row: i }"><PartidaVale :item="i" /></template></el-table-column>
                <el-table-column label="Pedido" width="70" align="right"><template #default="{ row: i }">{{ cantidadTexto(i.cantidad) }}</template></el-table-column>
                <el-table-column label="Entregado" width="80" align="right"><template #default="{ row: i }"><strong>{{ cantidadTexto(i.cantidad_entregada) }}</strong></template></el-table-column>
                <el-table-column v-if="v.tipo === 'retornable'" label="Responsables" min-width="170">
                  <template #default="{ row: i }">
                    <div v-for="r in i.responsables" :key="r.codigo" class="text-xs">{{ r.codigo }} {{ r.nombre }}: {{ cantidadTexto(r.entregada) }} de {{ cantidadTexto(r.cantidad) }}</div>
                  </template>
                </el-table-column>
              </el-table>
              <EntregasVale :numero-vale="v.numero" :despachos="v.despachos" :items="v.items" :pedir-pdf="(n) => pdfSalidaConsulta(quien, v.id, n)" />
              <div v-if="v.entradas.length" class="text-sm" :data-entradas-de="v.numero">
                <strong>Vales de entrada:</strong>
                <el-tag v-for="e in v.entradas" :key="e.id" size="small" :type="ESTADO_ENTRADA_TIPO[e.estado]" class="ml-2">{{ e.numero }} · {{ e.estado_texto }}</el-tag>
              </div>
              <div v-if="v.observaciones" class="text-xs text-gray-500">Observaciones: {{ v.observaciones }}</div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Número" width="110">
          <template #default="{ row: v }"><strong :data-vale-salida="v.numero">{{ v.numero }}</strong></template>
        </el-table-column>
        <el-table-column label="Tipo" width="120">
          <template #default="{ row: v }"><el-tag size="small" :type="v.tipo === 'retornable' ? 'warning' : 'info'" effect="plain">{{ v.tipo === 'retornable' ? 'Retornable' : 'No retornable' }}</el-tag></template>
        </el-table-column>
        <el-table-column label="Estado" width="160">
          <template #default="{ row: v }">
            <el-tag size="small" :type="ESTADO_TIPO[v.estado]" :data-estado-salida="v.numero">{{ v.estado_texto }}</el-tag>
            <div v-if="v.motivo" class="text-xs text-gray-500">{{ v.motivo }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Obra · almacén" width="130"><template #default="{ row: v }">{{ v.proyecto }} · {{ v.almacen }}</template></el-table-column>
        <el-table-column label="Área" prop="area" min-width="120" />
        <el-table-column label="Solicitado por" min-width="160">
          <template #default="{ row: v }">
            {{ v.solicitante_nombre }}
            <div v-if="v.digitado_por_nombre" class="text-xs text-gray-500">Digitado por: {{ v.digitado_por_nombre }}</div>
            <div v-if="v.autorizado_nombre" class="text-xs text-gray-500">Autorizó: {{ v.autorizado_nombre }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Fecha" width="95"><template #default="{ row: v }">{{ fechaCorta(v.solicitado_en) }}</template></el-table-column>
        <el-table-column label="Devolver el" width="95"><template #default="{ row: v }">{{ fechaCorta(v.fecha_devolucion) }}</template></el-table-column>
        <el-table-column label="Ítems" prop="items_count" width="60" align="center" />
        <el-table-column label="Salidas" prop="despachos_count" width="70" align="center" />
        <el-table-column label="" width="110" align="center">
          <template #default="{ row: v }"><PdfVale size="small" :numero="v.numero" :pedir-pdf="() => pdfValeConsulta(quien, v.id)" :data-pdf-vale="v.numero" /></template>
        </el-table-column>
      </el-table>
      <div v-if="listas.salidas.total > porPagina" class="mt-3 flex justify-end">
        <el-pagination v-model:current-page="listas.salidas.pagina" :page-size="porPagina" :total="listas.salidas.total" layout="prev, pager, next" @current-change="cargar('salidas')" />
      </div>
    </div>

    <!-- Vales de entrada -->
    <div v-show="pestana === 'entradas'">
      <el-table v-loading="listas.entradas.cargando" :data="listas.entradas.filas" row-key="id" border size="small" empty-text="No hay vales de entrada." data-tabla="consulta-entradas">
        <el-table-column type="expand">
          <template #default="{ row: v }">
            <div class="px-3 py-2" :data-detalle-entrada="v.numero">
              <el-table :data="v.items" border size="small">
                <el-table-column label="Ítem" prop="item" width="55" align="center" />
                <el-table-column label="Herramienta" min-width="190">
                  <template #default="{ row: i }">
                    <span v-if="i.codigo" class="text-xs text-gray-500">{{ i.codigo }} · </span>{{ i.descripcion }}
                    <div class="text-xs text-gray-500">Ítem {{ i.salida_item }} del vale de salida<template v-if="i.codigo_inventario"> · {{ i.codigo_inventario }}</template></div>
                  </template>
                </el-table-column>
                <el-table-column label="U.M." prop="unidad" width="60" />
                <el-table-column label="Responsable" min-width="140"><template #default="{ row: i }">{{ i.trabajador_codigo }} {{ i.trabajador_nombre }}</template></el-table-column>
                <el-table-column label="Devuelve" width="80" align="right"><template #default="{ row: i }">{{ cantidadTexto(i.cantidad) }}</template></el-table-column>
                <el-table-column label="Recibido" width="80" align="right"><template #default="{ row: i }"><strong>{{ cantidadTexto(i.cantidad_recibida) }}</strong></template></el-table-column>
                <el-table-column label="Estado de ingreso · condición" min-width="170">
                  <template #default="{ row: i }">
                    <template v-if="i.condicion">{{ i.estado_material_texto }} · <el-tag size="small" :type="CONDICION_TIPO[i.condicion]" :data-condicion-consulta="`${v.numero}-${i.item}`">{{ i.condicion_texto }}</el-tag></template>
                    <div v-if="i.reposicion" class="text-xs text-amber-600">Repuesto: ítem {{ i.reposicion.item }} del vale de salida</div>
                  </template>
                </el-table-column>
                <el-table-column label="Comentarios" min-width="160">
                  <template #default="{ row: i }">
                    <div v-if="i.comentario" class="text-xs">Área: {{ i.comentario }}</div>
                    <div v-if="i.comentario_almacen" class="text-xs">Almacén: {{ i.comentario_almacen }}</div>
                  </template>
                </el-table-column>
              </el-table>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Número" width="110">
          <template #default="{ row: v }">
            <strong :data-vale-entrada="v.numero">{{ v.numero }}</strong>
            <div v-if="v.tipo_texto"><el-tag size="small" :type="v.tipo === 'total' ? 'success' : 'warning'" effect="plain">{{ v.tipo_texto }}</el-tag></div>
          </template>
        </el-table-column>
        <el-table-column label="Estado" width="140">
          <template #default="{ row: v }">
            <el-tag size="small" :type="ESTADO_ENTRADA_TIPO[v.estado]" :data-estado-entrada-consulta="v.numero">{{ v.estado_texto }}</el-tag>
            <div v-if="v.motivo_rechazo || v.motivo_anulacion" class="text-xs text-gray-500">{{ v.motivo_rechazo || v.motivo_anulacion }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Vale de salida" prop="vale_salida" width="115" />
        <el-table-column label="Obra · almacén" width="130"><template #default="{ row: v }">{{ v.proyecto?.codigo }} · {{ v.almacen?.codigo }}</template></el-table-column>
        <el-table-column label="Área" prop="area" min-width="120" />
        <el-table-column label="Solicitado por" min-width="160">
          <template #default="{ row: v }">
            {{ v.solicitante_nombre }}
            <div v-if="v.digitado_por_nombre" class="text-xs text-gray-500">Digitado por: {{ v.digitado_por_nombre }}</div>
            <div v-if="v.autorizado_nombre" class="text-xs text-gray-500">Autorizó: {{ v.autorizado_nombre }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Fecha" width="95"><template #default="{ row: v }">{{ fechaCorta(v.solicitado_en) }}</template></el-table-column>
        <el-table-column label="Recibió" min-width="130">
          <template #default="{ row: v }">{{ v.recibido_nombre }}<div v-if="v.fecha_devolucion" class="text-xs text-gray-500">{{ fechaCorta(v.fecha_devolucion) }}</div></template>
        </el-table-column>
        <el-table-column label="" width="95" align="center">
          <template #default="{ row: v }"><el-button size="small" :icon="Printer" :data-pdf-entrada="v.numero" @click="pdfEntrada(v)">PDF</el-button></template>
        </el-table-column>
      </el-table>
      <div v-if="listas.entradas.total > porPagina" class="mt-3 flex justify-end">
        <el-pagination v-model:current-page="listas.entradas.pagina" :page-size="porPagina" :total="listas.entradas.total" layout="prev, pager, next" @current-change="cargar('entradas')" />
      </div>
    </div>

    <!-- Herramientas por devolver -->
    <HerramientasPorDevolver v-if="pestana === 'por-devolver' && listo" quien="consulta" :almacenes="op.almacenes"
      :cargar-fn="(p) => porDevolverConsulta(quien, p)" :excel-fn="(p) => excelConsultaVales(quien, 'por-devolver', p)" />
  </div>
</template>
