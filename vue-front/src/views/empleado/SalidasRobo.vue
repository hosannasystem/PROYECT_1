<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Close, Remove } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesRobo, stockParaRobo, registrarRobo, listarRobos, anularRobo } from '@/api/salidasRobo'
import { cantidad } from '@/utils/envioAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Salida de material de almacén por caso de robo o extravío» (hojas del
 * almacenero de proyecto y del de sede principal). El almacenero elige una
 * fila de su stock; la guía de compra, la ref. de requerimiento y el área
 * salen solas. Escribe cantidad, estado, condición, motivo, fecha del robo,
 * comentario y documento sustentatorio, y da SALIDA: el stock baja al
 * instante (sin aprobación). Abajo, lo registrado; se puede anular con
 * motivo (el material vuelve a su stock).
 */
const almacenes = ref([])
const estadosMaterial = ref([])
const condiciones = ref([])
const motivos = ref([])
const hoy = ref('')
const almacenId = ref(null)

// ─── Registrar ───
const stock = ref([])
const cargandoStock = ref(true)
const vacio = () => ({ clave: null, cantidad: 1, estado_material: null, condicion: 'operativo', motivo: null, fecha_robo: '', comentario: '', documento_sustento: '' })
const form = ref(vacio())
const errores = ref({})
const guardando = ref(false)
const fila = computed(() => stock.value.find((f) => f.clave === form.value.clave) || null)

async function cargarStock() {
  cargandoStock.value = true
  try {
    const r = await stockParaRobo({ almacen_id: almacenId.value || undefined })
    stock.value = r.data
    if (form.value.clave && !fila.value) form.value.clave = null
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el stock.'))
  } finally {
    cargandoStock.value = false
  }
}
const etiqueta = (f) =>
  `${f.descripcion} · ${f.area}${f.ubicacion ? ' · ' + f.ubicacion : ''}${f.codigo_inventario ? ' · ' + f.codigo_inventario : ''} (${cantidad(f.stock)})`
watch(
  () => form.value.clave,
  () => {
    if (fila.value && form.value.cantidad > fila.value.stock) form.value.cantidad = fila.value.stock
    errores.value = {}
  }
)
// El aviso de un campo se va cuando el campo se llena.
watch(
  form,
  (v) => {
    for (const k of Object.keys(errores.value)) {
      const x = v[k]
      if (k !== 'fila' && x !== null && x !== '' && !(typeof x === 'string' && !x.trim()) && !(k === 'cantidad' && !(Number(x) > 0))) delete errores.value[k]
    }
  },
  { deep: true }
)
const dia = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const noFutura = (d) => !!hoy.value && dia(d) > hoy.value

async function salida() {
  errores.value = {}
  const f = fila.value
  if (!f) return (errores.value = { fila: 'Elige el material del stock.' })
  const v = form.value
  const faltan = {}
  if (!(Number(v.cantidad) > 0)) faltan.cantidad = 'Escribe la cantidad.'
  if (!v.estado_material) faltan.estado_material = 'Elige el estado del material.'
  if (!v.condicion) faltan.condicion = 'Elige la condición del material.'
  if (!v.motivo) faltan.motivo = 'Elige ROBO o EXTRAVÍO.'
  if (!v.fecha_robo) faltan.fecha_robo = 'Elige la fecha del robo o extravío.'
  if (!v.comentario.trim()) faltan.comentario = 'Escribe un comentario.'
  if (!v.documento_sustento.trim()) faltan.documento_sustento = 'Escribe el documento sustentatorio.'
  if (Object.keys(faltan).length) {
    errores.value = faltan
    return ElMessage.warning(Object.values(faltan)[0])
  }
  const motivo = motivos.value.find((m) => m.valor === v.motivo)?.texto?.toUpperCase()
  try {
    await ElMessageBox.confirm(
      `Salida por ${motivo}: ${cantidad(v.cantidad)} ${f.unidad || ''} de ${f.descripcion}${f.codigo_inventario ? ' (' + f.codigo_inventario + ')' : ''} del almacén ${f.almacen.codigo}. El stock baja ahora.`,
      'Dar SALIDA',
      { confirmButtonText: 'SALIDA', cancelButtonText: 'Volver', type: 'warning' }
    )
  } catch {
    return
  }
  guardando.value = true
  try {
    const r = await registrarRobo({
      almacen_id: f.almacen.id,
      material_id: f.material_id,
      descripcion: f.descripcion,
      unidad_medida_id: f.unidad_medida_id,
      area_id: f.area_id,
      ubicacion: f.ubicacion,
      codigo_inventario: f.codigo_inventario,
      cantidad: v.cantidad,
      estado_material: v.estado_material,
      condicion: v.condicion,
      motivo: v.motivo,
      fecha_robo: v.fecha_robo,
      comentario: v.comentario,
      documento_sustento: v.documento_sustento,
    })
    ElMessage.success(r.message)
    form.value = vacio()
    cargarStock()
    pagina.value = 1
    cargarLista()
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    errores.value = Object.fromEntries(Object.entries(errs).map(([k, m]) => [k, m[0]]))
    ElMessage.error(errorDe(e, 'No se pudo registrar.'))
  } finally {
    guardando.value = false
  }
}

// ─── Lo registrado ───
const filas = ref([])
const total = ref(0)
const porEstado = ref({})
const pagina = ref(1)
const porPagina = 20
const buscar = ref('')
const estado = ref('')
const cargandoLista = ref(true)
const trabajando = ref(null)

async function cargarLista() {
  cargandoLista.value = true
  try {
    const r = await listarRobos({
      almacen_id: almacenId.value || undefined,
      estado: estado.value || undefined,
      buscar: buscar.value.trim() || undefined,
      page: pagina.value,
      por_pagina: porPagina,
    })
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
watch(estado, () => {
  pagina.value = 1
  cargarLista()
})
watch(almacenId, () => {
  pagina.value = 1
  form.value.clave = null
  cargarStock()
  cargarLista()
})

async function anular(f) {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(
      `Anular la salida ${f.numero}: ${f.descripcion} (${cantidad(f.cantidad)} ${f.unidad || ''}). El material vuelve a tu stock. Escribe el motivo:`,
      'Anular',
      { confirmButtonText: 'Anular', cancelButtonText: 'Volver', inputValidator: (v) => (v && v.trim() ? true : 'Escribe el motivo.') }
    ))
  } catch {
    return
  }
  trabajando.value = f.id
  try {
    const r = await anularRobo(f.id, motivo)
    ElMessage.success(r.message)
    cargarLista()
    cargarStock()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo anular.'))
  } finally {
    trabajando.value = null
  }
}

onMounted(async () => {
  try {
    const r = await opcionesRobo()
    almacenes.value = r.almacenes
    estadosMaterial.value = r.estados_material
    condiciones.value = r.condiciones
    motivos.value = r.motivos
    hoy.value = r.hoy
  } catch {
    /* el aviso sale abajo */
  }
  cargarStock()
  cargarLista()
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <span class="titulo-hoja">SALIDA DE MATERIAL DE ALMACÉN POR CASO DE ROBO O EXTRAVÍO</span>
      <span class="aviso-hoja">Al dar clic en SALIDA, el stock baja al instante.</span>
      <div class="flex-1" />
      <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos mis almacenes" class="!w-56" data-almacen>
        <el-option v-for="a in almacenes" :key="a.id" :label="`${a.codigo} — ${a.nombre}`" :value="a.id" />
      </el-select>
    </div>

    <el-alert v-if="!almacenes.length && !cargandoStock" type="warning" :closable="false" show-icon class="mb-3" title="No estás a cargo de ningún almacén." />

    <!-- Registrar -->
    <div class="mb-4 bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4" v-loading="cargandoStock">
      <div class="grid gap-3 md:grid-cols-4">
        <div class="md:col-span-4">
          <label class="etiqueta">MATERIAL DEL STOCK (DESCRIPCIÓN · ÁREA · UBICACIÓN · CÓDIGO)</label>
          <el-select v-model="form.clave" filterable clearable placeholder="Busca y elige el material robado o extraviado" class="!w-full" data-fila no-data-text="No hay material en tu stock.">
            <el-option v-for="f in stock" :key="f.clave" :value="f.clave" :label="etiqueta(f)">
              <span>{{ f.descripcion }}</span>
              <span class="text-xs text-gray-500"> — {{ f.area }}{{ f.ubicacion ? ' · ' + f.ubicacion : '' }}{{ f.codigo_inventario ? ' · ' + f.codigo_inventario : '' }}: {{ cantidad(f.stock) }}{{ almacenes.length > 1 ? ' · ' + f.almacen.codigo : '' }}</span>
            </el-option>
          </el-select>
          <div v-if="errores.fila" class="error">{{ errores.fila }}</div>
        </div>

        <template v-if="fila">
          <div class="dato" data-dato="unidad"><b>UNIDAD DE MEDIDA:</b> {{ fila.unidad }}</div>
          <div class="dato" data-dato="codigo"><b>CÓDIGO DE INVENTARIO:</b> {{ fila.codigo_inventario || '—' }}</div>
          <div class="dato" data-dato="guia"><b>N.º DE GUÍA DE LA COMPRA:</b> {{ fila.guias_compra || '—' }}</div>
          <div class="dato" data-dato="req"><b>REF. REQUERIMIENTO:</b> {{ fila.requerimientos || '—' }}</div>
          <div class="dato" data-dato="area"><b>ÁREA:</b> {{ fila.area }}</div>
          <div class="dato"><b>UBICACIÓN:</b> {{ fila.ubicacion || 'Sin ubicación' }}</div>
          <div class="dato" data-dato="stock"><b>HAY EN STOCK:</b> {{ cantidad(fila.stock) }}</div>
          <div class="dato"><b>ALMACÉN:</b> {{ fila.almacen.codigo }}</div>
        </template>

        <div>
          <label class="etiqueta">CANTIDAD</label>
          <el-input-number v-model="form.cantidad" :min="0" :max="fila ? fila.stock : undefined" :precision="3" controls-position="right" class="!w-full" data-cantidad />
          <div v-if="errores.cantidad" class="error">{{ errores.cantidad }}</div>
        </div>
        <div>
          <label class="etiqueta">ESTADO DE MATERIAL</label>
          <el-select v-model="form.estado_material" placeholder="Elige" class="!w-full" data-estado>
            <el-option v-for="e in estadosMaterial" :key="e.valor" :label="e.texto" :value="e.valor" />
          </el-select>
          <div v-if="errores.estado_material" class="error">{{ errores.estado_material }}</div>
        </div>
        <div>
          <label class="etiqueta">CONDICIÓN DE MATERIAL</label>
          <el-select v-model="form.condicion" placeholder="Elige" class="!w-full" data-condicion>
            <el-option v-for="c in condiciones" :key="c.valor" :label="c.texto" :value="c.valor" />
          </el-select>
          <div v-if="errores.condicion" class="error">{{ errores.condicion }}</div>
        </div>
        <div>
          <label class="etiqueta">MOTIVO</label>
          <el-radio-group v-model="form.motivo" data-motivo>
            <el-radio-button v-for="m in motivos" :key="m.valor" :value="m.valor" :data-motivo-opcion="m.valor">{{ m.texto.toUpperCase() }}</el-radio-button>
          </el-radio-group>
          <div v-if="errores.motivo" class="error">{{ errores.motivo }}</div>
        </div>
        <div>
          <label class="etiqueta">FECHA DE ROBO</label>
          <span data-fecha-robo>
            <el-date-picker v-model="form.fecha_robo" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="dd/mm/aaaa" :disabled-date="noFutura" class="!w-full" />
          </span>
          <div v-if="errores.fecha_robo" class="error">{{ errores.fecha_robo }}</div>
        </div>
        <div class="md:col-span-3">
          <label class="etiqueta">COMENTARIO</label>
          <el-input v-model="form.comentario" maxlength="300" placeholder="Ej. SE EXTRAVIÓ DE ALMACÉN" data-comentario />
          <div v-if="errores.comentario" class="error">{{ errores.comentario }}</div>
        </div>
        <div class="md:col-span-3">
          <label class="etiqueta">DOC. SUSTENTARIO</label>
          <el-input v-model="form.documento_sustento" maxlength="200" placeholder="Ej. SEGÚN INFORME 002" data-documento />
          <div v-if="errores.documento_sustento" class="error">{{ errores.documento_sustento }}</div>
        </div>
        <div class="flex items-end">
          <el-button class="btn-salida !w-full" :icon="Remove" :loading="guardando" data-salida @click="salida">SALIDA</el-button>
        </div>
      </div>
      <div v-if="errores.almacen || errores.estado" class="error mt-2">{{ errores.almacen || errores.estado }}</div>
    </div>

    <!-- Lo registrado -->
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <span class="font-semibold">Salidas registradas</span>
      <el-radio-group v-model="estado" size="small" data-filtro-estado>
        <el-radio-button value="">Todas</el-radio-button>
        <el-radio-button value="registrado">Registradas ({{ porEstado.registrado || 0 }})</el-radio-button>
        <el-radio-button value="anulado">Anuladas ({{ porEstado.anulado || 0 }})</el-radio-button>
      </el-radio-group>
      <div class="flex-1" />
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, código, N.º, guía o documento" class="!w-80" data-buscar />
    </div>
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargandoLista">
      <el-table :data="filas" border size="small" class="tabla-excel" empty-text="Todavía no hay salidas por robo o extravío.">
        <el-table-column label="ITEM" width="92" fixed="left">
          <template #default="{ row }"><span class="font-mono" :data-numero="row.id">{{ row.numero }}</span><div class="text-xs text-gray-500">{{ row.almacen?.codigo }}</div></template>
        </el-table-column>
        <el-table-column label="DESCRIPCIÓN" width="150" fixed="left">
          <template #default="{ row }">
            {{ row.descripcion }}
            <div v-for="p in row.prestamos" :key="p.prestamo + '-' + p.item" class="text-xs text-orange-600">Prestado por {{ p.presto }} ({{ p.prestamo }}): {{ cantidad(p.cantidad) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="CANTIDAD" width="85" align="right"><template #default="{ row }">{{ cantidad(row.cantidad) }}</template></el-table-column>
        <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="85" />
        <el-table-column label="ESTADO DE MATERIAL" width="95"><template #default="{ row }">{{ row.estado_material_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CONDICIÓN DE MATERIAL" width="105"><template #default="{ row }">{{ row.condicion_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CÓDIGO DE INVENTARIO" width="95"><template #default="{ row }">{{ row.codigo_inventario }}</template></el-table-column>
        <el-table-column label="N.º DE GUÍA DE LA COMPRA" width="105"><template #default="{ row }"><span :data-guia-compra="row.id">{{ row.guias_compra }}</span></template></el-table-column>
        <el-table-column label="REF. REQUERIMIENTO" width="115"><template #default="{ row }"><span :data-req="row.id">{{ row.requerimientos }}</span></template></el-table-column>
        <el-table-column label="ÁREA" width="120"><template #default="{ row }">{{ row.area }}<div v-if="row.ubicacion" class="text-xs text-gray-500">{{ row.ubicacion }}</div></template></el-table-column>
        <el-table-column label="MOTIVO" width="90"><template #default="{ row }"><span :data-motivo-fila="row.id">{{ row.motivo_texto?.toUpperCase() }}</span></template></el-table-column>
        <el-table-column label="FECHA DE ROBO" width="95" class-name="col-amarilla"><template #default="{ row }">{{ fechaCorta(row.fecha_robo) }}</template></el-table-column>
        <el-table-column label="COMENTARIO" width="150" class-name="col-celeste-fuerte"><template #default="{ row }">{{ row.comentario }}</template></el-table-column>
        <el-table-column label="DOC. SUSTENTARIO" width="140" class-name="col-azul-oscuro"><template #default="{ row }">{{ row.documento_sustento }}</template></el-table-column>
        <el-table-column label="FECHA DE SALIDA DE MATERIAL" width="100" class-name="col-amarilla"><template #default="{ row }">{{ fechaCorta(row.fecha_salida) }}</template></el-table-column>
        <el-table-column label="SALIDA" width="120" fixed="right" class-name="col-celeste-fuerte">
          <template #default="{ row }">
            <span v-if="row.estado === 'registrado'" class="font-bold" :data-salida-fila="row.id">OK</span>
            <template v-else>
              <el-tag type="info" size="small" :data-salida-fila="row.id">ANULADO</el-tag>
              <div class="text-xs">{{ row.motivo_anulacion }}</div>
            </template>
            <div v-if="row.estado === 'registrado'">
              <el-button size="small" type="danger" plain :icon="Close" class="mt-1" :loading="trabajando === row.id" :data-anular="row.id" @click="anular(row)">Anular</el-button>
            </div>
          </template>
        </el-table-column>
      </el-table>
    </div>
    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next" @current-change="cargarLista" />
    </div>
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
.etiqueta {
  display: block;
  font-size: 0.75rem;
  font-weight: 600;
  margin-bottom: 0.2rem;
}
.dato {
  font-size: 0.8rem;
}
.error {
  font-size: 0.75rem;
  color: #dc2626;
  margin-top: 0.15rem;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #5bc0eb !important;
  color: #000;
  font-weight: 600;
}
.tabla-excel :deep(th.col-amarilla.el-table__cell),
.tabla-excel :deep(td.col-amarilla) {
  background-color: #ffff00 !important;
  color: #000;
}
.tabla-excel :deep(th.col-celeste-fuerte.el-table__cell) {
  background-color: #00b0f0 !important;
  color: #000;
}
.tabla-excel :deep(th.col-azul-oscuro.el-table__cell) {
  background-color: #0070c0 !important;
  color: #fff;
}
.btn-salida {
  background-color: #c00000;
  border-color: #c00000;
  color: #fff;
  font-weight: 700;
}
.btn-salida:hover {
  background-color: #a00000;
  border-color: #a00000;
  color: #fff;
}
</style>
