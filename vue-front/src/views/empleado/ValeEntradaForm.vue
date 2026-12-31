<script setup>
import { ref, computed, onMounted, watch, nextTick } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Back, Document, Check, CircleClose, Delete, Printer, Finished } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesEntrada, pendientesEntrada, verEntrada, crearEntrada, guardarEntrada, borrarEntrada, anularEntrada, pdfEntrada } from '@/api/valesEntrada'
import { abrirPdf } from '@/utils/abrirPdf'
import { ESTADO_ENTRADA_TIPO, CONDICION_TIPO, cantidadTexto } from '@/utils/vale'
import { fechaCorta } from '@/utils/requerimiento'
import { hoyLima } from '@/utils/envioAlmacen'

/**
 * Vale de ENTRADA del área: devuelve al almacén lo que salió con un vale de
 * salida RETORNABLE. Una fila por trabajador y herramienta: cuánto devuelve
 * (no más de lo que tiene por devolver) y un comentario.
 * - Nuevo (/empleado/vales-entrada/nuevo[?salida=ID]) o guardado
 *   (borrador): «Guardar» lo deja sin solicitar; «Solicitar» lo manda (el
 *   DIGITADOR solo guarda). PARCIAL o TOTAL lo decide el sistema.
 * - Ya solicitado: solo se ve; el área lo anula mientras el almacén no lo
 *   reciba. Con el PDF A5 se lleva al almacén.
 */
const route = useRoute()
const router = useRouter()
const valeId = computed(() => (route.params.id ? Number(route.params.id) : null))

const op = ref({ lugares: [] })
const vale = ref(null)
const empleadoId = ref(null)
const salidaId = ref(null)
const salida = ref(null)
const observaciones = ref('')
const filas = ref([]) // una por trabajador de cada ítem: { …pendiente, cantidad, comentario }
const cargando = ref(true)
const guardando = ref(false)
const errores = ref({})
const firmaGuardada = ref('')

const lugar = computed(() => op.value.lugares.find((l) => l.empleado_id === empleadoId.value))
const lugaresConSalidas = computed(() => op.value.lugares.filter((l) => l.salidas.length))
const editable = computed(() => !vale.value || vale.value.puede.corregir)
const esDigitador = computed(() => !!lugar.value?.digitador)
const totalDevuelve = computed(() => filas.value.reduce((s, f) => s + (Number(f.cantidad) || 0), 0))
// Lo que el sistema pondrá al solicitar: TOTAL si se devuelve todo y el almacén ya no tiene nada por entregar.
const tipoPrevisto = computed(() =>
  salida.value && ['atendido', 'cerrado'].includes(salida.value.estado) && filas.value.every((f) => Math.abs((Number(f.cantidad) || 0) - Number(f.por_devolver)) < 1e-9) ? 'Total' : 'Parcial',
)

const datosParaApi = () => ({
  empleado_id: empleadoId.value,
  observaciones: observaciones.value,
  items: filas.value
    .filter((f) => String(f.cantidad).trim() !== '' && Number(f.cantidad) !== 0)
    .map((f) => ({ vale_salida_responsable_id: f.vale_salida_responsable_id, cantidad: String(f.cantidad).trim(), comentario: f.comentario })),
})
const cambiado = computed(() => editable.value && totalDevuelve.value > 0 && JSON.stringify(datosParaApi()) !== firmaGuardada.value)
const marcarGuardado = () => (firmaGuardada.value = JSON.stringify(datosParaApi()))

/** Lee lo que cada trabajador tiene por devolver; mantiene lo escrito en el borrador. */
async function cargarPendientes() {
  if (!editable.value || !empleadoId.value || !salidaId.value) {
    filas.value = []
    salida.value = null
    return
  }
  try {
    const r = await pendientesEntrada(empleadoId.value, salidaId.value, valeId.value)
    salida.value = r.salida
    const guardado = Object.fromEntries((vale.value?.items || []).map((i) => [i.vale_salida_responsable_id, i]))
    filas.value = r.filas
      .filter((f) => Number(f.por_devolver) > 0 || guardado[f.vale_salida_responsable_id])
      .map((f) => ({ ...f, cantidad: guardado[f.vale_salida_responsable_id] ? cantidadTexto(guardado[f.vale_salida_responsable_id].cantidad) : '', comentario: guardado[f.vale_salida_responsable_id]?.comentario || '' }))
  } catch (e) {
    filas.value = []
    ElMessage.error(e?.response?.data?.errors?.vale_salida_id?.[0] || e?.response?.data?.message || 'No se pudo leer lo que falta devolver.')
  }
}

async function cargar() {
  cargando.value = true
  try {
    op.value = await opcionesEntrada()
    if (valeId.value) {
      vale.value = (await verEntrada(valeId.value)).data
      empleadoId.value = vale.value.mi_empleado_id
      salidaId.value = vale.value.vale_salida_id
      salida.value = vale.value.salida
      observaciones.value = vale.value.observaciones || ''
    } else {
      // ?salida=ID: viene del vale de salida (botón «Hacer vale de entrada»).
      const pedida = Number(route.query.salida) || null
      const l = pedida ? lugaresConSalidas.value.find((x) => x.salidas.some((s) => s.id === pedida)) : lugaresConSalidas.value.length === 1 ? lugaresConSalidas.value[0] : null
      if (l) {
        empleadoId.value = l.empleado_id
        await nextTick()
        salidaId.value = pedida && l.salidas.some((s) => s.id === pedida) ? pedida : l.salidas.length === 1 ? l.salidas[0].id : null
      }
    }
    await cargarPendientes()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir el vale de entrada.')
  } finally {
    cargando.value = false
    marcarGuardado()
  }
}

watch(empleadoId, () => {
  if (vale.value || cargando.value) return
  const s = lugar.value?.salidas || []
  salidaId.value = s.length === 1 ? s[0].id : null
})
watch(salidaId, () => {
  if (vale.value || cargando.value) return
  cargarPendientes()
})

function devolverTodo() {
  for (const f of filas.value) f.cantidad = cantidadTexto(f.por_devolver)
}

const err = (i, campo) => {
  // Los errores vienen con el índice de lo que se mandó (solo las filas con cantidad).
  const enviados = filas.value.filter((f) => String(f.cantidad).trim() !== '' && Number(f.cantidad) !== 0)
  const k = enviados.indexOf(filas.value[i])
  return k < 0 ? null : errores.value[`items.${k}.${campo}`]
}

async function enviar(solicitar) {
  if (totalDevuelve.value <= 0) return ElMessage.warning('Escribe cuánto devuelve al menos un responsable.')
  if (solicitar) {
    try {
      await ElMessageBox.confirm(`¿Solicitar el vale de entrada (${tipoPrevisto.value.toLowerCase()})? Después ya no se puede cambiar (solo anular mientras el almacén no lo reciba).`,
        'Solicitar vale de entrada', { confirmButtonText: 'Solicitar', cancelButtonText: 'Volver', type: 'info' })
    } catch {
      return
    }
  }
  guardando.value = true
  errores.value = {}
  try {
    const datos = { ...datosParaApi(), solicitar }
    const r = vale.value ? await guardarEntrada(vale.value.id, datos) : await crearEntrada({ ...datos, vale_salida_id: salidaId.value })
    const eraNuevo = !vale.value
    vale.value = r.data
    observaciones.value = r.data.observaciones || ''
    if (r.data.estado === 'borrador') await cargarPendientes()
    marcarGuardado()
    ElMessage.success(r.message)
    if (eraNuevo) {
      await nextTick()
      router.replace({ name: 'empleado-vale-entrada', params: { id: r.data.id } })
    }
  } catch (e) {
    const errs = e?.response?.data?.errors
    if (errs) {
      errores.value = Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0]]))
      ElMessage.error(errs.vale?.[0] || errs.items?.[0] || errs.vale_salida_id?.[0] || errs.empleado_id?.[0] || errs.observaciones?.[0] || 'Revisa las filas marcadas en rojo.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
    }
  } finally {
    guardando.value = false
  }
}

async function borrar() {
  try {
    await ElMessageBox.confirm('¿Borrar este vale de entrada guardado? No se podrá recuperar.', 'Borrar vale', { confirmButtonText: 'Borrar', cancelButtonText: 'Volver', type: 'warning' })
    await borrarEntrada(vale.value.id)
    marcarGuardado()
    filas.value = []
    ElMessage.success('Vale de entrada borrado.')
    router.push({ name: 'empleado-vales-entrada' })
  } catch (e) {
    if (e !== 'cancel') ElMessage.error(e?.response?.data?.errors?.vale?.[0] || e?.response?.data?.message || 'No se pudo borrar.')
  }
}

async function anular() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Anular el vale de entrada ${vale.value.numero}? Escribe el motivo.`, 'Anular vale de entrada', {
      confirmButtonText: 'Anular', cancelButtonText: 'Volver', inputValidator: (v) => !!v?.trim() || 'Escribe el motivo.',
    }))
  } catch {
    return
  }
  try {
    const r = await anularEntrada(vale.value.id, motivo)
    vale.value = r.data
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.vale?.[0] || e?.response?.data?.message || 'No se pudo anular.')
  }
}

const imprimir = () => abrirPdf(() => pdfEntrada(vale.value.id), `vale-entrada-${vale.value.numero}.pdf`).catch(() => ElMessage.error('No se pudo abrir el PDF.'))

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
          Vale de entrada <span v-if="vale?.numero" data-numero-entrada>N.° {{ vale.numero }}</span>
          <el-tag v-if="vale?.tipo_texto" size="small" class="ml-1" :type="vale.tipo === 'total' ? 'success' : 'warning'" data-tipo-entrada>{{ vale.tipo_texto }}</el-tag>
        </h2>
        <p v-if="editable" class="text-sm text-gray-500">Elige el vale de salida retornable y escribe cuánto devuelve cada responsable. Lo que no devuelve ahora sigue a su cargo.</p>
      </div>
      <div class="flex-1" />
      <el-tag v-if="vale" :type="ESTADO_ENTRADA_TIPO[vale.estado]" data-estado-entrada>{{ vale.estado_texto }}</el-tag>
      <el-button v-if="vale?.numero" :icon="Printer" data-boton="pdf-entrada" @click="imprimir">Vale A5</el-button>
      <el-button :icon="Back" @click="router.push({ name: 'empleado-vales-entrada' })">Vales de entrada</el-button>
    </div>

    <div v-loading="cargando" class="space-y-3">
      <el-empty v-if="!cargando && !vale && !lugaresConSalidas.length" description="Tu área no tiene herramientas por devolver (vales de salida retornables ya entregados)." />

      <template v-else>
        <el-alert v-if="editable && esDigitador" type="warning" show-icon :closable="false" data-aviso="digitador" title="En este lugar eres DIGITADOR: solo guardas el vale; lo solicita el jefe de tu área." />
        <el-alert v-if="vale?.estado === 'por_autorizar'" type="info" show-icon :closable="false" :title="`Espera la autorización de ${vale.autoriza_area}.`" />
        <el-alert v-if="vale?.estado === 'por_recibir'" type="success" show-icon :closable="false" data-aviso="por-recibir"
          :title="(vale.autorizado_nombre ? `Autorizado por ${vale.autorizado_nombre}. ` : 'Solicitado. ') + 'Lleva las herramientas al almacén con el vale impreso: el almacenero lo recibirá.'" />
        <el-alert v-if="vale?.estado === 'recibido'" type="success" show-icon :closable="false" data-aviso="recibido" :title="`Recibido por ${vale.recibido_nombre} el ${fechaCorta(vale.fecha_devolucion)}.`" />
        <el-alert v-if="vale?.estado === 'rechazado'" type="error" show-icon :closable="false" data-aviso="rechazado" :title="`Rechazado por ${vale.rechazado_nombre}: ${vale.motivo_rechazo}`" />
        <el-alert v-if="vale?.estado === 'anulado'" type="info" show-icon :closable="false" data-aviso="anulado" :title="`Anulado por ${vale.anulado_nombre}: ${vale.motivo_anulacion}`" />

        <!-- Cabecera -->
        <section class="bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 p-4 grid grid-cols-1 md:grid-cols-4 gap-3 text-sm">
          <div>
            <div class="text-xs text-gray-500 mb-1">Devuelve (área · obra)</div>
            <el-select v-if="!vale" v-model="empleadoId" placeholder="Elige" class="w-full" data-campo="lugar-entrada">
              <el-option v-for="l in lugaresConSalidas" :key="l.empleado_id" :value="l.empleado_id" :label="`${l.area} — ${l.proyecto.codigo}${l.digitador ? ' (digitador)' : ''}`" />
            </el-select>
            <div v-else class="font-semibold">{{ vale.area }} — {{ vale.proyecto.codigo }}</div>
          </div>
          <div>
            <div class="text-xs text-gray-500 mb-1">Vale de salida retornable</div>
            <el-select v-if="!vale" v-model="salidaId" placeholder="Elige" class="w-full" :disabled="!lugar" data-campo="vale-salida">
              <el-option v-for="s in lugar?.salidas || []" :key="s.id" :value="s.id" :label="`N.° ${s.numero} · ${s.almacen}`">
                <span>N.° {{ s.numero }} · {{ s.almacen }}</span>
                <span class="text-xs text-gray-400 ml-2">devolver el {{ fechaCorta(s.fecha_devolucion) }}</span>
              </el-option>
            </el-select>
            <div v-else class="font-semibold" data-vale-salida>N.° {{ vale.salida.numero }} · {{ vale.almacen.codigo }}</div>
          </div>
          <div v-if="salida">
            <div class="text-xs text-gray-500 mb-1">Debía devolverse el</div>
            <div class="font-semibold" :class="salida.fecha_devolucion < hoyLima() && editable ? 'text-red-600' : ''">{{ fechaCorta(salida.fecha_devolucion) }}</div>
          </div>
          <div v-if="editable && filas.length">
            <div class="text-xs text-gray-500 mb-1">Tipo (lo decide el sistema)</div>
            <el-tag :type="tipoPrevisto === 'Total' ? 'success' : 'warning'" data-tipo-previsto>{{ tipoPrevisto }}</el-tag>
          </div>
          <div class="md:col-span-2">
            <div class="text-xs text-gray-500 mb-1">Comentario</div>
            <el-input v-if="editable" v-model="observaciones" maxlength="300" placeholder="Opcional" data-campo="comentario-entrada" />
            <div v-else>{{ vale.observaciones || '—' }}</div>
          </div>
          <template v-if="vale">
            <div v-if="vale.numero"><span class="text-gray-500">Solicitante:</span> {{ vale.solicitante_nombre }}</div>
            <div v-if="vale.digitado_por_nombre || (vale.estado === 'borrador' && vale.creado_nombre)"><span class="text-gray-500">Digitado por:</span> {{ vale.digitado_por_nombre || vale.creado_nombre }}</div>
            <div v-if="vale.solicitado_en"><span class="text-gray-500">Solicitado:</span> {{ fechaCorta(vale.solicitado_en) }}</div>
            <div v-if="vale.formato_version"><span class="text-gray-500">Formato:</span> versión {{ vale.formato_version }}<template v-if="vale.formato_fecha"> · {{ fechaCorta(vale.formato_fecha) }}</template></div>
          </template>
        </section>

        <!-- Editable: lo que devuelve cada trabajador -->
        <template v-if="editable">
          <el-table :data="filas" border size="small" :empty-text="salidaId ? 'Nadie tiene herramientas por devolver de este vale.' : 'Elige el vale de salida.'" data-tabla="devolver">
            <el-table-column label="Ítem" prop="item" width="55" align="center" />
            <el-table-column label="Herramienta" min-width="220">
              <template #default="{ row }">
                <div class="font-medium">{{ row.descripcion }} <el-tag v-if="row.es_reposicion" size="small" type="warning" effect="plain">Reposición</el-tag></div>
                <div class="text-xs text-gray-500"><span v-if="row.codigo">{{ row.codigo }} · </span><span v-if="row.codigo_inventario">Cód. inv. {{ row.codigo_inventario }} · </span>Ubic. {{ row.ubicacion || '—' }}</div>
              </template>
            </el-table-column>
            <el-table-column label="U.M." prop="unidad" width="60" />
            <el-table-column label="Responsable" min-width="170">
              <template #default="{ row }"><strong>{{ row.trabajador_codigo }}</strong> {{ row.trabajador_nombre }}</template>
            </el-table-column>
            <el-table-column label="Recibió" width="75" align="right">
              <template #default="{ row }">{{ cantidadTexto(row.entregado) }}</template>
            </el-table-column>
            <el-table-column label="Ya devolvió" width="90" align="right">
              <template #default="{ row }">
                {{ cantidadTexto(row.devuelto) }}
                <div v-if="Number(row.en_tramite) > 0" class="text-xs text-amber-600">+{{ cantidadTexto(row.en_tramite) }} en trámite</div>
              </template>
            </el-table-column>
            <el-table-column label="Por devolver" width="95" align="right">
              <template #default="{ row }"><strong>{{ cantidadTexto(row.por_devolver) }}</strong></template>
            </el-table-column>
            <el-table-column label="Devuelve ahora" width="120">
              <template #default="{ row, $index }">
                <el-input v-model="row.cantidad" inputmode="decimal" size="small" :class="{ 'is-error': err($index, 'cantidad') }" :data-devuelve="row.trabajador_codigo + '-' + row.item" @input="errores = {}" />
                <div v-if="err($index, 'cantidad')" class="text-xs text-red-600 leading-tight mt-0.5" :data-error-fila="$index">{{ err($index, 'cantidad') }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Comentario" min-width="160">
              <template #default="{ row }">
                <el-input v-model="row.comentario" maxlength="300" size="small" placeholder="Opcional" :data-comentario-fila="row.trabajador_codigo + '-' + row.item" />
              </template>
            </el-table-column>
          </el-table>

          <div class="flex flex-wrap items-center gap-2">
            <el-button plain :icon="Finished" :disabled="!filas.length" data-boton="devolver-todo" @click="devolverTodo">Devolver todo</el-button>
            <span class="text-sm text-gray-500">Devuelve en total: <strong>{{ cantidadTexto(totalDevuelve) }}</strong></span>
            <div class="flex-1" />
            <el-button v-if="vale" type="danger" plain :icon="Delete" data-boton="borrar-entrada" @click="borrar">Borrar</el-button>
            <el-button :icon="Document" :loading="guardando" :disabled="!salidaId" data-boton="guardar-entrada" @click="enviar(false)">Guardar</el-button>
            <el-button v-if="!esDigitador" type="success" :icon="Check" :loading="guardando" :disabled="!salidaId" data-boton="solicitar-entrada" @click="enviar(true)">Solicitar vale de entrada</el-button>
          </div>
        </template>

        <!-- Ya solicitado: lo devuelto y lo que anotó el almacén -->
        <template v-else>
          <el-table :data="vale.items" border size="small" data-tabla="items-entrada">
            <el-table-column label="Ítem" prop="item" width="55" align="center" />
            <el-table-column label="Herramienta" min-width="220">
              <template #default="{ row }">
                <div class="font-medium">{{ row.descripcion }}</div>
                <div class="text-xs text-gray-500">Ítem {{ row.salida_item }} del vale de salida<span v-if="row.codigo_inventario"> · Cód. inv. {{ row.codigo_inventario }}</span></div>
              </template>
            </el-table-column>
            <el-table-column label="U.M." prop="unidad" width="60" />
            <el-table-column label="Responsable" min-width="160">
              <template #default="{ row }"><strong>{{ row.trabajador_codigo }}</strong> {{ row.trabajador_nombre }}</template>
            </el-table-column>
            <el-table-column label="Devuelve" width="85" align="right">
              <template #default="{ row }">{{ cantidadTexto(row.cantidad) }}</template>
            </el-table-column>
            <el-table-column label="Comentario" min-width="140" prop="comentario" />
            <el-table-column v-if="vale.estado === 'recibido'" label="Llegó" width="70" align="right">
              <template #default="{ row }"><strong :data-llego="row.trabajador_codigo">{{ cantidadTexto(row.cantidad_recibida) }}</strong></template>
            </el-table-column>
            <el-table-column v-if="vale.estado === 'recibido'" label="Estado de ingreso" min-width="170">
              <template #default="{ row }">
                <template v-if="row.condicion">
                  {{ row.estado_material_texto }} · <el-tag size="small" :type="CONDICION_TIPO[row.condicion]" :data-condicion="row.trabajador_codigo">{{ row.condicion_texto }}</el-tag>
                  <div v-if="row.ubicacion" class="text-xs text-gray-500">Ubic. {{ row.ubicacion }}</div>
                </template>
                <div v-if="row.comentario_almacen" class="text-xs text-gray-600">Almacén: {{ row.comentario_almacen }}</div>
                <div v-if="row.reposicion" class="text-xs text-amber-700" :data-reposicion="row.trabajador_codigo">Repuesto con el ítem {{ row.reposicion.item }} del vale de salida{{ row.reposicion.codigo_inventario ? ` (cód. ${row.reposicion.codigo_inventario})` : '' }}</div>
              </template>
            </el-table-column>
          </el-table>
          <div v-if="vale.observaciones_almacen" class="text-sm"><span class="text-gray-500">Observaciones del almacén:</span> {{ vale.observaciones_almacen }}</div>
          <div v-if="vale.puede?.anular" class="flex">
            <div class="flex-1" />
            <el-button type="danger" plain :icon="CircleClose" data-boton="anular-entrada" @click="anular">Anular vale de entrada</el-button>
          </div>
        </template>
      </template>
    </div>
  </EmpleadoLayout>
</template>
