<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Edit, Brush, Delete, Check, Close, Plus, Promotion, MagicStick, FolderOpened, Back, Lock, Download, Upload } from '@element-plus/icons-vue'
import TablaRooster from './TablaRooster.vue'
import EstadoAreas from './EstadoAreas.vue'
import { opcionesRooster, listaRoosters, crearRooster, verRooster, guardarRooster, cicloRooster, enviarRooster, eliminarRooster, cerrarRooster, excelRooster, importarRooster } from '@/api/roosters'
import { estiloLetra, fechaCorta, TIPO_ESTADO } from '@/utils/rooster'
import { errorDe } from '@/utils/trasladoAlmacen'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * «Rooster» de Recursos Humanos (hoja «11. ROOSTER»): se elige el proyecto y
 * el régimen (CIVIL / COMÚN); salen sus roosters y se crea uno nuevo con
 * DESDE-HASTA. Con «Editar» se llenan las casillas con un pincel de letra;
 * «Llenar con el ciclo» pone las letras del 14X7, 5X2… en las vacías.
 * Luego se envía a las áreas del proyecto.
 */
const cargando = ref(true)
const opciones = ref(null)
const proyectoId = ref(null)
const regimen = ref('construccion_civil')
const lista = ref([])
const cargandoLista = ref(false)
const datos = ref(null)

const editando = ref(false)
const pincel = ref(null)
const pendientes = ref({})
const guardando = ref(false)
const cantidadPendientes = computed(() => Object.keys(pendientes.value).length)

onMounted(async () => {
  try {
    opciones.value = await opcionesRooster()
    proyectoId.value = opciones.value.proyectos[0]?.id ?? null // el watch carga la lista
  } catch (e) {
    if (e?.response?.status !== 403) ElMessage.error(errorDe(e, 'No se pudo cargar el rooster.'))
  } finally {
    cargando.value = false
  }
})

const sinGuardar = () => cantidadPendientes.value > 0
async function confirmarDescartar() {
  if (!sinGuardar()) return true
  try {
    await ElMessageBox.confirm(`Tienes ${cantidadPendientes.value} casilla(s) sin guardar. ¿Descartarlas?`, 'Cambios sin guardar', { confirmButtonText: 'Descartar', cancelButtonText: 'Seguir editando', type: 'warning' })
    return true
  } catch {
    return false
  }
}
onBeforeRouteLeave(() => confirmarDescartar())

async function cargarLista() {
  if (!proyectoId.value) return
  cargandoLista.value = true
  try {
    lista.value = (await listaRoosters(proyectoId.value, regimen.value)).roosters
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar la lista de roosters.'))
  } finally {
    cargandoLista.value = false
  }
}
watch([proyectoId, regimen], async () => {
  if (!(await confirmarDescartar())) return
  cerrar(true) // vuelve a la lista y la carga
})

function mostrar(r) {
  datos.value = r
  pendientes.value = {}
}
async function abrir(id) {
  if (!(await confirmarDescartar())) return
  try {
    mostrar(await verRooster(id))
    editando.value = false
    pincel.value = null
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir el rooster.'))
  }
}
async function cerrar(forzar = false) {
  if (!forzar && !(await confirmarDescartar())) return
  datos.value = null
  pendientes.value = {}
  editando.value = false
  cargarLista()
}

// ── Crear ──
const nuevo = ref(null) // { desde, hasta, creando, errores }
function abrirNuevo() {
  nuevo.value = { desde: '', hasta: '', creando: false, errores: {} }
}
const diasNuevo = computed(() => {
  const n = nuevo.value
  if (!n?.desde || !n?.hasta) return 0
  return Math.round((Date.parse(`${n.hasta}T00:00:00Z`) - Date.parse(`${n.desde}T00:00:00Z`)) / 86400000) + 1
})
async function crear() {
  if (!nuevo.value.desde || !nuevo.value.hasta) return ElMessage.warning('Elige DESDE y HASTA.')
  nuevo.value.creando = true
  nuevo.value.errores = {}
  try {
    const r = await crearRooster(proyectoId.value, regimen.value, nuevo.value.desde, nuevo.value.hasta)
    nuevo.value = null
    mostrar(r)
    editando.value = false
    ElMessage.success(r.message)
    cargarLista()
  } catch (e) {
    nuevo.value.errores = e?.response?.data?.errors || {}
    ElMessage.error({ message: errorDe(e, 'No se pudo crear el rooster.'), duration: 6000 })
  } finally {
    if (nuevo.value) nuevo.value.creando = false
  }
}

// ── Editar ──
const leyendaActiva = computed(() => (datos.value?.leyenda || []).filter((l) => l.activo))
const leyendaPorId = computed(() => Object.fromEntries((datos.value?.leyenda || []).map((l) => [l.id, l])))

function empezarEdicion() {
  if (datos.value.estado === 'revision') {
    ElMessage({ type: 'warning', message: 'Está en revisión: si cambias algo, el rooster queda «modificado» y el residente debe aprobarlo otra vez.', duration: 6000, showClose: true })
  }
  editando.value = true
  pincel.value = leyendaActiva.value[0]?.id ?? 'vaciar'
}
async function cancelarEdicion() {
  if (!(await confirmarDescartar())) return
  pendientes.value = {}
  editando.value = false
}

/** Casillas que manda la tabla (clic, arrastre, número del día o teclado): quedan pendientes. */
function ponerVarias(lista) {
  if (!editando.value) return
  const copia = { ...pendientes.value }
  for (const { fila, fecha, leyenda_id: nueva } of lista) {
    const clave = `${fila.id}|${fecha}`
    const guardada = fila.dias[fecha]?.leyenda_id ?? null
    if (nueva === guardada) delete copia[clave]
    else copia[clave] = { rooster_trabajador_id: fila.id, fecha, leyenda_id: nueva }
  }
  pendientes.value = copia
}

async function guardar() {
  if (!sinGuardar()) return ElMessage.info('No hay cambios por guardar.')
  guardando.value = true
  try {
    const r = await guardarRooster(datos.value.id, Object.values(pendientes.value))
    mostrar(r)
    editando.value = false
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error({ message: errorDe(e, 'No se pudo guardar el rooster.'), duration: 6000 })
  } finally {
    guardando.value = false
  }
}

// ── Llenar con el ciclo ──
const ciclo = ref(null)
function abrirCiclo() {
  if (sinGuardar()) return ElMessage.warning('Primero guarda (o cancela) los cambios pendientes.')
  const deCuenta = (c) => leyendaActiva.value.find((l) => l.cuenta === c)?.id ?? null
  ciclo.value = {
    modo: 'propio',
    leyenda_guardia_id: deCuenta('guardia'),
    leyenda_libre_id: deCuenta('libre'),
    rrhh_rooster_id: opciones.value.ciclos[0]?.id ?? null,
    inicio: datos.value.desde,
    trabajadores: [],
    llenando: false,
  }
}
async function llenarCiclo() {
  const c = ciclo.value
  if (!c.leyenda_guardia_id || !c.leyenda_libre_id) return ElMessage.warning('Elige la letra de los días de trabajo y la de los días libres.')
  const cuerpo = { modo: c.modo, leyenda_guardia_id: c.leyenda_guardia_id, leyenda_libre_id: c.leyenda_libre_id }
  if (c.modo === 'elegido') {
    if (!c.rrhh_rooster_id || !c.inicio) return ElMessage.warning('Elige el ciclo y su primer día de trabajo.')
    if (!c.trabajadores.length) return ElMessage.warning('Elige a qué trabajadores se les pone.')
    Object.assign(cuerpo, { rrhh_rooster_id: c.rrhh_rooster_id, inicio: c.inicio, trabajadores: c.trabajadores })
  }
  c.llenando = true
  try {
    const r = await cicloRooster(datos.value.id, cuerpo)
    mostrar(r)
    ciclo.value = null
    ElMessage({ type: r.llenado.sin_ciclo ? 'warning' : 'success', message: r.message, duration: 7000, showClose: true })
  } catch (e) {
    ElMessage.error({ message: errorDe(e, 'No se pudo llenar con el ciclo.'), duration: 6000 })
    c.llenando = false
  }
}

// ── Enviar y eliminar ──
const enviando = ref(false)
async function enviar() {
  if (sinGuardar()) return ElMessage.warning('Primero guarda (o cancela) los cambios pendientes.')
  const vacias = datos.value.trabajadores.reduce((n, t) => n + datos.value.fechas.filter((f) => !t.dias[f]).length, 0)
  try {
    await ElMessageBox.confirm(
      `${vacias ? `Quedan ${vacias} casilla(s) vacías. ` : ''}Se envía a las áreas del proyecto: cada una lo acepta o lo modifica (si lo modifican, el residente lo aprueba). ¿Enviar?`,
      'Enviar a las áreas', { confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  enviando.value = true
  try {
    const r = await enviarRooster(datos.value.id)
    mostrar(r)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo enviar el rooster.'))
  } finally {
    enviando.value = false
  }
}
const cerrando = ref(false)
async function cerrarRoosterRrhh() {
  if (sinGuardar()) return ElMessage.warning('Primero guarda (o cancela) los cambios pendientes.')
  const faltan = datos.value.aceptaciones.filter((a) => !a.aceptado).map((a) => a.area)
  try {
    await ElMessageBox.confirm(
      `${faltan.length ? `Todavía no lo aceptan: ${faltan.join(', ')}. ` : 'Todas las áreas lo aceptaron. '}Al cerrarlo ya nadie lo podrá cambiar y el tareo usará sus días libres. ¿Cerrar?`,
      'Cerrar rooster', { confirmButtonText: 'Cerrar rooster', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  cerrando.value = true
  try {
    const r = await cerrarRooster(datos.value.id)
    mostrar(r)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cerrar el rooster.'))
  } finally {
    cerrando.value = false
  }
}
async function eliminar() {
  try {
    await ElMessageBox.confirm(`Se elimina el rooster del ${fechaCorta(datos.value.desde)} al ${fechaCorta(datos.value.hasta)} con todo lo que tiene marcado. ¿Eliminar?`, 'Eliminar rooster', { confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  try {
    const r = await eliminarRooster(datos.value.id)
    datos.value = null
    pendientes.value = {}
    lista.value = r.roosters
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo eliminar.'))
  }
}

// ── Excel: bajar el rooster y subirlo lleno (primero la revisión, luego «Subir») ──
const bajando = ref(false)
const nombreArchivo = computed(() => datos.value ? `rooster-${datos.value.proyecto.codigo}-${datos.value.regimen === 'construccion_civil' ? 'rcc' : 'comun'}-${datos.value.desde}-al-${datos.value.hasta}`.toLowerCase() : 'rooster')
async function bajarExcel() {
  if (!(await confirmarDescartar())) return
  bajando.value = true
  try {
    descargarArchivo(await excelRooster(datos.value.id), `${nombreArchivo.value}.xlsx`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo bajar el Excel.'))
  } finally {
    bajando.value = false
  }
}
const subir = ref(null) // { archivo, revision, cargando }
function abrirSubir() {
  subir.value = { archivo: null, revision: null, cargando: false }
}
async function elegirArchivo(ev) {
  const archivo = ev.target.files?.[0]
  ev.target.value = ''
  if (!archivo) return
  subir.value = { archivo, revision: null, cargando: true }
  try {
    subir.value.revision = await importarRooster(datos.value.id, archivo)
  } catch (e) {
    ElMessage.error({ message: errorDe(e, 'No se pudo revisar el Excel.'), duration: 6000 })
    subir.value.archivo = null
  } finally {
    subir.value.cargando = false
  }
}
async function confirmarSubir() {
  subir.value.cargando = true
  try {
    const r = await importarRooster(datos.value.id, subir.value.archivo, true)
    datos.value = r
    subir.value = null
    ElMessage.success({ message: r.message, duration: 5000 })
    cargarLista()
  } catch (e) {
    ElMessage.error({ message: errorDe(e, 'No se pudo subir el Excel.'), duration: 6000 })
    subir.value.cargando = false
  }
}

const fechaHora = (en) => new Date(en).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' })
const textoCuenta = { guardia: 'cuenta como guardia', libre: 'cuenta como libre', nada: 'no cuenta' }
</script>

<template>
  <div class="space-y-4" data-pantalla-rooster>
    <div>
      <h1 class="text-xl font-semibold text-gray-800 dark:text-gray-100">Rooster</h1>
      <p class="text-sm text-gray-500">Los días de guardia y libres de los trabajadores de un proyecto, por régimen y por rango de fechas (hasta 31 días). Recursos Humanos lo hace y lo envía a las áreas del proyecto.</p>
    </div>

    <div v-if="cargando" class="text-gray-500">Cargando…</div>

    <template v-else-if="opciones">
      <!-- 1. Seleccionar régimen (y proyecto) -->
      <div class="flex flex-wrap items-end gap-3 bg-white dark:bg-gray-900 p-3 rounded border border-gray-200 dark:border-gray-700">
        <div>
          <div class="text-xs text-gray-500 mb-1">Proyecto</div>
          <el-select v-model="proyectoId" filterable style="width: 300px" data-campo="proyecto">
            <el-option v-for="p in opciones.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
          </el-select>
        </div>
        <div>
          <div class="text-xs text-gray-500 mb-1">Seleccionar régimen</div>
          <el-radio-group v-model="regimen" data-campo="regimen">
            <el-radio-button v-for="r in opciones.regimenes" :key="r.valor" :value="r.valor" :data-regimen="r.valor">{{ r.valor === 'construccion_civil' ? 'CIVIL' : 'COMÚN' }}</el-radio-button>
          </el-radio-group>
        </div>
        <el-button v-if="!datos" type="primary" :icon="Plus" data-boton="crear-rooster" @click="abrirNuevo">Crear rooster</el-button>
      </div>

      <!-- Lista de roosters -->
      <div v-if="!datos" v-loading="cargandoLista">
        <el-table :data="lista" border size="small" empty-text="Todavía no hay roosters de este proyecto y régimen." data-tabla="roosters">
          <el-table-column label="Desde" width="120"><template #default="{ row }">{{ fechaCorta(row.desde) }}</template></el-table-column>
          <el-table-column label="Hasta" width="120"><template #default="{ row }">{{ fechaCorta(row.hasta) }}</template></el-table-column>
          <el-table-column label="Trabajadores" prop="trabajadores" width="120" align="center" />
          <el-table-column label="Estado" min-width="240">
            <template #default="{ row }"><el-tag :type="row.modificado ? 'danger' : TIPO_ESTADO[row.estado]" size="small">{{ row.estado_texto }}</el-tag></template>
          </el-table-column>
          <el-table-column label="" width="120" align="center">
            <template #default="{ row }">
              <el-button size="small" type="primary" plain :icon="FolderOpened" :data-abrir="row.desde" @click="abrir(row.id)">Abrir</el-button>
            </template>
          </el-table-column>
        </el-table>
      </div>

      <!-- El rooster abierto -->
      <template v-else>
        <div class="flex flex-wrap items-center gap-3">
          <el-button :icon="Back" data-boton="volver-lista" @click="cerrar()">Volver a la lista</el-button>
          <div class="font-semibold text-gray-800 dark:text-gray-100" data-titulo-rooster>
            {{ datos.proyecto.codigo }} — {{ datos.proyecto.nombre }} · {{ datos.regimen_texto }} · del {{ fechaCorta(datos.desde) }} al {{ fechaCorta(datos.hasta) }}
          </div>
          <el-tag :type="datos.modificado ? 'danger' : TIPO_ESTADO[datos.estado]" data-estado-rooster>{{ datos.estado_texto }}</el-tag>
        </div>

        <el-alert v-if="datos.sin_regimen > 0" type="warning" :closable="false" show-icon data-aviso-sin-regimen
          :title="`${datos.sin_regimen} trabajador(es) activo(s) del proyecto no tienen régimen: no salen en ningún rooster. Pónselo en «Trabajadores de obra».`" />
        <el-alert v-if="datos.estado === 'borrador'" type="info" :closable="false" show-icon data-aviso-borrador
          title="Borrador: solo lo ve Recursos Humanos (y el trabajador, su fila). Cuando esté listo, envíalo a las áreas del proyecto." />
        <el-alert v-else-if="datos.estado === 'revision' && datos.modificado" type="error" :closable="false" show-icon data-aviso-modificado
          title="Modificado: alguien lo cambió y falta que el residente de obra lo apruebe." />
        <el-alert v-else-if="datos.estado === 'revision'" type="success" :closable="false" show-icon data-aviso-revision
          :title="`Enviado a las áreas el ${datos.enviado ? fechaHora(datos.enviado.en) : ''}: sin cambios, se entiende aprobado.`" />
        <el-alert v-else-if="datos.estado === 'cerrado'" type="success" :closable="false" show-icon data-aviso-cerrado
          :title="`Cerrado por ${datos.cerrado?.nombre || ''}: ya no se puede cambiar.`" />

        <!-- Botones -->
        <div class="flex flex-wrap items-center gap-2">
          <template v-if="datos.puede_editar && !editando">
            <el-button type="primary" :icon="Edit" data-boton="editar-rooster" @click="empezarEdicion">{{ datos.estado === 'borrador' ? 'Editar' : 'Modificar' }}</el-button>
            <el-button :icon="MagicStick" data-boton="llenar-ciclo" @click="abrirCiclo">Llenar con el ciclo</el-button>
            <el-button v-if="datos.estado === 'borrador'" type="warning" :icon="Promotion" :loading="enviando" data-boton="enviar-rooster" @click="enviar">Enviar a las áreas</el-button>
            <el-button v-if="datos.estado === 'borrador'" type="danger" plain :icon="Delete" data-boton="eliminar-rooster" @click="eliminar">Eliminar</el-button>
            <el-button :icon="Upload" data-boton="subir-excel" @click="abrirSubir">Subir Excel</el-button>
            <el-button v-if="datos.estado === 'revision'" type="success" :icon="Lock" :disabled="datos.modificado" :title="datos.modificado ? 'Falta que el residente apruebe los cambios' : ''" :loading="cerrando" data-boton="cerrar-rooster" @click="cerrarRoosterRrhh">Cerrar rooster</el-button>
          </template>
          <template v-else-if="editando">
            <el-button type="success" :icon="Check" :loading="guardando" data-boton="guardar-rooster" @click="guardar">
              Guardar{{ cantidadPendientes ? ` (${cantidadPendientes})` : '' }}
            </el-button>
            <el-button :icon="Close" data-boton="cancelar-rooster" @click="cancelarEdicion">Cancelar</el-button>
          </template>
          <el-button v-if="!editando" :icon="Download" :loading="bajando" data-boton="bajar-excel" @click="bajarExcel">Bajar Excel</el-button>
        </div>

        <!-- Pinceles -->
        <div v-if="editando" class="flex flex-wrap items-center gap-2 bg-indigo-50 dark:bg-gray-800 p-2 rounded" data-pinceles>
          <span class="text-sm text-gray-600 dark:text-gray-300 flex items-center gap-1"><el-icon><Brush /></el-icon> Pincel:</span>
          <button type="button" class="pincel" :class="{ activo: pincel === null }" data-pincel="teclado" title="El clic solo elige la casilla, para escribir la letra con el teclado" @click="pincel = null">Teclado</button>
          <button v-for="l in leyendaActiva" :key="l.id" type="button" class="pincel" :class="{ activo: pincel === l.id }" :style="estiloLetra(l)" :title="l.descripcion" :data-pincel="l.abreviatura" @click="pincel = l.id">{{ l.abreviatura }}</button>
          <button type="button" class="pincel" :class="{ activo: pincel === 'vaciar' }" data-pincel="vaciar" @click="pincel = 'vaciar'"><el-icon><Delete /></el-icon> Vaciar</button>
          <span class="text-xs text-gray-500">Elige una letra y pulsa las casillas. Las cambiadas se ven con borde naranja hasta que guardes.</span>
        </div>

        <TablaRooster :datos="datos" :pendientes="pendientes" :editando="editando" :pincel="pincel" @pintar="ponerVarias" />

        <!-- Leyenda -->
        <div class="flex flex-wrap gap-3 text-xs" data-leyenda-rooster>
          <span v-for="l in datos.leyenda.filter((x) => x.activo)" :key="l.id" class="flex items-center gap-1">
            <span class="inline-block px-1.5 py-0.5 rounded font-bold border border-gray-300" :style="estiloLetra(l)">{{ l.abreviatura }}</span>{{ l.descripcion }} <span class="text-gray-400">({{ textoCuenta[l.cuenta] }})</span>
          </span>
        </div>
        <EstadoAreas v-if="datos.estado !== 'borrador'" :datos="datos" />
      </template>
    </template>
    <el-empty v-else description="No manejas la lista de trabajadores de ningún proyecto: el rooster lo hace Recursos Humanos del proyecto." data-sin-acceso />

    <!-- Subir Excel -->
    <el-dialog :model-value="!!subir" width="640px" title="Subir Excel" data-dialogo="subir-excel" @close="subir = null">
      <div v-if="subir" class="space-y-3 text-sm">
        <p>Usa el Excel que se baja con «Bajar Excel» de <b>este</b> rooster: se leen el <b>CÓDIGO</b> (o el DNI) y las columnas de los <b>días</b>. En cada casilla va la abreviatura de la leyenda del rooster ({{ datos.leyenda.filter((l) => l.activo).map((l) => l.abreviatura).join(', ') }}). Las casillas vacías no cambian nada.</p>
        <label class="inline-flex items-center gap-2 cursor-pointer text-indigo-600">
          <el-icon><Upload /></el-icon> <span>{{ subir.archivo ? subir.archivo.name : 'Elegir archivo Excel' }}</span>
          <input type="file" accept=".xlsx,.xls" class="hidden" data-campo="archivo-rooster" @change="elegirArchivo">
        </label>
        <div v-if="subir.cargando" class="text-gray-500">Revisando…</div>
        <template v-if="subir.revision">
          <div data-revision-rooster><b>{{ subir.revision.cambios }}</b> casilla(s) por cambiar · {{ subir.revision.iguales }} ya estaban igual</div>
          <el-alert v-if="subir.revision.quedara_modificado && !subir.revision.total_errores" type="warning" :closable="false" show-icon data-aviso-quedara-modificado
            title="El rooster ya fue enviado: con estos cambios queda «modificado» hasta que el residente de obra lo apruebe." />
          <el-alert v-if="subir.revision.total_errores" type="error" :closable="false" show-icon :title="`${subir.revision.total_errores} error(es): corrige el Excel y vuelve a subirlo.`">
            <ul class="list-disc pl-4 max-h-40 overflow-auto" data-errores-rooster>
              <li v-for="(e, i) in subir.revision.errores" :key="i">{{ e }}</li>
            </ul>
          </el-alert>
          <el-table :data="subir.revision.filas" size="small" max-height="220" data-tabla="subir-rooster">
            <el-table-column prop="fila" label="Fila" width="60" />
            <el-table-column prop="codigo" label="Código" width="90" />
            <el-table-column prop="nombre_completo" label="Nombres y apellidos" />
            <el-table-column prop="cambios" label="Cambios" width="90" />
          </el-table>
        </template>
      </div>
      <template #footer>
        <el-button @click="subir = null">Cancelar</el-button>
        <el-button type="primary" :disabled="!subir?.revision || subir.revision.total_errores > 0 || subir.revision.cambios === 0" :loading="subir?.cargando" data-boton="confirmar-subir" @click="confirmarSubir">Subir</el-button>
      </template>
    </el-dialog>

    <!-- Crear rooster -->
    <el-dialog :model-value="!!nuevo" width="480px" title="Crear rooster" data-dialogo="crear-rooster" @close="nuevo = null">
      <div v-if="nuevo" class="space-y-3 text-sm">
        <p>Del proyecto y régimen elegidos. Hasta {{ opciones.max_dias }} días; puede pasar de un mes a otro, pero no cruzarse con otro rooster.</p>
        <div class="flex flex-wrap items-end gap-3">
          <div>
            <div class="text-xs text-gray-500 mb-1">DESDE</div>
            <div data-campo="desde"><el-date-picker v-model="nuevo.desde" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Desde" style="width: 160px" /></div>
          </div>
          <div>
            <div class="text-xs text-gray-500 mb-1">HASTA</div>
            <div data-campo="hasta"><el-date-picker v-model="nuevo.hasta" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Hasta" :default-value="nuevo.desde ? new Date(`${nuevo.desde}T12:00:00`) : undefined" style="width: 160px" /></div>
          </div>
          <div v-if="diasNuevo" class="text-gray-500 pb-1.5" data-dias-nuevo>{{ diasNuevo }} día(s)</div>
        </div>
        <div v-for="campo in ['desde', 'hasta', 'regimen']" :key="campo">
          <div v-if="nuevo.errores[campo]" class="text-red-600" :data-error="campo">{{ nuevo.errores[campo][0] }}</div>
        </div>
      </div>
      <template #footer>
        <el-button @click="nuevo = null">Cancelar</el-button>
        <el-button type="primary" :loading="nuevo?.creando" data-boton="confirmar-crear" @click="crear">Crear</el-button>
      </template>
    </el-dialog>

    <!-- Llenar con el ciclo -->
    <el-dialog :model-value="!!ciclo" width="560px" title="Llenar con el ciclo" data-dialogo="ciclo" @close="ciclo = null">
      <div v-if="ciclo" class="space-y-3 text-sm">
        <p>Pone letras solo en las casillas <b>vacías</b>: los días de trabajo del ciclo con una letra y los libres con otra. No cambia lo que ya está marcado.</p>
        <el-radio-group v-model="ciclo.modo" class="!flex flex-col !items-start gap-1" data-campo="modo">
          <el-radio value="propio" data-modo="propio">El ciclo y el día de inicio que cada trabajador tiene en su ficha</el-radio>
          <el-radio value="elegido" data-modo="elegido">Un ciclo para los trabajadores que elija</el-radio>
        </el-radio-group>
        <template v-if="ciclo.modo === 'elegido'">
          <div class="flex flex-wrap items-center gap-2">
            <span>Ciclo</span>
            <el-select v-model="ciclo.rrhh_rooster_id" style="width: 140px" data-campo="ciclo">
              <el-option v-for="c in opciones.ciclos" :key="c.id" :value="c.id" :label="c.nombre" />
            </el-select>
            <span>primer día de trabajo</span>
            <div data-campo="inicio"><el-date-picker v-model="ciclo.inicio" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" style="width: 150px" /></div>
          </div>
          <div data-campo="trabajadores">
            <el-select v-model="ciclo.trabajadores" multiple filterable collapse-tags collapse-tags-tooltip placeholder="Trabajadores" style="width: 100%">
              <el-option v-for="t in datos.trabajadores" :key="t.id" :value="t.id" :label="`${t.codigo} ${t.nombre_completo}`" />
            </el-select>
            <el-button size="small" link type="primary" @click="ciclo.trabajadores = datos.trabajadores.map((t) => t.id)">Todos</el-button>
          </div>
          <p class="text-xs text-gray-500">No cambia la ficha del trabajador: solo llena este rooster.</p>
        </template>
        <div class="flex flex-wrap items-center gap-2">
          <span>Días de trabajo con</span>
          <button v-for="l in leyendaActiva" :key="`g${l.id}`" type="button" class="pincel" :class="{ activo: ciclo.leyenda_guardia_id === l.id }" :style="estiloLetra(l)" :title="l.descripcion" :data-guardia-letra="l.abreviatura" @click="ciclo.leyenda_guardia_id = l.id">{{ l.abreviatura }}</button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span>Días libres con</span>
          <button v-for="l in leyendaActiva" :key="`l${l.id}`" type="button" class="pincel" :class="{ activo: ciclo.leyenda_libre_id === l.id }" :style="estiloLetra(l)" :title="l.descripcion" :data-libre-letra="l.abreviatura" @click="ciclo.leyenda_libre_id = l.id">{{ l.abreviatura }}</button>
        </div>
        <div class="text-xs text-gray-500">{{ leyendaPorId[ciclo.leyenda_guardia_id]?.descripcion || '—' }} / {{ leyendaPorId[ciclo.leyenda_libre_id]?.descripcion || '—' }}</div>
      </div>
      <template #footer>
        <el-button @click="ciclo = null">Cancelar</el-button>
        <el-button type="primary" :loading="ciclo?.llenando" data-boton="confirmar-ciclo" @click="llenarCiclo">Llenar</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.pincel { border: 1px solid #94a3b8; border-radius: 4px; padding: 2px 8px; font-size: 12px; font-weight: 700; background: #fff; display: inline-flex; align-items: center; gap: 4px; }
.pincel.activo { outline: 3px solid #4f46e5; outline-offset: 1px; }
</style>
