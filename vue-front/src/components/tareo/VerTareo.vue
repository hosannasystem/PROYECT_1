<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { View, Download, Document, CircleCheck, Back } from '@element-plus/icons-vue'
import TablaTareo from './TablaTareo.vue'
import { OFICINA, opcionesVerTareo, buscarTareo, excelTareo, pdfTareo, aprobarTareo, devolverTareo, comentarTareo } from '@/api/tareos'
import { colorDe, MESES, fechaDe, horasTexto } from '@/utils/tareo'
import { errorDe } from '@/utils/trasladoAlmacen'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { abrirPdf } from '@/utils/abrirPdf'

/**
 * «Ver tareo»: solo ver y descargar. Para el residente, el gerente, los
 * administradores, el contador, el planillero pagador y Recursos Humanos.
 * quien: 'empleado' | 'staff'. Quien puede ver el corporativo lo elige en la
 * misma lista como «OFICINA CENTRAL».
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })

const cargando = ref(true)
const opciones = ref(null)
const proyectoId = ref(null)
const regimen = ref('construccion_civil')
const mesElegido = ref('')
const buscando = ref(false)
const buscado = ref(false)
const datos = ref(null)
const vista = ref('actual')
const desde = ref(1)
const hasta = ref(31)
const descargando = ref('')

onMounted(async () => {
  try {
    opciones.value = await opcionesVerTareo(props.quien)
    proyectoId.value = opciones.value.proyectos[0]?.id ?? (opciones.value.corporativo ? OFICINA : null)
    mesElegido.value = opciones.value.hoy.slice(0, 7)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el tareo.'))
  } finally {
    cargando.value = false
  }
})

const mesFuturo = (d) => {
  const hoy = opciones.value?.hoy
  return !!hoy && `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}` > hoy.slice(0, 7)
}

const esOficina = computed(() => proyectoId.value === OFICINA)
// Los regímenes que ve en el proyecto elegido (Producción: solo construcción civil).
const regimenes = computed(() => {
  const ve = opciones.value?.proyectos.find((p) => p.id === proyectoId.value)?.regimenes
  return (opciones.value?.regimenes || []).filter((r) => !ve || ve.includes(r.valor))
})
watch(regimenes, (lista) => {
  if (lista.length && !lista.some((r) => r.valor === regimen.value)) regimen.value = lista[0].valor
})

async function buscar() {
  if (!proyectoId.value || !mesElegido.value) return ElMessage.warning('Elige el proyecto y el mes.')
  buscando.value = true
  try {
    const [anio, mes] = mesElegido.value.split('-').map(Number)
    const r = await buscarTareo(props.quien, proyectoId.value, anio, mes, regimen.value)
    datos.value = r.tareo
    buscado.value = true
    if (r.tareo) {
      vista.value = esMesActual.value ? 'actual' : 'anterior'
      desde.value = 1
      hasta.value = esMesActual.value ? Number(r.tareo.hoy.slice(8, 10)) : r.tareo.dias_mes
    }
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo buscar el tareo.'))
  } finally {
    buscando.value = false
  }
}

const esMesActual = computed(() => !!datos.value && datos.value.hoy.slice(0, 7) === fechaDe(datos.value.anio, datos.value.mes, 1).slice(0, 7))
const rango = computed(() => {
  if (vista.value === 'actual' && esMesActual.value) {
    const d = Number(datos.value.hoy.slice(8, 10))
    return [d, d]
  }
  return [Math.min(desde.value, hasta.value), Math.max(desde.value, hasta.value)]
})
const nombreArchivo = computed(() => (datos.value ? `tareo-${datos.value.proyecto.codigo}-${datos.value.anio}-${String(datos.value.mes).padStart(2, '0')}` : 'tareo'))

const firma = (q) => (q ? `${q.nombre}${q.cargo ? ` (${q.cargo})` : ''} · ${new Date(q.en).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' })}` : '—')

async function descargarExcel() {
  descargando.value = 'excel'
  try {
    descargarArchivo(await excelTareo(props.quien, datos.value.id), `${nombreArchivo.value}.xlsx`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo descargar el Excel.'))
  } finally {
    descargando.value = ''
  }
}
async function verPdf() {
  descargando.value = 'pdf'
  try {
    await abrirPdf(() => pdfTareo(props.quien, datos.value.id), `${nombreArchivo.value}.pdf`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo generar el PDF.'))
  } finally {
    descargando.value = ''
  }
}

// ── Residente: aprobar o devolver ──
const trabajando = ref(false)
async function aprobar() {
  try {
    await ElMessageBox.confirm('Al aprobarlo el tareo queda cerrado: ya nadie lo podrá cambiar. ¿Aprobar?', 'Aprobar tareo', { confirmButtonText: 'Aprobar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  trabajando.value = true
  try {
    const r = await aprobarTareo(datos.value.id)
    datos.value = r
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo aprobar.'))
  } finally {
    trabajando.value = false
  }
}
const devolucion = ref(null) // { motivo }
async function devolver() {
  if (!devolucion.value.motivo.trim()) return ElMessage.warning('Escribe por qué lo devuelves.')
  trabajando.value = true
  try {
    const r = await devolverTareo(datos.value.id, devolucion.value.motivo)
    datos.value = r
    devolucion.value = null
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo devolver.'))
  } finally {
    trabajando.value = false
  }
}

// ── Comentarios (Producción y Residente) ──
const TIPO_TEXTO = { produccion: 'Producción', residente: 'Residente de obra' }
const comentario = ref(null) // { fila, tipo, texto }
function abrirComentario(fila, tipo) {
  comentario.value = { fila, tipo, texto: fila.comentarios?.[tipo]?.texto || '', tenia: !!fila.comentarios?.[tipo] }
}
async function guardarComentario(quitar = false) {
  trabajando.value = true
  try {
    const c = comentario.value
    const r = await comentarTareo(datos.value.id, c.fila.id, c.tipo, quitar ? '' : c.texto)
    datos.value = r
    comentario.value = null
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar el comentario.'))
  } finally {
    trabajando.value = false
  }
}
const fechaHora = (en) => new Date(en).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' })

const tipoEstado = { abierto: 'primary', enviado: 'warning', devuelto: 'danger', cerrado: 'success' }
</script>

<template>
  <div class="space-y-4" data-ver-tareo>
    <div>
      <h1 class="text-xl font-semibold text-gray-800 dark:text-gray-100">Ver tareo</h1>
      <p class="text-sm text-gray-500">Solo para ver y descargar. El de las obras lo llena Recursos Humanos del proyecto<template v-if="opciones?.corporativo">; el de la oficina central, el administrador corporativo</template>.</p>
    </div>

    <div v-if="cargando" class="text-gray-500">Cargando…</div>
    <el-empty v-else-if="!opciones" description="No tienes acceso al tareo de ningún proyecto." data-sin-acceso />

    <template v-else>
      <div class="flex flex-wrap items-end gap-3 bg-white dark:bg-gray-900 p-3 rounded border border-gray-200 dark:border-gray-700">
        <div>
          <div class="text-xs text-gray-500 mb-1">{{ opciones.corporativo ? 'Proyecto u oficina' : 'Proyecto' }}</div>
          <el-select v-model="proyectoId" filterable style="width: 300px" data-campo="proyecto">
            <el-option v-if="opciones.corporativo" :value="OFICINA" label="OFICINA CENTRAL (corporativo)" />
            <el-option v-for="p in opciones.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
          </el-select>
        </div>
        <div v-if="!esOficina">
          <div class="text-xs text-gray-500 mb-1">Régimen</div>
          <el-radio-group v-model="regimen" data-campo="regimen">
            <el-radio-button v-for="r in regimenes" :key="r.valor" :value="r.valor" :data-regimen="r.valor">{{ r.texto }}</el-radio-button>
          </el-radio-group>
        </div>
        <div>
          <div class="text-xs text-gray-500 mb-1">Mes</div>
          <div data-campo="mes">
            <el-date-picker v-model="mesElegido" type="month" value-format="YYYY-MM" format="MMMM YYYY" :clearable="false" :disabled-date="mesFuturo" style="width: 170px" />
          </div>
        </div>
        <el-button type="primary" :icon="View" :loading="buscando" data-boton="ver-tareo" @click="buscar">Ver tareo</el-button>
      </div>

      <el-empty v-if="buscado && !datos" :description="esOficina ? 'El administrador corporativo aún no abre el tareo de ese mes.' : 'Recursos Humanos aún no abre el tareo de ese mes y régimen.'" data-sin-tareo />

      <template v-if="datos">
        <div class="flex flex-wrap items-center gap-3">
          <div class="font-semibold text-gray-800 dark:text-gray-100" data-titulo-tareo>
            {{ datos.proyecto.texto }} · {{ datos.regimen_texto }} · {{ MESES[datos.mes - 1] }} {{ datos.anio }}
          </div>
          <el-tag :type="tipoEstado[datos.estado]" data-estado-tareo>{{ datos.estado_texto }}</el-tag>
          <span class="text-sm text-gray-500">Horas proyectadas al mes: <b>{{ horasTexto(datos.horas_mes) }}</b></span>
          <div class="ml-auto flex gap-2">
            <el-button :icon="Document" :loading="descargando === 'pdf'" data-boton="pdf-tareo" @click="verPdf">Descargar PDF</el-button>
            <el-button :icon="Download" :loading="descargando === 'excel'" data-boton="excel-tareo" @click="descargarExcel">Descargar Excel</el-button>
          </div>
        </div>

        <!-- Estado del tareo -->
        <el-alert v-if="datos.puede_aprobar" type="warning" :closable="false" show-icon data-aviso-por-aprobar
          :title="`Recursos Humanos te envió este tareo${datos.elaborado ? ` (${datos.elaborado.nombre}, ${fechaHora(datos.elaborado.en)})` : ''}: revísalo y apruébalo o devuélvelo con el motivo.`">
          <div class="flex gap-2 mt-2">
            <el-button type="success" size="small" :icon="CircleCheck" :loading="trabajando" data-boton="aprobar-tareo" @click="aprobar">Aprobar</el-button>
            <el-button type="danger" size="small" plain :icon="Back" data-boton="devolver-tareo" @click="devolucion = { motivo: '' }">Devolver</el-button>
          </div>
        </el-alert>
        <el-alert v-else-if="datos.estado === 'enviado'" type="info" :closable="false" show-icon data-aviso-enviado title="Enviado al residente de obra: espera su aprobación." />
        <el-alert v-if="datos.estado === 'devuelto' && datos.devuelto" type="error" :closable="false" show-icon data-aviso-devuelto
          :title="`Devuelto por ${datos.devuelto.nombre} el ${fechaHora(datos.devuelto.en)}: ${datos.devuelto.motivo}`" description="Recursos Humanos lo corrige y lo vuelve a enviar." />
        <div v-if="datos.comenta_como.length" class="text-xs text-gray-500" data-aviso-comentar>
          Puedes comentar como {{ datos.comenta_como.map((t) => TIPO_TEXTO[t]).join(' y ') }}: pulsa la columna COMENTARIOS del trabajador (al final de la tabla).
        </div>

        <div class="flex flex-wrap items-center gap-3">
          <span class="text-sm text-gray-600 dark:text-gray-300">Fecha:</span>
          <el-radio-group v-model="vista" size="small" data-campo="vista">
            <el-radio-button value="actual" :disabled="!esMesActual" data-vista="actual">Actual (hoy)</el-radio-button>
            <el-radio-button value="anterior" data-vista="anterior">Anterior</el-radio-button>
          </el-radio-group>
          <template v-if="vista === 'anterior' || !esMesActual">
            <span class="text-sm">del día</span>
            <el-input-number v-model="desde" :min="1" :max="datos.dias_mes" size="small" controls-position="right" style="width: 90px" data-campo="desde" />
            <span class="text-sm">al</span>
            <el-input-number v-model="hasta" :min="1" :max="datos.dias_mes" size="small" controls-position="right" style="width: 90px" data-campo="hasta" />
            <el-button size="small" link type="primary" @click="desde = 1; hasta = datos.dias_mes">Todo el mes</el-button>
          </template>
          <span class="text-xs text-gray-500">Pasa el mouse sobre una casilla para ver su descripción, horas y motivo.</span>
        </div>

        <TablaTareo :datos="datos" :desde="rango[0]" :hasta="rango[1]" :comenta-como="datos.comenta_como" @comentar="abrirComentario" />

        <div class="flex flex-wrap gap-2 text-xs" data-leyenda-tareo>
          <span v-for="l in datos.leyenda.filter((x) => x.activo)" :key="l.id" class="flex items-center gap-1">
            <span class="inline-block px-1.5 py-0.5 rounded font-bold border border-gray-300" :style="colorDe(l.abreviatura)">{{ l.abreviatura }}</span>{{ l.descripcion }}
          </span>
        </div>

        <div class="grid sm:grid-cols-2 gap-3 max-w-3xl">
          <div class="border border-gray-200 dark:border-gray-700 rounded p-3" data-elaborado>
            <div class="text-xs text-gray-500">ELABORADO POR</div>
            <div class="text-sm font-medium">{{ firma(datos.elaborado) }}</div>
          </div>
          <div class="border border-gray-200 dark:border-gray-700 rounded p-3" data-aprobado>
            <div class="text-xs text-gray-500">{{ datos.corporativo ? 'CERRADO POR' : 'APROBADO POR' }}</div>
            <div class="text-sm font-medium">{{ firma(datos.aprobado) }}</div>
          </div>
        </div>
      </template>
    </template>

    <!-- Devolver -->
    <el-dialog :model-value="!!devolucion" width="460px" title="Devolver el tareo a Recursos Humanos" data-dialogo="devolver-tareo" @close="devolucion = null">
      <div v-if="devolucion">
        <div class="text-sm mb-1">¿Por qué lo devuelves? (Recursos Humanos lo verá)</div>
        <el-input v-model="devolucion.motivo" type="textarea" :rows="3" maxlength="500" show-word-limit data-campo="motivo-devolucion" />
      </div>
      <template #footer>
        <el-button @click="devolucion = null">Cancelar</el-button>
        <el-button type="danger" :loading="trabajando" data-boton="confirmar-devolver" @click="devolver">Devolver</el-button>
      </template>
    </el-dialog>

    <!-- Comentario -->
    <el-dialog :model-value="!!comentario" width="460px" :title="comentario ? `Comentario de ${TIPO_TEXTO[comentario.tipo]} — ${comentario.fila.codigo} ${comentario.fila.nombre_completo}` : ''" data-dialogo="comentario-tareo" @close="comentario = null">
      <el-input v-if="comentario" v-model="comentario.texto" type="textarea" :rows="4" maxlength="1000" show-word-limit data-campo="texto-comentario" />
      <template #footer>
        <div class="flex justify-between">
          <el-button v-if="comentario?.tenia" type="danger" plain :loading="trabajando" data-boton="quitar-comentario" @click="guardarComentario(true)">Quitar</el-button>
          <span v-else />
          <div>
            <el-button @click="comentario = null">Cancelar</el-button>
            <el-button type="primary" :loading="trabajando" data-boton="guardar-comentario" @click="guardarComentario()">Guardar</el-button>
          </div>
        </div>
      </template>
    </el-dialog>
  </div>
</template>
