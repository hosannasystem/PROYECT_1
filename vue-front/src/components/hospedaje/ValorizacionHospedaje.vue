<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { listarValorizaciones, verValorizacion, calcularValorizacion, enviarValorizacion, accionValorizacion, documentoValorizacion } from '@/api/valorizacionHospedaje'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'
import { abrirPdf } from '@/utils/abrirPdf'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { errorDe } from '@/utils/trasladoAlmacen'
import { useRolesPendientes } from '@/composables/useRolesPendientes'
import { useAuthStore } from '@/stores/AuthStore'
import HojaValorizacion from './HojaValorizacion.vue'

/** «Valorización de hospedaje»: las noches conformes de un periodo por el precio aprobado de cada tipo de habitación. Solo se eligen las fechas. */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'
const COLOR = { enviada: 'warning', devuelta: 'danger', observada: 'danger', aprobada: 'success', anulada: 'info' }

const datos = ref(null)
const cargando = ref(true)
const filtro = ref({ proyecto_id: null, estado: null })
let ultimo = 0
async function cargar(pagina = 1) {
  const n = ++ultimo
  cargando.value = true
  try {
    const r = await listarValorizaciones(props.quien, { proyecto_id: filtro.value.proyecto_id || undefined, estado: filtro.value.estado || undefined, pagina })
    if (n === ultimo) datos.value = r
  } catch (e) {
    if (n === ultimo) ElMessage.error(errorDe(e, 'No se pudieron cargar las valorizaciones.'))
  } finally {
    if (n === ultimo) cargando.value = false
  }
}
const authStore = useAuthStore()
const { refrescarHospedaje } = useRolesPendientes()
const numeroDelMenu = () => (props.quien === 'staff' ? refrescarHospedaje() : authStore.fetchUser().catch(() => {}))
onMounted(() => {
  cargar()
  numeroDelMenu()
})

const visible = ref(false)
const abierta = ref(null) // la fila, o { nueva: {proyecto_id, proveedor_id}, … }
const ocupado = ref(null)
const titulo = computed(() => (!abierta.value ? '' : abierta.value.nueva ? 'Nueva valorización de hospedaje' : `Valorización de hospedaje N.º ${abierta.value.numero}`))
const envia = computed(() => !!abierta.value && (!!abierta.value.nueva || abierta.value.corrige))

// Al elegir otras fechas se vuelve a calcular; si no se puede, regresan las de antes.
const fechas = ref(null)
const calculando = ref(false)
const noPasa = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}` >= datos.value.hoy
async function recalcular() {
  const v = abierta.value
  const [desde, hasta] = fechas.value
  calculando.value = true
  try {
    Object.assign(v, await calcularValorizacion(props.quien, { proyecto_id: v.proyecto_id, proveedor_id: v.proveedor_id, desde, hasta }))
  } catch (e) {
    fechas.value = [v.hoja.desde, v.hoja.hasta]
    ElMessage.error(errorDe(e, 'No se pudo calcular.'))
  } finally {
    calculando.value = false
  }
}

async function abrirCon(pedir) {
  cargando.value = true
  try {
    abierta.value = await pedir()
    fechas.value = [abierta.value.hoja.desde, abierta.value.hoja.hasta]
    visible.value = true
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir.'))
  } finally {
    cargando.value = false
  }
}
const ver = (row) => abrirCon(() => verValorizacion(props.quien, row.id))
const elaborar = (x) => {
  const de = { proyecto_id: x.proyecto_id, proveedor_id: x.proveedor_id }
  return abrirCon(async () => ({ ...(await calcularValorizacion(props.quien, { ...de, desde: x.desde, hasta: x.sugiere })), ...de, nueva: de, proyecto: x.proyecto, proveedor: x.proveedor }))
}
async function hacer(cual, pedir) {
  ocupado.value = cual
  try {
    ElMessage.success((await pedir()).message)
    visible.value = false
    await cargar(datos.value.pagina)
    numeroDelMenu()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo completar.'))
  } finally {
    ocupado.value = null
  }
}
const accion = (cual, extra = {}) => hacer(cual, () => accionValorizacion(props.quien, abierta.value.id, cual, { version: abierta.value.version, ...extra }))
function enviar() {
  const { nueva, hoja } = abierta.value
  const van = { desde: hoja.desde, hasta: hoja.hasta, total: hoja.total }
  return nueva ? hacer('enviar', () => enviarValorizacion(props.quien, { ...nueva, ...van })) : accion('reenviar', van)
}
async function aprobar() {
  try {
    await ElMessageBox.confirm(`${abierta.value.proveedor}, ${abierta.value.proyecto}: ${abierta.value.simbolo} ${dinero(abierta.value.total)}. Al aprobarla, el hotel la verá en su portal.`, '¿Aprobar la valorización?', { confirmButtonText: 'Aprobar', cancelButtonText: 'Cancelar', type: 'success' })
  } catch { return }
  await accion('aprobar')
}
async function conMotivo(cual, pregunta, boton) {
  let motivo
  try {
    motivo = (await ElMessageBox.prompt(pregunta, `${boton} valorización`, {
      confirmButtonText: boton, cancelButtonText: 'Cancelar', inputType: 'textarea', confirmButtonClass: 'el-button--danger',
      inputValidator: (v) => ((v || '').trim().length < 3 ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value.trim()
  } catch { return }
  await accion(cual, { motivo })
}
async function documento(row, formato) {
  const nombre = `valorizacion-hospedaje-${row.proyecto}-${row.numero}`
  try {
    if (formato === 'pdf') await abrirPdf(() => documentoValorizacion(props.quien, row.id, 'pdf'), `${nombre}.pdf`)
    else descargarArchivo(await documentoValorizacion(props.quien, row.id, 'excel'), `${nombre}.xlsx`)
  } catch {
    ElMessage.error('No se pudo abrir el documento. Inténtalo otra vez.')
  }
}
</script>

<template>
  <div>
    <div class="mb-3">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Valorización de hospedaje</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Lo que se paga al hotel: las habitaciones conformes de cada noche por su precio aprobado en «Precios de proveedor». Tú eliges las fechas; las cantidades salen solas de la conformidad.</p>
    </div>

    <el-alert v-if="datos?.sin_flujo.length" class="mb-3" type="warning" show-icon :closable="false" :title="`Falta elegir quién elabora y quién aprueba la valorización en: ${datos.sin_flujo.join(', ')}. Lo elige el gerente en «Responsables de hospedaje».`" data-sin-flujo />

    <section v-if="datos?.por_valorizar.length" class="mb-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70" data-por-valorizar>
      <h3 class="mb-2 text-sm font-semibold">Por valorizar</h3>
      <div v-for="x in datos.por_valorizar" :key="`${x.proyecto_id}-${x.proveedor_id}`" class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 py-2 text-sm first-of-type:border-0 dark:border-gray-800">
        <div><b>{{ x.proyecto }}</b> · {{ x.proveedor }} · del {{ fechaCorta(x.desde) }} al {{ fechaCorta(x.hasta) }} <span class="text-gray-500">({{ x.noches }} {{ x.noches === 1 ? 'noche' : 'noches' }} con conformidad)</span></div>
        <span v-if="x.abierta" class="text-xs text-amber-600">Primero termina la valorización que está en trámite</span>
        <el-button v-else type="primary" size="small" :data-elaborar="x.proyecto" @click="elaborar(x)">Elaborar valorización</el-button>
      </div>
    </section>

    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-select v-model="filtro.proyecto_id" clearable filterable placeholder="Todas las obras" class="!w-60" @change="cargar()"><el-option v-for="p in datos?.proyectos || []" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" /></el-select>
      <el-select v-model="filtro.estado" clearable placeholder="Todos los estados" class="!w-56" @change="cargar()"><el-option v-for="(t, k) in datos?.estados || {}" :key="k" :value="k" :label="t" /></el-select>
      <span v-if="datos" class="text-sm text-gray-500">{{ datos.total }} {{ datos.total === 1 ? 'valorización' : 'valorizaciones' }}</span>
    </div>

    <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="datos?.data || []" row-key="id" class="tabla-excel" size="small" border :empty-text="cargando ? ' ' : filtro.proyecto_id || filtro.estado ? 'Ninguna valorización con ese filtro.' : 'Todavía no hay valorizaciones de hospedaje.'" data-tabla>
        <el-table-column label="N.º" width="52" align="center"><template #default="{ row }"><b>{{ row.numero }}</b></template></el-table-column>
        <el-table-column label="OBRA" min-width="120"><template #default="{ row }"><b>{{ row.proyecto }}</b><div class="text-[11px] leading-tight text-gray-500">{{ row.proyecto_nombre }}</div></template></el-table-column>
        <el-table-column label="PROVEEDOR" min-width="130"><template #default="{ row }">{{ row.proveedor }}<div class="text-[11px] leading-tight text-gray-500">{{ row.ruc }}</div></template></el-table-column>
        <el-table-column label="PERIODO" width="130"><template #default="{ row }">{{ fechaCorta(row.desde) }} al {{ fechaCorta(row.hasta) }}</template></el-table-column>
        <el-table-column label="NOCHES DE HABITACIÓN" width="104" align="center" prop="noches" />
        <el-table-column label="TOTAL" width="110" align="right"><template #default="{ row }"><b>{{ row.simbolo }} {{ dinero(row.total) }}</b></template></el-table-column>
        <el-table-column label="ESTADO" min-width="160">
          <template #default="{ row }">
            <el-tag size="small" :type="COLOR[row.estado]" :data-estado="row.numero">{{ datos.estados[row.estado] }}</el-tag>
            <div v-if="row.falta" class="mt-0.5 text-[11px] leading-tight text-gray-500">Le toca: {{ row.falta }}</div>
            <div v-else-if="row.motivo" class="mt-0.5 text-[11px] leading-tight text-gray-500">{{ row.motivo }}</div>
            <div v-else-if="row.orden" class="mt-0.5 text-[11px] leading-tight text-green-700" :data-orden="row.numero">Orden {{ row.orden.numero }} · {{ row.orden.estado }}</div>
            <div v-else-if="row.estado === 'aprobada'" class="mt-0.5 text-[11px] leading-tight" :class="row.proveedor_aprobo_en ? 'text-green-700' : 'text-gray-500'">{{ row.proveedor_aprobo_en ? 'El hotel la aprobó: falta su orden' : 'Falta que responda el hotel' }}</div>
          </template>
        </el-table-column>
        <el-table-column label="" width="170" align="center">
          <template #default="{ row }">
            <div class="flex items-center justify-center gap-2">
              <el-button size="small" type="primary" :plain="!row.aprueba && !row.corrige" :data-ver="row.numero" @click="ver(row)">{{ row.aprueba ? 'Revisar' : row.corrige ? 'Corregir' : 'Ver' }}</el-button>
              <el-link type="primary" class="!text-xs" @click="documento(row, 'pdf')">PDF</el-link>
              <el-link type="primary" class="!text-xs" @click="documento(row, 'excel')">Excel</el-link>
            </div>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="(datos?.total || 0) > (datos?.por_pagina || 50)" class="flex justify-end px-4 py-3"><el-pagination :current-page="datos.pagina" :page-size="datos.por_pagina" :total="datos.total" layout="total, prev, pager, next" @current-change="cargar" /></div>
    </section>

    <el-dialog v-model="visible" :title="titulo" width="min(1180px, 96vw)" top="4vh">
      <template v-if="abierta">
        <p class="mb-2 text-sm"><b>{{ abierta.proyecto }}</b> · {{ abierta.proveedor }}<template v-if="!envia"> · del {{ fechaCorta(abierta.hoja.desde) }} al {{ fechaCorta(abierta.hoja.hasta) }}</template></p>
        <div v-if="envia" class="mb-2 flex flex-wrap items-center gap-2 text-sm">Noches que se valorizan: <div><el-date-picker v-model="fechas" type="daterange" single-panel value-format="YYYY-MM-DD" format="DD/MM/YYYY" range-separator="a" start-placeholder="Desde" end-placeholder="Hasta" :clearable="false" :disabled-date="noPasa" :disabled="calculando || !!ocupado" class="!w-64" data-fechas @change="recalcular" /></div><span class="text-xs text-gray-500">Las dos cuentan. Hasta {{ datos.max_noches }} noches.</span></div>
        <el-alert v-if="abierta.motivo" class="mb-2" type="error" show-icon :closable="false" :title="`${datos.estados[abierta.estado]}: ${abierta.motivo}`" data-motivo />
        <el-alert v-for="t in abierta.errores" :key="t" class="mb-2" type="error" show-icon :closable="false" :title="t" data-error />
        <el-alert v-for="t in abierta.avisos" :key="t" class="mb-2" type="warning" show-icon :closable="false" :title="t" data-aviso />
        <HojaValorizacion v-loading="calculando" :hoja="abierta.hoja" />
        <p v-if="abierta.corrige" class="mt-2 text-xs text-gray-500">Los montos ya están calculados de nuevo. Para corregir habitaciones, cambia la conformidad del pedido; el precio es el último aprobado en «Precios de proveedor».</p>
        <div v-if="abierta.historia?.length" class="mt-3 text-xs text-gray-500" data-historia><div v-for="(h, i) in abierta.historia" :key="i">{{ fechaHora(h.en).texto }} · <b>{{ h.accion }}</b> · {{ h.nombre }}<span v-if="h.motivo">: {{ h.motivo }}</span></div></div>
      </template>
      <template #footer>
        <el-button @click="visible = false">Cerrar</el-button>
        <template v-if="abierta">
          <el-button v-if="abierta.corrige" type="danger" plain :disabled="!!ocupado" data-descartar @click="conMotivo('anular', 'Ya no se corregirá: sus noches quedan libres para otra valorización. ¿Por qué la descartas?', 'Descartar')">Descartar</el-button>
          <el-button v-if="abierta.anula" type="danger" plain :disabled="!!ocupado" data-anular @click="conMotivo('anular', 'Sus noches quedan libres para otra valorización. ¿Por qué la anulas?', 'Anular')">Anular</el-button>
          <el-button v-if="abierta.aprueba" type="danger" plain :disabled="!!ocupado" data-devolver @click="conMotivo('devolver', '¿Qué se debe corregir?', 'Devolver')">Devolver</el-button>
          <el-button v-if="abierta.aprueba" type="primary" :loading="ocupado === 'aprobar'" :disabled="!!ocupado" data-aprobar @click="aprobar">Aprobar</el-button>
          <el-button v-if="envia" type="primary" :loading="['enviar', 'reenviar'].includes(ocupado)" :disabled="!!ocupado || calculando || abierta.errores.length > 0" data-enviar @click="enviar">Enviar para aprobación</el-button>
        </template>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) { background-color: #002060 !important; color: #fff; font-weight: 600; font-size: 11px; line-height: 1.2; }
</style>
