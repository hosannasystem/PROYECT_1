<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Upload, Close } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesDevolucion, prestamosPorDevolver, devolverMaterial, listarDevoluciones, anularDevolucion } from '@/api/devolucionesAlmacen'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { DEVOLUCION_TEXTO, DEVOLUCION_TIPO, errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Salida de material entre almacenes» (hoja «Parte de almacenero de
 * proyecto»): el responsable del almacén de obra devuelve lo que le
 * prestaron al almacén que lo prestó.
 * - «Material prestado»: escribe cuánto devuelve de cada préstamo, de qué
 *   ubicación de su stock sale, estado, condición y el N.º de guía de salida
 *   (lo digita el almacenero). «ENVIAR» baja el stock.
 * - «Salida de material entre almacenes»: lo enviado; la FECHA DE RECEPCIÓN
 *   y CONFORME se ven cuando el almacén que lo prestó lo recibe. Mientras
 *   está en ruta se puede anular (vuelve al stock).
 */
const vista = ref('prestamos')
const almacenes = ref([])
const estadosMaterial = ref([])
const condiciones = ref([])
const almacenId = ref(null)

// ─── Material prestado por devolver ───
const prestamos = ref([])
const cargandoPrestamos = ref(true)
const form = ref({}) // traslado_salida_id → lo que llena el almacenero
const errores = ref({}) // traslado_salida_id → mensaje
const guiaTodos = ref('')
const enviando = ref(false)

async function cargarPrestamos() {
  cargandoPrestamos.value = true
  try {
    const r = await prestamosPorDevolver({ almacen_id: almacenId.value || undefined })
    prestamos.value = r.data
    const f = {}
    for (const p of r.data) {
      f[p.traslado_salida_id] = form.value[p.traslado_salida_id] || {
        cantidad: 0,
        fila: p.fila,
        estado_material: p.estado_material,
        condicion: p.condicion,
        guia_salida: '',
      }
    }
    form.value = f
    errores.value = {}
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar lo prestado.'))
  } finally {
    cargandoPrestamos.value = false
  }
}
const filaDe = (p) => p.filas.find((x) => x.clave === form.value[p.traslado_salida_id]?.fila)
const maximo = (p) => Math.min(p.pendiente, filaDe(p)?.stock ?? 0)
const elegidos = computed(() => prestamos.value.filter((p) => Number(form.value[p.traslado_salida_id]?.cantidad) > 0))
// La guía para todos llena las que están vacías.
watch(guiaTodos, (g, antes) => {
  for (const f of Object.values(form.value)) if (!f.guia_salida || f.guia_salida === antes) f.guia_salida = g
})

async function enviar() {
  errores.value = {}
  if (!elegidos.value.length) return ElMessage.warning('Escribe cuánto devuelves en al menos un material.')
  const sinGuia = elegidos.value.find((p) => !form.value[p.traslado_salida_id].guia_salida?.trim())
  if (sinGuia) return ElMessage.warning(`Escribe el N.º de guía de salida (${sinGuia.descripcion}).`)
  const destinos = [...new Set(elegidos.value.map((p) => p.presto?.codigo))].join(', ')
  try {
    await ElMessageBox.confirm(
      `Se enviarán ${elegidos.value.length === 1 ? '1 material' : elegidos.value.length + ' materiales'} de vuelta a ${destinos}. El stock de tu almacén baja ahora.`,
      'Enviar devolución',
      { confirmButtonText: 'Enviar', cancelButtonText: 'Volver', type: 'info' }
    )
  } catch {
    return
  }
  enviando.value = true
  // Una llamada por almacén de obra (si estás a cargo de varios).
  const porAlmacen = {}
  for (const p of elegidos.value) (porAlmacen[p.almacen.id] ||= []).push(p)
  const mensajes = []
  try {
    for (const [id, lista] of Object.entries(porAlmacen)) {
      try {
        const r = await devolverMaterial({
          almacen_id: Number(id),
          items: lista.map((p) => {
            const f = form.value[p.traslado_salida_id]
            const fila = filaDe(p) || {}
            return {
              traslado_salida_id: p.traslado_salida_id,
              cantidad: f.cantidad,
              area_id: fila.area_id ?? null,
              ubicacion: fila.ubicacion ?? null,
              codigo_inventario: fila.codigo_inventario ?? null,
              estado_material: f.estado_material,
              condicion: f.condicion,
              guia_salida: f.guia_salida,
            }
          }),
        })
        mensajes.push(r.message)
        for (const p of lista) delete form.value[p.traslado_salida_id]
      } catch (e) {
        const errs = e?.response?.data?.errors || {}
        for (const [k, v] of Object.entries(errs)) {
          const m = k.match(/^items\.(\d+)\./)
          if (m && lista[Number(m[1])]) errores.value[lista[Number(m[1])].traslado_salida_id] = v[0]
        }
        ElMessage.error(errorDe(e, 'No se pudo enviar.'))
      }
    }
    if (mensajes.length) ElMessage.success(mensajes.join(' '))
    const quedaron = { ...errores.value }
    await cargarPrestamos()
    errores.value = quedaron
    if (mensajes.length) cargarLista()
  } finally {
    enviando.value = false
  }
}

// ─── Salida de material entre almacenes (lo enviado) ───
const filas = ref([])
const total = ref(0)
const porEstado = ref({})
const pagina = ref(1)
const porPagina = 20
const buscar = ref('')
const cargandoLista = ref(true)
const trabajando = ref(null)

async function cargarLista() {
  cargandoLista.value = true
  try {
    const r = await listarDevoluciones({ almacen_id: almacenId.value || undefined, buscar: buscar.value.trim() || undefined, page: pagina.value, por_pagina: porPagina })
    filas.value = r.data
    total.value = r.total
    porEstado.value = r.por_estado || {}
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargandoLista.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargarLista()
}, 400)
watch(buscar, buscarLuego)
watch(almacenId, () => {
  pagina.value = 1
  cargarPrestamos()
  cargarLista()
})

async function anular(f) {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`Anular la salida de ${f.descripcion} (${cantidad(f.cantidad)} ${f.unidad || ''}), guía ${f.guia_salida}. El material vuelve a tu stock. Escribe el motivo:`, 'Anular', {
      confirmButtonText: 'Anular',
      cancelButtonText: 'Volver',
      inputValidator: (v) => (v && v.trim() ? true : 'Escribe el motivo.'),
    }))
  } catch {
    return
  }
  trabajando.value = f.id
  try {
    const r = await anularDevolucion(f.id, motivo)
    ElMessage.success(r.message)
    cargarLista()
    cargarPrestamos()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo anular.'))
  } finally {
    trabajando.value = null
  }
}

onMounted(async () => {
  try {
    const r = await opcionesDevolucion()
    almacenes.value = r.almacenes
    estadosMaterial.value = r.estados_material
    condiciones.value = r.condiciones
  } catch {
    /* el aviso sale abajo */
  }
  cargarPrestamos()
  cargarLista()
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <span class="titulo-hoja">SALIDA DE MATERIAL ENTRE ALMACENES</span>
      <span class="aviso-hoja">Devuelve lo prestado al almacén que lo prestó.</span>
      <div class="flex-1" />
      <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos mis almacenes" class="!w-56">
        <el-option v-for="a in almacenes" :key="a.id" :label="`${a.codigo} — ${a.nombre}`" :value="a.id" />
      </el-select>
    </div>

    <el-alert v-if="!almacenes.length && !cargandoPrestamos" type="warning" :closable="false" show-icon class="mb-3" title="No estás a cargo de ningún almacén." />

    <el-tabs v-model="vista">
      <el-tab-pane name="prestamos">
        <template #label><span data-tab="prestamos">Material prestado por devolver ({{ prestamos.length }})</span></template>
      </el-tab-pane>
      <el-tab-pane name="salidas">
        <template #label><span data-tab="salidas">Salida de material entre almacenes ({{ porEstado.en_ruta || 0 }} en ruta)</span></template>
      </el-tab-pane>
    </el-tabs>

    <!-- Material prestado por devolver -->
    <template v-if="vista === 'prestamos'">
      <div class="mb-3 flex flex-wrap items-center gap-3">
        <span class="text-sm font-semibold">N.º de guía de salida para todos:</span>
        <el-input v-model="guiaTodos" maxlength="30" placeholder="Ej. EG07-2026" class="!w-44" data-guia-todos />
        <span class="text-xs text-gray-500">Puedes cambiar la guía de cada material en su fila.</span>
      </div>
      <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargandoPrestamos">
        <el-table :data="prestamos" border size="small" class="tabla-excel" row-key="traslado_salida_id" empty-text="No tienes material prestado por devolver.">
          <el-table-column label="PRÉSTAMO" width="92" fixed="left" class-name="col-celeste">
            <template #default="{ row }"><span class="font-mono">{{ row.prestamo }}</span><div class="text-xs">ítem {{ row.prestamo_item }} · {{ row.almacen.codigo }}</div></template>
          </el-table-column>
          <el-table-column label="DESCRIPCIÓN" prop="descripcion" width="150" fixed="left" class-name="col-celeste" />
          <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="80" class-name="col-celeste" />
          <el-table-column label="CÓDIGO DE INVENTARIO" width="92" class-name="col-celeste"><template #default="{ row }">{{ row.codigo_inventario }}</template></el-table-column>
          <el-table-column label="N.º DE GUÍA DE LA COMPRA" width="95" class-name="col-celeste"><template #default="{ row }">{{ row.guias_compra }}</template></el-table-column>
          <el-table-column label="REFERENCIA DE ALMACÉN DESTINO FINAL" width="125" class-name="col-celeste">
            <template #default="{ row }"><span :data-presto="row.traslado_salida_id">{{ row.presto?.nombre }}</span><div class="text-xs">{{ row.presto?.codigo }}</div></template>
          </el-table-column>
          <el-table-column label="TIEMPO DE USO" width="100" class-name="col-celeste"><template #default="{ row }"><span class="text-xs">{{ row.tiempo_uso }}</span></template></el-table-column>
          <el-table-column label="POR DEVOLVER" width="78" align="right" class-name="col-celeste">
            <template #default="{ row }"><span :data-pendiente="row.traslado_salida_id">{{ cantidad(row.pendiente) }}</span><div v-if="row.devuelto" class="text-xs">de {{ cantidad(row.prestado) }}</div></template>
          </el-table-column>

          <!-- Lo llena el almacenero -->
          <el-table-column label="DEVUELVE" width="112">
            <template #default="{ row }">
              <el-input-number v-if="form[row.traslado_salida_id]" v-model="form[row.traslado_salida_id].cantidad" :min="0" :max="maximo(row)" :precision="3" controls-position="right" size="small" class="!w-full" :data-devuelve="row.traslado_salida_id" />
            </template>
          </el-table-column>
          <el-table-column label="SALE DE (UBICACIÓN EN TU ALMACÉN)" width="165">
            <template #default="{ row }">
              <el-select v-if="form[row.traslado_salida_id] && row.filas.length" v-model="form[row.traslado_salida_id].fila" size="small" :data-fila="row.traslado_salida_id">
                <el-option v-for="x in row.filas" :key="x.clave" :value="x.clave" :label="`${x.ubicacion || 'Sin ubicación'}${x.codigo_inventario ? ' · ' + x.codigo_inventario : ''} (${cantidad(x.stock)})`">
                  <span>{{ x.ubicacion || 'Sin ubicación' }}{{ x.codigo_inventario ? ' · ' + x.codigo_inventario : '' }}</span>
                  <span class="text-xs text-gray-500"> — {{ x.area }}: {{ cantidad(x.stock) }}</span>
                </el-option>
              </el-select>
              <span v-else class="text-xs text-red-600">Ya no está en tu stock.</span>
            </template>
          </el-table-column>
          <el-table-column label="ESTADO DE MATERIAL" width="115">
            <template #default="{ row }">
              <el-select v-if="form[row.traslado_salida_id]" v-model="form[row.traslado_salida_id].estado_material" size="small" :data-estado-material="row.traslado_salida_id">
                <el-option v-for="e in estadosMaterial" :key="e.valor" :label="e.texto" :value="e.valor" />
              </el-select>
            </template>
          </el-table-column>
          <el-table-column label="CONDICIÓN DE MATERIAL" width="120">
            <template #default="{ row }">
              <el-select v-if="form[row.traslado_salida_id]" v-model="form[row.traslado_salida_id].condicion" size="small" :data-condicion="row.traslado_salida_id">
                <el-option v-for="c in condiciones" :key="c.valor" :label="c.texto" :value="c.valor" />
              </el-select>
            </template>
          </el-table-column>
          <el-table-column label="N.º DE LA GUÍA DE SALIDA DE MOVIMIENTO ENTRE ALMACENES" min-width="150" class-name="col-roja">
            <template #default="{ row }">
              <el-input v-if="form[row.traslado_salida_id]" v-model="form[row.traslado_salida_id].guia_salida" maxlength="30" size="small" placeholder="Ej. EG07-2026" :data-guia="row.traslado_salida_id" />
              <div v-if="errores[row.traslado_salida_id]" class="text-xs text-red-600 mt-0.5" :data-error="row.traslado_salida_id">{{ errores[row.traslado_salida_id] }}</div>
            </template>
          </el-table-column>
        </el-table>
      </div>
      <div v-if="prestamos.length" class="mt-3 flex items-center gap-3">
        <span class="text-xs text-gray-500">El destino es siempre el almacén que lo prestó. Puedes devolver por partes. El stock baja al enviar.</span>
        <div class="flex-1" />
        <el-button class="btn-enviar" :icon="Upload" :loading="enviando" data-enviar @click="enviar">ENVIAR ({{ elegidos.length }})</el-button>
      </div>
    </template>

    <!-- Salida de material entre almacenes (lo enviado) -->
    <template v-else>
      <div class="mb-3 flex justify-end">
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, código, N.º o guía" class="!w-72" />
      </div>
      <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargandoLista">
        <el-table :data="filas" border size="small" class="tabla-excel tabla-salida" empty-text="Todavía no devolviste material a otros almacenes.">
          <el-table-column label="ITEM" width="88" fixed="left">
            <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span><div class="text-xs text-gray-500">ítem {{ row.item }}</div></template>
          </el-table-column>
          <el-table-column label="DESCRIPCIÓN" prop="descripcion" width="140" fixed="left" />
          <el-table-column label="CANTIDAD" width="88" align="right"><template #default="{ row }">{{ cantidad(row.cantidad) }}</template></el-table-column>
          <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="80" />
          <el-table-column label="ESTADO DE MATERIAL" width="90" class-name="col-media"><template #default="{ row }">{{ row.estado_material_texto?.toUpperCase() }}</template></el-table-column>
          <el-table-column label="CONDICIÓN DE MATERIAL" width="100" class-name="col-media"><template #default="{ row }">{{ row.condicion_texto?.toUpperCase() }}</template></el-table-column>
          <el-table-column label="CÓDIGO DE INVENTARIO" width="92" class-name="col-media"><template #default="{ row }">{{ row.codigo_inventario }}</template></el-table-column>
          <el-table-column label="N.º DE GUÍA DE LA COMPRA" width="95" class-name="col-media"><template #default="{ row }">{{ row.guias_compra }}</template></el-table-column>
          <el-table-column label="N.º DE LA GUÍA DE SALIDA DE MOVIMIENTO ENTRE ALMACENES" width="125" class-name="col-media">
            <template #default="{ row }"><span :data-guia-salida="row.id">{{ row.guia_salida }}</span></template>
          </el-table-column>
          <el-table-column label="REFERENCIA DE ALMACÉN DESTINO FINAL" width="125" class-name="col-media">
            <template #default="{ row }">{{ row.destino?.nombre }}<div class="text-xs">{{ row.destino?.codigo }}</div></template>
          </el-table-column>
          <el-table-column label="FECHA SALIDA DE ALMACÉN DE PROYECTO" width="100" class-name="col-celeste-claro"><template #default="{ row }">{{ fechaCorta(row.fecha_salida) }}</template></el-table-column>
          <el-table-column label="FECHA DE RECEPCIÓN" width="95" class-name="col-amarilla-clara">
            <template #default="{ row }"><span :data-fecha-recepcion="row.id">{{ fechaCorta(row.fecha_recepcion) }}</span></template>
          </el-table-column>
          <el-table-column label="CONFORME" width="125" fixed="right" class-name="col-azul">
            <template #default="{ row }">
              <span v-if="row.estado === 'conforme'" class="font-bold" :data-conforme="row.id">OK</span>
              <span v-else-if="row.estado === 'observado'" class="font-bold" :data-conforme="row.id">OBSERVADO</span>
              <el-tag v-else :type="DEVOLUCION_TIPO[row.estado]" size="small" :data-conforme="row.id">{{ DEVOLUCION_TEXTO[row.estado] }}</el-tag>
              <div v-if="row.faltante" class="text-xs">FALTANTE: {{ cantidad(row.faltante) }}</div>
              <div v-if="row.comentario" class="text-xs">{{ row.comentario }}</div>
              <div v-if="row.motivo_anulacion" class="text-xs">{{ row.motivo_anulacion }}</div>
              <el-button v-if="row.estado === 'en_ruta'" size="small" type="danger" plain :icon="Close" class="mt-1" :loading="trabajando === row.id" :data-anular="row.id" @click="anular(row)">Anular</el-button>
            </template>
          </el-table-column>
        </el-table>
      </div>
      <div v-if="total > porPagina" class="mt-3 flex justify-end">
        <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next" @current-change="cargarLista" />
      </div>
    </template>
  </EmpleadoLayout>
</template>

<style scoped>
.titulo-hoja {
  background-color: #002060;
  color: #fff;
  font-weight: 600;
  font-size: 0.85rem;
  padding: 0.35rem 0.8rem;
}
.aviso-hoja {
  background-color: #ff0000;
  color: #fff;
  font-size: 0.8rem;
  padding: 0.35rem 0.8rem;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #0070c0 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-excel :deep(th.col-celeste.el-table__cell),
.tabla-salida :deep(.el-table__header th.el-table__cell) {
  background-color: #5bc0eb !important;
  color: #000;
}
.tabla-salida :deep(th.col-media.el-table__cell) {
  background-color: #49b0e0 !important;
  color: #000;
}
.tabla-excel :deep(th.col-roja.el-table__cell) {
  background-color: #c00000 !important;
  color: #fff;
}
.tabla-excel :deep(th.col-celeste-claro.el-table__cell),
.tabla-excel :deep(td.col-celeste-claro) {
  background-color: #8fd0ef !important;
  color: #000;
}
.tabla-excel :deep(th.col-amarilla-clara.el-table__cell),
.tabla-excel :deep(td.col-amarilla-clara) {
  background-color: #ffff00 !important;
  color: #000;
}
.tabla-excel :deep(th.col-azul.el-table__cell) {
  background-color: #0070c0 !important;
  color: #fff;
}
.btn-enviar {
  background-color: #00b050;
  border-color: #00b050;
  color: #fff;
  font-weight: 700;
}
.btn-enviar:hover {
  background-color: #009944;
  border-color: #009944;
  color: #fff;
}
</style>
