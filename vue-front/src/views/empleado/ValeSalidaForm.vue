<script setup>
import { ref, computed, onMounted, watch, nextTick } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Delete, Back, Document, Check, CircleClose, Search, Printer } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesVales, disponiblesVale, verVale, crearVale, guardarVale, borrarVale, anularVale, pdfVale, pdfSalidaVale } from '@/api/valesSalida'
import EntregasVale from '@/components/vales/EntregasVale.vue'
import PartidaVale from '@/components/vales/PartidaVale.vue'
import { claveFila, ESTADO_TIPO, cantidadTexto, etiquetaPartida } from '@/utils/vale'
import { fechaCorta } from '@/utils/requerimiento'
import { abrirPdf } from '@/utils/abrirPdf'

/**
 * Vale de salida del área: NO RETORNABLE (se consume) o RETORNABLE
 * (herramientas que vuelven: fecha de devolución y, en cada ítem, los
 * responsables que se las llevan: trabajadores de la obra o staff del área).
 * - Nuevo (/empleado/vales-salida/nuevo) o guardado (borrador): se eligen
 *   los materiales del stock del almacén de su obra (los de su área, con su
 *   requerimiento; los del inventario inicial, sin requerimiento) y la
 *   cantidad. La partida la pone el requerimiento; se puede cambiar con su
 *   motivo, y lo que no se pidió para ninguna puede ir sin partida. «Guardar» lo deja sin solicitar;
 *   «Solicitar vale» lo manda (el DIGITADOR solo guarda).
 * - Ya solicitado: solo se ve; el área puede anularlo mientras el almacén no
 *   haya entregado nada.
 */
const route = useRoute()
const router = useRouter()
const valeId = computed(() => (route.params.id ? Number(route.params.id) : null))

const op = ref({ lugares: [], maximo_items: 100 })
const vale = ref(null) // detalle del servidor (si ya existe)
const empleadoId = ref(null)
const almacenId = ref(null)
const observaciones = ref('')
const tipo = ref('no_retornable')
const fechaDevolucion = ref('')
const trabajadores = ref([]) // lista activa de la obra (vale retornable)
const staff = ref([]) // staff activo del área en esa obra (vale retornable)
const filas = ref([]) // ítems del vale
const disponibles = ref([])
const partidas = ref([])
const sinConformidad = ref('') // aviso si el presupuesto sigue en borrador: se puede guardar, no solicitar
const cargando = ref(true)
const guardando = ref(false)
const errores = ref({})
const firmaGuardada = ref('') // cómo estaba al abrir o al guardar: si no cambió, salir no pregunta

const lugar = computed(() => op.value.lugares.find((l) => l.empleado_id === empleadoId.value))
const editable = computed(() => !vale.value || vale.value.puede.corregir)
const esDigitador = computed(() => !!lugar.value?.digitador)
const porClave = computed(() => Object.fromEntries(disponibles.value.map((d) => [claveFila(d), d])))
const conPresupuesto = computed(() => partidas.value.length > 0)
const retornable = computed(() => tipo.value === 'retornable')

let siguiente = 1
function filaDe(d, extra = {}) {
  return {
    _key: siguiente++,
    material_id: d.material_id,
    codigo: d.codigo,
    descripcion: d.descripcion,
    unidad_medida_id: d.unidad_medida_id,
    unidad: d.unidad,
    area_id: d.area_id,
    ubicacion: d.ubicacion,
    codigo_inventario: d.codigo_inventario,
    requerimiento_item_id: d.requerimientos?.length === 1 ? d.requerimientos[0].id : null,
    presupuesto_partida_id: null,
    motivo_partida: '',
    cantidad: '',
    observaciones: '',
    responsables: [],
    ...extra,
  }
}
// Ítem como viene del servidor → fila editable.
const filaDeServidor = (i) => ({
  ...i,
  _key: siguiente++,
  cantidad: cantidadTexto(i.cantidad),
  observaciones: i.observaciones || '',
  presupuesto_partida_id: i.partida_pedida && !i.presupuesto_partida_id ? OTRO_FIN : i.presupuesto_partida_id,
  motivo_partida: i.motivo_partida || '',
  responsables: (i.responsables || []).map((r) => ({ ...r, persona: r.es_staff ? `e${r.empleado_id}` : `t${r.trabajador_id}`, cantidad: cantidadTexto(r.cantidad) })),
})
const sumaResponsables = (row) => row.responsables.reduce((s, r) => s + (Number(r.cantidad) || 0), 0)
// Quién: «t12» = trabajador 12, «e5» = staff (empleado 5).
const personas = computed(() => [
  { titulo: 'Trabajadores de la obra', lista: trabajadores.value.map((t) => ({ ...t, persona: `t${t.id}` })) },
  { titulo: 'Staff de tu área', lista: staff.value.map((e) => ({ ...e, persona: `e${e.id}` })) },
].filter((g) => g.lista.length))
const todas = computed(() => personas.value.flatMap((g) => g.lista))
const yaNoEsta = (r) => r.persona && r.nombre && !todas.value.some((p) => p.persona === r.persona)
function agregarResponsable(row) {
  const libre = todas.value.find((p) => !row.responsables.some((r) => r.persona === p.persona))
  const falta = Math.max(0, (Number(row.cantidad) || 0) - sumaResponsables(row))
  row.responsables.push({ persona: libre?.persona ?? null, cantidad: falta ? cantidadTexto(falta) : '' })
}
const datosDe = (f) => disponibles.value.length ? porClave.value[claveFila(f)] : null

// ── Partida ── La pone el requerimiento; solo se elige si se pidió para varias, para ninguna o se cambia (a otra o a OTRO_FIN).
const OTRO_FIN = 'otro'
const porPartida = computed(() => Object.fromEntries(partidas.value.map((p) => [p.id, p])))
const pedidas = (row) => (datosDe(row)?.requerimientos.find((r) => r.id === row.requerimiento_item_id)?.partidas || [])
  .filter((p) => porPartida.value[p.id]).map((p) => ({ ...porPartida.value[p.id], pedido: p.cantidad }))
const otraPartida = (row) => !!row.presupuesto_partida_id && pedidas(row).length > 0 && !pedidas(row).some((p) => p.id === row.presupuesto_partida_id)
const cambiando = (row) => row._cambiar || otraPartida(row)
function cambiarPartida(row) {
  Object.assign(row, { _cambiar: true, presupuesto_partida_id: null })
}
function volverPartida(row) {
  Object.assign(row, { _cambiar: false, presupuesto_partida_id: null, motivo_partida: '' })
}

async function cargarDisponibles() {
  if (!editable.value || !empleadoId.value || !almacenId.value) return
  try {
    const r = await disponiblesVale(empleadoId.value, almacenId.value, valeId.value)
    disponibles.value = r.filas
    partidas.value = r.partidas
    sinConformidad.value = r.sin_conformidad || ''
    trabajadores.value = r.trabajadores || []
    staff.value = r.staff || []
  } catch (e) {
    disponibles.value = []
    ElMessage.error(e?.response?.data?.errors?.almacen_id?.[0] || e?.response?.data?.message || 'No se pudo leer el stock.')
  }
}

async function cargar() {
  cargando.value = true
  try {
    op.value = await opcionesVales()
    if (valeId.value) {
      vale.value = (await verVale(valeId.value)).data
      empleadoId.value = vale.value.mi_empleado_id
      almacenId.value = vale.value.almacen.id
      observaciones.value = vale.value.observaciones || ''
      tipo.value = vale.value.tipo
      fechaDevolucion.value = vale.value.fecha_devolucion || ''
      filas.value = vale.value.items.map(filaDeServidor)
    } else {
      if (op.value.lugares.length === 1) empleadoId.value = op.value.lugares[0].empleado_id
    }
    await cargarDisponibles()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el vale.')
  } finally {
    cargando.value = false
    marcarGuardado()
  }
}

// Al cambiar de lugar o almacén (vale nuevo) se vuelve a leer el stock.
watch(empleadoId, () => {
  if (vale.value) return
  const almacenes = lugar.value?.almacenes || []
  almacenId.value = almacenes.length === 1 ? almacenes[0].id : null
})
watch(almacenId, (n, a) => {
  if (vale.value) return
  if (a && filas.value.length) filas.value = []
  cargarDisponibles()
})
watch(fechaDevolucion, () => delete errores.value.fecha_devolucion)
const cambiado = computed(() => editable.value && filas.value.length > 0 && JSON.stringify(datosParaApi()) !== firmaGuardada.value)
const marcarGuardado = () => (firmaGuardada.value = JSON.stringify(datosParaApi()))

// ── Elegir del stock ──
const eligiendo = ref(false)
const buscar = ref('')
const visibles = computed(() => {
  const t = buscar.value.trim().toUpperCase()
  return disponibles.value.filter((d) => !t || [d.codigo, d.descripcion, d.ubicacion, d.codigo_inventario].some((x) => (x || '').toUpperCase().includes(t)))
})
const porRetirar = ref({}) // clave del material => cantidad escrita en la ventana
const errorRetiro = ref({})
watch(eligiendo, () => {
  porRetirar.value = {}
  errorRetiro.value = {}
})
const enElVale = (d) => filas.value.filter((f) => claveFila(f) === claveFila(d)).reduce((s, f) => s + (Number(f.cantidad) || 0), 0)
/** Lo que todavía se puede poner en este vale, sin lo que ya tiene. */
const queda = (d) => Math.max(0, Math.round((Number(d.disponible) - enElVale(d)) * 1000) / 1000)
function revisarRetiro(d, cantidad) {
  if (cantidad === '') return null // se puede escribir después, en el vale
  if (!/^\d{1,9}(\.\d{1,3})?$/.test(cantidad) || Number(cantidad) <= 0) return 'Escribe un número mayor que cero.'
  if (Number(cantidad) > queda(d)) return queda(d) ? `Solo quedan ${cantidadTexto(queda(d))}.` : 'Ya pusiste todo en el vale.'
  return null
}
function agregar(d) {
  const clave = claveFila(d)
  const cantidad = String(porRetirar.value[clave] ?? '').trim()
  const mal = revisarRetiro(d, cantidad)
  if (mal) return (errorRetiro.value[clave] = mal)
  if (filas.value.length >= op.value.maximo_items) return ElMessage.warning(`Un vale puede tener hasta ${op.value.maximo_items} ítems.`)
  filas.value.push(filaDe(d, { cantidad }))
  delete porRetirar.value[clave]
  delete errorRetiro.value[clave]
  ElMessage.success(`Agregado: ${cantidad ? `${cantidad} ${d.unidad} de ` : ''}${d.descripcion}`)
}
const yaAgregado = (d) => filas.value.filter((f) => claveFila(f) === claveFila(d)).length

// ── Errores por fila ──
const err = (i, campo) => errores.value[`items.${i}.${campo}`]
const errFila = (i) => err(i, 'fila')

function datosParaApi() {
  return {
    empleado_id: empleadoId.value,
    tipo: tipo.value,
    fecha_devolucion: retornable.value ? fechaDevolucion.value || null : null,
    observaciones: observaciones.value,
    items: filas.value.map((f) => ({
      material_id: f.material_id,
      descripcion: f.descripcion,
      unidad_medida_id: f.unidad_medida_id,
      area_id: f.area_id,
      ubicacion: f.ubicacion,
      codigo_inventario: f.codigo_inventario,
      requerimiento_item_id: f.requerimiento_item_id,
      presupuesto_partida_id: f.presupuesto_partida_id === OTRO_FIN ? null : f.presupuesto_partida_id || null,
      otro_fin: f.presupuesto_partida_id === OTRO_FIN,
      motivo_partida: otraPartida(f) ? f.motivo_partida : null,
      cantidad: String(f.cantidad).trim(),
      observaciones: f.observaciones,
      responsables: retornable.value ? f.responsables.map((r) => ({ [r.persona?.startsWith('e') ? 'empleado_id' : 'trabajador_id']: Number(r.persona?.slice(1)) || null, cantidad: String(r.cantidad).trim() })) : [],
    })),
  }
}

async function enviar(solicitar) {
  if (!filas.value.length) return ElMessage.warning('Agrega al menos un material del stock.')
  const sinElegir = filas.value.flatMap((f, i) => (f._cambiar && !f.presupuesto_partida_id && pedidas(f).length ? [[`items.${i}.presupuesto_partida_id`, 'Elige otra partida u «Otro fin», o vuelve a la del requerimiento.']] : []))
  if (sinElegir.length) {
    errores.value = Object.fromEntries(sinElegir)
    return ElMessage.error('Revisa los ítems marcados en rojo.')
  }
  if (solicitar) {
    try {
      await ElMessageBox.confirm(
        `¿Solicitar el vale con ${filas.value.length} ítem(s)? Después ya no se puede cambiar (solo anular mientras el almacén no entregue nada).`,
        'Solicitar vale', { confirmButtonText: 'Solicitar', cancelButtonText: 'Volver', type: 'info' })
    } catch {
      return
    }
  }
  guardando.value = true
  errores.value = {}
  try {
    const datos = { ...datosParaApi(), solicitar }
    const r = vale.value ? await guardarVale(vale.value.id, datos) : await crearVale({ ...datos, almacen_id: almacenId.value })
    const eraNuevo = !vale.value
    vale.value = r.data
    observaciones.value = r.data.observaciones || ''
    tipo.value = r.data.tipo
    fechaDevolucion.value = r.data.fecha_devolucion || ''
    filas.value = r.data.items.map(filaDeServidor)
    marcarGuardado()
    ElMessage.success(r.message)
    if (eraNuevo) {
      await nextTick()
      router.replace({ name: 'empleado-vale-salida', params: { id: r.data.id } })
    }
    if (r.data.estado === 'borrador') await cargarDisponibles()
  } catch (e) {
    const errs = e?.response?.data?.errors
    if (errs) {
      errores.value = Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0]]))
      const general = errs.vale?.[0] || errs.items?.[0] || errs.almacen_id?.[0] || errs.empleado_id?.[0] || errs.observaciones?.[0] || errs.tipo?.[0] || errs.fecha_devolucion?.[0]
      ElMessage.error(general || 'Revisa los ítems marcados en rojo.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
    }
  } finally {
    guardando.value = false
  }
}

async function borrar() {
  try {
    await ElMessageBox.confirm('¿Borrar este vale guardado? No se podrá recuperar.', 'Borrar vale', { confirmButtonText: 'Borrar', cancelButtonText: 'Volver', type: 'warning' })
    await borrarVale(vale.value.id)
    firmaGuardada.value = JSON.stringify(datosParaApi())
    ElMessage.success('Vale borrado.')
    router.push({ name: 'empleado-vales-salida' })
  } catch (e) {
    if (e !== 'cancel') ElMessage.error(e?.response?.data?.errors?.vale?.[0] || e?.response?.data?.message || 'No se pudo borrar.')
  }
}

const abriendoPdf = ref(false)
async function verPdf() {
  abriendoPdf.value = true
  try {
    await abrirPdf(() => pdfVale(vale.value.id), `vale-salida-${vale.value.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF.')
  } finally {
    abriendoPdf.value = false
  }
}

async function anular() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Anular el vale ${vale.value.numero}? Escribe el motivo.`, 'Anular vale', {
      confirmButtonText: 'Anular', cancelButtonText: 'Volver', inputValidator: (v) => !!v?.trim() || 'Escribe el motivo.',
    }))
  } catch {
    return
  }
  try {
    const r = await anularVale(vale.value.id, motivo)
    vale.value = r.data
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.vale?.[0] || e?.response?.data?.message || 'No se pudo anular.')
  }
}

onBeforeRouteLeave(async () => {
  if (!cambiado.value) return true
  try {
    await ElMessageBox.confirm('Tienes cambios sin guardar. ¿Salir igual?', 'Salir', { confirmButtonText: 'Salir', cancelButtonText: 'Quedarme', type: 'warning' })
    return true
  } catch {
    return false
  }
})

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="flex flex-wrap items-center gap-3 mb-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">
          Vale de salida {{ retornable ? 'retornable' : 'no retornable' }} <span v-if="vale?.numero" data-numero-vale>N.° {{ vale.numero }}</span>
        </h2>
        <p v-if="editable" class="text-sm text-gray-500">Elige del stock del almacén de tu obra. Lo de tu área sale con su requerimiento; lo del inventario inicial, sin requerimiento.</p>
      </div>
      <div class="flex-1" />
      <el-tag v-if="vale" :type="ESTADO_TIPO[vale.estado]" data-estado-vale>{{ vale.estado_texto }}</el-tag>
      <el-button v-if="vale?.numero" type="primary" plain :icon="Printer" :loading="abriendoPdf" data-boton="ver-pdf" @click="verPdf">Ver PDF</el-button>
      <el-button :icon="Back" @click="router.push({ name: 'empleado-vales-salida' })">Vales de salida</el-button>
    </div>

    <div v-loading="cargando" class="space-y-3">
      <el-empty v-if="!cargando && !vale && !op.lugares.length" description="Tu área no tiene un almacén de obra al que pedir vales." />

      <template v-else>
        <!-- Avisos -->
        <el-alert v-if="editable && esDigitador" type="warning" show-icon :closable="false" data-aviso="digitador"
          :title="lugar?.jefes?.length ? `En este lugar eres DIGITADOR: solo guardas el vale; lo solicita ${lugar.jefes.join(' o ')}.` : 'En este lugar eres DIGITADOR, pero nadie más de tu área puede solicitarlo. Avisa al gerente.'" />
        <el-alert v-if="editable && sinConformidad" type="warning" show-icon :closable="false" data-aviso="sin-conformidad" :title="sinConformidad" />
        <el-alert v-if="vale?.estado === 'por_autorizar'" type="info" show-icon :closable="false" :title="`Espera la autorización de ${vale.autoriza_area}.`" />
        <el-alert v-if="vale?.estado === 'por_despachar'" type="success" show-icon :closable="false" data-aviso="por-despachar" :title="vale.autorizado_nombre ? `Autorizado por ${vale.autorizado_nombre}: el almacén ya lo ve y lo entregará.` : 'Solicitado: el almacén ya lo ve y lo entregará.'" />
        <el-alert v-if="vale?.estado === 'parcial'" type="warning" show-icon :closable="false" data-aviso="parcial" title="El almacén entregó una parte: lo que falta lo entregará después." />
        <el-alert v-if="vale?.estado === 'atendido'" type="success" show-icon :closable="false" data-aviso="atendido" title="Atendido: el almacén entregó todo." />
        <el-alert v-if="vale?.estado === 'cerrado'" type="info" show-icon :closable="false" data-aviso="cerrado" :title="`Cerrado por ${vale.cerrado_nombre}: ${vale.motivo_cierre}. Lo que faltaba ya no se entregará.`" />
        <el-alert v-if="vale?.estado === 'anulado'" type="info" show-icon :closable="false" data-aviso="anulado" :title="`Anulado por ${vale.anulado_nombre}: ${vale.motivo_anulacion}`" />
        <el-alert v-if="vale?.estado === 'rechazado'" data-aviso="rechazado" type="error" show-icon :closable="false" :title="`Rechazado por ${vale.rechazado_nombre}: ${vale.motivo_rechazo}`" />

        <!-- Cabecera -->
        <section class="bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 p-4 grid grid-cols-1 md:grid-cols-4 gap-3 text-sm">
          <div>
            <div class="text-xs text-gray-500 mb-1">Pide (área · obra)</div>
            <el-select v-if="!vale" v-model="empleadoId" placeholder="Elige" class="w-full" data-campo="lugar">
              <el-option v-for="l in op.lugares" :key="l.empleado_id" :value="l.empleado_id" :label="`${l.area} — ${l.proyecto.codigo}${l.digitador ? ' (digitador)' : ''}`" />
            </el-select>
            <div v-else class="font-semibold">{{ vale.area }} — {{ vale.proyecto.codigo }}</div>
          </div>
          <div>
            <div class="text-xs text-gray-500 mb-1">Almacén</div>
            <el-select v-if="!vale" v-model="almacenId" placeholder="Elige" class="w-full" :disabled="!lugar" data-campo="almacen">
              <el-option v-for="a in lugar?.almacenes || []" :key="a.id" :value="a.id" :label="`${a.codigo} — ${a.nombre}`" />
            </el-select>
            <div v-else class="font-semibold">{{ vale.almacen.codigo }} — {{ vale.almacen.nombre }}</div>
          </div>
          <div>
            <div class="text-xs text-gray-500 mb-1">Tipo de vale</div>
            <el-radio-group v-if="editable" v-model="tipo" size="small" data-campo="tipo">
              <el-radio-button value="no_retornable">No retornable</el-radio-button>
              <el-radio-button value="retornable" data-tipo="retornable">Retornable</el-radio-button>
            </el-radio-group>
            <div v-else class="font-semibold">{{ retornable ? 'Retornable' : 'No retornable' }}</div>
          </div>
          <div v-if="retornable">
            <div class="text-xs text-gray-500 mb-1">Fecha de devolución</div>
            <div v-if="editable" data-campo="fecha-devolucion"><el-date-picker v-model="fechaDevolucion" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Cuándo vuelven" class="!w-full" :class="{ 'con-error': errores.fecha_devolucion }" /></div>
            <div v-else class="font-semibold" data-fecha-devolucion>{{ fechaCorta(vale.fecha_devolucion) }}</div>
            <div v-if="errores.fecha_devolucion" class="msg-error">{{ errores.fecha_devolucion }}</div>
          </div>
          <div class="md:col-span-2">
            <div class="text-xs text-gray-500 mb-1">Observaciones</div>
            <el-input v-if="editable" v-model="observaciones" maxlength="300" placeholder="Opcional" data-campo="observaciones" />
            <div v-else>{{ vale.observaciones || '—' }}</div>
          </div>
          <template v-if="vale">
            <div v-if="vale.numero"><span class="text-gray-500">Solicitante:</span> {{ vale.solicitante_nombre }}</div>
            <div v-if="vale.digitado_por_nombre || (vale.estado === 'borrador' && vale.creado_nombre)">
              <span class="text-gray-500">Digitado por:</span> {{ vale.digitado_por_nombre || vale.creado_nombre }}
            </div>
            <div v-if="vale.solicitado_en"><span class="text-gray-500">Solicitado:</span> {{ fechaCorta(vale.solicitado_en) }}</div>
            <div v-if="vale.formato_version"><span class="text-gray-500">Formato:</span> versión {{ vale.formato_version }}<template v-if="vale.formato_fecha"> · {{ fechaCorta(vale.formato_fecha) }}</template></div>
          </template>
        </section>

        <!-- Ítems -->
        <el-table :data="filas" border size="small" row-key="_key" empty-text="Agrega materiales del stock con el botón de abajo." data-tabla="items-vale">
          <el-table-column label="Ítem" width="55" align="center">
            <template #default="{ $index }">{{ $index + 1 }}</template>
          </el-table-column>
          <el-table-column label="Material" min-width="230">
            <template #default="{ row, $index }">
              <div class="font-medium">{{ row.descripcion }} <el-tag v-if="row.es_reposicion" size="small" type="warning" effect="plain" data-reposicion>Reposición</el-tag></div>
              <div class="text-xs text-gray-500">
                <span v-if="row.codigo">{{ row.codigo }} · </span>
                <span v-if="row.codigo_inventario">Cód. inv. {{ row.codigo_inventario }} · </span>
                Ubic. {{ row.ubicacion || '—' }}
              </div>
              <div v-if="errFila($index)" class="msg-error">{{ errFila($index) }}</div>
            </template>
          </el-table-column>
          <el-table-column label="U.M." width="65">
            <template #default="{ row }">{{ row.unidad }}</template>
          </el-table-column>
          <el-table-column v-if="editable" label="Disponible" width="90" align="right">
            <template #default="{ row }">
              <span :class="datosDe(row) ? '' : 'text-red-500'">{{ datosDe(row) ? cantidadTexto(datosDe(row).disponible) : 'ya no hay' }}</span>
            </template>
          </el-table-column>
          <el-table-column label="Requerimiento" min-width="190">
            <template #default="{ row, $index }">
              <template v-if="!row.area_id"><el-tag size="small" type="info">Inventario inicial</el-tag></template>
              <template v-else-if="editable">
                <el-select v-model="row.requerimiento_item_id" placeholder="Elige" class="w-full" :class="{ 'con-error': err($index, 'requerimiento_item_id') }" :data-req="$index" @change="volverPartida(row)">
                  <el-option v-for="r in datosDe(row)?.requerimientos || []" :key="r.id" :value="r.id" :label="`${r.numero} (ítem ${r.item})`">
                    <span>{{ r.numero }} (ítem {{ r.item }})</span>
                    <span class="text-xs text-gray-400 ml-2">falta pedir {{ cantidadTexto(r.por_pedir) }}</span>
                  </el-option>
                </el-select>
                <div v-if="err($index, 'requerimiento_item_id')" class="msg-error">{{ err($index, 'requerimiento_item_id') }}</div>
              </template>
              <span v-else>{{ row.requerimiento }}</span>
            </template>
          </el-table-column>
          <el-table-column :label="conPresupuesto || !editable ? 'Partida' : sinConformidad ? 'Partida (presupuesto en borrador)' : 'Partida (sin presupuesto)'" min-width="230">
            <template #default="{ row, $index }">
              <template v-if="editable && conPresupuesto && row.area_id && !row.requerimiento_item_id"><span class="text-gray-400">Elige primero el requerimiento</span></template>
              <!-- La que pidió el requerimiento: no hay nada que elegir -->
              <template v-else-if="editable && pedidas(row).length === 1 && !cambiando(row)">
                <div :data-partida-pedida="$index">{{ etiquetaPartida(pedidas(row)[0]) }}</div>
                <div class="text-xs text-gray-500">Del requerimiento <el-button size="small" link type="primary" :data-cambiar-partida="$index" @click="cambiarPartida(row)">Cambiar</el-button></div>
              </template>
              <template v-else-if="editable && pedidas(row).length > 1 && !cambiando(row)">
                <el-select v-model="row.presupuesto_partida_id" placeholder="Se pidió para varias: elige en cuál se usará" class="w-full" :class="{ 'con-error': err($index, 'presupuesto_partida_id') }" :data-partida="$index">
                  <el-option v-for="p in pedidas(row)" :key="p.id" :value="p.id" :label="etiquetaPartida(p)">
                    <span>{{ etiquetaPartida(p) }}</span>
                    <span class="text-xs text-gray-400 ml-2">se pidió {{ cantidadTexto(p.pedido) }}</span>
                  </el-option>
                </el-select>
                <el-button size="small" link type="primary" :data-cambiar-partida="$index" @click="cambiarPartida(row)">Usar en otra partida u otro fin</el-button>
                <div v-if="err($index, 'presupuesto_partida_id')" class="msg-error">{{ err($index, 'presupuesto_partida_id') }}</div>
              </template>
              <template v-else-if="editable">
                <el-select v-model="row.presupuesto_partida_id" filterable clearable :disabled="!conPresupuesto" :placeholder="conPresupuesto ? (pedidas(row).length ? 'Elige otra partida u otro fin' : 'Sin partida (uso general)') : sinConformidad ? 'Falta la conformidad del presupuesto' : 'La obra no tiene presupuesto'" class="w-full" :class="{ 'con-error': err($index, 'presupuesto_partida_id') }" :data-partida="$index">
                  <el-option v-if="pedidas(row).length" :value="OTRO_FIN" label="Otro fin (no es para una partida)" data-opcion-otro-fin />
                  <el-option v-for="p in partidas" :key="p.id" :value="p.id" :label="etiquetaPartida(p)">
                    <span>{{ etiquetaPartida(p) }}</span>
                    <span class="text-xs text-gray-400 ml-2">{{ p.unidad }} {{ cantidadTexto(p.metrado) }}</span>
                  </el-option>
                </el-select>
                <div v-if="err($index, 'presupuesto_partida_id')" class="msg-error">{{ err($index, 'presupuesto_partida_id') }}</div>
                <template v-if="pedidas(row).length">
                  <el-input v-if="otraPartida(row)" v-model="row.motivo_partida" class="mt-1" maxlength="300" :placeholder="row.presupuesto_partida_id === OTRO_FIN ? '¿Para qué se usará?' : '¿Por qué se usará en otra partida?'" :class="{ 'con-error': err($index, 'motivo_partida') }" :data-motivo-partida="$index" />
                  <div v-if="err($index, 'motivo_partida')" class="msg-error">{{ err($index, 'motivo_partida') }}</div>
                  <div class="text-xs text-gray-500">Se pidió para {{ pedidas(row).map((p) => p.item).join(', ') }} <el-button size="small" link type="primary" :data-volver-partida="$index" @click="volverPartida(row)">Volver a esa</el-button></div>
                </template>
                <div v-else-if="conPresupuesto && !row.presupuesto_partida_id" class="text-xs text-gray-500">Opcional: elige la partida si se usará en una.</div>
              </template>
              <PartidaVale v-else :item="row" />
            </template>
          </el-table-column>
          <el-table-column label="Cantidad" width="110" align="right">
            <template #default="{ row, $index }">
              <template v-if="editable">
                <el-input v-model="row.cantidad" inputmode="decimal" :class="{ 'con-error': err($index, 'cantidad') }" :data-cantidad="$index" />
                <div v-if="err($index, 'cantidad')" class="msg-error text-left">{{ err($index, 'cantidad') }}</div>
              </template>
              <span v-else>{{ cantidadTexto(row.cantidad) }}</span>
            </template>
          </el-table-column>
          <el-table-column v-if="retornable" label="Responsables" min-width="250">
            <template #default="{ row, $index }">
              <template v-if="editable">
                <div v-for="(r, k) in row.responsables" :key="k" class="flex gap-1 mb-1">
                  <el-select v-model="r.persona" filterable size="small" placeholder="Responsable" class="flex-1" :data-resp-trabajador="`${$index}-${k}`" no-data-text="La obra no tiene trabajadores activos (los registra Recursos Humanos).">
                    <el-option-group v-for="g in personas" :key="g.titulo" :label="g.titulo">
                      <el-option v-for="p in g.lista" :key="p.persona" :value="p.persona" :label="`${p.codigo} ${p.nombre}`" :disabled="row.responsables.some((x, j) => j !== k && x.persona === p.persona)" />
                    </el-option-group>
                    <el-option v-if="yaNoEsta(r)" :value="r.persona" :label="`${r.codigo} ${r.nombre} (ya no está activo)`" disabled />
                  </el-select>
                  <el-input v-model="r.cantidad" size="small" inputmode="decimal" style="width: 62px" :data-resp-cantidad="`${$index}-${k}`" />
                  <el-button size="small" type="danger" link :icon="Delete" @click="row.responsables.splice(k, 1)" />
                </div>
                <el-button size="small" type="primary" link :icon="Plus" :disabled="!todas.length" :data-agregar-resp="$index" @click="agregarResponsable(row)">Responsable</el-button>
                <span class="text-xs ml-1" :class="Math.abs(sumaResponsables(row) - (Number(row.cantidad) || 0)) < 1e-9 ? 'text-green-700' : 'text-amber-600'">suman {{ cantidadTexto(sumaResponsables(row)) }} de {{ row.cantidad || 0 }}</span>
                <div v-if="err($index, 'responsables')" class="msg-error">{{ err($index, 'responsables') }}</div>
              </template>
              <template v-else>
                <div v-for="r in row.responsables" :key="r.id" class="text-xs" :data-responsable="r.codigo">
                  <strong>{{ r.codigo }}</strong> {{ r.nombre }}: {{ cantidadTexto(r.cantidad) }}<span v-if="vale?.numero" class="text-gray-500"> (recibió {{ cantidadTexto(r.cantidad_entregada) }})</span>
                </div>
              </template>
            </template>
          </el-table-column>
          <el-table-column v-if="vale && !editable" label="Entregado" width="90" align="right">
            <template #default="{ row }">{{ cantidadTexto(row.cantidad_entregada) }}</template>
          </el-table-column>
          <el-table-column label="Observaciones" min-width="150">
            <template #default="{ row, $index }">
              <el-input v-if="editable" v-model="row.observaciones" maxlength="300" :class="{ 'con-error': err($index, 'observaciones') }" />
              <span v-else>{{ row.observaciones }}</span>
            </template>
          </el-table-column>
          <el-table-column v-if="editable" label="" width="55" align="center">
            <template #default="{ $index }">
              <el-button size="small" type="danger" plain :icon="Delete" :data-quitar="$index" @click="filas.splice($index, 1)" />
            </template>
          </el-table-column>
        </el-table>

        <div class="flex flex-wrap items-center gap-2">
          <template v-if="editable">
            <el-button type="primary" plain :icon="Plus" :disabled="!almacenId" data-boton="agregar-stock" @click="eligiendo = true">Agregar material del stock</el-button>
            <div class="flex-1" />
            <el-button v-if="vale" type="danger" plain :icon="Delete" data-boton="borrar" @click="borrar">Borrar</el-button>
            <el-button :icon="Document" :loading="guardando" :disabled="!almacenId" data-boton="guardar" @click="enviar(false)">Guardar</el-button>
            <el-button v-if="!esDigitador" type="success" :icon="Check" :loading="guardando" :disabled="!almacenId || !!sinConformidad" data-boton="solicitar" @click="enviar(true)">Solicitar vale</el-button>
          </template>
          <template v-else-if="vale?.puede?.anular">
            <div class="flex-1" />
            <el-button type="danger" plain :icon="CircleClose" data-boton="anular" @click="anular">Anular vale</el-button>
          </template>
        </div>

        <EntregasVale v-if="vale?.despachos?.length" :numero-vale="vale.numero" :despachos="vale.despachos" :items="vale.items" :pedir-pdf="(n) => pdfSalidaVale(vale.id, n)" />

        <!-- Retornable: lo que cada responsable tiene por devolver y sus vales de entrada -->
        <section v-if="vale?.tipo === 'retornable' && vale.por_devolver?.some((p) => Number(p.entregado) > 0)" class="bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 p-4" data-devoluciones>
          <div class="flex flex-wrap items-center gap-2 mb-2">
            <h3 class="font-semibold text-sm">Devoluciones</h3>
            <span class="text-xs text-gray-500">Debía volver el {{ fechaCorta(vale.fecha_devolucion) }}</span>
            <div class="flex-1" />
            <el-button v-if="vale.puede?.devolver" type="primary" size="small" :icon="Plus" data-boton="hacer-entrada" @click="router.push({ name: 'empleado-vale-entrada-nuevo', query: { salida: vale.id } })">Hacer vale de entrada</el-button>
          </div>
          <el-table :data="vale.por_devolver.filter((p) => Number(p.entregado) > 0)" border size="small" data-tabla="por-devolver">
            <el-table-column label="Ítem" prop="item" width="55" align="center" />
            <el-table-column label="Herramienta" min-width="200">
              <template #default="{ row }">{{ row.descripcion }}<span v-if="row.codigo_inventario" class="text-xs text-gray-500"> · Cód. inv. {{ row.codigo_inventario }}</span></template>
            </el-table-column>
            <el-table-column label="Responsable" min-width="160">
              <template #default="{ row }"><strong>{{ row.trabajador_codigo }}</strong> {{ row.trabajador_nombre }}</template>
            </el-table-column>
            <el-table-column label="Recibió" width="75" align="right"><template #default="{ row }">{{ cantidadTexto(row.entregado) }}</template></el-table-column>
            <el-table-column label="Devolvió" width="75" align="right"><template #default="{ row }">{{ cantidadTexto(row.devuelto) }}</template></el-table-column>
            <el-table-column label="En trámite" width="85" align="right"><template #default="{ row }">{{ Number(row.en_tramite) ? cantidadTexto(row.en_tramite) : '' }}</template></el-table-column>
            <el-table-column label="Por devolver" width="95" align="right">
              <template #default="{ row }"><strong :class="Number(row.por_devolver) > 0 ? 'text-amber-600' : 'text-green-700'" :data-por-devolver="row.trabajador_codigo + '-' + row.item">{{ cantidadTexto(row.por_devolver) }}</strong></template>
            </el-table-column>
          </el-table>
          <div v-if="vale.entradas?.length" class="mt-2 text-sm flex flex-wrap gap-2" data-entradas>
            <span class="text-gray-500">Vales de entrada:</span>
            <el-button v-for="e in vale.entradas" :key="e.id" size="small" link type="primary" @click="router.push({ name: 'empleado-vale-entrada', params: { id: e.id } })">N.° {{ e.numero }} ({{ e.estado_texto.toLowerCase() }})</el-button>
          </div>
        </section>
      </template>
    </div>

    <!-- Elegir del stock -->
    <el-dialog v-model="eligiendo" title="Material en stock que puedes pedir" width="min(960px, 96vw)" data-dialogo="stock">
      <div class="flex items-center gap-3 mb-3">
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar por código, descripción, ubicación o código de inventario" data-buscar-stock />
      </div>
      <el-table :data="visibles" border size="small" max-height="420" empty-text="No hay material disponible para tu área en este almacén.">
        <el-table-column label="Código" width="90">
          <template #default="{ row }">{{ row.codigo || '—' }}</template>
        </el-table-column>
        <el-table-column label="Descripción" min-width="180" prop="descripcion" />
        <el-table-column label="U.M." width="60" prop="unidad" />
        <el-table-column label="Ubicación" width="85">
          <template #default="{ row }">{{ row.ubicacion || '—' }}</template>
        </el-table-column>
        <el-table-column label="Origen" width="150">
          <template #default="{ row }">
            <el-tag v-if="row.sin_requerimiento" size="small" type="info">Inventario inicial</el-tag>
            <span v-else class="text-xs">Requerimiento de {{ row.area }}</span>
            <div v-if="row.codigo_inventario" class="text-xs text-gray-500">Cód. {{ row.codigo_inventario }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Disponible" width="90" align="right">
          <template #default="{ row }">
            <strong>{{ cantidadTexto(row.disponible) }}</strong>
            <div v-if="enElVale(row)" class="text-xs text-gray-500" :data-en-vale="row.descripcion">{{ cantidadTexto(enElVale(row)) }} en el vale</div>
          </template>
        </el-table-column>
        <el-table-column label="Cantidad a retirar" width="130" align="right">
          <template #default="{ row }">
            <el-input v-model="porRetirar[claveFila(row)]" size="small" inputmode="decimal" maxlength="13" placeholder="0" :class="{ 'con-error': errorRetiro[claveFila(row)] }" :aria-label="`Cantidad a retirar de ${row.descripcion}`" :data-retirar="row.descripcion" @input="delete errorRetiro[claveFila(row)]" @keydown.enter="agregar(row)" />
            <div v-if="errorRetiro[claveFila(row)]" class="msg-error text-left" :data-error-retiro="row.descripcion">{{ errorRetiro[claveFila(row)] }}</div>
          </template>
        </el-table-column>
        <el-table-column label="" width="125" align="center">
          <template #default="{ row }">
            <el-button size="small" type="primary" :data-agregar="row.descripcion" @click="agregar(row)">{{ yaAgregado(row) ? `Agregar otro` : 'Agregar' }}</el-button>
          </template>
        </el-table-column>
      </el-table>
      <template #footer>
        <el-button type="primary" @click="eligiendo = false">Listo</el-button>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>

<style scoped>
.msg-error { font-size: 12px; line-height: 1.35; color: var(--el-color-danger); }
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper),
.con-error:deep(.el-input__wrapper) { box-shadow: 0 0 0 1px var(--el-color-danger) inset; }
</style>
