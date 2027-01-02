<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRouter, useRoute, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Delete, Check, Back, Upload, Download, Promotion, CircleClose, EditPen, List, UploadFilled, DataAnalysis } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import {
  opcionesCotizacion,
  buscarMaterialesCotizacion,
  pendientesDeRequerimientos,
  verCotizacion,
  crearCotizacion,
  actualizarCotizacion,
  borrarCotizacion,
  enviarCotizacion,
  anularCotizacion,
  descargarPlantillaCotizacion,
  importarExcelCotizacion,
} from '@/api/cotizaciones'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaCorta, fechaHora as fechaHoraPeru } from '@/utils/requerimiento'

/**
 * «Crear materiales para cotización a proveedor» (hoja del usuario), 5 pasos:
 * 1) moneda (solo para esta lista); 2) materiales (del catálogo o a mano,
 * desde los requerimientos pendientes o desde Excel); 3) guardar (queda en borrador y se puede seguir
 * cambiando); 4) elegir proveedores (por RUC o de la lista); 5) enviar.
 * Ya enviada, los materiales quedan fijos, pero se puede enviar a más
 * proveedores.
 */
const router = useRouter()
const route = useRoute()
const cargando = ref(true)
const guardando = ref(false)
const enviando = ref(false)
const op = ref({ monedas: [], unidades: [], proveedores: [], rubros: [], maximo_items: 200 })
const cot = ref(null) // la lista guardada (null = nueva)
const monedaId = ref(null)
const filas = ref([])
const errores = ref({})
const elegidos = ref([]) // proveedores marcados para enviar
const rucBuscado = ref('')
const filtroProv = ref('')
const filtroRubro = ref(null)
let clave = 1
const guardadoComo = ref('') // foto de lo guardado, para saber si hay cambios

const editable = computed(() => !cot.value || cot.value.estado === 'borrador')
const anulada = computed(() => cot.value?.estado === 'anulada')
const moneda = computed(() => op.value.monedas.find((m) => m.id === monedaId.value) || cot.value?.moneda)

function filaNueva(datos = {}) {
  return { _key: clave++, modo: 'catalogo', material_id: null, _opciones: [], _buscando: false, descripcion: '', unidad_medida_id: null, cantidad: '', comentario: '', ...datos }
}
function filaDeItem(i) {
  return filaNueva({
    modo: i.material_id ? 'catalogo' : 'mano',
    material_id: i.material_id,
    _opciones: i.material_id ? [{ id: i.material_id, descripcion: i.descripcion, unidad_medida_id: i.unidad_medida_id, unidad: i.unidad, codigo: i.codigo || '' }] : [],
    descripcion: i.material_id ? '' : i.descripcion,
    unidad_medida_id: i.unidad_medida_id,
    cantidad: i.cantidad == null ? '' : String(Number(i.cantidad)),
    comentario: i.comentario || '',
  })
}

const filaVacia = (f) => !f.material_id && !f.descripcion.trim() && !String(f.cantidad).trim() && !f.comentario.trim()
function paraApi(f) {
  return {
    material_id: f.modo === 'catalogo' ? f.material_id : null,
    descripcion: f.modo === 'mano' ? f.descripcion : null,
    unidad_medida_id: f.unidad_medida_id,
    cantidad: String(f.cantidad).replace(',', '.'),
    comentario: f.comentario || null,
  }
}
const foto = () => JSON.stringify({ m: monedaId.value, i: filas.value.filter((f) => !filaVacia(f)).map(paraApi) })
const hayCambios = computed(() => editable.value && foto() !== guardadoComo.value)

function poner(datos) {
  cot.value = datos
  monedaId.value = datos.moneda_id
  filas.value = datos.items.map(filaDeItem)
  if (datos.estado === 'borrador') filas.value.push(filaNueva())
  guardadoComo.value = foto()
  elegidos.value = []
}

async function cargar() {
  cargando.value = true
  try {
    op.value = await opcionesCotizacion()
    if (route.params.id) {
      poner((await verCotizacion(route.params.id)).data)
    } else {
      cot.value = null
      monedaId.value = op.value.monedas.find((m) => m.codigo === 'PEN')?.id ?? op.value.monedas[0]?.id ?? null
      filas.value = [filaNueva()]
      guardadoComo.value = foto()
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
    if (e?.response?.status === 404) router.replace({ name: 'empleado-cotizaciones' })
  } finally {
    cargando.value = false
  }
}

// ---------- Paso 2: materiales ----------
function agregarItem(modo = 'catalogo') {
  // La última fila, si sigue vacía, se aprovecha.
  const ultima = filas.value.at(-1)
  if (ultima && ultima.modo !== modo && filaVacia(ultima)) return cambiarModo(ultima, modo)
  if (filas.value.length >= op.value.maximo_items) return ElMessage.warning(`Máximo ${op.value.maximo_items} ítems.`)
  filas.value.push(filaNueva({ modo }))
}
function quitar(fila) {
  filas.value = filas.value.filter((f) => f !== fila)
  if (!filas.value.length) filas.value.push(filaNueva())
}
function cambiarModo(fila, modo) {
  fila.modo = modo
  fila.material_id = null
  if (modo === 'mano') fila.unidad_medida_id = null
}
async function buscar(fila, texto) {
  fila._buscando = true
  try {
    fila._opciones = (await buscarMaterialesCotizacion(texto)).data
  } catch {
    fila._opciones = []
  } finally {
    fila._buscando = false
  }
}
function elegirMaterial(fila, id) {
  fila.unidad_medida_id = fila._opciones.find((o) => o.id === id)?.unidad_medida_id || null
}
const unidadTexto = (id) => op.value.unidades.find((u) => u.id === id)?.nombre || ''
const err = (fila, campo) => errores.value[`${fila._key}.${campo}`]

// ---------- Desde los requerimientos pendientes ----------
const ventanaReq = ref(false)
const pendientes = ref([])
const leyendoReq = ref(false)
const filtroReq = ref('')
const marcados = ref([]) // ids
const claveDe = (x) => (x.material_id ? `m${x.material_id}` : `d${(x.descripcion || '').trim().replace(/\s+/g, ' ')}|${x.unidad_medida_id}`)
const yaPuestos = computed(() => new Set(filas.value.filter((f) => !filaVacia(f)).map(claveDe)))
const pendientesVistos = computed(() => {
  const t = filtroReq.value.trim().toUpperCase()
  return pendientes.value.filter((p) => !t || [p.requerimiento, p.tipo, p.obra, p.obra_nombre, p.descripcion, p.proveedor].some((x) => (x || '').toUpperCase().includes(t)))
})
const marcables = computed(() => pendientesVistos.value.filter((p) => !yaPuestos.value.has(claveDe(p))))
const todosMarcados = computed(() => !!marcables.value.length && marcables.value.every((p) => marcados.value.includes(p.id)))
function marcarReq(lista, si) {
  const ids = new Set(lista.map((p) => p.id))
  marcados.value = [...marcados.value.filter((id) => !ids.has(id)), ...(si ? ids : [])]
}
async function abrirRequerimientos() {
  ventanaReq.value = leyendoReq.value = true
  marcados.value = []
  filtroReq.value = ''
  try {
    pendientes.value = (await pendientesDeRequerimientos()).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los requerimientos.')
    ventanaReq.value = false
  } finally {
    leyendoReq.value = false
  }
}
/** Lo mismo pedido en varios requerimientos va en un solo ítem, con la cantidad sumada: se cotiza una vez. */
function ponerDeRequerimientos() {
  const juntos = new Map()
  for (const p of pendientes.value.filter((x) => marcados.value.includes(x.id))) {
    const k = claveDe(p)
    const ya = juntos.get(k)
    if (ya) ya.cantidad = Math.round((ya.cantidad + p.cantidad) * 1000) / 1000
    else juntos.set(k, { ...p, comentario: p.observaciones })
  }
  const actuales = filas.value.filter((f) => !filaVacia(f))
  if (actuales.length + juntos.size > op.value.maximo_items) {
    return ElMessage.error(`Con estos quedarían ${actuales.length + juntos.size} ítems: el máximo es ${op.value.maximo_items}.`)
  }
  filas.value = [...actuales, ...[...juntos.values()].map(filaDeItem)]
  ventanaReq.value = false
  ElMessage.success(`${juntos.size} ${juntos.size === 1 ? 'ítem agregado' : 'ítems agregados'}. Revisa y pulsa «Guardar».`)
}

// ---------- Excel ----------
const ventanaExcel = ref(false)
const revision = ref(null)
const leyendo = ref(false)
async function bajarPlantilla() {
  try {
    descargarArchivo(await descargarPlantillaCotizacion(), 'plantilla-materiales-cotizacion.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar la plantilla.')
  }
}
async function leerExcel(archivo) {
  revision.value = null
  leyendo.value = true
  try {
    revision.value = await importarExcelCotizacion(archivo.raw)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.archivo?.[0] || e?.response?.data?.message || 'No se pudo leer el archivo.')
  } finally {
    leyendo.value = false
  }
}
const erroresFila = (f) => Object.values(f.errores || {})
function ponerDelExcel() {
  const nuevas = revision.value.filas.map((f) =>
    filaNueva({
      modo: f.material_id ? 'catalogo' : 'mano',
      material_id: f.material_id,
      _opciones: f.material_id ? [{ id: f.material_id, descripcion: f.descripcion, unidad_medida_id: f.unidad_medida_id, unidad: f.unidad, codigo: f.codigo }] : [],
      descripcion: f.material_id ? '' : f.descripcion,
      unidad_medida_id: f.unidad_medida_id,
      cantidad: String(f.cantidad),
      comentario: f.comentario || '',
    })
  )
  const actuales = filas.value.filter((f) => !filaVacia(f))
  if (actuales.length + nuevas.length > op.value.maximo_items) {
    return ElMessage.error(`Con estos quedarían ${actuales.length + nuevas.length} ítems: el máximo es ${op.value.maximo_items}.`)
  }
  filas.value = [...actuales, ...nuevas, filaNueva()]
  ventanaExcel.value = false
  revision.value = null
  ElMessage.success(`${nuevas.length} ${nuevas.length === 1 ? 'ítem agregado' : 'ítems agregados'}. Revisa y pulsa «Guardar».`)
}

// ---------- Paso 3: guardar ----------
async function guardar() {
  errores.value = {}
  const enviar = filas.value.filter((f) => !filaVacia(f))
  if (!enviar.length) {
    errores.value = { items: 'Agrega al menos un ítem.' }
    return
  }
  guardando.value = true
  try {
    const datos = { moneda_id: monedaId.value, items: enviar.map(paraApi) }
    const r = cot.value ? await actualizarCotizacion(cot.value.id, datos) : await crearCotizacion(datos)
    poner(r.data)
    ElMessage.success(r.message || 'Guardado.')
    if (route.name !== 'empleado-cotizacion') router.replace({ name: 'empleado-cotizacion', params: { id: r.data.id } })
  } catch (e) {
    if (e?.response?.status === 422) {
      const mapa = {}
      for (const [k, v] of Object.entries(e.response.data.errors || {})) {
        const m = k.match(/^items\.(\d+)\.(\w+)$/)
        if (m) {
          const fila = enviar[Number(m[1])]
          if (fila) mapa[`${fila._key}.${m[2]}`] = v[0]
        } else mapa[k] = v[0]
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

// ---------- Pasos 4 y 5: proveedores ----------
const yaEnviados = computed(() => new Set((cot.value?.proveedores || []).map((p) => p.proveedor_id)))
const proveedoresLista = computed(() => {
  const t = filtroProv.value.trim().toUpperCase()
  return op.value.proveedores.filter((p) => (!filtroRubro.value || p.rubros.some((r) => r.id === filtroRubro.value)) && (!t || p.ruc.includes(t) || p.razon_social.includes(t) || p.codigo.includes(t)))
})
function marcar(p, si) {
  if (si && !elegidos.value.includes(p.id)) elegidos.value.push(p.id)
  if (!si) elegidos.value = elegidos.value.filter((id) => id !== p.id)
}
function agregarPorRuc() {
  const ruc = rucBuscado.value.trim()
  if (!/^\d{11}$/.test(ruc)) return ElMessage.warning('Escribe el RUC completo (11 números).')
  const p = op.value.proveedores.find((x) => x.ruc === ruc)
  if (!p) return ElMessage.error('No hay un proveedor aprobado con ese RUC. Revisa la «Relación de proveedores».')
  if (yaEnviados.value.has(p.id)) return ElMessage.info(`${p.razon_social} ya recibió esta lista.`)
  marcar(p, true)
  rucBuscado.value = ''
  ElMessage.success(`${p.razon_social} elegido.`)
}
const nombresElegidos = computed(() => op.value.proveedores.filter((p) => elegidos.value.includes(p.id)).map((p) => p.razon_social))

async function enviar() {
  if (hayCambios.value) return ElMessage.warning('Primero guarda los cambios.')
  if (!elegidos.value.length) return ElMessage.warning('Elige al menos un proveedor.')
  try {
    await ElMessageBox.confirm(
      `Se enviará la lista ${cot.value.numero} (${cot.value.items.length} ítems, en ${moneda.value?.codigo}) a: ${nombresElegidos.value.join(', ')}. La verán en su portal para poner sus precios.${editable.value ? ' Después ya no podrás cambiar los materiales.' : ''}`,
      'Enviar a proveedor',
      { confirmButtonText: 'Enviar', cancelButtonText: 'Revisar', type: 'info' }
    )
  } catch {
    return
  }
  enviando.value = true
  try {
    const r = await enviarCotizacion(cot.value.id, elegidos.value)
    poner(r.data)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.proveedor_ids?.[0] || e?.response?.data?.message || 'No se pudo enviar.')
  } finally {
    enviando.value = false
  }
}

// ---------- Borrar / anular ----------
async function borrar() {
  try {
    await ElMessageBox.confirm(`¿Borrar la lista ${cot.value.numero}? Todavía no se envió a nadie.`, 'Borrar lista', { confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar', type: 'warning' })
    await borrarCotizacion(cot.value.id)
    guardadoComo.value = foto()
    ElMessage.success('Lista borrada.')
    router.push({ name: 'empleado-cotizaciones' })
  } catch (e) {
    if (e !== 'cancel' && e !== 'close') ElMessage.error(e?.response?.data?.message || 'No se pudo borrar.')
  }
}
async function anular() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt('Los proveedores ya no podrán poner precios en esta lista. ¿Por qué la anulas?', `Anular ${cot.value.numero}`, {
      confirmButtonText: 'Anular',
      cancelButtonText: 'Cancelar',
      inputValidator: (v) => (v && v.trim() ? true : 'Escribe el motivo.'),
      type: 'warning',
    }))
  } catch {
    return
  }
  try {
    const r = await anularCotizacion(cot.value.id, motivo)
    poner(r.data)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.motivo?.[0] || e?.response?.data?.message || 'No se pudo anular.')
  }
}

// ---------- Salir sin guardar ----------
onBeforeRouteLeave(async () => {
  if (!hayCambios.value) return true
  try {
    await ElMessageBox.confirm('Hay cambios sin guardar. ¿Salir de todas formas?', 'Sin guardar', { confirmButtonText: 'Salir', cancelButtonText: 'Quedarme', type: 'warning' })
    return true
  } catch {
    return false
  }
})
const avisar = (e) => hayCambios.value && e.preventDefault()
watch(() => route.params.id, (id, antes) => id && antes && id !== antes && cargar())
onMounted(() => {
  window.addEventListener('beforeunload', avisar)
  cargar()
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', avisar))

const TIPO_ESTADO = { borrador: 'info', enviada: 'success', anulada: 'danger' }
const fechaHora = (v) => (v ? fechaHoraPeru(v).texto : '')
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">
          {{ cot ? `Lista para cotizar ${cot.numero}` : 'Nueva lista para cotizar' }}
          <el-tag v-if="cot" size="small" :type="TIPO_ESTADO[cot.estado]" class="ml-2 align-middle">{{ cot.estado_texto }}</el-tag>
        </h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          <template v-if="cot">Del {{ fechaCorta(cot.fecha) }} · creada por {{ cot.creador }}</template>
          <template v-else>Elige la moneda, pon los materiales o servicios y guarda. Después eliges los proveedores y la envías.</template>
        </p>
      </div>
      <div class="flex gap-2">
        <el-button :icon="Back" @click="router.push({ name: 'empleado-cotizaciones' })">Cotizaciones</el-button>
        <el-button v-if="cot?.estado === 'borrador'" :icon="Delete" type="danger" plain @click="borrar">Borrar</el-button>
        <el-button v-if="cot && cot.estado !== 'borrador'" :icon="DataAnalysis" type="primary" plain @click="router.push({ name: 'empleado-precios-proveedor', query: { tab: 'comparativo', lista: cot.id } })">Cuadro comparativo</el-button>
        <el-button v-if="cot?.estado === 'enviada'" :icon="CircleClose" type="danger" plain @click="anular">Anular</el-button>
      </div>
    </div>

    <el-alert v-if="anulada" type="error" :closable="false" show-icon class="mb-4" :title="`Anulada el ${fechaHora(cot.anulada_en)}`" :description="`Motivo: ${cot.motivo_anulacion}`" />

    <div v-loading="cargando" class="space-y-4">
      <!-- Paso 1 -->
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4">
        <div class="paso">Moneda</div>
        <div class="flex flex-wrap items-center gap-3">
          <el-radio-group v-model="monedaId" :disabled="!editable" data-monedas>
            <el-radio-button v-for="m in op.monedas" :key="m.id" :value="m.id">{{ m.codigo }} <span class="text-xs opacity-70">({{ m.simbolo }})</span></el-radio-button>
            <el-radio-button v-if="cot && !op.monedas.some((m) => m.id === cot.moneda_id)" :value="cot.moneda_id">{{ cot.moneda?.codigo }}</el-radio-button>
          </el-radio-group>
          <span class="text-xs text-gray-500">Vale solo para esta lista: el proveedor cotiza en {{ moneda?.nombre || 'esta moneda' }}.</span>
        </div>
        <div v-if="errores.moneda_id" class="msg-error">{{ errores.moneda_id }}</div>
      </section>

      <!-- Paso 2 -->
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <div class="paso m-4 mb-2">Materiales y servicios</div>
        <el-table :data="filas" row-key="_key" border class="tabla-excel" size="small">
          <el-table-column label="Ítem" width="56" align="center">
            <template #default="{ $index }">{{ $index + 1 }}</template>
          </el-table-column>
          <el-table-column label="Descripción" min-width="320">
            <template #default="{ row }">
              <template v-if="!editable">{{ row.material_id ? row._opciones[0]?.descripcion : row.descripcion }}</template>
              <template v-else-if="row.modo === 'catalogo'">
                <el-select
                  v-model="row.material_id"
                  filterable
                  remote
                  :remote-method="(t) => buscar(row, t)"
                  :loading="row._buscando"
                  placeholder="Busca en el catálogo (código o nombre)"
                  no-data-text="No se encontró. Usa «escribir a mano»."
                  class="w-full"
                  :class="{ 'con-error': err(row, 'material_id') || err(row, 'descripcion') }"
                  @focus="!row._opciones.length && buscar(row, '')"
                  @change="(id) => elegirMaterial(row, id)"
                >
                  <el-option v-for="m in row._opciones" :key="m.id" :label="m.descripcion" :value="m.id">
                    <span class="font-mono text-xs text-gray-400 mr-2">{{ m.codigo }}</span>{{ m.descripcion }}
                    <span v-if="m.unidad" class="text-xs text-gray-400 ml-1">({{ m.unidad }})</span>
                  </el-option>
                </el-select>
                <el-button link type="primary" size="small" @click="cambiarModo(row, 'mano')">No está en el catálogo: escribir a mano</el-button>
              </template>
              <template v-else>
                <el-input v-model="row.descripcion" maxlength="300" placeholder="Ej.: VASOS DESCARTABLES" :class="{ 'con-error': err(row, 'descripcion') }" @input="row.descripcion = row.descripcion.toUpperCase()" />
                <el-button link type="primary" size="small" @click="cambiarModo(row, 'catalogo')">Elegir del catálogo</el-button>
              </template>
              <div v-if="err(row, 'material_id') || err(row, 'descripcion')" class="msg-error">{{ err(row, 'material_id') || err(row, 'descripcion') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Unidad de medida" width="170">
            <template #default="{ row }">
              <span v-if="!editable || row.modo === 'catalogo'" :class="{ 'text-gray-500': editable }">{{ unidadTexto(row.unidad_medida_id) || row._opciones.find((o) => o.id === row.material_id)?.unidad || '—' }}</span>
              <template v-else>
                <el-select v-model="row.unidad_medida_id" filterable placeholder="Elige" :class="{ 'con-error': err(row, 'unidad_medida_id') }">
                  <el-option v-for="u in op.unidades" :key="u.id" :label="u.nombre" :value="u.id" />
                </el-select>
                <div v-if="err(row, 'unidad_medida_id')" class="msg-error">{{ err(row, 'unidad_medida_id') }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column label="Cantidad" width="110" :align="editable ? 'left' : 'right'">
            <template #default="{ row }">
              <template v-if="!editable">{{ row.cantidad }}</template>
              <template v-else>
                <el-input v-model="row.cantidad" inputmode="decimal" placeholder="0" :class="{ 'con-error': err(row, 'cantidad') }" @input="row.cantidad = String(row.cantidad).replace(/[^0-9.,]/g, '')" />
                <div v-if="err(row, 'cantidad')" class="msg-error">{{ err(row, 'cantidad') }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column label="Comentario" min-width="200">
            <template #default="{ row }">
              <template v-if="!editable">{{ row.comentario }}</template>
              <template v-else>
                <el-input v-model="row.comentario" maxlength="300" placeholder="Ej.: EN CAJA" :class="{ 'con-error': err(row, 'comentario') }" @input="row.comentario = row.comentario.toUpperCase()" />
                <div v-if="err(row, 'comentario')" class="msg-error">{{ err(row, 'comentario') }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column v-if="editable" width="52" align="center">
            <template #default="{ row }">
              <el-tooltip content="Eliminar ítem" placement="left">
                <el-button :icon="Delete" circle size="small" type="danger" plain @click="quitar(row)" />
              </el-tooltip>
            </template>
          </el-table-column>
        </el-table>
        <div class="p-4 pt-3">
          <div v-if="errores.items" class="msg-error mb-2">{{ errores.items }}</div>
          <div v-if="editable" class="flex flex-wrap items-center gap-2">
            <el-button type="primary" :icon="List" data-traer @click="abrirRequerimientos">Traer de requerimientos pendientes</el-button>
            <el-button type="primary" plain :icon="EditPen" data-a-mano @click="agregarItem('mano')">Escribir a mano</el-button>
            <el-button type="primary" plain :icon="Plus" @click="agregarItem()">Del catálogo</el-button>
            <el-button type="success" plain :icon="Upload" @click="ventanaExcel = true">Importar desde Excel</el-button>
            <!-- Paso 3 -->
            <el-button type="warning" :icon="Check" :loading="guardando" :disabled="!monedaId || (!!cot && !hayCambios)" class="!ml-auto" @click="guardar">Guardar</el-button>
          </div>
          <p v-else class="text-xs text-gray-500">La lista ya se envió: sus materiales ya no se cambian.</p>
          <p v-if="editable && hayCambios && cot" class="text-xs text-amber-600 mt-2 text-right">Hay cambios sin guardar.</p>
        </div>
      </section>

      <!-- Pasos 4 y 5 -->
      <section v-if="cot && !anulada" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4">
        <div class="paso">Seleccionar proveedor{{ cot.proveedores.length ? ' (puedes enviar a más)' : '' }}</div>
        <div class="flex flex-wrap items-center gap-2 mb-3">
          <span class="text-sm font-medium">Buscar por RUC</span>
          <el-input v-model="rucBuscado" maxlength="11" placeholder="20505792043" class="!w-44" data-ruc @input="rucBuscado = rucBuscado.replace(/\D/g, '')" @keyup.enter="agregarPorRuc" />
          <el-button @click="agregarPorRuc">Elegir</el-button>
          <span class="text-gray-400 mx-2">o marca en la lista:</span>
          <el-input v-model="filtroProv" clearable placeholder="Filtrar por nombre, código o RUC" class="!w-64" @input="filtroProv = filtroProv.toUpperCase()" />
          <el-select v-model="filtroRubro" clearable placeholder="Todos los rubros" class="!w-56" data-filtro-rubro><el-option v-for="r in op.rubros" :key="r.id" :label="r.nombre" :value="r.id" /></el-select>
        </div>
        <el-table :data="proveedoresLista" size="small" border max-height="320" class="tabla-excel" empty-text="No hay proveedores aprobados. Apruébalos en «Relación de proveedores».">
          <el-table-column width="48" align="center">
            <template #default="{ row }">
              <el-checkbox :model-value="yaEnviados.has(row.id) || elegidos.includes(row.id)" :disabled="yaEnviados.has(row.id)" @change="(v) => marcar(row, v)" />
            </template>
          </el-table-column>
          <el-table-column label="RUC" prop="ruc" width="130" />
          <el-table-column label="Nombre del proveedor" prop="razon_social" min-width="240" />
          <el-table-column label="Rubros" min-width="200"><template #default="{ row }">{{ row.rubros.map((r) => r.nombre).join(', ') || '—' }}</template></el-table-column>
          <el-table-column label="Código" prop="codigo" width="100" />
          <el-table-column label="" width="140">
            <template #default="{ row }"><span v-if="yaEnviados.has(row.id)" class="text-xs text-green-600">Ya la recibió</span></template>
          </el-table-column>
        </el-table>

        <div class="paso mt-4">Enviar</div>
        <div class="flex flex-wrap items-center gap-3">
          <el-button type="danger" :icon="Promotion" :loading="enviando" :disabled="!elegidos.length || hayCambios" @click="enviar">
            Enviar a proveedor{{ elegidos.length ? ` (${elegidos.length})` : '' }}
          </el-button>
          <span v-if="hayCambios" class="text-sm text-amber-600">Primero guarda los cambios.</span>
          <span v-else-if="elegidos.length" class="text-sm text-gray-600">Se enviará a: {{ nombresElegidos.join(', ') }}</span>
          <span v-else class="text-sm text-gray-500">Elige al menos un proveedor.</span>
        </div>
      </section>
      <p v-else-if="!cot" class="text-sm text-gray-500">Después de guardar eliges los proveedores y envías la lista.</p>

      <!-- Enviada a -->
      <section v-if="cot?.proveedores.length" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4">
        <div class="paso">Enviada a</div>
        <el-table :data="cot.proveedores" size="small" border class="tabla-excel" data-enviados>
          <el-table-column label="Código" prop="codigo" width="90" />
          <el-table-column label="RUC" prop="ruc" width="120" />
          <el-table-column label="Proveedor" prop="razon_social" min-width="200" />
          <el-table-column label="Enviada" width="140">
            <template #default="{ row }">{{ fechaHora(row.enviado_en) }}</template>
          </el-table-column>
          <el-table-column :label="`Precios (de ${cot.items.length} ítems)`" min-width="280">
            <template #default="{ row }">
              <span v-if="!row.avance.cotizados" class="text-gray-400 text-xs">Aún no envía precios</span>
              <span v-else class="flex flex-wrap gap-1">
                <el-tag size="small" type="info">{{ row.avance.cotizados }} cotizados</el-tag>
                <el-tag v-if="row.avance.por_aprobar" size="small" type="warning">{{ row.avance.por_aprobar }} por aprobar</el-tag>
                <el-tag v-if="row.avance.aprobados" size="small" type="success">{{ row.avance.aprobados }} aprobados</el-tag>
                <el-tag v-if="row.avance.no_aceptados" size="small" type="danger">{{ row.avance.no_aceptados }} no aceptados</el-tag>
              </span>
            </template>
          </el-table-column>
        </el-table>
      </section>
    </div>

    <!-- Traer de requerimientos -->
    <el-dialog v-model="ventanaReq" title="Requerimientos pendientes de proveedor" width="min(1060px, 96vw)" top="6vh">
      <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">Productos y servicios de requerimientos aprobados que ningún proveedor atendió todavía. Marca los que quieres cotizar: pasan a la lista con su descripción, unidad y cantidad.</p>
      <el-input v-model="filtroReq" clearable placeholder="Buscar por número, obra, tipo, descripción o proveedor" class="mb-3 max-w-md" data-filtro-req />
      <el-table v-loading="leyendoReq" :data="pendientesVistos" row-key="id" size="small" border max-height="52vh" class="tabla-excel" :empty-text="leyendoReq ? ' ' : filtroReq ? 'Nada con esa búsqueda.' : 'No hay requerimientos pendientes de proveedor.'" data-pendientes>
        <el-table-column width="48" align="center">
          <template #header><el-checkbox :model-value="todosMarcados" :disabled="!marcables.length" data-todos @change="(v) => marcarReq(marcables, v)" /></template>
          <template #default="{ row }"><el-checkbox :model-value="marcados.includes(row.id) || yaPuestos.has(claveDe(row))" :disabled="yaPuestos.has(claveDe(row))" :data-marca="row.id" @change="(v) => marcarReq([row], v)" /></template>
        </el-table-column>
        <el-table-column label="Requerimiento" width="130"><template #default="{ row }"><b>{{ row.requerimiento }}</b><div class="text-[11px] leading-tight text-gray-500">{{ row.tipo }}</div></template></el-table-column>
        <el-table-column label="Para" width="100"><template #default="{ row }"><span :title="row.obra_nombre">{{ row.obra || 'Oficina central' }}</span></template></el-table-column>
        <el-table-column label="Descripción" min-width="240"><template #default="{ row }">{{ row.descripcion }}<div v-if="row.observaciones" class="text-[11px] leading-tight text-gray-500">{{ row.observaciones }}</div></template></el-table-column>
        <el-table-column label="Unidad" prop="unidad" width="100" />
        <el-table-column label="Cantidad" prop="cantidad" width="90" align="right" />
        <el-table-column label="Situación" min-width="170">
          <template #default="{ row }">
            <div v-if="yaPuestos.has(claveDe(row))" class="text-green-600">Ya está en esta lista</div>
            <template v-else>
              <div v-if="row.proveedor">{{ row.observado ? 'Observado por' : 'Enviado a' }} {{ row.proveedor }}</div>
              <div v-else class="text-amber-600">Sin proveedor</div>
              <div v-if="row.lista" class="text-[11px] leading-tight text-gray-500">Ya se puso en la lista {{ row.lista }}</div>
            </template>
          </template>
        </el-table-column>
      </el-table>
      <template #footer>
        <el-button @click="ventanaReq = false">Cerrar</el-button>
        <el-button type="primary" :disabled="!marcados.length" data-poner-req @click="ponerDeRequerimientos">Agregar a la lista{{ marcados.length ? ` (${marcados.length})` : '' }}</el-button>
      </template>
    </el-dialog>

    <!-- Importar desde Excel -->
    <el-dialog v-model="ventanaExcel" title="Importar materiales desde Excel" width="760px" @closed="revision = null">
      <p class="text-sm text-gray-600 mb-3">
        Llena la plantilla: si el material está en el catálogo basta su <strong>código</strong>; si no, escribe la descripción y la unidad.
        Los ítems se agregan a la tabla; luego pulsa «Guardar».
      </p>
      <el-button :icon="Download" class="mb-3" @click="bajarPlantilla">Descargar plantilla</el-button>
      <el-upload drag :auto-upload="false" :show-file-list="false" accept=".xlsx,.xls,.csv" :on-change="leerExcel">
        <el-icon class="el-icon--upload"><UploadFilled /></el-icon>
        <div class="el-upload__text">Arrastra aquí tu Excel o <em>haz clic para elegirlo</em></div>
      </el-upload>
      <div v-loading="leyendo" class="mt-3">
        <template v-if="revision">
          <el-alert
            v-if="revision.con_errores"
            type="error"
            :closable="false"
            show-icon
            :title="`${revision.con_errores} de ${revision.total} filas tienen errores. Corrígelas en tu Excel y vuelve a subirlo.`"
          />
          <el-alert v-else type="success" :closable="false" show-icon :title="`${revision.total} ítems listos para agregar.`" />
          <el-table :data="revision.filas" size="small" border max-height="300" class="mt-2">
            <el-table-column label="Fila" prop="fila" width="56" />
            <el-table-column label="Descripción" prop="descripcion" min-width="200" />
            <el-table-column label="Unidad" prop="unidad" width="110" />
            <el-table-column label="Cantidad" prop="cantidad" width="90" />
            <el-table-column label="Errores" min-width="220">
              <template #default="{ row }"><span class="text-xs text-red-600">{{ erroresFila(row).join(' ') }}</span></template>
            </el-table-column>
          </el-table>
        </template>
      </div>
      <template #footer>
        <el-button @click="ventanaExcel = false">Cerrar</el-button>
        <el-button type="primary" :disabled="!revision || !!revision.con_errores" @click="ponerDelExcel">Agregar a la tabla</el-button>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>

<style scoped>
.paso {
  display: inline-block;
  background: #ffc000;
  color: #000;
  font-weight: 700;
  font-size: 12px;
  padding: 2px 10px;
  margin-bottom: 10px;
}
.tabla-excel :deep(.el-table__cell) {
  vertical-align: top;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
</style>
