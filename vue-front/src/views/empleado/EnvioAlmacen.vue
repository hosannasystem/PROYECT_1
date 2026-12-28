<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowLeft, Upload, Delete, WarningFilled } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import {
  opcionesEnviosAlmacen, prepararEnvioAlmacen, prepararEnvioSinOrden, verEnvioAlmacen, crearEnvioAlmacen, corregirEnvioAlmacen,
  borrarEnvioAlmacen, enviarGuiaAlmacen, anularEnvioAlmacen, cerrarFaltanteEnvio,
} from '@/api/enviosAlmacen'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { calcularTotales, dinero, precio as fmtPrecio } from '@/utils/orden'
import { ENVIO_TIPO, ENVIO_TEXTO, ITEM_TIPO, cantidad, hoyLima } from '@/utils/envioAlmacen'

/**
 * Un envío a almacén, con los 3 pasos de la hoja del logístico:
 * 1) Verificar el material: marcar lo que manda el proveedor y elegir el
 *    almacén. 2) Registrar la guía: serie, número y fecha. 3) Enviar la
 *    guía al almacén: el PDF va al correo de guías (no se guarda).
 * Enviado, muestra lo que registra el almacén (solo para ver).
 * Sin orden (requerimiento con la orden «después de recibir»): en el paso 1
 * va además el precio acordado, con el que luego se hará la orden. El
 * almacén no lo ve.
 */
const router = useRouter()
const route = useRoute()
const MAX_MB = 10

const cargando = ref(true)
const guardando = ref(false)
const enviando = ref(false)
const almacenes = ref([])
const tipos = ref([])
const correoEnvio = ref(true)
const orden = ref(null)
const envio = ref(null) // detalle guardado (null si es nuevo)
const productos = ref([]) // [{ clave, item, descripcion, unidad, cantidad, enviado, pendiente, marcado, manda, precio, origen: 'lista'|'mano' }]
const almacenId = ref(null)
const monedas = ref([])
const monedaId = ref(null)
const incluyeIgv = ref(true)
const guia = ref({ serie: '', numero: '', fecha: '' })
const errores = ref({})
const pdf = ref(null)
const cambios = ref(false) // hay algo sin guardar

const esNuevo = computed(() => !envio.value)
const editable = computed(() => esNuevo.value || envio.value.editable)
const almacen = computed(() => almacenes.value.find((a) => a.id === almacenId.value) || null)
const porTipo = computed(() => tipos.value.map((t) => ({ ...t, lista: almacenes.value.filter((a) => a.tipo === t.valor) })).filter((g) => g.lista.length))
const marcados = computed(() => productos.value.filter((p) => p.marcado))
const err = (k) => errores.value[k]?.[0]

// ---------- Sin orden: cerrar un faltante ----------
const cierre = ref(null) // { item, cantidad, motivo }
const cerrando = ref(false)
const erroresCierre = ref({})
function abrirCierre(item) {
  erroresCierre.value = {}
  cierre.value = { item, cantidad: item.maximo_cierre, motivo: '' }
}
async function cerrarFaltante() {
  cerrando.value = true
  erroresCierre.value = {}
  try {
    const r = await cerrarFaltanteEnvio(envio.value.id, cierre.value.item.id, { cantidad: cierre.value.cantidad, motivo: cierre.value.motivo })
    envio.value = r.data
    cierre.value = null
    ElMessage.success(r.message)
  } catch (e) {
    erroresCierre.value = e?.response?.data?.errors || {}
    ElMessage.error(Object.values(erroresCierre.value)[0]?.[0] || e?.response?.data?.message || 'No se pudo cerrar el faltante.')
  } finally {
    cerrando.value = false
  }
}

// ---------- Sin orden: precio acordado ----------
const sinOrden = computed(() => !!orden.value?.sin_orden)
const simbolo = computed(() => (monedas.value.find((m) => m.id === monedaId.value) || envio.value?.moneda)?.simbolo || '')
const sugerencia = (p) => p.sugeridos?.find((s) => s.moneda_id === monedaId.value) || null
const valorLista = (s) => (s ? Number(incluyeIgv.value ? s.con_igv : s.sin_igv) : null)
const totales = computed(() => calcularTotales(marcados.value.map((p) => [p.manda || 0, p.precio || 0]), incluyeIgv.value))
const totalesEnviado = computed(() => calcularTotales((envio.value?.items || []).map((i) => [i.cantidad, i.precio || 0]), envio.value?.incluye_igv ?? true))
/** Al cambiar la moneda o el IGV, los precios que vienen de la lista se actualizan. */
function alCambiarMoneda() {
  for (const p of productos.value) {
    if (p.origen === 'lista') p.precio = valorLista(sugerencia(p))
  }
  cambios.value = true
}
function alEscribirPrecio(p) {
  const s = valorLista(sugerencia(p))
  p.origen = p.precio === null || p.precio === undefined || (s !== null && Number(p.precio) === s) ? 'lista' : 'mano'
  cambios.value = true
}
function usarLista(p) {
  p.precio = valorLista(sugerencia(p))
  p.origen = 'lista'
  cambios.value = true
}

function deProductos(lista, items = []) {
  const claveDe = (x) => x.asignacion_id ?? x.orden_item_id
  const elegidos = Object.fromEntries(items.map((i) => [claveDe(i), i]))
  productos.value = lista.map((p) => {
    const clave = claveDe(p)
    const ya = elegidos[clave]
    const deLista = valorLista(sugerencia(p))
    const precio = ya ? ya.precio : (p.anterior?.precio ?? deLista)
    return {
      ...p,
      clave,
      marcado: items.length ? !!ya : p.pendiente > 0,
      manda: ya?.cantidad ?? (p.pendiente > 0 ? p.pendiente : null),
      precio,
      origen: precio === null || precio === deLista ? 'lista' : 'mano',
    }
  })
}

function deEnvio(d) {
  envio.value = d
  orden.value = d.orden
  almacenId.value = d.almacen?.id ?? null
  monedaId.value = d.moneda_id
  incluyeIgv.value = d.incluye_igv ?? true
  guia.value = { serie: d.guia_serie || '', numero: d.guia_numero || '', fecha: d.guia_fecha || '' }
  if (d.editable) deProductos(d.productos || [], d.items)
  cambios.value = false
}

async function cargar() {
  cargando.value = true
  try {
    const op = await opcionesEnviosAlmacen()
    almacenes.value = op.almacenes
    tipos.value = op.tipos
    correoEnvio.value = op.correo_envio
    monedas.value = op.monedas
    if (route.params.id) {
      deEnvio((await verEnvioAlmacen(route.params.id)).data)
    } else {
      const p = (await (route.params.reqEnvio ? prepararEnvioSinOrden(route.params.reqEnvio) : prepararEnvioAlmacen(route.params.orden))).data
      orden.value = p.orden
      almacenId.value = p.almacen_sugerido_id
      monedaId.value = p.moneda_id ?? null
      incluyeIgv.value = p.incluye_igv ?? true
      guia.value = { serie: '', numero: '', fecha: hoyLima() }
      deProductos(p.productos)
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
    volver()
  } finally {
    cargando.value = false
  }
}

/** A la lista, en la pestaña de este envío. */
const volver = () => router.push({ name: 'empleado-envios-almacen', query: sinOrden.value || route.params.reqEnvio ? { tipo: 'sin-orden' } : {} })

function cuerpo() {
  const g = guia.value
  const conGuia = g.serie.trim() || g.numero.trim()
  return {
    ...(esNuevo.value ? { [sinOrden.value ? 'requerimiento_envio_id' : 'orden_id']: orden.value.id } : {}),
    ...(sinOrden.value ? { moneda_id: monedaId.value, incluye_igv: incluyeIgv.value } : {}),
    almacen_id: almacenId.value,
    items: marcados.value.map((p) => (sinOrden.value
      ? { asignacion_id: p.clave, cantidad: p.manda, precio: p.precio, cotizacion_precio_envio_id: p.origen === 'lista' ? sugerencia(p)?.cotizacion_precio_envio_id || null : null }
      : { orden_item_id: p.clave, cantidad: p.manda })),
    guia_serie: conGuia ? g.serie.trim().toUpperCase() : null,
    guia_numero: conGuia ? g.numero.trim() : null,
    guia_fecha: conGuia ? g.fecha || null : null,
  }
}

/** Errores de los productos vienen por posición (items.N): los paso a su producto (el del precio, aparte). */
function mostrarErrores(e) {
  const lista = e?.response?.data?.errors || {}
  const datos = {}
  for (const [k, v] of Object.entries(lista)) {
    const m = k.match(/^items\.(\d+)\.(\w+)$/)
    if (m && marcados.value[m[1]]) datos[`${m[2] === 'precio' ? 'precio' : 'p'}${marcados.value[m[1]].clave}`] = v
    else datos[k] = v
  }
  errores.value = datos
  const primero = Object.values(datos)[0]?.[0]
  ElMessage.error(primero || e?.response?.data?.message || 'No se pudo guardar.')
}

async function guardar({ silencio = false } = {}) {
  errores.value = {}
  guardando.value = true
  try {
    const r = esNuevo.value ? await crearEnvioAlmacen(cuerpo()) : await corregirEnvioAlmacen(envio.value.id, cuerpo())
    deEnvio(r.data)
    if (!silencio) ElMessage.success(r.message)
    if (!route.params.id) router.replace({ name: 'empleado-envio-almacen', params: { id: r.data.id } })
    return true
  } catch (e) {
    mostrarErrores(e)
    return false
  } finally {
    guardando.value = false
  }
}

function elegirPdf(ev) {
  const f = ev.target.files?.[0] || null
  ev.target.value = ''
  if (f && f.size > MAX_MB * 1024 * 1024) {
    ElMessage.error(`El PDF puede pesar hasta ${MAX_MB} MB.`)
    return
  }
  if (f && !/\.pdf$/i.test(f.name)) {
    ElMessage.error('La guía debe ser un archivo PDF.')
    return
  }
  pdf.value = f
  errores.value = { ...errores.value, guia_pdf: undefined }
}

async function enviar() {
  if (!pdf.value) {
    errores.value = { ...errores.value, guia_pdf: ['Adjunta el PDF de la guía.'] }
    return
  }
  if ((esNuevo.value || cambios.value) && !(await guardar({ silencio: true }))) return
  try {
    await ElMessageBox.confirm(
      `Se enviará la guía ${envio.value.guia || ''} a ${almacen.value?.correo_guias || 'el almacén'} y el material quedará «en ruta» al almacén ${almacen.value?.nombre || ''}.`,
      'Enviar guía a almacén',
      { confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar', type: 'info' },
    )
  } catch {
    return
  }
  enviando.value = true
  try {
    const r = await enviarGuiaAlmacen(envio.value.id, pdf.value)
    deEnvio(r.data)
    pdf.value = null
    ElMessage.success({ message: r.message, duration: 6000 })
  } catch (e) {
    mostrarErrores(e)
  } finally {
    enviando.value = false
  }
}

async function borrar() {
  try {
    await ElMessageBox.confirm('¿Borrar este envío? Todavía no se mandó al almacén.', 'Borrar envío', {
      confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar', type: 'warning',
    })
  } catch {
    return
  }
  try {
    await borrarEnvioAlmacen(envio.value.id)
    ElMessage.success('Envío borrado.')
    volver()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo borrar.')
  }
}

async function anular() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt('Escribe por qué anulas el envío. Sus productos se podrán volver a mandar.', 'Anular envío', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', type: 'warning',
      inputValidator: (v) => (v && v.trim() ? true : 'Escribe el motivo.'),
    }))
  } catch {
    return
  }
  try {
    const r = await anularEnvioAlmacen(envio.value.id, motivo)
    deEnvio(r.data)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo anular.')
  }
}

const marcarTodo = (v) => {
  productos.value.forEach((p) => {
    if (p.pendiente > 0) {
      p.marcado = v
      if (v && !p.manda) p.manda = p.pendiente
    }
  })
  cambios.value = true
}
const todos = computed(() => productos.value.some((p) => p.pendiente > 0) && productos.value.filter((p) => p.pendiente > 0).every((p) => p.marcado))
const ambito = (o) => (o.ambito === 'proyecto' ? `PROYECTO ${o.proyecto || ''}`.trim() : 'CORPORATIVO')

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4 flex flex-wrap items-start gap-3">
      <el-button :icon="ArrowLeft" circle size="small" @click="volver" />
      <div class="flex-1 min-w-0">
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">
          Envío a almacén
          <el-tag v-if="envio" size="small" class="ml-2 align-middle" :type="ENVIO_TIPO[envio.estado]" data-estado-envio>{{ ENVIO_TEXTO[envio.estado] }}</el-tag>
        </h2>
        <p v-if="orden" class="text-sm text-gray-500 dark:text-gray-400">
          <template v-if="sinOrden">
            <span v-if="envio?.ordenes_generadas?.length" data-ordenes-generadas>
              Orden con lo recibido:
              <el-link v-for="o in envio.ordenes_generadas" :key="o.id" type="primary" class="font-mono mr-1" @click="router.push({ name: 'empleado-orden', params: { id: o.id } })">{{ o.numero }}</el-link>
            </span>
            <b v-else class="text-amber-600" data-sin-orden>Sin orden (se hará con lo recibido)</b>
          </template>
          <template v-else>{{ orden.tipo_orden_abreviatura }} <span class="font-mono">{{ orden.numero }}</span></template>
          · Requerimiento
          <span class="font-mono">{{ orden.requerimiento_numero }}</span> ({{ orden.area }} · {{ ambito(orden) }}) ·
          {{ orden.proveedor?.razon_social }}
        </p>
      </div>
    </div>

    <div v-if="cargando" v-loading="true" class="h-40" />

    <!-- Borrador o nuevo: los 3 pasos -->
    <template v-else-if="editable">
      <el-alert v-if="!correoEnvio" type="warning" show-icon :closable="false" class="!mb-3"
        title="El gerente aún no configuró el «Correo de envío» de la empresa: puedes guardar, pero no enviar la guía al almacén." />

      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 mb-4">
        <h3 class="font-semibold text-brand-primary dark:text-white mb-2 flex items-center gap-2"><span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-brand-primary text-white text-xs">1</span> Verificar el material</h3>
        <p class="text-sm text-gray-500 mb-3">Marca los productos que manda el proveedor y cuánto. Si manda menos, se marca solo lo que llega: lo demás queda para otro envío.</p>

        <div class="flex flex-wrap items-start gap-3 mb-3">
          <div>
            <div class="text-xs text-gray-500 mb-1">Almacén al que va el material</div>
            <el-select v-model="almacenId" filterable placeholder="Elige el almacén" class="!w-80" data-almacen :class="{ 'con-error': err('almacen_id') }" @change="cambios = true">
              <el-option-group v-for="g in porTipo" :key="g.valor" :label="g.texto">
                <el-option v-for="a in g.lista" :key="a.id" :label="`${a.nombre} (${a.codigo})`" :value="a.id">
                  <div class="flex items-baseline gap-2">
                    <span class="font-medium">{{ a.nombre }}</span>
                    <span v-if="a.proyecto" class="text-xs text-gray-500">{{ a.proyecto }}</span>
                    <span v-if="!a.correo_guias" class="text-xs text-red-500 ml-auto">Sin correo de guías</span>
                  </div>
                </el-option>
              </el-option-group>
            </el-select>
            <div v-if="err('almacen_id')" class="msg-error">{{ err('almacen_id') }}</div>
          </div>
          <div v-if="almacen" class="text-xs text-gray-500 pt-5 leading-relaxed" data-almacen-info>
            <div>Responsable: <b>{{ almacen.responsable || 'sin responsable' }}</b></div>
            <div v-if="almacen.correo_guias">La guía irá a: <b>{{ almacen.correo_guias }}</b></div>
            <div v-else class="text-red-500 flex items-center gap-1"><el-icon><WarningFilled /></el-icon>Este almacén no tiene correo de guías: pídele al gerente que lo escriba en «Almacenes».</div>
          </div>
        </div>

        <div v-if="sinOrden" class="flex flex-wrap items-center gap-3 mb-3" data-precio-acordado>
          <div>
            <div class="text-xs text-gray-500 mb-1">Moneda del precio acordado</div>
            <el-select v-model="monedaId" class="!w-48" placeholder="Elige" data-moneda :class="{ 'con-error': err('moneda_id') }" @change="alCambiarMoneda">
              <el-option v-for="m in monedas" :key="m.id" :label="`${m.nombre} (${m.simbolo})`" :value="m.id" />
            </el-select>
            <div v-if="err('moneda_id')" class="msg-error">{{ err('moneda_id') }}</div>
          </div>
          <el-checkbox v-model="incluyeIgv" class="mt-4" data-igv @change="alCambiarMoneda">Los precios incluyen IGV</el-checkbox>
          <span class="mt-4 text-xs text-gray-500">Con estos precios se hará la orden. El almacén no los ve.</span>
        </div>

        <el-table :data="productos" size="small" class="tabla-excel" data-tabla-productos>
          <el-table-column width="45" align="center">
            <template #header><el-checkbox :model-value="todos" @change="marcarTodo" /></template>
            <template #default="{ row }">
              <el-checkbox v-model="row.marcado" :disabled="row.pendiente <= 0" :data-marcar="row.item" @change="(v) => { if (v && !row.manda) row.manda = row.pendiente; cambios = true }" />
            </template>
          </el-table-column>
          <el-table-column label="ÍTEM" prop="item" width="55" align="center" />
          <el-table-column label="DESCRIPCIÓN" min-width="220" prop="descripcion" />
          <el-table-column label="U.M." width="70" align="center" prop="unidad" />
          <el-table-column :label="sinOrden ? 'CANTIDAD PEDIDA' : 'CANTIDAD DE LA ORDEN'" width="105" align="right">
            <template #default="{ row }">{{ cantidad(row.cantidad) }}</template>
          </el-table-column>
          <el-table-column label="YA ENVIADO" width="90" align="right">
            <template #default="{ row }"><span :class="row.enviado ? '' : 'text-gray-400'">{{ cantidad(row.enviado) }}</span></template>
          </el-table-column>
          <el-table-column label="CANTIDAD QUE MANDA" width="150">
            <template #default="{ row }">
              <el-input-number v-if="row.pendiente > 0" v-model="row.manda" :min="0.001" :max="row.pendiente" :step="1" :controls="false"
                size="small" class="!w-full" :disabled="!row.marcado" :data-cantidad="row.item" :class="{ 'con-error': err(`p${row.clave}`) }" @change="cambios = true" />
              <span v-else class="text-xs text-green-600">Ya se mandó todo</span>
              <div v-if="err(`p${row.clave}`)" class="msg-error">{{ err(`p${row.clave}`) }}</div>
              <div v-else-if="row.pendiente > 0" class="text-xs text-gray-400">Falta: {{ cantidad(row.pendiente) }}</div>
            </template>
          </el-table-column>
          <el-table-column v-if="sinOrden" :label="`PRECIO ACORDADO ${simbolo}`" width="170">
            <template #default="{ row }">
              <template v-if="row.pendiente > 0">
                <el-input-number v-model="row.precio" :min="0" :precision="4" :controls="false" size="small" class="!w-full" :disabled="!row.marcado"
                  :data-precio="row.item" :class="{ 'con-error': err(`precio${row.clave}`) }" @change="alEscribirPrecio(row)" />
                <div v-if="err(`precio${row.clave}`)" class="msg-error">{{ err(`precio${row.clave}`) }}</div>
                <el-button v-else-if="row.origen === 'mano' && sugerencia(row)" link type="primary" size="small" @click="usarLista(row)">Usar precio de lista: {{ fmtPrecio(valorLista(sugerencia(row))) }}</el-button>
                <div v-else class="text-xs text-gray-400">{{ sugerencia(row) ? 'Precio de lista aprobado' : 'Sin precio de lista' }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column v-if="sinOrden" :label="`IMPORTE ${simbolo}`" width="110" align="right">
            <template #default="{ row }">{{ row.marcado ? dinero((row.manda || 0) * (row.precio || 0)) : '' }}</template>
          </el-table-column>
        </el-table>
        <div v-if="sinOrden" class="mt-2 text-right text-sm" data-total-acordado>Total acordado de este envío: <b>{{ simbolo }} {{ dinero(totales.total) }}</b> <span class="text-xs text-gray-500">con IGV</span></div>
        <div v-if="err('items')" class="msg-error mt-1">{{ err('items') }}</div>
      </section>

      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 mb-4">
        <h3 class="font-semibold text-brand-primary dark:text-white mb-2 flex items-center gap-2"><span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-brand-primary text-white text-xs">2</span> Registrar guía</h3>
        <div class="flex flex-wrap gap-3">
          <div>
            <div class="text-xs text-gray-500 mb-1">Serie</div>
            <el-input v-model="guia.serie" maxlength="10" placeholder="Ej.: E001" class="!w-32" data-guia-serie :class="{ 'con-error': err('guia_serie') }" @input="cambios = true" />
            <div v-if="err('guia_serie')" class="msg-error">{{ err('guia_serie') }}</div>
          </div>
          <div>
            <div class="text-xs text-gray-500 mb-1">Número</div>
            <el-input v-model="guia.numero" maxlength="20" placeholder="Ej.: 22" class="!w-36" data-guia-numero :class="{ 'con-error': err('guia_numero') }" @input="cambios = true" />
            <div v-if="err('guia_numero')" class="msg-error">{{ err('guia_numero') }}</div>
          </div>
          <div>
            <div class="text-xs text-gray-500 mb-1">Fecha</div>
            <el-date-picker v-model="guia.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" class="!w-40" data-guia-fecha :class="{ 'con-error': err('guia_fecha') }" @change="cambios = true" />
            <div v-if="err('guia_fecha')" class="msg-error">{{ err('guia_fecha') }}</div>
          </div>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
          <el-button type="primary" :loading="guardando" data-guardar @click="guardar()">Guardar</el-button>
          <el-button v-if="envio" type="danger" plain :icon="Delete" data-borrar @click="borrar">Borrar</el-button>
          <span v-if="envio && !cambios" class="text-xs text-gray-500 self-center">Guardado. Falta el paso 3.</span>
          <span v-else-if="envio && cambios" class="text-xs text-amber-600 self-center">Hay cambios sin guardar.</span>
        </div>
      </section>

      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 mb-4">
        <h3 class="font-semibold text-brand-primary dark:text-white mb-2 flex items-center gap-2"><span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-brand-primary text-white text-xs">3</span> Enviar guía a almacén</h3>
        <p class="text-sm text-gray-500 mb-3">
          Sube el PDF de la guía: se enviará al correo de guías del almacén con el mensaje «Hola, se envía la guía del requerimiento… para tu registro de
          ingreso a almacén». El PDF <b>no se guarda</b> en el sistema.
        </p>
        <div class="flex flex-wrap items-center gap-3">
          <label class="el-button el-button--default cursor-pointer">
            <el-icon class="mr-1"><Upload /></el-icon>{{ pdf ? 'Cambiar PDF' : 'Subir PDF de la guía' }}
            <input type="file" class="hidden" accept=".pdf,application/pdf" data-guia-pdf @change="elegirPdf" />
          </label>
          <span v-if="pdf" class="text-sm" data-pdf-nombre>{{ pdf.name }}</span>
          <el-button type="success" :loading="enviando" :disabled="!correoEnvio || !almacen?.correo_guias" data-enviar @click="enviar">Enviar</el-button>
        </div>
        <div v-if="err('guia_pdf')" class="msg-error mt-1">{{ err('guia_pdf') }}</div>
        <div v-if="err('correo')" class="msg-error mt-1" data-error-correo>{{ err('correo') }}</div>
      </section>
    </template>

    <!-- Enviado o anulado: lo que registra el almacén -->
    <template v-else>
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 mb-4">
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
          <div><div class="text-xs text-gray-500">Almacén</div><b>{{ envio.almacen?.nombre }}</b> <span class="text-xs text-gray-500">{{ envio.almacen?.tipo_texto }}</span></div>
          <div><div class="text-xs text-gray-500">Guía</div><span class="font-mono" data-guia>{{ envio.guia }}</span> del {{ fechaCorta(envio.guia_fecha) }}</div>
          <div><div class="text-xs text-gray-500">Enviada al almacén</div>{{ fechaHora(envio.enviado_en).texto }} · {{ envio.logistico }}</div>
          <div><div class="text-xs text-gray-500">Correo</div>{{ envio.correo_destino }} <span class="text-xs text-gray-500">({{ envio.archivo }})</span></div>
        </div>
        <el-alert v-if="envio.estado === 'anulado'" type="error" show-icon :closable="false" class="!mt-3"
          :title="`Anulado el ${fechaHora(envio.anulado_en).texto}: ${envio.motivo_anulacion}`" />
      </section>

      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 mb-4">
        <el-table :data="envio.items" size="small" class="tabla-excel" data-tabla-recepcion>
          <el-table-column label="ÍTEM" prop="item" width="55" align="center" />
          <el-table-column label="DESCRIPCIÓN" min-width="200" prop="descripcion" />
          <el-table-column label="U.M." width="65" align="center" prop="unidad" />
          <el-table-column label="CANTIDAD ENVIADA" width="95" align="right">
            <template #default="{ row }">{{ cantidad(row.cantidad) }}</template>
          </el-table-column>
          <el-table-column label="CANTIDAD RECIBIDA" width="95" align="right">
            <template #default="{ row }">{{ row.total_recibido === null ? '' : cantidad(row.total_recibido) }}</template>
          </el-table-column>
          <el-table-column v-if="envio.moneda_id" :label="`PRECIO ACORDADO ${envio.moneda?.simbolo || ''}`" width="100" align="right">
            <template #default="{ row }">{{ row.precio === null ? '' : fmtPrecio(row.precio) }}</template>
          </el-table-column>
          <el-table-column label="FECHA DE INGRESO" width="100" align="center">
            <template #default="{ row }">{{ fechaCorta(row.fecha_ingreso) }}</template>
          </el-table-column>
          <el-table-column label="ESTADO DE MATERIAL" width="100" align="center">
            <template #default="{ row }">{{ row.estado_material_texto?.toUpperCase() }}</template>
          </el-table-column>
          <el-table-column label="UBICACIÓN" width="85" align="center" prop="ubicacion" />
          <el-table-column label="COMENTARIO DE ALMACÉN" width="150">
            <template #default="{ row }"><span v-if="row.comentario" class="bg-yellow-100 dark:bg-yellow-900/40 rounded px-1">{{ row.comentario }}</span></template>
          </el-table-column>
          <el-table-column label="ESTADO DE ALMACÉN" width="135">
            <template #default="{ row }">
              <el-tag size="small" :type="ITEM_TIPO[row.estado]" :data-estado-item="row.item">{{ row.estado_texto }}</el-tag>
              <div v-if="row.recibido_por" class="text-xs text-gray-500 leading-tight mt-0.5">{{ row.recibido_por }}</div>
              <el-button v-if="row.puede_cerrar" link type="primary" size="small" :data-cerrar-faltante="row.item" @click="abrirCierre(row)">Cerrar faltante</el-button>
              <div v-if="row.estado === 'cerrado'" class="text-xs text-gray-500 leading-tight mt-0.5" :data-cierre="row.item">Se aceptó {{ cantidad(row.cierre_cantidad) }}: {{ row.cierre_motivo }} ({{ row.cerrado_por }})</div>
            </template>
          </el-table-column>
        </el-table>
        <div v-if="envio.moneda_id" class="mt-2 text-right text-sm" data-total-enviado>Total acordado de lo enviado: <b>{{ envio.moneda?.simbolo }} {{ dinero(totalesEnviado.total) }}</b> <span class="text-xs text-gray-500">con IGV</span></div>
        <div v-if="envio.anulable" class="mt-3">
          <el-button type="danger" plain data-anular @click="anular">Anular envío</el-button>
          <span class="text-xs text-gray-500 ml-2">Solo mientras el almacén no reciba nada.</span>
        </div>
      </section>
    </template>

    <el-dialog :model-value="!!cierre" title="Cerrar faltante" width="min(480px, 95vw)" data-dialogo-cierre @close="cierre = null">
      <template v-if="cierre">
        <p class="text-sm mb-3">
          <b>{{ cierre.item.descripcion }}</b>: se enviaron {{ cantidad(cierre.item.cantidad) }} {{ cierre.item.unidad }} y el almacén recibió {{ cantidad(cierre.item.total_recibido) }}.
          Úsalo si el proveedor ya no mandará lo que falta. La orden saldrá solo por la cantidad que aceptes. No se puede deshacer.
        </p>
        <div class="text-xs text-gray-500 mb-1">Cantidad que se acepta y se paga (0 = nada)</div>
        <el-input-number v-model="cierre.cantidad" :min="0" :max="cierre.item.maximo_cierre" :controls="false" class="!w-40" data-cierre-cantidad />
        <div v-if="erroresCierre.cantidad" class="msg-error">{{ erroresCierre.cantidad[0] }}</div>
        <div class="text-xs text-gray-500 mb-1 mt-3">Motivo</div>
        <el-input v-model="cierre.motivo" type="textarea" :rows="2" maxlength="300" placeholder="Ej.: el proveedor ya no tiene stock" data-cierre-motivo />
        <div v-if="erroresCierre.motivo" class="msg-error">{{ erroresCierre.motivo[0] }}</div>
      </template>
      <template #footer>
        <el-button @click="cierre = null">Cancelar</el-button>
        <el-button type="primary" :loading="cerrando" :disabled="!cierre?.motivo.trim() || cierre?.cantidad === null || cierre?.cantidad === undefined" data-confirmar-cierre @click="cerrarFaltante">Cerrar faltante</el-button>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>

<style scoped>
.msg-error {
  font-size: 12px;
  line-height: 1.2;
  color: #ef4444;
  margin-top: 4px;
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px #ef4444 inset;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
</style>
