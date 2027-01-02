<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { calcularValorizacionEquipos, guardarValorizacionEquipos, quitarValorizacionEquipos, accionValorizacionEquipos, enviarValorizacionAlProveedor } from '@/api/valorizacionProveedor'
import EquipoValorizado from '@/components/equipos/EquipoValorizado.vue'
import ResumenValorizacionEquipos from '@/components/equipos/ResumenValorizacionEquipos.vue'
import DescargarValorizacionEquipos from '@/components/equipos/DescargarValorizacionEquipos.vue'
import { errorDe } from '@/utils/trasladoAlmacen'

/** Una valorización de equipos: se digita, se guarda y se envía; o se aprueba o devuelve. El cálculo es del servidor, mientras se escribe. */
const props = defineProps({
  quien: { type: String, required: true },
  proyecto: { type: Number, required: true },
  inicial: { type: Object, required: true }, // la guardada, o una nueva sin id
})
const emit = defineEmits(['cerrar', 'cambio'])

const v = ref(null)
const hoja = ref(null)
const errores = ref({})
const ocupado = ref('')
const calculando = ref(false)
const cambios = ref(false)
const periodo = computed({ get: () => [v.value.desde, v.value.hasta], set: (x) => ([v.value.desde, v.value.hasta] = x || [null, null]) })
const editar = computed(() => !v.value.id || v.value.puede_editar)

const NUMEROS = ['adelanto', 'amortizacion', 'anterior_adelanto', 'anterior_amortizacion']
const vacio = (x) => (x === null || Number(x) === 0 ? '' : String(x))
let turno = 0
let espera = null
let vigilar = false
function poner(r) {
  vigilar = false
  clearTimeout(espera)
  turno++
  hoja.value = r.hoja
  // Cero en estas casillas es «sin dato»; en las de horas, un cero digitado sí vale.
  v.value = { ...r, hoja: undefined, ...Object.fromEntries(NUMEROS.map((k) => [k, vacio(r[k])])), items: r.items.map((i) => ({ ...i, consideraciones: (i.consideraciones || []).map((c) => ({ ...c, cantidad: String(c.cantidad) })), dias_no_disponibles: vacio(i.dias_no_disponibles), anterior_horas: vacio(i.anterior_horas), anterior_monto: vacio(i.anterior_monto), ...Object.fromEntries(['calentamiento', 'mantenimiento', 'horas_pagadas', 'horas_minimas_pagar'].map((k) => [k, i[k] === null ? '' : String(i[k])])) })) }
  errores.value = {}
  cambios.value = false
  calculando.value = false
  setTimeout(() => (vigilar = true))
}
poner(props.inicial)
onBeforeUnmount(() => clearTimeout(espera))

const errs = (e) => Object.fromEntries(Object.entries(e?.response?.data?.errors || {}).map(([k, x]) => [k, x[0]]))
async function calcular() {
  const n = ++turno
  calculando.value = true
  try {
    const r = await calcularValorizacionEquipos(props.quien, props.proyecto, v.value)
    if (n !== turno) return
    hoja.value = r.hoja
    errores.value = {}
  } catch (e) {
    if (n !== turno) return
    errores.value = errs(e)
    if (!Object.keys(errores.value).length) ElMessage.error(errorDe(e, 'No se pudo calcular.'))
  } finally {
    if (n === turno) calculando.value = false
  }
}
watch(v, () => {
  if (!vigilar) return
  cambios.value = true
  clearTimeout(espera)
  espera = setTimeout(calcular, 500)
}, { deep: true })

async function hacer(que, f, listo) {
  clearTimeout(espera)
  turno++ // la respuesta de un cálculo anterior ya no vale
  ocupado.value = que
  try {
    poner(await f())
    ElMessage.success(listo)
    emit('cambio')
    return true
  } catch (e) {
    calculando.value = false
    errores.value = errs(e)
    ElMessage.error(errores.value.hoja || errores.value.correo || errorDe(e, 'No se pudo completar.'))
    return false
  } finally {
    ocupado.value = ''
  }
}
const guardar = () => hacer('guardar', () => guardarValorizacionEquipos(props.quien, props.proyecto, v.value.id, v.value), 'Borrador guardado.')
const preguntar = (texto, titulo, boton, x = {}) => ElMessageBox.confirm(texto, titulo, { confirmButtonText: boton, cancelButtonText: 'No', type: 'warning', ...x }).then(() => true, () => false)
async function enviar() {
  if ((!v.value.id || cambios.value) && !(await guardar())) return
  const avisos = hoja.value.avisos.length ? ` OJO: ${hoja.value.avisos.join(' ')}` : ''
  if (await preguntar(`Se enviará por ${hoja.value.contrato.simbolo} ${num(hoja.value.pie.actual.pagar)} (inc. IGV) y ya no podrás cambiarla, salvo que la devuelvan.${avisos}`, '¿Enviar la valorización?', 'Sí, enviar')) hacer('enviar', () => accionValorizacionEquipos(props.quien, props.proyecto, v.value, 'enviar'), 'Valorización enviada.')
}
async function aprobar() {
  if (await preguntar(`Total a pagar: ${hoja.value.contrato.simbolo} ${num(hoja.value.pie.actual.pagar)} (inc. IGV).`, '¿Aprobar la valorización?', 'Sí, aprobar')) hacer('aprobar', () => accionValorizacionEquipos(props.quien, props.proyecto, v.value, 'aprobar'), 'Valorización aprobada.')
}
async function devolver() {
  try {
    const { value } = await ElMessageBox.prompt('Escribe qué hay que corregir.', 'Devolver la valorización', { confirmButtonText: 'Devolver', cancelButtonText: 'Cancelar', inputType: 'textarea', inputValidator: (x) => (!!x?.trim() && x.length <= 500) || 'Escribe el motivo (máximo 500 letras).' })
    hacer('devolver', () => accionValorizacionEquipos(props.quien, props.proyecto, v.value, 'devolver', value), 'Valorización devuelta.')
  } catch { /* canceló */ }
}
async function anular() {
  const e = v.value.enviada_a
  const texto = `Dejará de contar y se podrá hacer otra con el mismo número y periodo. No se puede deshacer.${e ? ` OJO: ya se envió a ${e.destino} el ${cuando(e.cuando)}; avisa al proveedor que no la facture.${v.value.respuesta?.es === 'aprobada' ? ' Él ya la aprobó.' : ''}` : ''}`
  try {
    const { value } = await ElMessageBox.prompt(texto, `¿Anular la valorización n.º ${hoja.value.numero}?`, { confirmButtonText: 'Sí, anular', cancelButtonText: 'No', type: 'warning', inputType: 'textarea', inputPlaceholder: 'Motivo', inputValidator: (x) => (!!x?.trim() && x.length <= 500) || 'Escribe el motivo (máximo 500 letras).' })
    hacer('anular', () => accionValorizacionEquipos(props.quien, props.proyecto, v.value, 'anular', value), 'Valorización anulada.')
  } catch { /* canceló */ }
}
async function alProveedor() {
  const e = v.value.proveedor_envio
  const otra = e.enviado_en ? `Ya se envió el ${cuando(e.enviado_en)}. ` : ''
  if (await preguntar(`${otra}Se mandará el PDF de la valorización n.º ${hoja.value.numero} por ${hoja.value.contrato.simbolo} ${num(hoja.value.pie.actual.pagar)} (inc. IGV) a ${e.correo}.`, `¿Enviar a ${hoja.value.contrato.proveedor}?`, 'Sí, enviar')) hacer('proveedor', () => enviarValorizacionAlProveedor(props.quien, props.proyecto, v.value.id), 'Correo enviado al proveedor.')
}
async function borrar() {
  if (!(await preguntar('Se borrará lo digitado en esta valorización.', '¿Borrar la valorización?', 'Sí, borrar'))) return
  ocupado.value = 'borrar'
  try {
    await quitarValorizacionEquipos(props.quien, props.proyecto, v.value)
    ElMessage.success('Valorización borrada.')
    emit('cambio')
    emit('cerrar')
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo borrar.'))
  } finally {
    ocupado.value = ''
  }
}
async function cerrar() {
  if (!cambios.value || (await preguntar('Hay cambios sin guardar. Si sales, se pierden.', '¿Salir sin guardar?', 'Sí, salir'))) emit('cerrar')
}
// Qué toca hacer con lo que observó el proveedor.
const siguiente = computed(() => {
  if (v.value.respuesta?.es !== 'observada') return ''
  if (v.value.estado === 'devuelta') return v.value.puede_editar ? 'Corrígela aquí abajo y presiona «Guardar y enviar»: se aprueba de nuevo y después se le envía otra vez.' : 'La está corrigiendo quien la elabora.'
  if (v.value.estado === 'enviada') return 'Ya la corrigieron: revísala antes de aprobarla.'
  return v.value.enviada_a ? 'Ya hay otra valorización después de esta. Para corregirla, primero hay que anular o borrar la que sigue.' : 'Ya está corregida y aprobada: falta que el logístico se la envíe de nuevo.'
})
const num = (x) => Number(x).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const fecha = (f) => f.split('-').reverse().join('/')
const cuando = (iso) => new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
const TIPO = { borrador: 'info', enviada: 'warning', devuelta: 'danger', aprobada: 'success', anulada: 'info' }
const CAJA = 'rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4'
</script>

<template>
  <div class="space-y-4" data-ficha-valorizacion>
    <div class="flex flex-wrap items-center gap-2 [&_.el-button]:!ml-0">
      <el-button :disabled="!!ocupado" data-boton="volver" @click="cerrar">← Volver</el-button>
      <h3 class="font-semibold">Valorización de equipos n.º {{ String(hoja.numero).padStart(2, '0') }} · {{ hoja.periodo }}</h3>
      <el-tag :type="TIPO[v.estado || 'borrador']" data-estado>{{ v.estado_texto || 'Nueva' }}<template v-if="v.le_toca">: {{ v.le_toca }}</template></el-tag>
      <span v-if="v.id" class="sm:ml-auto inline-flex items-center gap-2">
        <span v-if="cambios" class="text-xs text-gray-500">Guarda para descargar.</span>
        <DescargarValorizacionEquipos :quien="quien" :proyecto="proyecto" :id="v.id" :disabled="cambios || !!ocupado" :nombre="`Valorizacion ${String(hoja.numero).padStart(2, '0')} ${hoja.contrato.proveedor} ${hoja.periodo}`" />
      </span>
    </div>
    <el-alert v-if="v.motivo" type="error" show-icon :closable="false" :title="`${v.estado_texto}: ${v.motivo}`" data-motivo />
    <el-alert v-if="v.copiada" type="info" show-icon :closable="false" :title="`Se copió lo digitado en la n.º ${v.copiada.numero}, que se anuló: «${v.copiada.motivo}». La tarifa sale del contrato de hoy. Revisa todo antes de enviarla.`" :description="v.copiada.observacion ? `El proveedor había observado: «${v.copiada.observacion}»` : ''" data-copiada />
    <el-alert v-if="v.respuesta && v.estado !== 'anulada'" :type="v.respuesta.es === 'aprobada' ? 'success' : 'error'" show-icon :closable="false" :title="`El proveedor la ${v.respuesta.es === 'aprobada' ? 'aprobó' : 'observó'} el ${cuando(v.respuesta.cuando)}${v.respuesta.comentario ? `: «${v.respuesta.comentario}»` : '.'}`" :description="siguiente" data-respuesta-proveedor />
    <el-alert v-if="v.orden" type="info" show-icon :closable="false" :title="`Tiene la orden de servicio ${v.orden.numero}: ${v.orden.estado_texto.toLowerCase()}.`" data-orden-servicio />

    <div :class="CAJA" class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-3 text-sm">
      <div class="space-y-1">
        <div><b>{{ hoja.contrato.proveedor }}</b><span v-if="hoja.contrato.proveedor_ruc"> · RUC {{ hoja.contrato.proveedor_ruc }}</span></div>
        <div>Contrato {{ hoja.contrato.numero }} · {{ hoja.contrato.descripcion }}</div>
        <div>Vigencia: del {{ fecha(hoja.contrato.desde) }} al {{ fecha(hoja.contrato.hasta) }} · Moneda: {{ hoja.contrato.moneda }}</div>
      </div>
      <div v-if="editar" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="sm:col-span-2">Periodo valorizado
          <el-date-picker v-model="periodo" type="daterange" single-panel format="DD/MM/YYYY" value-format="YYYY-MM-DD" start-placeholder="Desde" end-placeholder="Hasta" :clearable="false" unlink-panels class="!w-full" data-campo="periodo" />
          <p v-if="errores.desde || errores.hasta" class="text-xs text-red-600" data-error>{{ errores.desde || errores.hasta }}</p>
        </div>
        <div>Fecha
          <el-date-picker v-model="v.fecha" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-full" data-campo="fecha" />
          <p v-if="errores.fecha" class="text-xs text-red-600" data-error>{{ errores.fecha }}</p>
        </div>
        <label>N.º de valorización
          <el-input v-model="v.numero" :disabled="!v.primera" inputmode="numeric" maxlength="4" data-campo="numero" />
          <span v-if="errores.numero" class="text-xs text-red-600" data-error>{{ errores.numero }}</span>
          <span v-else-if="v.primera" class="text-xs text-gray-400">Es la primera en el sistema: pon el que sigue.</span>
        </label>
      </div>
      <div v-else>Periodo: <b>del {{ fecha(hoja.desde) }} al {{ fecha(hoja.hasta) }}</b> ({{ hoja.dias }} días)<br />Fecha: {{ fecha(hoja.fecha) }}<br />Elaborada por: {{ v.elaborado_nombre }}</div>
    </div>

    <el-alert v-for="a in hoja.avisos" :key="a" type="warning" show-icon :closable="false" :title="a" data-aviso-hoja />

    <EquipoValorizado v-for="(e, k) in hoja.equipos" :key="e.item_id" v-model="v.items[k]" :e="e" :k="k" :simbolo="hoja.contrato.simbolo" :editar="editar" :primera="v.primera" :errores="errores" />

    <div v-if="editar" :class="CAJA" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
      <label v-for="[c, t] in [['adelanto', 'Adelanto en este periodo'], ['amortizacion', 'Amortización del adelanto'], ...(v.primera ? [['anterior_adelanto', 'Adelanto anterior al sistema'], ['anterior_amortizacion', 'Amortización anterior al sistema']] : [])]" :key="c">{{ t }} ({{ hoja.contrato.simbolo }}, sin IGV)
        <el-input v-model="v[c]" inputmode="decimal" placeholder="0.00" :data-campo="c" />
        <span v-if="errores[c]" class="text-xs text-red-600" data-error>{{ errores[c] }}</span>
      </label>
    </div>

    <div v-loading="calculando"><ResumenValorizacionEquipos :hoja="hoja" /></div>

    <div v-if="v.proveedor_envio" :class="CAJA" class="text-sm flex flex-wrap items-center justify-between gap-3" data-envio-proveedor>
      <div>
        <div class="font-semibold">Envío al proveedor</div>
        <p v-if="v.proveedor_envio.enviado_en" class="text-green-700 dark:text-green-400" data-enviada-proveedor>Enviada el {{ cuando(v.proveedor_envio.enviado_en) }} a {{ v.proveedor_envio.destino }} por {{ v.proveedor_envio.por }}.</p>
        <p v-else>Todavía no se envía.<template v-if="!v.proveedor_envio.puede"> Lo hace el logístico.</template></p>
        <p v-if="!v.proveedor_envio.correo" class="text-red-600" data-sin-correo>El proveedor no tiene un correo válido: corrígelo en «Relación de proveedores».</p>
        <p v-else-if="v.proveedor_envio.puede && v.proveedor_envio.correo !== v.proveedor_envio.destino" class="text-gray-500" data-correo-proveedor>Se mandará a {{ v.proveedor_envio.correo }}.</p>
        <p v-if="errores.correo || v.proveedor_envio.error" class="text-red-600" data-error>El último envío falló: {{ errores.correo || v.proveedor_envio.error }}</p>
      </div>
      <el-button v-if="v.proveedor_envio.puede" type="primary" :plain="!!v.proveedor_envio.enviado_en" :loading="ocupado === 'proveedor'" :disabled="!!ocupado || !v.proveedor_envio.correo" data-boton="proveedor" @click="alProveedor">{{ v.proveedor_envio.enviado_en ? 'Volver a enviar' : 'Enviar al proveedor' }}</el-button>
    </div>

    <div v-if="v.pasos?.length" :class="CAJA" class="text-sm" data-pasos>
      <div class="font-semibold mb-1">Historia</div>
      <div v-for="(p, i) in v.pasos" :key="i">{{ cuando(p.cuando) }} · {{ p.accion }} <b>{{ p.nombre }}</b> ({{ p.papel }})<template v-if="p.motivo">: «{{ p.motivo }}»</template></div>
    </div>

    <div class="flex flex-wrap gap-2 [&_.el-button]:!ml-0">
      <template v-if="editar">
        <el-button :loading="ocupado === 'guardar'" :disabled="!!ocupado" data-boton="guardar" @click="guardar">Guardar borrador</el-button>
        <el-button type="primary" :loading="ocupado === 'enviar'" :disabled="!!ocupado" data-boton="enviar" @click="enviar">Guardar y enviar</el-button>
        <el-button v-if="v.id && !v.respuesta" type="danger" plain :loading="ocupado === 'borrar'" :disabled="!!ocupado" data-boton="borrar" @click="borrar">Borrar</el-button>
      </template>
      <template v-if="v.puede_decidir">
        <el-button type="success" :loading="ocupado === 'aprobar'" :disabled="!!ocupado" data-boton="aprobar" @click="aprobar">Aprobar</el-button>
        <el-button type="danger" plain :loading="ocupado === 'devolver'" :disabled="!!ocupado" data-boton="devolver" @click="devolver">Devolver</el-button>
      </template>
      <el-button v-if="v.puede_anular" type="danger" plain :loading="ocupado === 'anular'" :disabled="!!ocupado" data-boton="anular" @click="anular">Anular</el-button>
    </div>
  </div>
</template>
