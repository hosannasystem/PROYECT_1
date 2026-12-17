<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRouter, useRoute, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Back, Edit, Check, Download, Upload, UploadFilled, RefreshRight, Close } from '@element-plus/icons-vue'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import { verPreciosCotizar, guardarPreciosCotizar, descargarExcelPrecios, importarExcelPrecios } from '@/api/preciosCotizar'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaHora } from '@/utils/requerimiento'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * «Precios a cotizar» de una lista (hoja del usuario, parte del proveedor):
 * - escribe el «precio incluido IGV» o el «precio más IGV» (uno de los dos);
 *   el total se calcula solo; el comentario es del logístico (bloqueado);
 * - «Editar» desbloquea los precios ya enviados que nadie aprobó todavía;
 * - «Activar» (actualización de precios) en un precio ya decidido: precio
 *   nuevo + motivo; la fecha se pone sola y queda «Modificado: SÍ».
 * Al guardar, cada precio queda ENVIADO hasta que lo aprueben.
 */
const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const cargando = ref(true)
const guardando = ref(false)
const lista = ref(null)
const filas = ref([])
const errores = ref({})
const editando = ref(false)

const anulada = computed(() => lista.value?.estado === 'anulada')
const aprobado = computed(() => authStore.proveedor?.estado === 'aprobado')
const simbolo = computed(() => lista.value?.moneda?.simbolo || '')
const igv = computed(() => Number(lista.value?.igv ?? 0.18))

const num = (v) => {
  const t = String(v ?? '').replace(/\s/g, '')
  const n = Number(/^\d+,\d+$/.test(t) ? t.replace(',', '.') : t)
  return t !== '' && Number.isFinite(n) ? n : null
}
const dinero = (n) => (n == null ? '' : `${simbolo.value} ${Number(n).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 4 })}`)
const ESTADO = { enviado: 'ENVIADO', aprobado: 'APROBADO', no_aceptado: 'NO ACEPTADO' }
const TIPO = { enviado: 'warning', aprobado: 'success', no_aceptado: 'danger' }

function filaDe(i) {
  const u = i.ultimo
  return {
    ...i,
    // ver | primero (precio incl./más IGV) | actualizar (precio nuevo + motivo)
    modo: i.accion === 'primero' && !anulada.value ? 'primero' : 'ver',
    con: u && u.envio === 1 && u.incluye_igv ? String(Number(u.precio)) : '',
    mas: u && u.envio === 1 && !u.incluye_igv ? String(Number(u.precio)) : '',
    nuevo: '',
    nuevoIgv: u ? u.incluye_igv : true,
    motivo: '',
    sugerencia: u?.sugerencia || '',
  }
}
const foto = () => JSON.stringify(filas.value.map(paraApi).filter(Boolean))
const guardadoComo = ref('[]')
const hayCambios = computed(() => !anulada.value && foto() !== guardadoComo.value)

function poner(datos) {
  lista.value = datos
  filas.value = datos.items.map(filaDe)
  editando.value = false
  errores.value = {}
  guardadoComo.value = foto()
}

async function cargar() {
  cargando.value = true
  try {
    authStore.fetchUser().catch(() => {})
    poner((await verPreciosCotizar(route.params.id)).data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
    if (e?.response?.status === 404) router.replace({ name: 'proveedor-precios-cotizar' })
  } finally {
    cargando.value = false
  }
}

// Lo que se mandaría de esta fila (null = nada).
function paraApi(f) {
  if (f.modo === 'primero') {
    const valor = f.con !== '' ? f.con : f.mas
    if (valor === '') return null
    return { cotizacion_item_id: f.id, precio: valor, incluye_igv: f.con !== '', sugerencia: f.sugerencia || null, motivo: null }
  }
  if (f.modo === 'actualizar') {
    if (f.nuevo === '' && f.motivo === '') return null
    return { cotizacion_item_id: f.id, precio: f.nuevo, incluye_igv: f.nuevoIgv, sugerencia: f.sugerencia || null, motivo: f.motivo || null }
  }
  return null
}

// «Editar»: desbloquea lo que aún nadie aprobó.
function activarEdicion() {
  editando.value = true
  for (const f of filas.value) {
    if (f.accion !== 'editar') continue
    if (f.ultimo.envio === 1) f.modo = 'primero'
    else Object.assign(f, { modo: 'actualizar', nuevo: String(Number(f.ultimo.precio)), nuevoIgv: f.ultimo.incluye_igv, motivo: f.ultimo.motivo || '' })
  }
  // Lo que ya estaba no cuenta como cambio (sí lo escrito en ítems sin precio).
  guardadoComo.value = JSON.stringify(filas.value.filter((f) => f.accion === 'editar' || paraApi(f) === null).map(paraApi).filter(Boolean))
}
const hayEditables = computed(() => filas.value.some((f) => f.accion === 'editar'))
// «Activar actualización de precios» en un precio ya decidido.
function activarActualizacion(f) {
  Object.assign(f, { modo: 'actualizar', nuevo: '', nuevoIgv: f.ultimo.incluye_igv, motivo: '' })
}
function cancelarActualizacion(f) {
  Object.assign(f, filaDe(lista.value.items.find((i) => i.id === f.id)))
  delete errores.value[`${f.id}.precio`]
  delete errores.value[`${f.id}.motivo`]
}

// Precio que vale para el total: lo que está escribiendo o el último enviado.
function precioDe(f) {
  if (f.modo === 'primero') {
    if (f.con !== '') return { p: num(f.con), igv: true }
    if (f.mas !== '') return { p: num(f.mas), igv: false }
    return null
  }
  if (f.modo === 'actualizar' && f.nuevo !== '') return { p: num(f.nuevo), igv: f.nuevoIgv }
  return f.ultimo ? { p: Number(f.ultimo.precio), igv: f.ultimo.incluye_igv } : null
}
function totales(f) {
  const x = precioDe(f)
  if (!x || x.p == null) return null
  const cant = Number(f.cantidad)
  const sin = x.igv ? x.p / (1 + igv.value) : x.p
  return { sin: sin * cant, con: sin * (1 + igv.value) * cant }
}
const sumas = computed(() =>
  filas.value.reduce((a, f) => {
    const t = totales(f)
    return t ? { sin: a.sin + t.sin, con: a.con + t.con } : a
  }, { sin: 0, con: 0 })
)
const fechaAct = (f) => (f.ultimo ? fechaHora(f.ultimo.editado_en || f.ultimo.enviado_en).fecha : '')
const err = (f, c) => errores.value[`${f.id}.${c}`]

async function guardar() {
  errores.value = {}
  const enviar = filas.value.map(paraApi).filter(Boolean)
  const local = {}
  for (const f of filas.value) {
    if (f.modo === 'primero' && f.con !== '' && f.mas !== '') local[`${f.id}.precio`] = 'Escribe el precio en una sola columna: «incluido IGV» o «más IGV».'
  }
  if (Object.keys(local).length) {
    errores.value = local
    return ElMessage.error('Hay datos por corregir (marcados en rojo).')
  }
  if (!enviar.length) return ElMessage.warning('Escribe al menos un precio.')
  guardando.value = true
  try {
    const r = await guardarPreciosCotizar(lista.value.id, enviar)
    poner(r.data)
    ElMessage.success(r.message)
  } catch (e) {
    if (e?.response?.status === 422) {
      const mapa = {}
      for (const [k, v] of Object.entries(e.response.data.errors || {})) {
        const m = k.match(/^precios\.(\d+)\.(\w+)$/)
        mapa[m ? `${m[1]}.${m[2] === 'cotizacion_item_id' ? 'precio' : m[2]}` : k] = v[0]
      }
      errores.value = mapa
      ElMessage.error('Hay datos por corregir (marcados en rojo). No se guardó nada.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
      if (e?.response?.status === 409) cargar()
    }
  } finally {
    guardando.value = false
  }
}

// ---------- Excel ----------
const ventanaExcel = ref(false)
const revision = ref(null)
const leyendo = ref(false)
async function bajarExcel() {
  try {
    descargarArchivo(await descargarExcelPrecios(lista.value.id), `precios-${lista.value.numero}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  }
}
async function leerExcel(archivo) {
  revision.value = null
  leyendo.value = true
  try {
    revision.value = await importarExcelPrecios(lista.value.id, archivo.raw)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.archivo?.[0] || e?.response?.data?.message || 'No se pudo leer el archivo.')
  } finally {
    leyendo.value = false
  }
}
const ACCION = { primero: 'Primer precio', editar: 'Corrección', actualizar: 'Actualización', bloqueado: 'En aprobación' }
function ponerDelExcel() {
  for (const x of revision.value.filas) {
    const f = filas.value.find((y) => y.id === x.cotizacion_item_id)
    if (!f) continue
    const precio = String(x.precio)
    const actualiza = x.accion === 'actualizar' || (x.accion === 'editar' && f.ultimo?.envio > 1)
    if (actualiza) Object.assign(f, { modo: 'actualizar', nuevo: precio, nuevoIgv: x.incluye_igv, motivo: x.motivo || (x.accion === 'editar' ? f.ultimo.motivo : '') || '' })
    else Object.assign(f, { modo: 'primero', con: x.incluye_igv ? precio : '', mas: x.incluye_igv ? '' : precio })
    if (x.sugerencia !== null) f.sugerencia = x.sugerencia
  }
  const n = revision.value.filas.length
  ventanaExcel.value = false
  revision.value = null
  ElMessage.success(`${n} ${n === 1 ? 'precio puesto' : 'precios puestos'} en la tabla. Revisa y pulsa «Guardar».`)
}

// ---------- Salir sin guardar ----------
onBeforeRouteLeave(async () => {
  if (!hayCambios.value) return true
  try {
    await ElMessageBox.confirm('Hay precios sin guardar. ¿Salir de todas formas?', 'Sin guardar', { confirmButtonText: 'Salir', cancelButtonText: 'Quedarme', type: 'warning' })
    return true
  } catch {
    return false
  }
})
const avisar = (e) => hayCambios.value && e.preventDefault()
onMounted(() => {
  window.addEventListener('beforeunload', avisar)
  cargar()
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', avisar))
</script>

<template>
  <ProveedorLayout>
    <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">
          Precios a cotizar · lista {{ lista?.numero }}
          <el-tag v-if="anulada" size="small" type="danger" class="ml-2 align-middle">Anulada</el-tag>
        </h2>
        <p v-if="lista" class="text-sm text-gray-500 dark:text-gray-400">
          {{ lista.empresa }} · recibida el {{ fechaHora(lista.enviado_en).texto }} · {{ lista.resumen.cotizados }} de {{ lista.resumen.items }} ítems con precio
        </p>
      </div>
      <el-button :icon="Back" @click="router.push({ name: 'proveedor-precios-cotizar' })">Mis listas</el-button>
    </div>

    <el-alert v-if="anulada" type="error" :closable="false" show-icon class="mb-3" title="Logística anuló esta lista: ya no se ponen precios. Queda solo para consulta." :description="`Motivo: ${lista.motivo_anulacion}`" />
    <el-alert v-else-if="lista && !aprobado" type="warning" :closable="false" show-icon class="mb-3" title="Tu cuenta está pendiente de aprobación por Logística: puedes ver la lista, pero podrás enviar precios cuando te aprueben." />

    <div v-if="lista" class="flex flex-wrap items-center gap-2 mb-3">
      <span class="moneda">MONEDA</span><span class="moneda-valor" data-moneda>{{ lista.moneda?.codigo }}</span>
      <span class="text-xs text-gray-500 mr-auto">Es la moneda que eligió Logística para esta lista.</span>
      <template v-if="!anulada">
        <el-button :icon="Download" @click="bajarExcel">Descargar Excel</el-button>
        <el-button :icon="Upload" @click="ventanaExcel = true">Subir Excel</el-button>
        <el-button type="success" :icon="Edit" :disabled="editando || !hayEditables" @click="activarEdicion">Editar</el-button>
        <el-button type="warning" :icon="Check" :loading="guardando" :disabled="!hayCambios || !aprobado" @click="guardar">Guardar</el-button>
      </template>
    </div>

    <section v-loading="cargando" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table :data="filas" row-key="id" border size="small" class="tabla-excel" data-precios>
        <el-table-column label="Ítem" prop="item" width="52" align="center" fixed />
        <el-table-column label="Descripción" prop="descripcion" min-width="200" fixed />
        <el-table-column label="Unidad de medida" prop="unidad" width="100" />
        <el-table-column label="Cantidad" width="80" align="right">
          <template #default="{ row }">{{ Number(row.cantidad) }}</template>
        </el-table-column>
        <el-table-column label="Precio incluido IGV" width="120" align="right">
          <template #default="{ row }">
            <el-input v-if="row.modo === 'primero'" v-model="row.con" inputmode="decimal" placeholder="0.00" :class="{ 'con-error': err(row, 'precio') }" @input="row.con = row.con.replace(/[^0-9.,]/g, ''); row.con && (row.mas = '')" />
            <template v-else-if="row.primero?.incluye_igv">{{ dinero(row.primero.precio) }}</template>
          </template>
        </el-table-column>
        <el-table-column label="Precio más IGV" width="120" align="right">
          <template #default="{ row }">
            <el-input v-if="row.modo === 'primero'" v-model="row.mas" inputmode="decimal" placeholder="0.00" :class="{ 'con-error': err(row, 'precio') }" @input="row.mas = row.mas.replace(/[^0-9.,]/g, ''); row.mas && (row.con = '')" />
            <template v-else-if="row.primero && !row.primero.incluye_igv">{{ dinero(row.primero.precio) }}</template>
            <div v-if="row.modo === 'primero' && err(row, 'precio')" class="msg-error text-left">{{ err(row, 'precio') }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Total sin IGV" width="110" align="right">
          <template #default="{ row }">{{ totales(row) ? dinero(totales(row).sin.toFixed(2)) : '' }}</template>
        </el-table-column>
        <el-table-column label="Total con IGV" width="110" align="right">
          <template #default="{ row }">{{ totales(row) ? dinero(totales(row).con.toFixed(2)) : '' }}</template>
        </el-table-column>
        <el-table-column label="Comentario" prop="comentario" min-width="120" class-name="bloqueado" />
        <el-table-column label="Sugerencia" min-width="140">
          <template #default="{ row }">
            <el-input v-if="row.modo !== 'ver'" v-model="row.sugerencia" maxlength="200" placeholder="Ej.: MARCA BELLOTA" @input="row.sugerencia = row.sugerencia.toUpperCase()" />
            <template v-else>{{ row.sugerencia }}</template>
          </template>
        </el-table-column>
        <el-table-column label="Status de primer envío" width="120" align="center" class-name="col-status">
          <template #default="{ row }">
            <el-tag v-if="row.primero" size="small" :type="TIPO[row.primero.estado]">{{ ESTADO[row.primero.estado] }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Actualización de precios" width="170" align="center" class-name="col-act">
          <template #default="{ row }">
            <div v-if="row.modo === 'actualizar'" class="flex flex-col gap-1">
              <div class="flex gap-1">
                <el-input v-model="row.nuevo" inputmode="decimal" placeholder="Precio nuevo" :class="{ 'con-error': err(row, 'precio') }" @input="row.nuevo = row.nuevo.replace(/[^0-9.,]/g, '')" />
                <el-button v-if="row.accion === 'actualizar'" :icon="Close" size="small" circle @click="cancelarActualizacion(row)" />
              </div>
              <el-select v-model="row.nuevoIgv" size="small">
                <el-option :value="true" label="Incluido IGV" />
                <el-option :value="false" label="Más IGV" />
              </el-select>
              <div v-if="err(row, 'precio')" class="msg-error text-left">{{ err(row, 'precio') }}</div>
            </div>
            <template v-else-if="row.ultimo?.envio > 1">{{ dinero(row.ultimo.precio) }} <span class="text-[10px] text-gray-500">{{ row.ultimo.incluye_igv ? 'incl. IGV' : '+ IGV' }}</span></template>
            <el-button v-if="row.modo === 'ver' && row.accion === 'actualizar' && !anulada" size="small" type="danger" plain :icon="RefreshRight" class="mt-1" @click="activarActualizacion(row)">Activar</el-button>
            <span v-if="row.accion === 'bloqueado'" class="text-[11px] text-amber-600 block">En aprobación</span>
          </template>
        </el-table-column>
        <el-table-column label="Motivo" min-width="160" class-name="col-act">
          <template #default="{ row }">
            <template v-if="row.modo === 'actualizar'">
              <el-input v-model="row.motivo" maxlength="300" placeholder="Ej.: ALZA DE PRECIO" :class="{ 'con-error': err(row, 'motivo') }" @input="row.motivo = row.motivo.toUpperCase()" />
              <div v-if="err(row, 'motivo')" class="msg-error">{{ err(row, 'motivo') }}</div>
            </template>
            <template v-else-if="row.ultimo?.envio > 1">{{ row.ultimo.motivo }}</template>
          </template>
        </el-table-column>
        <el-table-column label="Fecha de actualización" width="110" align="center" class-name="col-act">
          <template #default="{ row }">{{ fechaAct(row) }}</template>
        </el-table-column>
        <el-table-column label="Modificado" width="90" align="center" class-name="col-mod">
          <template #default="{ row }">{{ row.ultimo ? (row.ultimo.envio > 1 ? 'SÍ' : 'NO') : '' }}</template>
        </el-table-column>
        <el-table-column label="Resultado de segundo envío" width="130" align="center" class-name="col-res">
          <template #default="{ row }">
            <el-tag v-if="row.ultimo?.envio > 1" size="small" :type="TIPO[row.ultimo.estado]">{{ ESTADO[row.ultimo.estado] }}</el-tag>
          </template>
        </el-table-column>
      </el-table>
      <div class="flex justify-end gap-6 px-4 py-2 text-sm border-t border-gray-200 dark:border-gray-800" data-sumas>
        <span>Total sin IGV: <strong>{{ dinero(sumas.sin.toFixed(2)) }}</strong></span>
        <span>Total con IGV: <strong>{{ dinero(sumas.con.toFixed(2)) }}</strong></span>
      </div>
    </section>

    <div v-if="lista && !anulada" class="mt-3 text-xs text-gray-500 space-y-1">
      <p>• Escribe el precio en <strong>una sola</strong> columna: «Precio incluido IGV» o «Precio más IGV». Los totales se calculan solos (IGV {{ igv * 100 }} %).</p>
      <p>• Puedes poner precio solo a algunos ítems. Al guardar quedan <strong>ENVIADO</strong> hasta que la empresa los apruebe.</p>
      <p>• <strong>Editar</strong> corrige los precios que aún nadie aprobó. Para cambiar un precio ya aprobado o no aceptado, pulsa <strong>Activar</strong> y escribe el precio nuevo y el motivo.</p>
    </div>

    <!-- Subir Excel -->
    <el-dialog v-model="ventanaExcel" title="Subir precios desde Excel" width="760px" @closed="revision = null">
      <p class="text-sm text-gray-600 mb-3">
        Descarga el Excel de esta lista, escribe tus precios (en una sola columna por ítem) y, si cambias un precio ya aprobado o no aceptado, el motivo.
        Los precios se ponen en la tabla; luego pulsa «Guardar».
      </p>
      <el-button :icon="Download" class="mb-3" @click="bajarExcel">Descargar Excel</el-button>
      <el-upload drag :auto-upload="false" :show-file-list="false" accept=".xlsx,.xls,.csv" :on-change="leerExcel">
        <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
        <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
      </el-upload>
      <div v-loading="leyendo" class="mt-3">
        <template v-if="revision">
          <el-alert v-if="revision.con_errores" type="error" :closable="false" show-icon :title="`${revision.con_errores} de ${revision.total} filas tienen errores. Corrígelas en tu Excel y vuelve a subirlo.`" />
          <el-alert v-else-if="!revision.total" type="info" :closable="false" show-icon title="El archivo no trae precios nuevos ni cambios." />
          <el-alert v-else type="success" :closable="false" show-icon :title="`${revision.total} precios listos para poner en la tabla.`" />
          <el-table v-if="revision.total" :data="revision.filas" size="small" border max-height="300" class="mt-2">
            <el-table-column label="Ítem" prop="item" width="56" />
            <el-table-column label="Descripción" prop="descripcion" min-width="170" />
            <el-table-column label="Precio" width="110">
              <template #default="{ row }">{{ row.precio ?? '' }} <span v-if="row.precio" class="text-[10px] text-gray-500">{{ row.incluye_igv ? 'incl.' : '+ IGV' }}</span></template>
            </el-table-column>
            <el-table-column label="Qué hará" width="110">
              <template #default="{ row }">{{ ACCION[row.accion] || '' }}</template>
            </el-table-column>
            <el-table-column label="Errores" min-width="200">
              <template #default="{ row }"><span class="text-xs text-red-600">{{ Object.values(row.errores || {}).join(' ') }}</span></template>
            </el-table-column>
          </el-table>
        </template>
      </div>
      <template #footer>
        <el-button @click="ventanaExcel = false">Cerrar</el-button>
        <el-button type="primary" :disabled="!revision || !!revision.con_errores || !revision.total" @click="ponerDelExcel">Poner en la tabla</el-button>
      </template>
    </el-dialog>
  </ProveedorLayout>
</template>

<style scoped>
.moneda {
  background: #0070c0;
  color: #fff;
  font-weight: 700;
  font-size: 12px;
  padding: 4px 10px;
}
.moneda-valor {
  background: #c55a11;
  color: #fff;
  font-weight: 700;
  font-size: 12px;
  padding: 4px 14px;
}
.tabla-excel :deep(.el-table__cell) {
  vertical-align: top;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th.col-status) {
  background-color: #ffc000 !important;
  color: #000;
}
.tabla-excel :deep(.el-table__header th.col-act) {
  background-color: #ff0000 !important;
}
.tabla-excel :deep(.el-table__header th.col-mod) {
  background-color: #a6a6a6 !important;
}
.tabla-excel :deep(.el-table__header th.col-res) {
  background-color: #00b0f0 !important;
}
.tabla-excel :deep(td.bloqueado) {
  background: #f5f5f5;
  color: #555;
}
.con-error :deep(.el-input__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 11px;
  line-height: 1.3;
  margin-top: 2px;
  white-space: normal;
}
</style>
