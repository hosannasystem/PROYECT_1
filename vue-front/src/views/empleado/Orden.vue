<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowLeft, Edit, Promotion, CircleClose, Check, Download, Message } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import VerOrden from '@/components/ordenes/VerOrden.vue'
import {
  opcionesOrdenes, prepararOrden, prepararOrdenRecibida, generarOrden, verOrden, guardarOrden, enviarOrdenAprobacion, anularOrden,
  pdfOrden, enviarOrdenProveedor, reenviarCorreoOrden, whatsappOrden,
} from '@/api/ordenes'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora, cantidad } from '@/utils/requerimiento'
import { calcularTotales, dinero, precio as fmtPrecio, cambioAcordado, VALORIZACION_DE } from '@/utils/orden'

/**
 * Una orden (Logística). Tres caminos:
 * - /empleado/ordenes/nueva/:envio → «Generar orden»: marca los productos
 *   atendidos, revisa precios (sugeridos de la lista de precios aprobada),
 *   moneda, condición de pago e IGV, y genera (el número y la fecha salen
 *   solos).
 * - /empleado/ordenes/nueva-recibida/:recibido → lo mismo, con lo que el
 *   almacén recibió conforme en una guía y el precio ya acordado.
 * - /empleado/ordenes/:id → ver la orden con el modelo; si está en borrador
 *   o rechazada, corregirla y enviarla a aprobación; anularla. Aprobada:
 *   «Enviar a proveedor» (la ve en su portal + correo con el PDF) y
 *   avisarle por WhatsApp. PDF de la orden en cualquier momento.
 */
const route = useRoute()
const router = useRouter()
const esNueva = computed(() => ['empleado-orden-nueva', 'empleado-orden-recibida'].includes(route.name))

const opciones = ref({ monedas: [], condiciones_pago: [] })
const recepcion = computed(() => (esNueva.value ? base.value : orden.value)?.recepcion || null) // la guía recibida, si sale de ella
const orden = ref(null) // detalle guardado (modo ver)
const base = ref(null) // datos del requerimiento/proveedor (modo nuevo)
const editando = ref(false)
const cargando = ref(true)
const guardando = ref(false)
const errores = ref({})

// Formulario
const form = ref({ moneda_id: null, condicion_pago_id: null, incluye_igv: true })
const filas = ref([]) // [{ asignacion_id, item, descripcion, unidad, cantidad, marcado, precio, origen: 'lista'|'mano', sugeridos }]
const original = ref('')

const sugerencia = (fila) => fila.sugeridos?.find((s) => s.moneda_id === form.value.moneda_id) || null
const mismaBase = (a) => a.moneda_id === form.value.moneda_id && a.incluye_igv === form.value.incluye_igv
const valorLista = (s) => (s ? (form.value.incluye_igv ? s.con_igv : s.sin_igv) : null)

function armarFilas(items, enOrden = []) {
  const porAsig = Object.fromEntries(enOrden.map((i) => [i.requerimiento_item_asignacion_id, i]))
  filas.value = items.map((i) => {
    const ya = porAsig[i.asignacion_id]
    return {
      asignacion_id: i.asignacion_id,
      item: i.item,
      descripcion: i.descripcion,
      unidad: i.unidad,
      cantidad: i.cantidad,
      sugeridos: i.sugeridos || [],
      acordado: i.acordado || null,
      marcado: enOrden.length ? !!ya : true,
      precio: ya ? ya.precio : null,
      origen: ya ? (ya.cotizacion_precio_envio_id ? 'lista' : 'mano') : 'lista',
    }
  })
  // Sin precio todavía: el acordado al mandar la guía o, si no, el de la lista.
  filas.value.forEach((f) => {
    if (f.precio === null && f.acordado && mismaBase(f.acordado)) {
      f.precio = f.acordado.precio
      const s = sugerencia(f)
      f.origen = s && s.cotizacion_precio_envio_id === f.acordado.cotizacion_precio_envio_id && valorLista(s) === f.precio ? 'lista' : 'mano'
    } else if (f.precio === null) {
      const v = valorLista(sugerencia(f))
      f.precio = v
      f.origen = v === null ? 'mano' : 'lista'
    }
  })
  original.value = JSON.stringify(datosAEnviar())
}

// Si cambia la moneda o el IGV, los precios que vienen de la lista se actualizan.
watch(() => [form.value.moneda_id, form.value.incluye_igv], () => {
  filas.value.forEach((f) => {
    if (f.origen === 'lista') {
      f.precio = valorLista(sugerencia(f))
      if (f.precio === null) f.origen = 'mano'
    }
  })
})

function escribirPrecio(f) {
  errores.value = {}
  const s = valorLista(sugerencia(f))
  f.origen = s !== null && Number(f.precio) === Number(s) ? 'lista' : 'mano'
}

function usarLista(f) {
  f.precio = valorLista(sugerencia(f))
  f.origen = 'lista'
}

function usarAcordado(f) {
  f.precio = f.acordado.precio
  escribirPrecio(f)
}

const deValorizacion = computed(() => !!orden.value?.valorizacion && !esNueva.value) // montos fijos: solo cambia la condición de pago
const marcadas = computed(() => filas.value.filter((f) => f.marcado))
const totales = computed(() => calcularTotales(marcadas.value.map((f) => [f.cantidad, f.precio]), form.value.incluye_igv))
const simbolo = computed(() => opciones.value.monedas.find((m) => m.id === form.value.moneda_id)?.simbolo || '')
const todasMarcadas = computed({
  get: () => filas.value.length > 0 && filas.value.every((f) => f.marcado),
  set: (v) => filas.value.forEach((f) => { f.marcado = v }),
})

function datosAEnviar() {
  if (deValorizacion.value) return { condicion_pago_id: form.value.condicion_pago_id }
  return {
    moneda_id: form.value.moneda_id,
    condicion_pago_id: form.value.condicion_pago_id,
    incluye_igv: form.value.incluye_igv,
    items: marcadas.value.map((f) => ({
      asignacion_id: f.asignacion_id,
      precio: f.precio,
      cotizacion_precio_envio_id: f.origen === 'lista' ? sugerencia(f)?.cotizacion_precio_envio_id || null : null,
    })),
  }
}
const hayCambios = computed(() => (esNueva.value || editando.value) && JSON.stringify(datosAEnviar()) !== original.value)

// Vista previa con el modelo mientras se arma la orden.
const vistaPrevia = computed(() => {
  const d = esNueva.value ? base.value : orden.value
  if (!d) return null
  const moneda = opciones.value.monedas.find((m) => m.id === form.value.moneda_id)
  const t = totales.value
  if (deValorizacion.value) return { ...orden.value, condicion_pago: opciones.value.condiciones_pago.find((c) => c.id === form.value.condicion_pago_id)?.nombre }
  return {
    ...(esNueva.value ? {} : orden.value),
    titulo: `ORDEN DE ${(d.tipo_orden?.nombre || '').toUpperCase()}`,
    numero: esNueva.value ? null : orden.value.numero,
    fecha: esNueva.value ? new Date().toLocaleDateString('en-CA', { timeZone: 'America/Lima' }) : orden.value.fecha,
    estado: esNueva.value ? null : orden.value.estado,
    empresa: esNueva.value ? base.value.empresa : orden.value.empresa,
    proveedor: d.proveedor,
    proyecto: d.requerimiento?.proyecto || d.proyecto,
    requerimiento: d.requerimiento,
    moneda,
    condicion_pago: opciones.value.condiciones_pago.find((c) => c.id === form.value.condicion_pago_id)?.nombre,
    incluye_igv: form.value.incluye_igv,
    items: marcadas.value.map((f, k) => ({ item: k + 1, descripcion: f.descripcion, unidad: f.unidad, cantidad: f.cantidad, precio: f.precio, total: t.lineas[k], acordado: f.acordado })),
    recepcion: d.recepcion,
    subtotal: t.subtotal,
    igv: t.igv,
    total: t.total,
    total_letras: '',
    terminos: esNueva.value ? base.value.terminos : orden.value.terminos,
    ambito: d.requerimiento?.ambito || d.ambito,
    modo_firmas: esNueva.value ? opciones.value.modo_aprobacion : orden.value.modo_firmas,
  }
})

async function cargar() {
  cargando.value = true
  errores.value = {}
  try {
    opciones.value = await opcionesOrdenes()
    if (esNueva.value) {
      base.value = (await (route.params.recibido ? prepararOrdenRecibida(route.params.recibido) : prepararOrden(route.params.envio))).data
      form.value = {
        moneda_id: base.value.moneda_sugerida || opciones.value.monedas[0]?.id || null,
        condicion_pago_id: opciones.value.condiciones_pago[0]?.id || null,
        incluye_igv: base.value.incluye_igv,
      }
      armarFilas(base.value.items)
    } else {
      orden.value = (await verOrden(route.params.id)).data
      editando.value = false
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}

function empezarEdicion() {
  const o = orden.value
  form.value = { moneda_id: o.moneda?.id, condicion_pago_id: o.condicion_pago_id, incluye_igv: o.incluye_igv }
  // Si la moneda o condición ya no están activas, igual se muestran.
  if (o.moneda && !opciones.value.monedas.some((m) => m.id === o.moneda.id)) opciones.value.monedas.push(o.moneda)
  if (!opciones.value.condiciones_pago.some((c) => c.id === o.condicion_pago_id)) opciones.value.condiciones_pago.push({ id: o.condicion_pago_id, nombre: o.condicion_pago })
  const enOrden = o.items.map((i) => ({
    asignacion_id: i.requerimiento_item_asignacion_id, item: i.item, descripcion: i.descripcion, unidad: i.unidad, cantidad: i.cantidad,
    sugeridos: i.sugeridos || [], acordado: i.acordado,
  }))
  const todos = [...enOrden, ...(o.disponibles || [])]
  armarFilas(todos, o.items)
  editando.value = true
}

function mostrarErrores(e) {
  const errs = e?.response?.data?.errors || {}
  errores.value = errs
  const primero = Object.values(errs)[0]?.[0]
  ElMessage.error(primero || e?.response?.data?.message || 'No se pudo guardar.')
}

async function generar() {
  if (!marcadas.value.length) return ElMessage.warning('Marca al menos un producto.')
  guardando.value = true
  errores.value = {}
  try {
    const r = await generarOrden({
      ...(recepcion.value ? { envio_almacen_id: recepcion.value.envio_almacen_id } : { requerimiento_envio_id: base.value.requerimiento_envio_id }),
      ...datosAEnviar(),
    })
    original.value = JSON.stringify(datosAEnviar())
    ElMessage.success(r.message)
    router.replace({ name: 'empleado-orden', params: { id: r.data.id } })
  } catch (e) {
    mostrarErrores(e)
  } finally {
    guardando.value = false
  }
}

async function guardarCambios() {
  if (!deValorizacion.value && !marcadas.value.length) return ElMessage.warning('Marca al menos un producto.')
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarOrden(orden.value.id, datosAEnviar())
    original.value = JSON.stringify(datosAEnviar())
    ElMessage.success(r.message)
    await cargar()
  } catch (e) {
    mostrarErrores(e)
  } finally {
    guardando.value = false
  }
}

async function enviarAprobacion() {
  try {
    await ElMessageBox.confirm(`¿Enviar la orden ${orden.value.numero} a aprobación? Mientras esté por aprobar no podrás cambiarla.`, 'Enviar a aprobación', {
      confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar', type: 'info',
    })
  } catch {
    return
  }
  guardando.value = true
  try {
    const r = await enviarOrdenAprobacion(orden.value.id)
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    orden.value = r.data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo enviar.')
  } finally {
    guardando.value = false
  }
}

async function anular() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Por qué anulas la orden ${orden.value.numero}? ${deValorizacion.value ? 'Se podrá generar otra con la misma valorización.' : 'Sus productos quedarán libres para otra orden.'}`, 'Anular orden', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', inputPlaceholder: 'Motivo',
      inputValidator: (v) => (v && v.trim() ? true : 'Escribe el motivo.'), confirmButtonClass: 'el-button--danger',
    }))
  } catch {
    return
  }
  guardando.value = true
  try {
    const r = await anularOrden(orden.value.id, motivo)
    ElMessage.success(r.message)
    orden.value = r.data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo anular.')
  } finally {
    guardando.value = false
  }
}

async function descargarPdf() {
  try {
    await abrirPdf(() => pdfOrden('logistica', orden.value.id), `orden-${orden.value.tipo_orden?.abreviatura || ''}-${orden.value.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo descargar el PDF.')
  }
}

// Enviar al proveedor: queda en su portal + correo con el PDF; luego WhatsApp (lo abre el navegador).
const enviada = ref(null) // { correo } del último envío, para la ventana «Orden enviada»
const abriendoWa = ref(false)
const reenviando = ref(false)

async function enviarProveedor() {
  const p = orden.value.proveedor
  try {
    await ElMessageBox.confirm(
      `¿Enviar la orden ${orden.value.numero} a ${p?.razon_social}? La verá en su portal de proveedor${orden.value.correo_configurado ? ` y le llegará un correo con el PDF a ${p?.correo}` : ''}.`,
      'Enviar a proveedor',
      { confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar', type: 'info' },
    )
  } catch {
    return
  }
  guardando.value = true
  try {
    const r = await enviarOrdenProveedor(orden.value.id)
    orden.value = r.data
    ElMessage.success(r.message)
    enviada.value = { correo: r.correo }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo enviar.')
  } finally {
    guardando.value = false
  }
}

async function reenviarCorreo() {
  reenviando.value = true
  try {
    const r = await reenviarCorreoOrden(orden.value.id)
    orden.value = r.data
    ElMessage.success(r.message)
  } catch (e) {
    const errs = e?.response?.data?.errors
    ElMessage.error(errs ? Object.values(errs)[0][0] : e?.response?.data?.message || 'No se pudo enviar el correo.')
    if (errs) cargar()
  } finally {
    reenviando.value = false
  }
}

async function avisarWhatsapp() {
  // Se abre la pestaña antes de esperar al servidor (si no, el navegador la bloquea).
  const ventana = window.open('', '_blank')
  abriendoWa.value = true
  try {
    const r = await whatsappOrden(orden.value.id)
    if (ventana) ventana.location.href = r.url
    else window.location.href = r.url
    orden.value = r.data
  } catch (e) {
    ventana?.close()
    const errs = e?.response?.data?.errors
    ElMessage.error(errs ? Object.values(errs)[0][0] : e?.response?.data?.message || 'No se pudo abrir WhatsApp.')
  } finally {
    abriendoWa.value = false
  }
}

function cancelarEdicion() {
  editando.value = false
  errores.value = {}
}

const errorFila = (k) => {
  // Los errores llegan por posición entre los marcados.
  const pos = marcadas.value.indexOf(filas.value[k])
  if (pos < 0) return null
  return errores.value[`items.${pos}.precio`]?.[0] || errores.value[`items.${pos}.asignacion_id`]?.[0] || errores.value[`items.${pos}.cotizacion_precio_envio_id`]?.[0] || null
}

onBeforeRouteLeave(async () => {
  if (!hayCambios.value) return true
  try {
    await ElMessageBox.confirm('Hay cambios sin guardar. ¿Salir sin guardar?', 'Cambios sin guardar', {
      confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Quedarme', type: 'warning',
    })
    return true
  } catch {
    return false
  }
})

watch(() => route.fullPath, cargar)
onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <el-button :icon="ArrowLeft" circle @click="router.push({ name: 'empleado-ordenes', query: { tab: esNueva ? 'por_generar' : undefined } })" />
        <div>
          <h2 class="text-lg font-semibold text-brand-primary dark:text-white">
            <template v-if="esNueva">Generar orden</template>
            <template v-else-if="orden">Orden {{ orden.tipo_orden?.abreviatura }} {{ orden.numero }}</template>
          </h2>
          <p v-if="esNueva && base" class="text-sm text-gray-500 dark:text-gray-400">
            Requerimiento {{ base.requerimiento.numero }} · {{ base.proveedor?.razon_social }} · Orden de {{ base.tipo_orden?.nombre?.toLowerCase() }}
          </p>
        </div>
      </div>

      <!-- Acciones de una orden guardada -->
      <div v-if="orden && !esNueva && !editando" class="flex flex-wrap gap-2">
        <el-button :icon="Download" data-pdf-orden @click="descargarPdf">PDF</el-button>
        <el-button v-if="orden.estado === 'aprobada'" type="primary" :icon="Promotion" :loading="guardando" data-enviar-proveedor @click="enviarProveedor">Enviar a proveedor</el-button>
        <template v-if="orden.editable">
          <el-button type="success" :icon="Edit" data-editar-orden @click="empezarEdicion">Corregir</el-button>
          <el-button type="warning" :icon="Promotion" :loading="guardando" data-enviar-aprobacion @click="enviarAprobacion">Enviar a aprobación</el-button>
        </template>
        <el-button v-if="orden.estado !== 'anulada'" type="danger" plain :icon="CircleClose" data-anular @click="anular">Anular</el-button>
      </div>
    </div>

    <div v-loading="cargando" class="min-h-40">
      <!-- Avisos -->
      <template v-if="orden && !esNueva">
        <el-alert v-if="orden.pasa_corporativo?.length" type="warning" :closable="false" show-icon class="mb-3" data-aviso-pasa
          :title="`Pasa lo presupuestado en ${orden.pasa_corporativo.join(', ')}. La orden la decide el gerente.`" />
        <el-alert v-if="orden.estado === 'rechazada'" type="error" :closable="false" show-icon class="mb-3" data-aviso-rechazo
          :title="`Rechazada: ${orden.motivo_rechazo}`"
          description="Corrígela y envíala otra vez a aprobación." />
        <el-alert v-else-if="orden.estado === 'por_aprobar'" type="warning" :closable="false" show-icon class="mb-3"
          :title="`Esperando la aprobación del ${orden.pendiente_de === 'gerente' ? 'gerente' : orden.ambito === 'proyecto' ? 'administrador de obra' : 'administrador corporativo'}.`"
          :description="orden.por_decidir?.length ? `Antes, el administrador corporativo debe decidir de dónde sale lo que no está en el presupuesto: ${orden.por_decidir.join(', ')}.` : ''" />
        <el-alert v-else-if="orden.estado === 'aprobada'" type="success" :closable="false" show-icon class="mb-3" data-aviso-aprobada
          title="Aprobada. Ya puedes enviarla al proveedor con «Enviar a proveedor»." />
        <!-- Enviada: cómo le llegó al proveedor -->
        <section v-else-if="orden.estado === 'enviada'" class="mb-3 rounded-lg border border-blue-200 dark:border-blue-900 bg-blue-50 dark:bg-blue-950/40 p-3 text-sm" data-panel-envio>
          <div class="font-semibold text-brand-primary dark:text-blue-300 mb-1">Enviada al proveedor el {{ fechaHora(orden.enviada_proveedor_en).texto }}</div>
          <ul class="space-y-1">
            <li data-estado-portal>
              <span class="font-medium">Portal del proveedor:</span>
              <span v-if="orden.vista_proveedor_en" class="text-green-700 dark:text-green-400"> la vio el {{ fechaHora(orden.vista_proveedor_en).texto }}</span>
              <span v-else class="text-gray-500"> aún no la abre</span>
            </li>
            <li class="flex flex-wrap items-center gap-2" data-estado-correo>
              <span class="font-medium">Correo:</span>
              <span v-if="!orden.correo_configurado" class="text-gray-500">no sale porque el gerente aún no configuró el «Correo de envío»</span>
              <span v-else-if="orden.correo_error" class="text-red-600">no se pudo enviar: {{ orden.correo_error }}</span>
              <span v-else-if="orden.correo_enviado_en" class="text-green-700 dark:text-green-400">enviado con el PDF el {{ fechaHora(orden.correo_enviado_en).texto }} a {{ orden.proveedor?.correo }}</span>
              <span v-else class="text-gray-500">sin enviar</span>
              <el-button v-if="orden.correo_configurado" size="small" :icon="Message" :loading="reenviando" data-reenviar-correo @click="reenviarCorreo">
                {{ orden.correo_enviado_en || orden.correo_error ? 'Reenviar correo' : 'Enviar correo' }}
              </el-button>
            </li>
            <li class="flex flex-wrap items-center gap-2" data-estado-whatsapp>
              <span class="font-medium">WhatsApp:</span>
              <span v-if="!orden.whatsapp_valido" class="text-red-600">el celular del proveedor no es válido ({{ orden.proveedor?.celular }})</span>
              <span v-else-if="orden.whatsapp_en" class="text-gray-500">abierto el {{ fechaHora(orden.whatsapp_en).texto }}</span>
              <span v-else class="text-gray-500">aún no le avisas</span>
              <el-button v-if="orden.whatsapp_valido" size="small" class="btn-wa" :loading="abriendoWa" data-whatsapp @click="avisarWhatsapp">
                {{ orden.whatsapp_en ? 'Abrir otra vez' : 'WhatsApp' }}
              </el-button>
            </li>
          </ul>
        </section>
      </template>

      <!-- Formulario: nueva o corrigiendo -->
      <section v-if="(esNueva && base) || editando" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4 mb-4" data-form-orden>
        <div v-if="recepcion" class="mb-4 text-sm" data-recepcion>
          Material recibido conforme con la guía <b class="font-mono">{{ recepcion.guia }}</b> en {{ recepcion.almacen }}.
          <el-alert v-if="recepcion.por_regularizar.length" type="warning" :closable="false" show-icon class="mt-2" data-por-regularizar
            :title="`No entra todavía: ${recepcion.por_regularizar.map((p) => `${p.descripcion} (${p.estado_texto.toLowerCase()})`).join(', ')}.`"
            description="Cuando el almacén lo reciba conforme, saldrá otra vez en «Por generar». Si el proveedor ya no lo mandará, usa «Cerrar faltante» en el envío a almacén." />
        </div>
        <div class="grid gap-4 md:grid-cols-3 mb-4">
          <el-form-item v-if="!deValorizacion" label="Moneda" class="!mb-0" :error="errores.moneda_id?.[0]">
            <el-select v-model="form.moneda_id" class="w-full" data-moneda>
              <el-option v-for="m in opciones.monedas" :key="m.id" :value="m.id" :label="`${m.codigo} — ${m.nombre}`" />
            </el-select>
          </el-form-item>
          <el-form-item label="Condición de pago" class="!mb-0" :error="errores.condicion_pago_id?.[0]">
            <el-select v-model="form.condicion_pago_id" class="w-full" data-condicion>
              <el-option v-for="c in opciones.condiciones_pago" :key="c.id" :value="c.id" :label="c.nombre" />
            </el-select>
          </el-form-item>
          <el-form-item v-if="!deValorizacion" label="Precios" class="!mb-0">
            <el-switch v-model="form.incluye_igv" active-text="Incluyen IGV" inactive-text="Más IGV" data-igv />
          </el-form-item>
        </div>

        <el-alert v-if="deValorizacion" type="info" :closable="false" :title="`${VALORIZACION_DE[orden.valorizacion.de][1]} son los de la valorización que aprobó el proveedor: no se cambian aquí.`" show-icon data-montos-fijos />
        <el-alert v-else-if="!filas.length" type="info" :closable="false" :title="recepcion ? 'Esta guía ya no tiene productos conformes sin orden.' : 'Este proveedor ya no tiene productos atendidos libres para una orden.'" />
        <table v-else class="w-full text-sm" data-productos-form>
          <thead class="bg-[#002060] text-white text-xs">
            <tr>
              <th class="p-2 w-10"><el-checkbox v-model="todasMarcadas" data-marcar-todos /></th>
              <th class="p-2 w-12 text-center">ÍTEM</th>
              <th class="p-2 text-left">DESCRIPCIÓN</th>
              <th class="p-2 w-24 text-center">U.M</th>
              <th class="p-2 w-20 text-right">CANTIDAD</th>
              <th class="p-2 w-56 text-left">PRECIO</th>
              <th class="p-2 w-28 text-right">TOTAL</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(f, k) in filas" :key="f.asignacion_id" class="border-b border-gray-100 dark:border-gray-700 align-top" :class="{ 'opacity-50': !f.marcado }" :data-fila="f.item">
              <td class="p-2 text-center"><el-checkbox v-model="f.marcado" /></td>
              <td class="p-2 text-center">{{ f.item }}</td>
              <td class="p-2">{{ f.descripcion }}</td>
              <td class="p-2 text-center">{{ f.unidad }}</td>
              <td class="p-2 text-right">{{ cantidad(f.cantidad) }}</td>
              <td class="p-2">
                <el-input-number
                  v-model="f.precio"
                  :min="0"
                  :precision="4"
                  :step="0.1"
                  :controls="false"
                  :disabled="!f.marcado"
                  placeholder="0.00"
                  class="!w-32"
                  data-precio
                  @input="escribirPrecio(f)"
                  @change="escribirPrecio(f)"
                />
                <div class="text-xs mt-0.5">
                  <span v-if="sugerencia(f) && f.origen === 'lista'" class="text-green-600" data-de-lista>De la lista {{ sugerencia(f).lista }}</span>
                  <el-link v-else-if="sugerencia(f)" type="primary" class="!text-xs" data-usar-lista @click="usarLista(f)">
                    Usar precio de lista: {{ fmtPrecio(valorLista(sugerencia(f))) }}
                  </el-link>
                  <span v-else class="text-gray-400">Sin precio de lista en esta moneda</span>
                </div>
                <div v-if="cambioAcordado(f, form.moneda_id, form.incluye_igv)" class="text-xs text-amber-600" data-cambio-acordado>
                  Acordado: {{ fmtPrecio(f.acordado.precio) }}
                  <el-link type="primary" class="!text-xs" @click="usarAcordado(f)">Usar</el-link>
                </div>
                <div v-if="errorFila(k)" class="text-xs text-red-500 mt-0.5">{{ errorFila(k) }}</div>
              </td>
              <td class="p-2 text-right">{{ f.marcado ? dinero(Number(f.cantidad) * Number(f.precio || 0)) : '' }}</td>
            </tr>
          </tbody>
        </table>

        <div v-if="filas.length && !deValorizacion" class="flex flex-wrap justify-end gap-6 mt-3 text-sm" data-totales-form>
          <span>Subtotal: <b>{{ simbolo }} {{ dinero(totales.subtotal) }}</b></span>
          <span>IGV (18%): <b>{{ simbolo }} {{ dinero(totales.igv) }}</b></span>
          <span>Total a facturar: <b>{{ simbolo }} {{ dinero(totales.total) }}</b></span>
        </div>
        <div v-if="errores.items" class="text-sm text-red-500 mt-2">{{ errores.items[0] }}</div>

        <div class="mt-4 flex flex-wrap gap-2">
          <el-button v-if="esNueva" type="primary" :icon="Check" :loading="guardando" :disabled="!marcadas.length" data-generar-orden @click="generar">
            Generar orden
          </el-button>
          <template v-else>
            <el-button type="primary" :icon="Check" :loading="guardando" :disabled="!deValorizacion && !marcadas.length" data-guardar-orden @click="guardarCambios">Guardar cambios</el-button>
            <el-button @click="cancelarEdicion">Cancelar</el-button>
          </template>
          <span class="text-xs text-gray-500 self-center">
            {{ esNueva ? 'Al generar, el número y la fecha salen solos. Luego podrás revisarla y enviarla a aprobación.' : 'El número de la orden no cambia.' }}
          </span>
        </div>
      </section>

      <!-- La orden con el modelo -->
      <section v-if="(esNueva || editando) ? vistaPrevia && (deValorizacion || filas.length) : orden" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5">
        <div v-if="esNueva || editando" class="text-xs uppercase tracking-wide text-gray-400 mb-2">Vista previa</div>
        <VerOrden :orden="(esNueva || editando) ? vistaPrevia : orden" />
      </section>

      <!-- Historial de aprobación -->
      <section v-if="orden && !esNueva && orden.historial?.length" class="mt-4 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4" data-historial>
        <h3 class="font-semibold mb-2">Historial de aprobación</h3>
        <ul class="text-sm space-y-1">
          <li v-for="(h, k) in orden.historial" :key="k">
            <span class="text-gray-500">{{ fechaHora(h.decidido_en).texto }} · vez {{ h.ronda }}:</span>
            <b :class="h.decision === 'aprobado' ? 'text-green-600' : 'text-red-600'"> {{ h.decision === 'aprobado' ? 'APROBADO' : 'RECHAZADO' }}</b>
            por {{ h.nombre }} ({{ h.cargo }})
            <span v-if="h.motivo">— {{ h.motivo }}</span>
          </li>
        </ul>
      </section>
    </div>

    <!-- Después de «Enviar a proveedor» -->
    <el-dialog :model-value="!!enviada" width="520px" title="Orden enviada" data-dialogo-enviada @close="enviada = null">
      <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">
        La orden {{ orden?.numero }} ya está en el portal de {{ orden?.proveedor?.razon_social }}.
      </p>
      <el-alert v-if="enviada?.correo?.enviado" type="success" :closable="false" show-icon class="mb-3" :title="`Le llegó el correo con el PDF a ${orden?.proveedor?.correo}.`" />
      <el-alert v-else-if="enviada?.correo?.configurado" type="error" :closable="false" show-icon class="mb-3"
        :title="`El correo no salió: ${enviada.correo.error}`" description="Puedes reintentar con «Reenviar correo»." />
      <el-alert v-else type="warning" :closable="false" show-icon class="mb-3"
        title="No salió correo: el gerente aún no configuró el «Correo de envío». Avísale por WhatsApp." />
      <p class="text-sm text-gray-600 dark:text-gray-300">Avísale por WhatsApp: se abre con el mensaje ya escrito y solo presionas «Enviar».</p>
      <template #footer>
        <el-button @click="enviada = null">Cerrar</el-button>
        <el-button v-if="orden?.whatsapp_valido" class="btn-wa" :loading="abriendoWa" data-whatsapp-dialogo @click="avisarWhatsapp">WhatsApp</el-button>
        <span v-else class="text-xs text-red-500">Celular no válido: {{ orden?.proveedor?.celular }}</span>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>

<style scoped>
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
