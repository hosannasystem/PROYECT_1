<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Download, CircleCheck, CircleClose, RefreshLeft } from '@element-plus/icons-vue'
import { listarProveedores, descargarExcelProveedores, cambiarEstadoProveedor } from '@/api/proveedores'
import { guardarRubrosDeProveedor } from '@/api/rubrosProveedor'
import ElegirRubros from '@/components/ElegirRubros.vue'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * «Relación de proveedores» con sus datos generales y cuentas bancarias
 * (hojas «Datos generales» y «Datos bancarios»). Los datos los llena cada
 * proveedor con su link: aquí solo se ven.
 * - Con `editable` (Logística): aprobar, pasar a inactivo o volver a pendiente.
 * - Sin `editable` (gerente, Administración): solo ver y descargar Excel.
 * Cada fila se abre (flecha) para ver todos sus datos y sus cuentas.
 */
const props = defineProps({
  actor: { type: String, default: 'empleado' },
  editable: { type: Boolean, default: false },
})

const FILTRO_ESTADO = [
  { valor: 'todos', texto: 'Todos' },
  { valor: 'pendiente', texto: 'Pendientes' },
  { valor: 'aprobado', texto: 'Aprobados' },
  { valor: 'inactivo', texto: 'Inactivos' },
]
const ESTADO_CORTO = { pendiente: 'Pendiente', aprobado: 'Aprobado', inactivo: 'Inactivo' }
const COLOR_ESTADO = { pendiente: 'warning', aprobado: 'success', inactivo: 'info' }

const filas = ref([])
const meta = ref({ pagina: 1, por_pagina: 50, total: 0, ultima_pagina: 1, pendientes: 0 })
const filtros = reactive({ buscar: '', estado: 'todos', rubro_id: null, page: 1, por_pagina: 50 })
const cargando = ref(false)
const descargando = ref(false)
const ocupado = ref(null)
let ultimaCarga = 0

function parametros(conPagina = true) {
  const p = { estado: filtros.estado }
  if (filtros.rubro_id !== null) p.rubro_id = filtros.rubro_id
  if (filtros.buscar.trim()) p.buscar = filtros.buscar.trim()
  if (conPagina) {
    p.page = filtros.page
    p.por_pagina = filtros.por_pagina
  }
  return p
}

async function cargar() {
  const pedido = ++ultimaCarga
  cargando.value = true
  try {
    const respuesta = await listarProveedores(props.actor, parametros())
    if (pedido !== ultimaCarga) return
    if (!respuesta.data.length && respuesta.meta.pagina > 1 && respuesta.meta.total > 0) {
      filtros.page = respuesta.meta.ultima_pagina
      return cargar()
    }
    filas.value = respuesta.data
    meta.value = respuesta.meta
    rubros.value = respuesta.rubros
  } catch (e) {
    if (pedido !== ultimaCarga) return
    filas.value = []
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la relación de proveedores.')
  } finally {
    if (pedido === ultimaCarga) cargando.value = false
  }
}

let espera = null
watch(() => filtros.buscar, () => {
  clearTimeout(espera)
  espera = setTimeout(() => {
    filtros.page = 1
    cargar()
  }, 400)
})
watch(() => [filtros.estado, filtros.rubro_id], () => {
  filtros.page = 1
  cargar()
})
onBeforeUnmount(() => clearTimeout(espera))

function cambiarPagina(p) {
  filtros.page = p
  cargar()
}
function cambiarTamano(n) {
  filtros.por_pagina = n
  filtros.page = 1
  cargar()
}

// ---------- A qué se dedica ----------
const rubros = ref([])
const eligiendo = ref(null) // { proveedor, aprobar }
const dlgRubros = computed({ get: () => !!eligiendo.value, set: (v) => !v && (eligiendo.value = null) })
async function guardarRubros(ids) {
  const { proveedor, aprobar } = eligiendo.value
  try {
    const { data } = await guardarRubrosDeProveedor(proveedor.id, ids)
    const i = filas.value.findIndex((f) => f.id === data.id)
    if (i >= 0) filas.value[i] = data
    if (aprobar) setTimeout(() => cambiarEstado(data, 'aprobado'))
    else ElMessage.success('Tipo de proveedor guardado.')
    return true
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.rubros?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  }
}

const ACCIONES = {
  aprobado: {
    titulo: 'Aprobar proveedor',
    texto: (p) => `¿Aprobar a ${p.razon_social} (RUC ${p.ruc})? Podrá recibir requerimientos y cotizar.`,
    hecho: 'Proveedor aprobado.',
  },
  inactivo: {
    titulo: 'Pasar a inactivo',
    texto: (p) => `${p.razon_social} (RUC ${p.ruc}) ya no podrá entrar al sistema. Puedes volver a aprobarlo cuando quieras. ¿Continuar?`,
    hecho: 'Proveedor pasado a inactivo.',
  },
  pendiente: {
    titulo: 'Volver a pendiente',
    texto: (p) => `¿Volver a poner a ${p.razon_social} como pendiente de aprobación?`,
    hecho: 'Proveedor vuelto a pendiente.',
  },
}

async function cambiarEstado(proveedor, estado) {
  // Se aprueba sabiendo a qué se dedica.
  if (estado === 'aprobado' && !proveedor.rubros.length) return (eligiendo.value = { proveedor, aprobar: true })
  const accion = ACCIONES[estado]
  try {
    await ElMessageBox.confirm(accion.texto(proveedor), accion.titulo, {
      confirmButtonText: 'Sí',
      cancelButtonText: 'Volver',
      type: estado === 'inactivo' ? 'warning' : 'info',
    })
  } catch {
    return
  }
  ocupado.value = proveedor.id
  try {
    const { data } = await cambiarEstadoProveedor(proveedor.id, estado)
    // Si el filtro ya no lo incluye, recargar la página; si no, cambiar la fila.
    if (filtros.estado !== 'todos' && filtros.estado !== data.estado) {
      await cargar()
    } else {
      const i = filas.value.findIndex((f) => f.id === data.id)
      if (i >= 0) filas.value[i] = data
      meta.value.pendientes += (data.estado === 'pendiente' ? 1 : 0) - (proveedor.estado === 'pendiente' ? 1 : 0)
    }
    ElMessage.success(accion.hecho)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar el estado.')
  } finally {
    ocupado.value = null
  }
}

async function descargarExcel() {
  descargando.value = true
  try {
    const blob = await descargarExcelProveedores(props.actor, parametros(false))
    descargarArchivo(blob, 'relacion-proveedores.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    descargando.value = false
  }
}

const fecha = (valor) => {
  if (!valor) return ''
  // «2015-01-10» (solo fecha) se muestra tal cual, sin correrse por la zona horaria.
  const solo = /^(\d{4})-(\d{2})-(\d{2})$/.exec(valor)
  if (solo) return `${solo[3]}/${solo[2]}/${solo[1]}`
  return new Date(valor).toLocaleDateString('es-PE', { day: '2-digit', month: '2-digit', year: 'numeric' })
}
/** Volvió a pendiente porque cambió sus cuentas después de aprobado: revisarlas. */
const cambioCuentas = (p) => p.estado === 'pendiente' && p.aprobado_en && p.cuentas_cambiadas_en && p.cuentas_cambiadas_en >= p.aprobado_en
const numeroItem = (index) => (meta.value.pagina - 1) * meta.value.por_pagina + index + 1

onMounted(cargar)
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-input
        v-model="filtros.buscar"
        :prefix-icon="Search"
        clearable
        placeholder="Buscar por código, RUC, razón social, correo, celular o actividad"
        class="buscador"
      />
      <el-select v-model="filtros.estado" class="filtro-estado">
        <el-option v-for="e in FILTRO_ESTADO" :key="e.valor" :label="e.texto" :value="e.valor" />
      </el-select>
      <el-select v-model="filtros.rubro_id" clearable :value-on-clear="null" placeholder="Todos los rubros" class="!w-56" data-filtro-rubro>
        <el-option v-for="r in rubros" :key="r.id" :label="r.nombre" :value="r.id" />
        <el-option label="Sin rubro" :value="0" />
      </el-select>
      <el-tag v-if="meta.pendientes" type="warning" effect="light" class="cursor-pointer" @click="filtros.estado = 'pendiente'">
        {{ meta.pendientes }} pendiente{{ meta.pendientes === 1 ? '' : 's' }} de aprobación
      </el-tag>
      <el-button :icon="Download" :loading="descargando" :disabled="cargando || !meta.total" class="ml-auto" @click="descargarExcel">
        Descargar Excel
      </el-button>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table
        :data="filas"
        row-key="id"
        v-loading="cargando"
        border
        class="tabla-excel"
        :row-class-name="({ row }) => (row.estado === 'inactivo' ? 'fila-inactiva' : '')"
        :empty-text="filtros.buscar || filtros.estado !== 'todos' || filtros.rubro_id !== null ? 'Ningún proveedor coincide con la búsqueda.' : 'Todavía no hay proveedores. Se registran con el link que crea Logística.'"
      >
        <el-table-column type="expand" width="42">
          <template #default="{ row }">
            <div class="detalle">
              <div class="titulo-seccion">Datos generales</div>
              <table class="ficha">
                <tr>
                  <th>Dirección</th>
                  <td colspan="5">{{ row.direccion }}</td>
                </tr>
                <tr>
                  <th>Distrito</th>
                  <td>{{ row.distrito }}</td>
                  <th>Provincia</th>
                  <td>{{ row.provincia }}</td>
                  <th>Departamento</th>
                  <td>{{ row.departamento }}</td>
                </tr>
                <tr>
                  <th>Fecha de inicio de actividad</th>
                  <td>{{ fecha(row.fecha_inicio_actividad) || '—' }}</td>
                  <th>Fecha de creación</th>
                  <td>{{ fecha(row.created_at) }}</td>
                  <th>Aprobado el</th>
                  <td>{{ fecha(row.aprobado_en) || '—' }}</td>
                </tr>
                <tr v-if="row.cuentas_cambiadas_en">
                  <th>Cuentas bancarias cambiadas el</th>
                  <td colspan="5">{{ fecha(row.cuentas_cambiadas_en) }}</td>
                </tr>
                <tr>
                  <th>Actividad económica según SUNAT</th>
                  <td colspan="5">
                    <span v-if="!row.actividades.length">—</span>
                    <div v-for="(a, i) in row.actividades" :key="i">
                      Actividad {{ i + 1 }}: {{ a.actividad }}<span v-if="a.ciiu"> — CIIU {{ a.ciiu }}</span>
                    </div>
                  </td>
                </tr>
                <tr>
                  <th>Comentario</th>
                  <td colspan="5">{{ row.comentario || '—' }}</td>
                </tr>
              </table>

              <div class="titulo-seccion mt-4">Datos bancarios</div>
              <p v-if="!row.cuentas_bancarias.length" class="text-sm text-gray-500">El proveedor todavía no registró cuentas bancarias.</p>
              <table v-else class="bancos">
                <thead>
                  <tr>
                    <th class="centro">Ítem</th>
                    <th>Banco</th>
                    <th>Nomenclatura</th>
                    <th>Número de cuenta</th>
                    <th>CCI</th>
                    <th class="centro">Moneda</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(c, i) in row.cuentas_bancarias" :key="c.id">
                    <td class="centro">{{ i + 1 }}</td>
                    <td>{{ c.banco }}</td>
                    <td>{{ c.nomenclatura }}</td>
                    <td>{{ c.numero_cuenta }}</td>
                    <td>{{ c.cci || "—" }}</td>
                    <td class="centro">{{ c.moneda?.codigo }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </el-table-column>

        <el-table-column label="Ítem" width="64" align="center">
          <template #default="{ $index }">{{ numeroItem($index) }}</template>
        </el-table-column>
        <el-table-column label="Código" prop="codigo" width="84" />
        <el-table-column label="RUC" prop="ruc" width="115" />
        <el-table-column label="Razón social" prop="razon_social" min-width="210" />
        <el-table-column label="Rubros" min-width="215">
          <template #default="{ row }">
            <el-tag v-for="r in row.rubros" :key="r.id" size="small" class="mr-1">{{ r.nombre }}</el-tag>
            <span v-if="!row.rubros.length" class="mr-1 text-xs text-amber-600">Sin rubro</span>
            <el-button v-if="editable" link type="primary" size="small" :data-rubros-de="row.ruc" @click="eligiendo = { proveedor: row }">{{ row.rubros.length ? 'Cambiar' : 'Elegir' }}</el-button>
          </template>
        </el-table-column>
        <el-table-column label="Celular" prop="celular" width="105" />
        <el-table-column label="Correo" prop="correo" min-width="180" show-overflow-tooltip />
        <el-table-column label="Cuentas" width="80" align="center">
          <template #default="{ row }">{{ row.cuentas_bancarias.length }}</template>
        </el-table-column>
        <el-table-column label="Creación" width="100">
          <template #default="{ row }">{{ fecha(row.created_at) }}</template>
        </el-table-column>
        <el-table-column label="Estado" width="120">
          <template #default="{ row }">
            <el-tag :type="COLOR_ESTADO[row.estado]" effect="light" :title="row.estado_texto">{{ ESTADO_CORTO[row.estado] }}</el-tag>
            <div v-if="cambioCuentas(row)" class="text-xs text-amber-600 mt-1 leading-tight">Cambió sus cuentas bancarias</div>
          </template>
        </el-table-column>
        <el-table-column v-if="editable" label="Acciones" width="180">
          <template #default="{ row }">
            <div class="flex flex-wrap gap-1">
              <el-button
                v-if="row.estado !== 'aprobado'"
                size="small"
                type="success"
                :icon="CircleCheck"
                :loading="ocupado === row.id"
                @click="cambiarEstado(row, 'aprobado')"
              >
                Aprobar
              </el-button>
              <el-button
                v-if="row.estado !== 'inactivo'"
                size="small"
                :icon="CircleClose"
                :disabled="ocupado === row.id"
                @click="cambiarEstado(row, 'inactivo')"
              >
                Inactivo
              </el-button>
              <el-button
                v-if="row.estado === 'inactivo'"
                size="small"
                :icon="RefreshLeft"
                :disabled="ocupado === row.id"
                @click="cambiarEstado(row, 'pendiente')"
              >
                Pendiente
              </el-button>
            </div>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-2">
      <el-pagination
        :current-page="meta.pagina"
        :page-size="meta.por_pagina"
        :page-sizes="[20, 50, 100, 200]"
        :total="meta.total"
        layout="total, sizes, prev, pager, next"
        background
        @current-change="cambiarPagina"
        @size-change="cambiarTamano"
      />
    </div>
    <ElegirRubros v-if="editable" v-model="dlgRubros" :titulo="`Tipo de proveedor · ${eligiendo?.proveedor.razon_social || ''}`" :rubros="rubros" :elegidos="eligiendo?.proveedor.rubros" :boton="eligiendo?.aprobar ? 'Guardar y aprobar' : 'Guardar'" :guardar="guardarRubros" />
  </div>
</template>

<style scoped>
.tabla-excel {
  --el-table-header-bg-color: #002060;
  --el-table-header-text-color: #fff;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-excel :deep(.fila-inactiva) {
  color: var(--el-text-color-secondary);
}
.buscador {
  width: 26rem;
  max-width: 100%;
}
.filtro-estado {
  width: 10rem;
}
.detalle {
  padding: 8px 16px 12px 52px;
}
.titulo-seccion {
  font-weight: 600;
  color: #002060;
  margin-bottom: 6px;
}
:global(.dark) .titulo-seccion {
  color: #9db4e8;
}
.ficha {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.ficha th,
.ficha td {
  border: 1px solid var(--el-border-color);
  padding: 4px 8px;
  text-align: left;
  vertical-align: top;
}
.ficha th {
  background: #0f6b94;
  color: #fff;
  font-weight: 600;
  width: 1%;
  white-space: nowrap;
}
.bancos {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}
.bancos th,
.bancos td {
  border: 1px solid var(--el-border-color);
  padding: 4px 8px;
  text-align: left;
}
.bancos th {
  background: #00b0f0;
  color: #002060;
  font-weight: 600;
}
.bancos .centro {
  text-align: center;
}
</style>
