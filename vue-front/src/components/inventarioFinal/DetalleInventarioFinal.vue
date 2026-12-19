<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRouter, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Back, Check, Refresh, Promotion, Delete, Download, Document, CircleCheck, Finished, ChatLineSquare } from '@element-plus/icons-vue'
import {
  verInventarioFinal,
  opcionesInventarioFinal,
  guardarFilasInventarioFinal,
  accionInventarioFinal,
  devolverInventarioFinal,
  excelInventarioFinal,
  pdfInventarioFinal,
} from '@/api/inventarioFinal'
import { ESTADO_TIPO, nombreArchivo, cantidadTexto } from '@/utils/inventarioFinal'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { abrirPdf } from '@/utils/abrirPdf'

/**
 * Un inventario final con el diseño de la hoja del usuario: datos de la
 * empresa y del proyecto, responsables del almacén, tipo, tabla de
 * materiales y firmas. Según `acciones`:
 * - el responsable escribe estado y condición, guarda, actualiza desde el
 *   stock, envía o anula;
 * - quien revisa marca «Revisado»; quien recibe, «Recibido»; ambos pueden
 *   devolverlo con una observación.
 * Todos descargan Excel y PDF.
 */
const props = defineProps({
  actor: { type: String, default: 'empleado' },
  id: { type: [String, Number], required: true },
  rutaLista: { type: String, required: true },
})

const router = useRouter()
const cargando = ref(true)
const trabajando = ref('')
const inv = ref(null)
const estados = ref([])
const condiciones = ref([])
const valores = ref({}) // item id → { estado_material, condicion } (lo que se edita)
const originales = ref({})
const errores = ref({}) // item id → { campo: mensaje }
const errorStock = ref('')

const editable = computed(() => !!inv.value?.acciones?.editar)
const cambiados = computed(() =>
  (inv.value?.items || []).filter((i) => {
    const v = valores.value[i.id]
    const o = originales.value[i.id]
    return v && o && (v.estado_material !== o.estado_material || v.condicion !== o.condicion)
  }),
)
const hayCambios = computed(() => editable.value && cambiados.value.length > 0)

const ESTADOS_DEFECTO = [
  { valor: 'nuevo', texto: 'NUEVO' }, { valor: 'usado', texto: 'USADO' }, { valor: 'seminuevo', texto: 'SEMINUEVO' },
  { valor: 'vencido', texto: 'VENCIDO' }, { valor: 'malogrado', texto: 'MALOGRADO' },
]
const CONDICIONES_DEFECTO = [{ valor: 'operativo', texto: 'OPERATIVO' }, { valor: 'inoperativo', texto: 'INOPERATIVO' }, { valor: 'malogrado', texto: 'MALOGRADO' }]
const textoDe = (lista, v) => lista.find((x) => x.valor === v)?.texto || ''

function poner(data) {
  inv.value = data
  const v = {}
  for (const i of data.items) v[i.id] = { estado_material: i.estado_material, condicion: i.condicion }
  valores.value = v
  originales.value = JSON.parse(JSON.stringify(v))
  errores.value = {}
}

async function cargar() {
  cargando.value = true
  try {
    const { data } = await verInventarioFinal(props.actor, props.id)
    poner(data)
    if (data.acciones.editar && !estados.value.length) {
      try {
        const o = await opcionesInventarioFinal()
        estados.value = o.estados_material
        condiciones.value = o.condiciones
      } catch {
        /* se usan las listas por defecto */
      }
    }
  } catch (e) {
    inv.value = null
    ElMessage.error(e?.response?.status === 404 ? 'No ves ese inventario.' : 'No se pudo cargar el inventario.')
  } finally {
    cargando.value = false
  }
}

const listaEstados = computed(() => (estados.value.length ? estados.value : ESTADOS_DEFECTO))
const listaCondiciones = computed(() => (condiciones.value.length ? condiciones.value : CONDICIONES_DEFECTO))

/** Errores 422 de las filas: `items.N.campo` (N = posición en `lista`). */
function erroresDeFilas(lista, errs) {
  const porFila = {}
  const otros = []
  for (const [clave, mensajes] of Object.entries(errs || {})) {
    const m = clave.match(/^items\.(\d+)\.(\w+)$/)
    const fila = m && lista[Number(m[1])]
    if (fila) (porFila[fila.id] ??= {})[m[2]] = mensajes[0]
    else otros.push(mensajes[0])
  }
  errores.value = porFila
  return otros
}

async function guardarCambios() {
  const lista = cambiados.value
  if (!lista.length) return true
  try {
    const { data } = await guardarFilasInventarioFinal(inv.value.id, lista.map((i) => ({ id: i.id, ...valores.value[i.id] })))
    poner(data)
    return true
  } catch (e) {
    if (e?.response?.status === 422) {
      const otros = erroresDeFilas(lista, e.response.data.errors)
      ElMessage.error(otros[0] || 'Hay filas por corregir (marcadas en rojo).')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
    }
    return false
  }
}

async function guardar() {
  trabajando.value = 'guardar'
  errorStock.value = ''
  if (await guardarCambios()) ElMessage.success('Cambios guardados.')
  trabajando.value = ''
}

async function confirmar(texto, titulo, boton, tipo = 'warning') {
  try {
    await ElMessageBox.confirm(texto, titulo, { confirmButtonText: boton, cancelButtonText: 'Volver', type: tipo })
    return true
  } catch {
    return false
  }
}

/** Ejecuta una acción del backend y muestra el resultado. */
async function accion(nombre, exito) {
  trabajando.value = nombre
  errorStock.value = ''
  try {
    const { data } = await accionInventarioFinal(props.actor, inv.value.id, nombre)
    poner(data)
    ElMessage.success(exito)
    return true
  } catch (e) {
    if (e?.response?.status === 422) {
      const errs = e.response.data.errors || {}
      if (errs.stock) errorStock.value = errs.stock[0]
      const otros = erroresDeFilas(inv.value.items, Object.fromEntries(Object.entries(errs).filter(([k]) => k !== 'stock')))
      ElMessage.error(errs.stock?.[0] || otros[0] || (Object.keys(errores.value).length ? 'Hay filas por completar (marcadas en rojo).' : e.response.data.message))
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo completar.')
    }
    return false
  } finally {
    trabajando.value = ''
  }
}

async function actualizarStock() {
  if (!(await guardarCambios())) return
  await accion('actualizar-stock', 'Filas actualizadas con el stock actual. Se conservó lo que ya escribiste.')
}

async function enviar() {
  const ok = await confirmar(
    'Se enviará para su revisión. Mientras esté en revisión no se podrá mover material del almacén. ¿Enviar?',
    'Enviar inventario', 'Sí, enviar')
  if (!ok) return
  trabajando.value = 'enviar'
  if (!(await guardarCambios())) {
    trabajando.value = ''
    return
  }
  await accion('enviar', 'Inventario enviado para revisión.')
}

async function anular() {
  if (!(await confirmar('El inventario quedará anulado y podrás elaborar otro. ¿Anular?', 'Anular inventario', 'Sí, anular'))) return
  await accion('anular', 'Inventario anulado.')
}

async function revisar() {
  if (!(await confirmar('Confirmas que revisaste el inventario. ¿Marcar como revisado?', 'Revisar inventario', 'Sí, revisado', 'info'))) return
  await accion('revisar', 'Marcaste el inventario como revisado.')
}

async function recibir() {
  const final = inv.value.tipo === 'final'
  const texto = final
    ? 'Al terminar de recibirlo, el almacén se cerrará. ¿Marcar como recibido?'
    : `Al terminar de recibirlo, el almacén pasará a ${inv.value.nuevo_responsable_nombre}. ¿Marcar como recibido?`
  if (!(await confirmar(texto, 'Recibir inventario', 'Sí, recibido', 'info'))) return
  await accion('recibir', 'Marcaste el inventario como recibido.')
}

async function devolver() {
  let observacion
  try {
    ;({ value: observacion } = await ElMessageBox.prompt('Escribe qué debe corregir el almacenero:', 'Devolver inventario', {
      confirmButtonText: 'Devolver',
      cancelButtonText: 'Volver',
      inputType: 'textarea',
      inputValidator: (v) => (v && v.trim() ? true : 'Escribe la observación.'),
      customClass: 'dialogo-devolver',
    }))
  } catch {
    return
  }
  trabajando.value = 'devolver'
  try {
    const { data } = await devolverInventarioFinal(props.actor, inv.value.id, observacion)
    poner(data)
    ElMessage.success('Inventario devuelto al almacenero.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors ? Object.values(e.response.data.errors)[0][0] : e?.response?.data?.message || 'No se pudo devolver.')
  } finally {
    trabajando.value = ''
  }
}

async function bajarExcel() {
  trabajando.value = 'excel'
  try {
    descargarArchivo(await excelInventarioFinal(props.actor, inv.value.id), nombreArchivo(inv.value, 'xlsx'))
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    trabajando.value = ''
  }
}

async function verPdf() {
  try {
    await abrirPdf(() => pdfInventarioFinal(props.actor, inv.value.id), nombreArchivo(inv.value, 'pdf'))
  } catch {
    ElMessage.error('No se pudo generar el PDF.')
  }
}

const firmas = computed(() => {
  const f = inv.value?.firmas
  if (!f) return []
  const lista = [
    { titulo: 'ELABORADO POR:', ...f.elaborado, pendiente: 'Falta enviarlo' },
    { titulo: 'REVISADO POR:', ...f.revisado, pendiente: 'Falta la revisión del residente' },
    { titulo: 'RECIBIDO POR:', ...f.recibido_adm, pendiente: 'Falta que lo reciba el administrador corporativo' },
  ]
  if (f.recibido_nuevo) lista.push({ titulo: 'RECIBIDO POR (NUEVO ALMACENERO):', ...f.recibido_nuevo, nombre: f.recibido_nuevo.fecha ? inv.value.nuevo_responsable_nombre : '', pendiente: `Falta que lo reciba ${inv.value.nuevo_responsable_nombre}` })
  return lista
})

const ACCION_TEXTO = { enviado: 'Enviado', revisado: 'Revisado', recibido: 'Recibido', devuelto: 'Devuelto', anulado: 'Anulado' }

// Avisos antes de salir con cambios sin guardar.
onBeforeRouteLeave(async () => {
  if (!hayCambios.value) return true
  return confirmar('Tienes cambios sin guardar. ¿Salir de todas formas?', 'Cambios sin guardar', 'Salir sin guardar')
})
const avisarAlCerrar = (e) => hayCambios.value && e.preventDefault()
onMounted(() => {
  window.addEventListener('beforeunload', avisarAlCerrar)
  cargar()
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', avisarAlCerrar))
</script>

<template>
  <div v-loading="cargando" class="min-h-[200px]">
    <el-button link :icon="Back" class="!mb-3" @click="router.push({ name: rutaLista })">Volver a la lista</el-button>

    <template v-if="inv">
      <!-- Título y estado -->
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <h3 class="text-base font-semibold text-brand-primary dark:text-white" data-titulo>
          Inventario {{ inv.tipo === 'final' ? 'final' : 'de transferencia' }} N.º {{ inv.numero }} — {{ inv.almacen.codigo }}
        </h3>
        <el-tag :type="ESTADO_TIPO[inv.estado]" data-estado>{{ inv.estado_texto }}</el-tag>
      </div>

      <el-alert v-if="inv.estado === 'observado'" type="error" show-icon :closable="false" class="!mb-3" data-observacion
        :title="`Devuelto por ${inv.observado_por} el ${fechaHora(inv.observado_en).texto}`" :description="inv.observacion" />
      <el-alert v-if="errorStock" type="warning" show-icon :closable="false" class="!mb-3" :title="errorStock" data-error-stock />
      <el-alert v-if="inv.estado === 'enviado' || inv.estado === 'revisado'" type="info" show-icon :closable="false" class="!mb-3"
        title="Mientras el inventario está en revisión, el almacén no permite mover material." />

      <!-- Cabecera como la hoja -->
      <div class="hoja bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200 dark:ring-gray-800 p-4 mb-4 text-sm" data-cabecera>
        <div class="grid gap-x-6 gap-y-1 md:grid-cols-[170px_1fr]">
          <div class="font-bold">RAZON SOCIAL</div><div class="font-bold">{{ inv.empresa.razon_social }}</div>
          <div class="font-bold">RUC:</div><div class="font-bold">{{ inv.empresa.ruc }}</div>
          <div class="font-bold">DIRECCION</div><div class="font-bold">{{ inv.empresa.direccion }}</div>
          <div class="font-bold">CORREO:</div><div class="font-bold">{{ inv.empresa.correo }}</div>
          <div class="font-bold">PROYECTO</div><div class="font-bold">:{{ inv.proyecto?.nombre }}</div>
          <div class="font-bold">FECHA FINAL DE OBRA</div><div class="font-bold">{{ fechaCorta(inv.fecha_fin_obra) || '—' }}</div>
        </div>

        <table class="responsables mt-4" data-responsables>
          <thead>
            <tr><th></th><th></th><th class="gris">FECHA INICIAL</th><th class="gris">FECHA FINAL</th><th class="gris">MOTIVO</th></tr>
          </thead>
          <tbody>
            <tr v-for="(r, n) in inv.responsables" :key="n">
              <td class="font-bold pr-4">RESPONSABLE {{ n + 1 }}:</td>
              <td class="font-bold pr-6">{{ r.nombre }}</td>
              <td class="font-bold">{{ fechaCorta(r.fecha_inicio) }}</td>
              <td class="font-bold">{{ fechaCorta(r.fecha_fin) }}</td>
              <td>{{ r.motivo }}</td>
            </tr>
          </tbody>
        </table>

        <div class="flex flex-wrap items-center gap-x-6 gap-y-1 mt-4 font-bold" data-tipo>
          <span>TIPO DE INVENTARIO</span>
          <span :class="{ marcado: inv.tipo === 'final' }">1. FINAL</span>
          <span :class="{ marcado: inv.tipo === 'transferencia' }">2. TRANSFERENCIA</span>
          <span class="font-normal">Motivo: <b>{{ inv.motivo }}</b></span>
          <span v-if="inv.nuevo_responsable_nombre" class="font-normal">Nuevo almacenero: <b>{{ inv.nuevo_responsable_nombre }}</b></span>
        </div>
      </div>

      <!-- Tabla de materiales -->
      <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table :data="inv.items" border class="tabla-hoja" empty-text="El almacén no tiene stock." data-items>
          <el-table-column label="ITEM" width="60" align="center" prop="item" />
          <el-table-column label="DESCRIPCIÓN" min-width="160" prop="descripcion" />
          <el-table-column label="CANTIDAD" width="112" align="center">
            <template #default="{ row }">{{ cantidadTexto(row.cantidad) }}</template>
          </el-table-column>
          <el-table-column label="UNIDAD DE MEDIDA" width="110" align="center">
            <template #default="{ row }">{{ (row.unidad_nombre || row.unidad || '').toUpperCase() }}</template>
          </el-table-column>
          <el-table-column label="ÁREA" min-width="120" align="center" prop="area" />
          <el-table-column label="ESTADO DE MATERIAL" width="140" align="center">
            <template #default="{ row }">
              <template v-if="editable">
                <el-select v-model="valores[row.id].estado_material" placeholder="Elegir" data-estado-material
                  :class="{ 'con-error': errores[row.id]?.estado_material, 'sin-valor': !valores[row.id].estado_material }">
                  <el-option v-for="e in listaEstados" :key="e.valor" :label="e.texto" :value="e.valor" />
                </el-select>
                <div v-if="errores[row.id]?.estado_material" class="msg-error">{{ errores[row.id].estado_material }}</div>
              </template>
              <span v-else>{{ textoDe(listaEstados, row.estado_material) }}</span>
            </template>
          </el-table-column>
          <el-table-column label="CONDICIÓN DE MATERIAL" width="145" align="center">
            <template #default="{ row }">
              <template v-if="editable">
                <el-select v-model="valores[row.id].condicion" placeholder="Elegir" data-condicion
                  :class="{ 'con-error': errores[row.id]?.condicion, 'sin-valor': !valores[row.id].condicion }">
                  <el-option v-for="c in listaCondiciones" :key="c.valor" :label="c.texto" :value="c.valor" />
                </el-select>
                <div v-if="errores[row.id]?.condicion" class="msg-error">{{ errores[row.id].condicion }}</div>
              </template>
              <span v-else>{{ textoDe(listaCondiciones, row.condicion) }}</span>
            </template>
          </el-table-column>
          <el-table-column label="CÓDIGO DE INVENTARIO" width="115" align="center" prop="codigo" />
          <el-table-column label="NÚMERO DE GUÍA" width="110" align="center" prop="guias" />
          <el-table-column label="UBICACIÓN ACTUAL DE MATERIAL EN ALMACÉN" width="150" align="center" prop="ubicacion" />
        </el-table>
      </div>

      <!-- Botones -->
      <div class="mt-4 flex flex-wrap items-center gap-2" data-botones>
        <template v-if="editable">
          <el-button type="warning" :icon="Check" :loading="trabajando === 'guardar'" :disabled="!hayCambios" @click="guardar">Guardar</el-button>
          <el-button :icon="Refresh" :loading="trabajando === 'actualizar-stock'" @click="actualizarStock">Actualizar desde el stock</el-button>
          <el-button type="primary" :icon="Promotion" :loading="trabajando === 'enviar'" @click="enviar">Enviar a revisión</el-button>
          <el-button type="danger" plain :icon="Delete" :loading="trabajando === 'anular'" @click="anular">Anular</el-button>
        </template>
        <el-button v-if="inv.acciones.revisar" type="primary" :icon="CircleCheck" :loading="trabajando === 'revisar'" @click="revisar">Marcar revisado</el-button>
        <el-button v-if="inv.acciones.recibir" type="success" :icon="Finished" :loading="trabajando === 'recibir'" @click="recibir">Marcar recibido</el-button>
        <el-button v-if="inv.acciones.devolver" type="danger" plain :icon="ChatLineSquare" :loading="trabajando === 'devolver'" @click="devolver">Devolver con observación</el-button>
        <span class="flex-1" />
        <el-button type="success" plain :icon="Download" :loading="trabajando === 'excel'" @click="bajarExcel">Descargar Excel</el-button>
        <el-button plain :icon="Document" @click="verPdf">Ver PDF</el-button>
        <span v-if="hayCambios" class="w-full text-sm text-amber-600">Hay cambios sin guardar.</span>
      </div>

      <!-- Firmas -->
      <div class="grid gap-4 mt-8 sm:grid-cols-2 lg:grid-cols-4" data-firmas>
        <div v-for="f in firmas" :key="f.titulo" class="text-sm">
          <div class="border-t-2 border-gray-800 dark:border-gray-300 pt-1 font-semibold">{{ f.titulo }}</div>
          <template v-if="f.fecha">
            <div>{{ f.nombre }}</div>
            <div class="text-gray-600 dark:text-gray-400">{{ f.cargo }}</div>
            <div class="text-gray-600 dark:text-gray-400">{{ fechaHora(f.fecha).texto }}</div>
          </template>
          <div v-else class="text-xs text-gray-400 mt-1">{{ inv.estado === 'anulado' ? '—' : f.pendiente }}</div>
        </div>
      </div>

      <!-- Historial -->
      <div v-if="inv.eventos.length" class="mt-8" data-eventos>
        <div class="text-sm font-semibold mb-2">Historial</div>
        <ul class="text-sm space-y-1">
          <li v-for="(e, n) in inv.eventos" :key="n">
            <span class="text-gray-500">{{ fechaHora(e.fecha).texto }}</span> —
            <b>{{ ACCION_TEXTO[e.accion] || e.accion }}</b> por {{ e.nombre }} ({{ e.cargo }})<span v-if="e.observacion">: «{{ e.observacion }}»</span>
          </li>
        </ul>
      </div>
    </template>
  </div>
</template>

<style scoped>
.gris {
  background: #bfbfbf;
  padding: 2px 10px;
  text-align: left;
  font-weight: 700;
}
.responsables td {
  padding: 2px 10px 2px 0;
}
.marcado {
  border: 1.5px solid currentColor;
  padding: 0 6px;
}
.tabla-hoja {
  --el-table-header-bg-color: #bfbfbf;
  --el-table-header-text-color: #111827;
}
.tabla-hoja :deep(.el-table__header th.el-table__cell) {
  background-color: #bfbfbf !important;
  color: #111827;
  font-weight: 700;
  vertical-align: middle;
}
.tabla-hoja :deep(.el-table__cell) {
  vertical-align: top;
}
.tabla-hoja :deep(.cell) {
  word-break: break-word;
}
.con-error :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.sin-valor :deep(.el-select__wrapper) {
  background: #fff7ed;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
</style>
