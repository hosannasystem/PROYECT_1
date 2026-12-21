<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRouter, useRoute, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Delete, Check, Back, Document, CircleClose } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesRequerimiento, buscarMateriales, crearRequerimiento, verGuardado, crearGuardado, corregirGuardado, descartarGuardado } from '@/api/misRequerimientos'
import { fechaCorta } from '@/utils/requerimiento'

/**
 * Nuevo requerimiento (modelo de la empresa):
 * - cabecera: el lugar desde donde pide (área y proyecto), el tipo; el
 *   número y la fecha los pone el sistema al guardar;
 * - detalle: en MATERIALES cada ítem se elige del catálogo o se escribe a
 *   mano; en SERVICIOS se escribe a mano. Centro de costo, por ahora, a mano.
 * Al guardar queda «Pendiente de aprobación».
 *
 * DIGITADOR: si el lugar elegido es de digitador, el botón es «Guardar»
 * (no se envía: lo envía el jefe de su área). Con ?guardado=ID se abre lo
 * que guardó un digitador: el digitador lo corrige y vuelve a guardar; el
 * jefe lo corrige y lo ENVÍA (o lo descarta).
 */
const router = useRouter()
const route = useRoute()
const guardadoAbierto = ref(null) // requerimiento guardado por un digitador (?guardado=ID)
const cargando = ref(true)
const guardando = ref(false)
const guardado = ref(false)
const op = ref({ lugares: [], tipos: [], unidades: [], fases: [], hoy: '', maximo_items: 200 })
const empleadoId = ref(null)
const tipoId = ref(null)
const filas = ref([])
const errores = ref({}) // { campo | `items.N.campo`: mensaje }
let clave = 1

const lugar = computed(() => op.value.lugares.find((l) => l.empleado_id === empleadoId.value))
const tipo = computed(() => op.value.tipos.find((t) => t.id === tipoId.value))
const esMaterial = computed(() => tipo.value?.clase === 'material')
const textoLugar = (l) => (l.proyecto ? `${l.area} — ${l.proyecto.codigo} (${l.proyecto.nombre})` : `${l.area} — Oficina central`)
const formato = (n) => String(n ?? '').padStart(4, '0')

function filaNueva() {
  return { _key: clave++, modo: 'catalogo', material_id: null, _material: null, _opciones: [], _buscando: false, descripcion: '', unidad_medida_id: null, cantidad: '', centro_costo: '', observaciones: '', fase_proyecto_id: null }
}

async function cargar() {
  cargando.value = true
  try {
    op.value = await opcionesRequerimiento()
    if (op.value.lugares.length === 1) empleadoId.value = op.value.lugares[0].empleado_id
    filas.value = [filaNueva()]
    if (route.query.guardado) await abrirGuardado(Number(route.query.guardado))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el formulario.')
  } finally {
    cargando.value = false
  }
}

/** Carga lo que guardó un digitador en el formulario. */
async function abrirGuardado(id) {
  const g = (await verGuardado(id)).data
  guardadoAbierto.value = g
  empleadoId.value = g.puede.enviar ? g.jefe_empleado_id : g.empleado_id
  tipoId.value = g.tipo_requerimiento_id
  const deItems = g.items.map((i) => ({
    ...filaNueva(),
    modo: i.material_id ? 'catalogo' : 'mano',
    material_id: i.material_id,
    _material: i.material,
    _opciones: i.material ? [i.material] : [],
    descripcion: i.material_id ? '' : i.descripcion || '',
    unidad_medida_id: i.material ? i.material.unidad_medida_id : i.unidad_medida_id,
    cantidad: i.cantidad ?? '',
    centro_costo: i.centro_costo || '',
    observaciones: i.observaciones || '',
    fase_proyecto_id: i.fase_proyecto_id,
  }))
  filas.value = deItems.length ? deItems : [filaNueva()]
  firmaAbierta.value = JSON.stringify(paraGuardar())
}

const esDigitador = computed(() => !!lugar.value?.digitador && !guardadoAbierto.value?.puede?.enviar)
const esJefeRevisando = computed(() => !!guardadoAbierto.value?.puede?.enviar)
const soloVer = computed(() => !!guardadoAbierto.value && !guardadoAbierto.value.puede.editar)
const lugaresElegibles = computed(() => (guardadoAbierto.value ? op.value.lugares.filter((l) => l.empleado_id === empleadoId.value) : op.value.lugares))

/** Lo que se guarda (sin revisar): todas las filas con algo escrito. */
const paraGuardar = () => ({ tipo_requerimiento_id: tipoId.value || null, items: filas.value.filter((f) => !filaVacia(f)).map(paraApi) })

async function guardarDigitador() {
  guardando.value = true
  try {
    if (guardadoAbierto.value) await corregirGuardado(guardadoAbierto.value.id, paraGuardar())
    else await crearGuardado({ empleado_id: empleadoId.value, ...paraGuardar() })
    guardado.value = true
    const jefes = lugar.value?.jefes?.length ? lugar.value.jefes.join(' o ') : 'el jefe de tu área'
    ElMessage.success(esJefeRevisando.value ? 'Corrección guardada (todavía no se envió).' : `Requerimiento guardado. Lo revisará y enviará: ${jefes}.`)
    router.push({ name: 'empleado-requerimientos-guardados', query: { vista: esJefeRevisando.value ? 'revisar' : 'mios' } })
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

async function descartar() {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Descartar lo que guardó ${guardadoAbierto.value.empleado_nombre}? Escribe el motivo (lo verá).`, 'Descartar', {
      confirmButtonText: 'Descartar',
      cancelButtonText: 'Volver',
      inputValidator: (v) => !!v?.trim() || 'Escribe el motivo.',
    }))
  } catch {
    return
  }
  try {
    await descartarGuardado(guardadoAbierto.value.id, motivo)
    guardado.value = true
    ElMessage.success('Descartado.')
    router.push({ name: 'empleado-requerimientos-guardados', query: { vista: 'revisar' } })
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo descartar.')
  }
}

function agregarItem() {
  if (filas.value.length >= op.value.maximo_items) return ElMessage.warning(`Máximo ${op.value.maximo_items} ítems.`)
  filas.value.push(filaNueva())
}
function quitar(fila) {
  filas.value = filas.value.filter((f) => f !== fila)
  if (!filas.value.length) filas.value.push(filaNueva())
}

function cambiarModo(fila, modo) {
  fila.modo = modo
  fila.material_id = null
  fila._material = null
  if (modo === 'mano') fila.unidad_medida_id = null
}

async function buscar(fila, texto) {
  fila._buscando = true
  try {
    fila._opciones = (await buscarMateriales(texto)).data
  } catch {
    fila._opciones = []
  } finally {
    fila._buscando = false
  }
}

function elegirMaterial(fila, id) {
  const m = fila._opciones.find((o) => o.id === id)
  fila._material = m || null
  fila.unidad_medida_id = m?.unidad_medida_id || null
}

const unidadTexto = (id) => op.value.unidades.find((u) => u.id === id)?.nombre || ''

function alCambiarTipo() {
  // En servicios todo se escribe a mano.
  if (!esMaterial.value) filas.value.forEach((f) => f.modo === 'catalogo' && cambiarModo(f, 'mano'))
  else filas.value.forEach((f) => !f.descripcion && !f.material_id && (f.modo = 'catalogo'))
}

const filaVacia = (f) => !f.material_id && !f.descripcion.trim() && !String(f.cantidad).trim() && !f.centro_costo.trim() && !f.observaciones.trim()
const firmaAbierta = ref(null) // cómo llegó lo guardado: si no se tocó, salir no pregunta
const hayCambios = computed(() => {
  if (guardado.value) return false
  if (guardadoAbierto.value) return guardadoAbierto.value.puede.editar && JSON.stringify(paraGuardar()) !== firmaAbierta.value
  return !!(tipoId.value || filas.value.some((f) => !filaVacia(f)))
})

function paraApi(f) {
  return {
    material_id: f.modo === 'catalogo' ? f.material_id : null,
    descripcion: f.modo === 'mano' ? f.descripcion : null,
    unidad_medida_id: f.unidad_medida_id,
    cantidad: String(f.cantidad).replace(',', '.'),
    centro_costo: f.centro_costo || null,
    observaciones: f.observaciones || null,
    fase_proyecto_id: f.fase_proyecto_id || null,
  }
}

async function guardar() {
  errores.value = {}
  const enviar = filas.value.filter((f) => !filaVacia(f))
  if (!enviar.length) {
    errores.value = { items: 'Agrega al menos un ítem.' }
    return
  }
  const aprobador = lugar.value?.aprobadores?.join(' → ') || ''
  try {
    await ElMessageBox.confirm(
      `Se enviará el requerimiento con ${enviar.length} ${enviar.length === 1 ? 'ítem' : 'ítems'}${aprobador ? ` para que lo apruebe: ${aprobador}` : ''}. Después ya no podrás cambiarlo (sí anularlo mientras esté pendiente).`,
      'Enviar requerimiento',
      { confirmButtonText: 'Enviar', cancelButtonText: 'Revisar', type: 'info' }
    )
  } catch {
    return
  }
  guardando.value = true
  try {
    const { data } = await crearRequerimiento({ empleado_id: empleadoId.value, tipo_requerimiento_id: tipoId.value, items: enviar.map(paraApi), ...(guardadoAbierto.value ? { borrador_id: guardadoAbierto.value.id } : {}) })
    guardado.value = true
    ElMessage.success(`Requerimiento ${data.numero} enviado.`)
    router.push({ name: 'empleado-mis-requerimientos', query: { ver: data.id } })
  } catch (e) {
    if (e?.response?.status === 422) {
      const lista = e.response.data.errors || {}
      const mapa = {}
      for (const [k, v] of Object.entries(lista)) {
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
    }
  } finally {
    guardando.value = false
  }
}
const err = (fila, campo) => errores.value[`${fila._key}.${campo}`]

onBeforeRouteLeave(async () => {
  if (!hayCambios.value) return true
  try {
    await ElMessageBox.confirm('Tienes un requerimiento sin enviar. ¿Salir de todas formas?', 'Sin enviar', { confirmButtonText: 'Salir', cancelButtonText: 'Quedarme', type: 'warning' })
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
  <EmpleadoLayout>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">{{ guardadoAbierto ? (esJefeRevisando ? 'Revisar requerimiento guardado' : 'Requerimiento guardado') : 'Nuevo requerimiento' }}</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          Llena la cabecera y los ítems. El número y la fecha los pone el sistema al enviarlo.
        </p>
      </div>
      <el-button :icon="Back" @click="router.push({ name: 'empleado-mis-requerimientos' })">Mis requerimientos</el-button>
    </div>

    <div v-loading="cargando" class="space-y-4">
      <el-alert v-if="guardadoAbierto && esJefeRevisando" type="info" show-icon :closable="false" data-aviso="revisar"
        :title="`Lo guardó ${guardadoAbierto.empleado_nombre} (digitador de tu área). Revísalo, corrige lo que haga falta y envíalo, o descártalo.`" />
      <el-alert v-else-if="soloVer" type="info" show-icon :closable="false" data-aviso="cerrado"
        :title="guardadoAbierto.estado === 'enviado' ? `Ya fue enviado por ${guardadoAbierto.revisado_nombre} como requerimiento ${guardadoAbierto.requerimiento?.numero}.` : `Fue descartado por ${guardadoAbierto.revisado_nombre}: ${guardadoAbierto.motivo_descarte}`" />
      <el-alert v-else-if="esDigitador" type="warning" show-icon :closable="false" data-aviso="digitador"
        :title="lugar.jefes.length ? `En este lugar eres DIGITADOR: solo guardas el requerimiento; lo revisa y lo envía: ${lugar.jefes.join(' o ')}.` : 'En este lugar eres DIGITADOR, pero nadie más de tu área puede enviarlo. Avisa al gerente.'" />
      <!-- Cabecera -->
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <div class="etiqueta">Pido desde (área y lugar)</div>
            <el-select v-model="empleadoId" placeholder="Elige" class="w-full" :disabled="!!guardadoAbierto" :class="{ 'con-error': errores.empleado_id }">
              <el-option v-for="l in lugaresElegibles" :key="l.empleado_id" :label="textoLugar(l)" :value="l.empleado_id" />
            </el-select>
            <div v-if="errores.empleado_id" class="msg-error">{{ errores.empleado_id }}</div>
          </div>
          <div>
            <div class="etiqueta">Tipo de requerimiento</div>
            <el-select v-model="tipoId" placeholder="Elige" class="w-full" :class="{ 'con-error': errores.tipo_requerimiento_id }" @change="alCambiarTipo">
              <el-option v-for="t in op.tipos" :key="t.id" :label="t.nombre" :value="t.id" />
            </el-select>
            <div v-if="errores.tipo_requerimiento_id" class="msg-error">{{ errores.tipo_requerimiento_id }}</div>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <div class="etiqueta">Número</div>
              <div class="dato font-mono">····-{{ lugar ? formato(lugar.codigo_area) : '····' }}-{{ (op.hoy || '').slice(0, 4) }}</div>
            </div>
            <div>
              <div class="etiqueta">Fecha</div>
              <div class="dato">{{ fechaCorta(op.hoy) }}</div>
            </div>
          </div>
        </div>
        <div v-if="lugar" class="mt-3 text-sm text-gray-600 dark:text-gray-300 flex flex-wrap gap-x-6 gap-y-1">
          <span><strong>Requerimiento:</strong> {{ lugar.proyecto ? 'PROYECTO' : 'CORPORATIVO' }}</span>
          <span v-if="lugar.proyecto"><strong>Proyecto:</strong> {{ lugar.proyecto.codigo }} — {{ lugar.proyecto.nombre }}</span>
          <span><strong>Área:</strong> {{ lugar.area }} ({{ formato(lugar.codigo_area) }})</span>
          <span v-if="guardadoAbierto"><strong>Digitado por:</strong> {{ guardadoAbierto.empleado_nombre }}</span>
          <span v-if="lugar.aprobadores.length"><strong>Aprueba:</strong> {{ lugar.aprobadores.join(' → ') }}</span>
          <span v-else class="text-red-500">El gerente aún no configuró quién aprueba: no se podrá enviar.</span>
        </div>
        <div v-if="tipo" class="mt-1 text-xs text-gray-500">
          {{ esMaterial ? 'Materiales: elige cada ítem del catálogo o escríbelo a mano si no está.' : 'Servicios: escribe cada ítem a mano.' }}
        </div>
      </section>

      <!-- Detalle -->
      <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
        <el-table :data="filas" row-key="_key" border class="tabla-excel" size="small">
          <el-table-column label="Ítem" width="56" align="center">
            <template #default="{ $index }">{{ $index + 1 }}</template>
          </el-table-column>
          <el-table-column label="Descripción" min-width="320">
            <template #default="{ row }">
              <template v-if="row.modo === 'catalogo' && esMaterial">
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
                    <span class="text-xs text-gray-400 ml-1">({{ m.unidad }})</span>
                  </el-option>
                </el-select>
                <el-button link type="primary" size="small" @click="cambiarModo(row, 'mano')">No está en el catálogo: escribir a mano</el-button>
              </template>
              <template v-else>
                <el-input
                  v-model="row.descripcion"
                  maxlength="300"
                  :placeholder="esMaterial ? 'Ej.: PALANAS' : 'Ej.: SERVICIO DE TOPOGRAFÍA'"
                  :class="{ 'con-error': err(row, 'descripcion') }"
                  @input="row.descripcion = row.descripcion.toUpperCase()"
                />
                <el-button v-if="esMaterial" link type="primary" size="small" @click="cambiarModo(row, 'catalogo')">Elegir del catálogo</el-button>
              </template>
              <div v-if="err(row, 'material_id') || err(row, 'descripcion')" class="msg-error">{{ err(row, 'material_id') || err(row, 'descripcion') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Unidad de medida" width="160">
            <template #default="{ row }">
              <span v-if="row.modo === 'catalogo' && esMaterial" class="text-gray-500">{{ unidadTexto(row.unidad_medida_id) || row._material?.unidad || '—' }}</span>
              <template v-else>
                <el-select v-model="row.unidad_medida_id" filterable placeholder="Elige" :class="{ 'con-error': err(row, 'unidad_medida_id') }">
                  <el-option v-for="u in op.unidades" :key="u.id" :label="u.nombre" :value="u.id" />
                </el-select>
                <div v-if="err(row, 'unidad_medida_id')" class="msg-error">{{ err(row, 'unidad_medida_id') }}</div>
              </template>
            </template>
          </el-table-column>
          <el-table-column label="Cantidad" width="110">
            <template #default="{ row }">
              <el-input
                v-model="row.cantidad"
                inputmode="decimal"
                placeholder="0"
                :class="{ 'con-error': err(row, 'cantidad') }"
                @input="row.cantidad = String(row.cantidad).replace(/[^0-9.,]/g, '')"
              />
              <div v-if="err(row, 'cantidad')" class="msg-error">{{ err(row, 'cantidad') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Centro de costo" width="140">
            <template #default="{ row }">
              <el-input v-model="row.centro_costo" maxlength="50" placeholder="Ej.: M1" :class="{ 'con-error': err(row, 'centro_costo') }" @input="row.centro_costo = row.centro_costo.toUpperCase()" />
              <div v-if="err(row, 'centro_costo')" class="msg-error">{{ err(row, 'centro_costo') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Observaciones" min-width="180">
            <template #default="{ row }">
              <el-input v-model="row.observaciones" maxlength="300" :class="{ 'con-error': err(row, 'observaciones') }" @input="row.observaciones = row.observaciones.toUpperCase()" />
              <div v-if="err(row, 'observaciones')" class="msg-error">{{ err(row, 'observaciones') }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Fase" width="150">
            <template #default="{ row }">
              <el-select v-model="row.fase_proyecto_id" clearable placeholder="—" :class="{ 'con-error': err(row, 'fase_proyecto_id') }">
                <el-option v-for="f in op.fases" :key="f.id" :label="`${f.codigo} · ${f.nombre}`" :value="f.id" />
              </el-select>
              <div v-if="err(row, 'fase_proyecto_id')" class="msg-error">{{ err(row, 'fase_proyecto_id') }}</div>
            </template>
          </el-table-column>
          <el-table-column width="52" align="center">
            <template #default="{ row }">
              <el-tooltip content="Quitar ítem" placement="left">
                <el-button :icon="Delete" circle size="small" type="danger" plain @click="quitar(row)" />
              </el-tooltip>
            </template>
          </el-table-column>
        </el-table>
      </section>

      <div v-if="errores.items" class="msg-error">{{ errores.items }}</div>
      <div class="flex flex-wrap items-center gap-2">
        <template v-if="!soloVer">
          <el-button type="primary" :icon="Plus" :disabled="cargando" @click="agregarItem">Agregar ítem</el-button>
          <template v-if="esDigitador">
            <el-button type="success" :icon="Document" :loading="guardando" :disabled="!empleadoId" data-boton="guardar-digitador" @click="guardarDigitador">Guardar</el-button>
            <span class="text-sm text-gray-500">Solo se guarda: todavía no se envía para aprobación.</span>
          </template>
          <template v-else>
            <el-button type="success" :icon="Check" :loading="guardando" :disabled="!empleadoId || !tipoId" data-boton="enviar" @click="guardar">Enviar requerimiento</el-button>
            <template v-if="esJefeRevisando">
              <el-button :icon="Document" :loading="guardando" data-boton="guardar-correccion" @click="guardarDigitador">Guardar corrección</el-button>
              <el-button type="danger" plain :icon="CircleClose" data-boton="descartar" @click="descartar">Descartar</el-button>
            </template>
            <span v-if="!empleadoId || !tipoId" class="text-sm text-gray-500">Elige el lugar y el tipo para poder enviarlo.</span>
          </template>
        </template>
        <el-button v-else :icon="Back" @click="router.push({ name: 'empleado-requerimientos-guardados' })">Volver a los guardados</el-button>
      </div>
    </div>
  </EmpleadoLayout>
</template>

<style scoped>
.etiqueta {
  background: #a6a6a6;
  color: #fff;
  font-weight: 600;
  font-size: 12px;
  padding: 1px 6px;
  margin-bottom: 4px;
}
.dato {
  padding: 4px 6px;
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
