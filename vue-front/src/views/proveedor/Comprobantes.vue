<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Plus, Edit, Delete, Promotion, CircleClose, Upload } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import {
  opcionesComprobantes, ordenesPorFacturar, listarMisComprobantes, registrarComprobante, corregirComprobante,
  borrarComprobante, enviarComprobante, anularComprobante,
} from '@/api/comprobantes'
import { pdfOrden } from '@/api/ordenes'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * «5. Mis comprobantes» del proveedor (hoja «5.1 Registrar comprobante»):
 * Todo en una sola pantalla, sin pestañas:
 * - «Órdenes por facturar»: sus órdenes enviadas con lo facturado y lo que
 *   falta; «Registrar comprobante».
 * - «Comprobantes registrados»: comprobante (tipo, serie, número, fecha), detracción
 *   (tasa, detracción, corriente, código de cuenta), guía e informe (solo personas); EDITAR mientras
 *   está en borrador y ENVIAR con el PDF y el XML (van por correo a los
 *   correos de recepción de la empresa; no se guardan en el sistema).
 *   Enviado: ya no se edita; si está mal o la empresa lo rechaza, se anula
 *   con motivo y se registra otro.
 */
const authStore = useAuthStore()
const empresa = computed(() => authStore.proveedor?.empresa?.razon_social || 'la empresa')

const opciones = ref({ tipos_comprobante: [], con_informe: false, puede_enviar: true, motivo_no_envia: null, max_mb: 2 })
const ordenes = ref([])
const comprobantes = ref([])
const conteo = ref({})
const rechazados = ref([])
const total = ref(0)
const pagina = ref(1)
const porPagina = 20
const buscar = ref('')
const cargando = ref(true)

const ESTADO_TIPO = { borrador: 'info', enviado: 'success', anulado: 'danger' }
const ESTADO_TEXTO = { borrador: 'Borrador', enviado: 'Enviado', anulado: 'Anulado' }
const totalComprobantes = computed(() => Object.values(conteo.value).reduce((a, b) => a + Number(b), 0))
// Las órdenes se filtran aquí: «editar» necesita la lista completa para saber lo que falta facturar.
const ordenesVistas = computed(() => {
  const texto = buscar.value.trim()
  if (!texto) return ordenes.value
  const m = texto.match(/^0*(\d{1,5})(?:-(\d{4}))?$/)
  if (!m) return []
  return ordenes.value.filter((o) => {
    const [correlativo, anio] = o.numero.split('-')
    return Number(correlativo) === Number(m[1]) && (!m[2] || anio === m[2])
  })
})

async function cargar() {
  cargando.value = true
  try {
    const texto = buscar.value.trim() || undefined
    const [o, l] = await Promise.all([
      ordenesPorFacturar(),
      listarMisComprobantes({ page: pagina.value, por_pagina: porPagina, buscar: texto }),
    ])
    ordenes.value = o.data
    comprobantes.value = l.data
    total.value = l.total
    conteo.value = l.conteo || {}
    rechazados.value = l.rechazados || []
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargar()
}, 400)

async function descargarOrden(id, numero, abrev) {
  try {
    await abrirPdf(() => pdfOrden('proveedor', id), `orden-${abrev || ''}-${numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo descargar la orden.')
  }
}

// ---------- Registrar / corregir ----------
const formVisible = ref(false)
const editandoId = ref(null)
const ordenForm = ref(null) // { id, numero, total, pendiente, moneda }
const form = ref({})
const conDetraccion = ref(false)
const conGuia = ref(false)
const conInforme = ref(false)
const errores = ref({})
const guardando = ref(false)
const hoy = () => new Date().toLocaleDateString('en-CA', { timeZone: 'America/Lima' })

function nuevoForm(orden) {
  return {
    tipo_comprobante_id: opciones.value.tipos_comprobante.find((t) => t.nombre === 'FACTURA')?.id ?? opciones.value.tipos_comprobante[0]?.id ?? null,
    serie: '', numero: '', fecha_emision: hoy(), monto: orden.pendiente,
    detraccion_tasa: null, detraccion: null, detraccion_cuenta: '',
    // Si la orden se hizo con lo recibido, la guía ya se conoce (se usa solo si marca «Lleva guía»).
    guia_serie: orden.guia_recibida?.serie || '', guia_numero: orden.guia_recibida?.numero || '', guia_fecha: orden.guia_recibida?.fecha || null,
    informe_numero: '', informe_fecha: hoy(),
  }
}

function registrar(orden) {
  editandoId.value = null
  ordenForm.value = { id: orden.id, numero: orden.numero, total: orden.total, pendiente: orden.pendiente, moneda: orden.moneda, abrev: orden.tipo_orden_abreviatura }
  form.value = nuevoForm(orden)
  conDetraccion.value = false
  conGuia.value = false
  conInforme.value = false
  errores.value = {}
  formVisible.value = true
}

function editar(c) {
  editandoId.value = c.id
  const orden = ordenes.value.find((o) => o.id === c.orden_id)
  ordenForm.value = {
    id: c.orden_id, numero: c.orden_numero, total: c.orden_total, moneda: c.moneda, abrev: c.tipo_orden_abreviatura,
    // Lo que falta facturar sin contar este mismo comprobante.
    pendiente: orden ? Math.round((orden.pendiente + c.monto) * 100) / 100 : c.monto,
  }
  form.value = {
    tipo_comprobante_id: c.tipo_comprobante_id, serie: c.serie, numero: c.numero, fecha_emision: c.fecha_emision, monto: c.monto,
    detraccion_tasa: c.detraccion_tasa, detraccion: c.detraccion, detraccion_cuenta: c.detraccion_cuenta || '',
    guia_serie: c.guia_serie || '', guia_numero: c.guia_numero || '', guia_fecha: c.guia_fecha,
    informe_numero: c.informe_numero || '', informe_fecha: c.informe_fecha || hoy(),
  }
  conDetraccion.value = c.detraccion !== null
  conGuia.value = !!c.guia_serie
  conInforme.value = !!c.informe_numero
  errores.value = {}
  formVisible.value = true
}

// El proveedor escribe solo la tasa: la detracción sale sola (la puede
// redondear como en su factura) y el corriente es siempre lo que queda.
// Al abrir un comprobante ya guardado (otro `form`) no se recalcula.
const centimos = (n) => Math.round(n * 100 + 1e-6) / 100
watch(() => [form.value, form.value.monto, form.value.detraccion_tasa], ([f, monto, tasa], [antes]) => {
  if (f !== antes) return
  if (tasa) f.detraccion = monto ? centimos((monto * tasa) / 100) : null
  else if (tasa === null) f.detraccion = null
})
const corriente = computed(() => (form.value.detraccion && form.value.monto ? centimos(form.value.monto - form.value.detraccion) : null))

async function guardar() {
  // Si no, se guardaría sin detracción y sin avisar.
  if (conDetraccion.value && !form.value.detraccion) {
    errores.value = { detraccion_tasa: ['Escribe la tasa de la detracción.'] }
    ElMessage.error('Revisa los datos marcados.')
    return
  }
  const d = { ...form.value, corriente: corriente.value, orden_id: ordenForm.value.id }
  if (!conDetraccion.value) Object.assign(d, { detraccion_tasa: null, detraccion: null, corriente: null, detraccion_cuenta: null })
  if (!conGuia.value) Object.assign(d, { guia_serie: null, guia_numero: null, guia_fecha: null })
  if (!conInforme.value) Object.assign(d, { informe_numero: null, informe_fecha: null })
  guardando.value = true
  errores.value = {}
  try {
    const r = editandoId.value ? await corregirComprobante(editandoId.value, d) : await registrarComprobante(d)
    ElMessage.success(r.message)
    formVisible.value = false
    // El nuevo sale primero en la lista: se quita la búsqueda para que se vea.
    if (!editandoId.value) {
      buscar.value = ''
      pagina.value = 1
    }
    await cargar()
  } catch (e) {
    if (e?.response?.status === 422) {
      errores.value = e.response.data.errors || {}
      ElMessage.error('Revisa los datos marcados.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
    }
  } finally {
    guardando.value = false
  }
}

async function borrar(c) {
  try {
    await ElMessageBox.confirm(`¿Borrar el comprobante ${c.serie_numero}? Aún no se envió a nadie.`, 'Borrar', {
      confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar', type: 'warning', confirmButtonClass: 'el-button--danger',
    })
  } catch {
    return
  }
  try {
    ElMessage.success((await borrarComprobante(c.id)).message)
    await cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo borrar.')
  }
}

// ---------- Enviar ----------
const envioVisible = ref(false)
const enviando = ref(null) // comprobante a enviar
const archivos = ref({ factura_pdf: null, factura_xml: null, guia_pdf: null, guia_xml: null, informe_pdf: null })
const erroresEnvio = ref({})
const subiendo = ref(false)

function abrirEnvio(c) {
  enviando.value = c
  archivos.value = { factura_pdf: null, factura_xml: null, guia_pdf: null, guia_xml: null, informe_pdf: null }
  erroresEnvio.value = {}
  envioVisible.value = true
}

function elegir(campo, ev) {
  const f = ev.target.files?.[0] || null
  if (f && f.size > opciones.value.max_mb * 1024 * 1024) {
    ElMessage.error(`Cada archivo puede pesar hasta ${opciones.value.max_mb} MB.`)
    ev.target.value = ''
    archivos.value[campo] = null
    return
  }
  archivos.value[campo] = f
  delete erroresEnvio.value[campo]
}

async function enviar() {
  const c = enviando.value
  const faltan = []
  if (!archivos.value.factura_pdf) faltan.push('el PDF del comprobante')
  if (!archivos.value.factura_xml) faltan.push('el XML del comprobante')
  if (c.guia_serie && !archivos.value.guia_pdf) faltan.push('el PDF de la guía')
  if (c.informe_numero && !archivos.value.informe_pdf) faltan.push('el PDF del informe')
  if (faltan.length) {
    ElMessage.error(`Falta adjuntar ${faltan.join(', ')}.`)
    return
  }
  const { guia_pdf, guia_xml, informe_pdf, ...lista } = archivos.value
  if (c.guia_serie) Object.assign(lista, { guia_pdf, guia_xml })
  if (c.informe_numero) lista.informe_pdf = informe_pdf
  subiendo.value = true
  erroresEnvio.value = {}
  try {
    const r = await enviarComprobante(c.id, lista)
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    envioVisible.value = false
    await cargar()
  } catch (e) {
    const errs = e?.response?.data?.errors
    if (errs) {
      erroresEnvio.value = errs
      ElMessage.error(Object.values(errs)[0][0])
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo enviar.')
    }
  } finally {
    subiendo.value = false
  }
}

async function anular(c) {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Por qué anulas el comprobante ${c.serie_numero}? Se avisará por correo a ${empresa.value} y podrás registrar otro.`, 'Anular comprobante', {
      confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputType: 'textarea', inputPlaceholder: 'Motivo',
      inputValidator: (v) => (v && v.trim() ? true : 'Escribe el motivo.'), confirmButtonClass: 'el-button--danger',
    }))
  } catch {
    return
  }
  try {
    const r = await anularComprobante(c.id, motivo)
    ElMessage.success(r.message)
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    await cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo anular.')
  }
}

const err = (k) => errores.value[k]?.[0]
// Al corregir un dato, se quita su aviso rojo.
watch(form, (n, v) => {
  if (n !== v) return
  for (const k of Object.keys(errores.value)) if (k in n && String(n[k] ?? '') !== ultimo[k]) delete errores.value[k]
}, { deep: true })
let ultimo = {}
watch(errores, () => { ultimo = Object.fromEntries(Object.entries(form.value).map(([k, x]) => [k, String(x ?? '')])) })
const tasaTexto = (t) => (t === null || t === undefined ? '' : `${Number(t)} %`)

onMounted(async () => {
  try {
    opciones.value = await opcionesComprobantes()
  } catch {
    /* se avisa al cargar */
  }
  await cargar()
})
</script>

<template>
  <ProveedorLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Mis comprobantes</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Registra el comprobante de cada orden que te envió {{ empresa }} y envíalo con su PDF y XML. Llega por correo a la
        empresa; los archivos no se guardan en el sistema.
      </p>
    </div>
    <el-alert v-if="!opciones.puede_enviar" type="warning" :closable="false" show-icon class="mb-3" data-no-envia
      :title="`Puedes registrar tus comprobantes, pero aún no enviarlos: ${opciones.motivo_no_envia}`" />

    <el-alert v-if="rechazados.length" type="error" :closable="false" show-icon class="!mb-3" data-aviso-rechazados
      :title="`${empresa} rechazó: ${rechazados.join(', ')}`"
      description="En «Comprobantes registrados» ves el motivo. Presiona «Anular» y registra otro con los datos corregidos." />

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-input v-model="buscar" :prefix-icon="Search" clearable class="!w-80" data-buscar
        placeholder="N.º de orden o comprobante (E001-56)"
        @input="buscarLuego" @clear="buscarLuego" />
    </div>

    <h3 class="mb-2 text-sm font-semibold text-gray-700 dark:text-gray-200">Órdenes por facturar ({{ ordenes.filter((o) => o.pendiente > 0).length }})</h3>
    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="ordenesVistas" class="tabla-excel" size="small" empty-text=" " data-tabla-ordenes>
        <el-table-column label="ÍTEM" type="index" width="55" align="center" />
        <el-table-column label="N.º DE REQUERIMIENTO" width="140">
          <template #default="{ row }"><span class="font-mono">{{ row.requerimiento_numero }}</span></template>
        </el-table-column>
        <el-table-column label="TIPO DE ORDEN" width="110" prop="tipo_orden" />
        <el-table-column label="N.º DE ORDEN" width="150">
          <template #default="{ row }">
            <el-link type="primary" class="font-mono !whitespace-nowrap" title="Descargar la orden en PDF" :data-pdf-orden="row.numero"
              @click="descargarOrden(row.id, row.numero, row.tipo_orden_abreviatura)">{{ row.tipo_orden_abreviatura }} {{ row.numero }}</el-link>
            <div class="text-xs text-gray-500">{{ fechaCorta(row.fecha) }}</div>
            <div v-if="row.guia_recibida" class="text-xs text-green-600" data-guia-recibida>Recibida, guía {{ row.guia_recibida.guia }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PROYECTO" min-width="140">
          <template #default="{ row }">{{ row.proyecto || 'CORPORATIVO' }}</template>
        </el-table-column>
        <el-table-column label="MONTO" width="110" align="right">
          <template #default="{ row }">{{ row.moneda }} {{ dinero(row.total) }}</template>
        </el-table-column>
        <el-table-column label="FACTURADO" width="110" align="right">
          <template #default="{ row }">{{ row.moneda }} {{ dinero(row.facturado) }}</template>
        </el-table-column>
        <el-table-column label="FALTA FACTURAR" width="110" align="right">
          <template #default="{ row }"><span :class="row.pendiente > 0 ? 'font-semibold text-amber-600' : 'text-green-600'">{{ row.moneda }} {{ dinero(row.pendiente) }}</span></template>
        </el-table-column>
        <el-table-column label="REGISTRAR COMPROBANTE" width="140" align="center">
          <template #default="{ row }">
            <el-button v-if="row.pendiente > 0" size="small" type="primary" :icon="Plus" :data-registrar="row.numero" @click="registrar(row)">Registrar</el-button>
            <span v-else class="text-xs font-semibold text-green-600">Facturada</span>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="!cargando && !ordenesVistas.length" class="p-8 text-center text-sm text-gray-500" data-vacio-ordenes>
        <template v-if="buscar">Ninguna orden con esa búsqueda.</template>
        <template v-else>Aún no tienes órdenes enviadas. Cuando {{ empresa }} te envíe una, aparecerá aquí.</template>
      </div>
    </section>

    <h3 class="mt-6 mb-2 text-sm font-semibold text-gray-700 dark:text-gray-200">Comprobantes registrados ({{ totalComprobantes }})</h3>
    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="comprobantes" class="tabla-excel" size="small" empty-text=" " data-tabla-comprobantes>
        <el-table-column label="N.º" width="95">
          <template #default="{ row }"><span class="font-mono">{{ row.numero_registro }}</span></template>
        </el-table-column>
        <el-table-column label="N.º DE REQ." width="120">
          <template #default="{ row }"><span class="font-mono text-xs">{{ row.requerimiento_numero }}</span></template>
        </el-table-column>
        <el-table-column label="N.º DE ORDEN" width="125">
          <template #default="{ row }">
            <el-link type="primary" class="font-mono !whitespace-nowrap" @click="descargarOrden(row.orden_id, row.orden_numero, row.tipo_orden_abreviatura)">{{ row.tipo_orden_abreviatura }} {{ row.orden_numero }}</el-link>
          </template>
        </el-table-column>
        <el-table-column label="COMPROBANTE" min-width="150">
          <template #default="{ row }">
            <div class="font-medium">{{ row.tipo_comprobante }} {{ row.serie_numero }}</div>
            <div class="text-xs text-gray-500">{{ fechaCorta(row.fecha_emision) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="MONTO" width="100" align="right">
          <template #default="{ row }">{{ row.moneda }} {{ dinero(row.monto) }}</template>
        </el-table-column>
        <el-table-column label="DETRACCIÓN" width="145">
          <template #default="{ row }">
            <div v-if="row.detraccion !== null" class="text-xs leading-tight">
              <div>{{ tasaTexto(row.detraccion_tasa) }} Detr. {{ dinero(row.detraccion) }}</div>
              <div>Corriente {{ dinero(row.corriente) }}</div>
              <div class="text-gray-500">Cta. {{ row.detraccion_cuenta }}</div>
            </div>
            <span v-else class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="GUÍA / INFORME" width="125">
          <template #default="{ row }">
            <div v-if="row.guia_serie" class="text-xs leading-tight">
              <div>{{ row.guia_serie }}-{{ row.guia_numero }}</div>
              <div class="text-gray-500">{{ fechaCorta(row.guia_fecha) }}</div>
            </div>
            <div v-if="row.informe_numero" class="text-xs leading-tight" data-informe-fila>
              <div>Inf. {{ row.informe_numero }}</div>
              <div class="text-gray-500">{{ fechaCorta(row.informe_fecha) }}</div>
            </div>
            <span v-if="!row.guia_serie && !row.informe_numero" class="text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="ESTADO" width="150">
          <template #default="{ row }">
            <el-tag size="small" :type="ESTADO_TIPO[row.estado]" :data-estado-comprobante="row.serie_numero">{{ ESTADO_TEXTO[row.estado] }}</el-tag>
            <div v-if="row.estado !== 'borrador' && row.enviado_en" class="text-xs text-gray-500 leading-tight mt-0.5">
              {{ fechaHora(row.enviado_en).texto }}
            </div>
            <div v-for="[texto, numero, pago] in [['PAGADO', 'Operación', row.pago], ['DETRACCIÓN PAGADA', 'Constancia', row.pago_detraccion]].filter((x) => x[2])" :key="texto" class="mt-1 text-xs leading-tight text-green-600" :data-pagado="numero">
              <b>{{ texto }}</b> el {{ fechaCorta(pago.fecha) }}<br />{{ pago.banco }}<br />{{ numero }} {{ pago.operacion }}
            </div>
            <div v-if="row.estado === 'enviado' && row.motivo_rechazo" class="mt-1 text-xs leading-tight text-red-500" :data-rechazado="row.serie_numero">
              <b>RECHAZADO:</b> {{ row.motivo_rechazo }}
            </div>
            <div v-if="row.motivo_anulacion" class="text-xs text-red-500 leading-tight mt-0.5">{{ row.motivo_anulacion }}</div>
          </template>
        </el-table-column>
        <el-table-column label="ACCIONES" width="215" align="center" fixed="right">
          <template #default="{ row }">
            <template v-if="row.estado === 'borrador'">
              <el-button size="small" type="success" :icon="Edit" :data-editar="row.serie_numero" @click="editar(row)">Editar</el-button>
              <el-button size="small" type="primary" :icon="Promotion" :disabled="!opciones.puede_enviar" :data-enviar="row.serie_numero" @click="abrirEnvio(row)">Enviar</el-button>
              <el-button size="small" text type="danger" :icon="Delete" title="Borrar" :data-borrar="row.serie_numero" @click="borrar(row)" />
            </template>
            <el-button v-else-if="row.estado === 'enviado' && !row.pago && !row.pago_detraccion" size="small" type="danger" plain :icon="CircleClose" :data-anular="row.serie_numero" @click="anular(row)">Anular</el-button>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="!cargando && !comprobantes.length" class="p-8 text-center text-sm text-gray-500" data-vacio-comprobantes>
        <template v-if="buscar">Ningún comprobante con esa búsqueda.</template>
        <template v-else>Aún no registras comprobantes. Presiona «Registrar» en tu orden.</template>
      </div>
    </section>

    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>

    <!-- Registrar / corregir comprobante -->
    <el-dialog v-model="formVisible" width="720px" top="5vh" :title="editandoId ? 'Corregir comprobante' : 'Registrar comprobante'" data-dialogo-comprobante>
      <div v-if="ordenForm" class="mb-4 rounded-lg bg-gray-50 dark:bg-gray-800 px-3 py-2 text-sm flex flex-wrap gap-x-6 gap-y-1" data-resumen-orden>
        <span>Orden <b class="font-mono">{{ ordenForm.abrev }} {{ ordenForm.numero }}</b></span>
        <span>Monto de la orden: <b>{{ ordenForm.moneda }} {{ dinero(ordenForm.total) }}</b></span>
        <span>Falta facturar: <b class="text-amber-600">{{ ordenForm.moneda }} {{ dinero(ordenForm.pendiente) }}</b></span>
      </div>

      <el-form label-position="top" @submit.prevent>
        <div class="seccion">COMPROBANTE</div>
        <div class="grid gap-x-4 sm:grid-cols-3">
          <el-form-item label="Tipo de comprobante" :error="err('tipo_comprobante_id')">
            <el-select v-model="form.tipo_comprobante_id" class="w-full" data-tipo>
              <el-option v-for="t in opciones.tipos_comprobante" :key="t.id" :value="t.id" :label="t.nombre" />
            </el-select>
          </el-form-item>
          <el-form-item label="Serie" :error="err('serie')">
            <el-input v-model="form.serie" maxlength="10" placeholder="E001" data-serie />
          </el-form-item>
          <el-form-item label="Número" :error="err('numero')">
            <el-input v-model="form.numero" maxlength="20" placeholder="0056" data-numero />
          </el-form-item>
          <el-form-item label="Fecha de emisión" :error="err('fecha_emision')">
            <el-date-picker v-model="form.fecha_emision" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" class="!w-full" data-fecha />
          </el-form-item>
          <el-form-item :label="`Monto (${ordenForm?.moneda || ''})`" :error="err('monto')">
            <el-input-number v-model="form.monto" :min="0" :precision="2" :controls="false" class="!w-full" data-monto />
          </el-form-item>
        </div>

        <div class="seccion flex items-center justify-between">
          <span>DETRACCIÓN</span>
          <el-switch v-model="conDetraccion" active-text="Lleva detracción" data-con-detraccion />
        </div>
        <div v-if="conDetraccion" class="grid gap-x-4 sm:grid-cols-4" data-bloque-detraccion>
          <el-form-item label="Tasa (%)" :error="err('detraccion_tasa')">
            <el-input-number v-model="form.detraccion_tasa" :min="0" :max="100" :precision="2" :controls="false" class="!w-full" placeholder="Ej.: 10" data-tasa />
          </el-form-item>
          <el-form-item label="Detracción" :error="err('detraccion')">
            <el-input-number v-model="form.detraccion" :min="0" :max="form.monto || undefined" :precision="2" :controls="false" class="!w-full" placeholder="Se calcula sola" data-detraccion />
          </el-form-item>
          <el-form-item label="Corriente" :error="corriente === null ? err('corriente') : ''">
            <el-input :model-value="corriente === null ? '' : dinero(corriente)" disabled placeholder="Se calcula solo" data-corriente />
          </el-form-item>
          <el-form-item label="Código de la cuenta de detracciones" :error="err('detraccion_cuenta')">
            <el-input v-model="form.detraccion_cuenta" maxlength="30" data-cuenta />
          </el-form-item>
          <p class="sm:col-span-4 -mt-2 mb-2 text-xs text-gray-500" data-ayuda-detraccion>Escribe la tasa y lo demás se calcula solo. Si tu factura redondea la detracción, corrígela y el corriente se ajusta.</p>
        </div>

        <div class="seccion flex items-center justify-between">
          <span>GUÍA</span>
          <el-switch v-model="conGuia" active-text="Lleva guía" data-con-guia />
        </div>
        <div v-if="conGuia" class="grid gap-x-4 sm:grid-cols-3" data-bloque-guia>
          <el-form-item label="Serie de la guía" :error="err('guia_serie')">
            <el-input v-model="form.guia_serie" maxlength="10" placeholder="T001" data-guia-serie />
          </el-form-item>
          <el-form-item label="Número de la guía" :error="err('guia_numero')">
            <el-input v-model="form.guia_numero" maxlength="20" data-guia-numero />
          </el-form-item>
          <el-form-item label="Fecha de la guía" :error="err('guia_fecha')">
            <el-date-picker v-model="form.guia_fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" class="!w-full" data-guia-fecha />
          </el-form-item>
        </div>

        <template v-if="opciones.con_informe || conInforme">
          <div class="seccion flex items-center justify-between">
            <span>INFORME DEL SERVICIO</span>
            <el-switch v-model="conInforme" active-text="Lleva informe" data-con-informe />
          </div>
          <div v-if="conInforme" class="grid gap-x-4 sm:grid-cols-3" data-bloque-informe>
            <el-form-item label="Número del informe" :error="err('informe_numero')">
              <el-input v-model="form.informe_numero" maxlength="30" placeholder="001-2026" data-informe-numero />
            </el-form-item>
            <el-form-item label="Fecha del informe" :error="err('informe_fecha')">
              <el-date-picker v-model="form.informe_fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" class="!w-full" data-informe-fecha />
            </el-form-item>
          </div>
        </template>
      </el-form>
      <template #footer>
        <el-button @click="formVisible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-guardar-comprobante @click="guardar">{{ editandoId ? 'Guardar cambios' : 'Registrar' }}</el-button>
      </template>
    </el-dialog>

    <!-- Enviar con archivos -->
    <el-dialog v-model="envioVisible" width="560px" :title="enviando ? `Enviar ${enviando.tipo_comprobante} ${enviando.serie_numero}` : 'Enviar'" data-dialogo-enviar>
      <template v-if="enviando">
        <p class="text-sm text-gray-600 dark:text-gray-300 mb-3">
          Adjunta los archivos. Se enviarán por correo a {{ empresa }} y <b>no se guardan en el sistema</b>. Una vez enviado ya no
          podrás corregirlo (solo anularlo).
        </p>
        <div class="space-y-3 text-sm">
          <div v-for="a in [
            { campo: 'factura_pdf', texto: 'PDF del comprobante', accept: '.pdf,application/pdf', obligatorio: true },
            { campo: 'factura_xml', texto: 'XML del comprobante', accept: '.xml,text/xml,application/xml', obligatorio: true },
            ...(enviando.guia_serie ? [
              { campo: 'guia_pdf', texto: `PDF de la guía ${enviando.guia_serie}-${enviando.guia_numero}`, accept: '.pdf,application/pdf', obligatorio: true },
              { campo: 'guia_xml', texto: 'XML de la guía (opcional)', accept: '.xml,text/xml,application/xml', obligatorio: false },
            ] : []),
            ...(enviando.informe_numero ? [{ campo: 'informe_pdf', texto: `PDF del informe ${enviando.informe_numero}`, accept: '.pdf,application/pdf', obligatorio: true }] : []),
          ]" :key="a.campo" class="flex flex-wrap items-center gap-3">
            <span class="w-56 font-medium">{{ a.texto }}<span v-if="a.obligatorio" class="text-red-500"> *</span></span>
            <label class="inline-flex items-center gap-2 cursor-pointer rounded border border-gray-300 dark:border-gray-600 px-3 py-1 hover:border-brand-primary">
              <el-icon><Upload /></el-icon>
              <span>{{ archivos[a.campo]?.name || 'Elegir archivo' }}</span>
              <input type="file" class="hidden" :accept="a.accept" :data-archivo="a.campo" @change="elegir(a.campo, $event)" />
            </label>
            <span v-if="erroresEnvio[a.campo]" class="text-xs text-red-500 w-full">{{ erroresEnvio[a.campo][0] }}</span>
          </div>
        </div>
        <p class="text-xs text-gray-500 mt-3">Cada archivo hasta {{ opciones.max_mb }} MB.</p>
      </template>
      <template #footer>
        <el-button @click="envioVisible = false">Cancelar</el-button>
        <el-button type="primary" :icon="Promotion" :loading="subiendo" data-confirmar-envio @click="enviar">Enviar</el-button>
      </template>
    </el-dialog>
  </ProveedorLayout>
</template>

<style scoped>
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
.seccion {
  font-weight: 700;
  font-size: 12px;
  color: #002060;
  border-bottom: 1px solid #e5e7eb;
  padding-bottom: 4px;
  margin: 6px 0 10px;
}
:global(.dark) .seccion {
  color: #93c5fd;
  border-color: #374151;
}
</style>
