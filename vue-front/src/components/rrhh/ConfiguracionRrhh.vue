<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Plus, Delete, Top, Bottom } from '@element-plus/icons-vue'
import { verConfiguracionRrhh, guardarMensajesRrhh, guardarRequisitosRrhh, guardarFormatosRrhh, guardarCargosRrhh, guardarCategoriasRrhh, guardarRoostersRrhh, guardarPlazoRrhh } from '@/api/rrhhConfiguracion'
import { errorDe } from '@/utils/trasladoAlmacen'
import LeyendaTareo from '@/components/rrhh/LeyendaTareo.vue'
import LeyendaRooster from '@/components/rrhh/LeyendaRooster.vue'
import HorarioTrabajo from '@/components/rrhh/HorarioTrabajo.vue'
import LeyendaEstado from '@/components/rrhh/LeyendaEstado.vue'
import IndicadoresTrabajador from '@/components/rrhh/IndicadoresTrabajador.vue'

/**
 * «Configuración de RRHH», en pestañas.
 * - Mensajes al trabajador: lista numerada que el trabajador lee y acepta
 *   antes de seguir (si cambian, vuelve a aceptar).
 * - Requisitos de ingreso: lista que RRHH revisa por trabajador.
 * - Formatos impresos: código, versión y fecha de aprobación.
 * - Leyenda de tareo: ítems con que se marca cada día y sus horas por régimen.
 * - Leyenda del rooster: letras del rooster, su color y cómo cuentan.
 * - Cargos: los que se eligen en «Trabajadores de obra».
 * - Horario de trabajo (turnos por proyecto), Rooster, Categorías (construcción
 *   civil) y Plazo y feriados (para justificar faltas): los usa el tareo.
 * - Estado de personal: leyenda con que operadores y conductores dicen por qué están parados.
 * - Indicadores: la tabla con que las áreas evalúan al personal de obra.
 * quien: 'empleado' (Recursos Humanos: edita) | 'staff' (gerente: solo ve).
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })

const pestana = ref('mensajes')
const cargando = ref(true)
const guardando = ref('')
const errores = ref({})
const puedeEditar = ref(false)
const mensajes = ref([])
const requisitos = ref([])
const formatos = ref([])
const leyenda = ref({ leyenda: [], horas_mes: { comun: 240, rcc: 300 } })
const leyendaRooster = ref({ leyenda_rooster: [], cuentas_rooster: [] })
const leyendaEstado = ref([])
const info = ref({})
const cargos = ref([])
const categorias = ref([])
const indicadores = ref({ indicadores: [], puntajes: [] })
const roosters = ref([])
const plazo = ref(3)
const feriados = ref([])
const diasSemana = ref([])
const DIAS_ROOSTER = [['dia_salida', 'Día de salida'], ['dia_retorno', 'Día de retorno']]

function aplicar(d) {
  puedeEditar.value = !!d.puede_editar
  mensajes.value = d.mensajes.map((m) => ({ texto: m.texto }))
  requisitos.value = d.requisitos.map((r) => ({ id: r.id, nombre: r.nombre, activo: r.activo }))
  formatos.value = d.formatos.map((f) => ({ ...f }))
  leyenda.value = { leyenda: d.leyenda || [], horas_mes: d.horas_mes }
  leyendaRooster.value = { leyenda_rooster: d.leyenda_rooster || [], cuentas_rooster: d.cuentas_rooster || [] }
  leyendaEstado.value = d.leyenda_estado || []
  indicadores.value = { indicadores: d.indicadores || [], puntajes: d.puntajes || [] }
  cargos.value = (d.cargos || []).map((c) => ({ ...c }))
  categorias.value = (d.categorias || []).map((c) => ({ ...c }))
  roosters.value = (d.roosters || []).map((r) => ({ ...r }))
  plazo.value = d.plazo_justificacion ?? 3
  feriados.value = (d.feriados || []).map((f) => ({ fecha: f.fecha, descripcion: f.descripcion }))
  diasSemana.value = d.dias_semana || []
  info.value = { version: d.mensajes_version, cambiados: d.mensajes_cambiados_en, nombre: d.actualizado_nombre, en: d.actualizado_en }
}

onMounted(async () => {
  try {
    aplicar(await verConfiguracionRrhh(props.quien))
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar la configuración.'))
  } finally {
    cargando.value = false
  }
})

async function guardar(que) {
  guardando.value = que
  errores.value = {}
  try {
    let r
    if (que === 'mensajes') r = await guardarMensajesRrhh(mensajes.value)
    else if (que === 'requisitos') r = await guardarRequisitosRrhh(requisitos.value)
    else if (que === 'cargos') r = await guardarCargosRrhh(cargos.value)
    else if (que === 'categorias') r = await guardarCategoriasRrhh(categorias.value)
    else if (que === 'roosters') r = await guardarRoostersRrhh(roosters.value)
    else if (que === 'plazo') r = await guardarPlazoRrhh(plazo.value, feriados.value)
    else r = await guardarFormatosRrhh(formatos.value.map((f) => ({ tipo: f.tipo, codigo: f.codigo, version: f.version, fecha_aprobacion: f.fecha_aprobacion || null })))
    aplicar(r)
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = ''
  }
}

function mover(lista, i, paso) {
  const j = i + paso
  if (j < 0 || j >= lista.length) return
  const [x] = lista.splice(i, 1)
  lista.splice(j, 0, x)
}

async function quitarMensaje(i) {
  if (mensajes.value[i].texto.trim()) {
    try {
      await ElMessageBox.confirm(`¿Quitar el mensaje ${i + 1}? Se borra al pulsar «Guardar mensajes».`, 'Quitar mensaje', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
    } catch {
      return
    }
  }
  mensajes.value.splice(i, 1)
}

const err = (clave) => errores.value[clave]?.[0]
const fechaTexto = (f) => (f ? f.split('-').reverse().join('/') : '—')
const fechaHora = (f) => (f ? new Date(f).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')
const diaTexto = (v) => diasSemana.value.find((d) => d.valor === v)?.texto || '—'
const activos = computed(() => requisitos.value.filter((r) => r.activo).length)
</script>

<template>
  <div>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Configuración de RRHH</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Mensajes que el trabajador lee y acepta al entrar, cargos del personal, requisitos de ingreso, datos de los formatos impresos y lo que usan el tareo y el rooster (leyendas, horario, ciclos de rooster, categorías, plazo y feriados), la leyenda de estado de personal y los indicadores para evaluar al personal.
        <span v-if="!puedeEditar && !cargando" class="text-amber-600" data-solo-ver>Solo puedes verla: la edita Recursos Humanos.</span>
      </p>
      <p v-if="info.nombre" class="text-xs text-gray-400 mt-1" data-actualizado>Último cambio: {{ info.nombre }} · {{ fechaHora(info.en) }}</p>
    </div>

    <el-tabs v-model="pestana" v-loading="cargando">
      <!-- ───────── Mensajes ───────── -->
      <el-tab-pane label="Mensajes al trabajador" name="mensajes">
        <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-4xl">
          El trabajador ve estos mensajes al entrar y debe pulsar <b>«Acepto haber leído los mensajes»</b> para seguir.
          Si los cambias, todos tendrán que volver a leerlos y aceptarlos.
          <span v-if="info.version" class="block mt-1 text-xs">Versión actual: {{ info.version }} · cambiados el {{ fechaHora(info.cambiados) }}</span>
        </el-alert>

        <div v-if="!mensajes.length" class="text-sm text-gray-500 mb-3" data-sin-mensajes>Todavía no hay mensajes.</div>
        <div class="max-w-4xl space-y-3">
          <div v-for="(m, i) in mensajes" :key="i" class="flex gap-3 items-start rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-3" :data-mensaje="i + 1">
            <div class="w-10 shrink-0 text-center">
              <div class="text-xs text-gray-400">Ítem</div>
              <div class="text-xl font-bold text-brand-primary dark:text-white">{{ i + 1 }}</div>
            </div>
            <div class="flex-1">
              <el-input v-if="puedeEditar" v-model="m.texto" type="textarea" :autosize="{ minRows: 3, maxRows: 10 }" maxlength="2000" show-word-limit placeholder="Escribe el mensaje para el trabajador" data-campo="texto" />
              <div v-else class="whitespace-pre-line text-sm py-1">{{ m.texto }}</div>
              <div v-if="err(`mensajes.${i}.texto`)" class="text-xs text-red-500 mt-1">{{ err(`mensajes.${i}.texto`) }}</div>
            </div>
            <div v-if="puedeEditar" class="flex flex-col gap-1">
              <el-button size="small" :icon="Top" :disabled="i === 0" title="Subir" @click="mover(mensajes, i, -1)" />
              <el-button size="small" :icon="Bottom" :disabled="i === mensajes.length - 1" title="Bajar" @click="mover(mensajes, i, 1)" />
              <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-mensaje" @click="quitarMensaje(i)" />
            </div>
          </div>
        </div>
        <div v-if="err('mensajes')" class="text-sm text-red-500 mt-2">{{ err('mensajes') }}</div>
        <div v-if="puedeEditar" class="flex gap-2 mt-4">
          <el-button :icon="Plus" data-boton="agregar-mensaje" @click="mensajes.push({ texto: '' })">Agregar mensaje</el-button>
          <el-button type="primary" :icon="Check" :loading="guardando === 'mensajes'" data-boton="guardar-mensajes" @click="guardar('mensajes')">Guardar mensajes</el-button>
        </div>

        <!-- Vista previa: lo que ve el trabajador -->
        <div v-if="mensajes.some((m) => m.texto.trim())" class="max-w-4xl mt-6">
          <div class="text-xs text-gray-500 mb-2">Así lo verá el trabajador:</div>
          <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-4 bg-gray-50 dark:bg-gray-800 space-y-3" data-vista-previa>
            <div v-for="(m, i) in mensajes.filter((x) => x.texto.trim())" :key="i" class="rounded bg-brand-primary text-white p-4 text-center whitespace-pre-line">{{ m.texto }}</div>
            <div class="text-center">
              <el-button type="warning" disabled>Acepto haber leído los mensajes</el-button>
            </div>
          </div>
        </div>
      </el-tab-pane>

      <!-- ───────── Cargos ───────── -->
      <el-tab-pane label="Cargos" name="cargos">
        <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-2xl">
          Cargos del personal de obra (operario, peón, soldador…). Se eligen en <b>«Trabajadores de obra»</b> y al aprobar un registro.
          Si corriges un nombre, también cambia en los trabajadores que lo tienen.
        </el-alert>
        <div class="max-w-2xl">
          <el-table :data="cargos" border size="small" empty-text="Todavía no hay cargos." data-tabla="cargos">
            <el-table-column label="N.°" width="60" align="center">
              <template #default="{ $index }">{{ $index + 1 }}</template>
            </el-table-column>
            <el-table-column label="Cargo">
              <template #default="{ row, $index }">
                <el-input v-if="puedeEditar" v-model="row.nombre" maxlength="100" placeholder="Ejemplo: SOLDADOR" data-campo="nombre" />
                <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
                <div v-if="err(`cargos.${$index}.nombre`)" class="text-xs text-red-500 mt-1">{{ err(`cargos.${$index}.nombre`) }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Activo" width="90" align="center">
              <template #default="{ row }">
                <el-switch v-if="puedeEditar" v-model="row.activo" data-campo="activo" />
                <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column v-if="puedeEditar" label="" width="130" align="center">
              <template #default="{ $index }">
                <el-button size="small" :icon="Top" :disabled="$index === 0" title="Subir" @click="mover(cargos, $index, -1)" />
                <el-button size="small" :icon="Bottom" :disabled="$index === cargos.length - 1" title="Bajar" @click="mover(cargos, $index, 1)" />
                <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-cargo" @click="cargos.splice($index, 1)" />
              </template>
            </el-table-column>
          </el-table>
          <div class="text-xs text-gray-400 mt-1">Un cargo que ya tienen trabajadores no se borra: queda inactivo y no se puede elegir para otros.</div>
          <div v-if="err('cargos')" class="text-sm text-red-500 mt-2">{{ err('cargos') }}</div>
          <div v-if="puedeEditar" class="flex gap-2 mt-4">
            <el-button :icon="Plus" data-boton="agregar-cargo" @click="cargos.push({ id: null, nombre: '', activo: true })">Agregar cargo</el-button>
            <el-button type="primary" :icon="Check" :loading="guardando === 'cargos'" data-boton="guardar-cargos" @click="guardar('cargos')">Guardar cargos</el-button>
          </div>
        </div>
      </el-tab-pane>

      <!-- ───────── Requisitos ───────── -->
      <el-tab-pane label="Requisitos de ingreso" name="requisitos">
        <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-3xl">
          Lo que el trabajador debe entregar (las copias se entregan en físico). Después, por cada trabajador, marcarás si cumplió.
          Un requisito inactivo ya no se pide.
        </el-alert>
        <div class="max-w-3xl">
          <el-table :data="requisitos" border size="small" empty-text="Todavía no hay requisitos." data-tabla="requisitos">
            <el-table-column label="N.°" width="60" align="center">
              <template #default="{ $index }">{{ $index + 1 }}</template>
            </el-table-column>
            <el-table-column label="Requisito">
              <template #default="{ row, $index }">
                <el-input v-if="puedeEditar" v-model="row.nombre" maxlength="150" placeholder="Ejemplo: COPIA DE DNI" data-campo="nombre" />
                <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
                <div v-if="err(`requisitos.${$index}.nombre`)" class="text-xs text-red-500 mt-1">{{ err(`requisitos.${$index}.nombre`) }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Activo" width="90" align="center">
              <template #default="{ row }">
                <el-switch v-if="puedeEditar" v-model="row.activo" data-campo="activo" />
                <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column v-if="puedeEditar" label="" width="130" align="center">
              <template #default="{ $index }">
                <el-button size="small" :icon="Top" :disabled="$index === 0" title="Subir" @click="mover(requisitos, $index, -1)" />
                <el-button size="small" :icon="Bottom" :disabled="$index === requisitos.length - 1" title="Bajar" @click="mover(requisitos, $index, 1)" />
                <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-requisito" @click="requisitos.splice($index, 1)" />
              </template>
            </el-table-column>
          </el-table>
          <div class="text-xs text-gray-400 mt-1">{{ activos }} activo(s) de {{ requisitos.length }}</div>
          <div v-if="err('requisitos')" class="text-sm text-red-500 mt-2">{{ err('requisitos') }}</div>
          <div v-if="puedeEditar" class="flex gap-2 mt-4">
            <el-button :icon="Plus" data-boton="agregar-requisito" @click="requisitos.push({ id: null, nombre: '', activo: true })">Agregar requisito</el-button>
            <el-button type="primary" :icon="Check" :loading="guardando === 'requisitos'" data-boton="guardar-requisitos" @click="guardar('requisitos')">Guardar requisitos</el-button>
          </div>
        </div>
      </el-tab-pane>

      <!-- ───────── Formatos ───────── -->
      <el-tab-pane label="Formatos impresos" name="formatos">
        <p class="text-sm text-gray-500 mb-4">Código, versión y fecha de aprobación que salen en el encabezado de cada formato impreso (con el logo de la empresa).</p>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 max-w-5xl">
          <div v-for="(f, i) in formatos" :key="f.tipo" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4" :data-formato="f.tipo">
            <h3 class="font-semibold mb-3">{{ f.texto }}</h3>
            <el-form label-position="top" :disabled="!puedeEditar">
              <div class="grid grid-cols-3 gap-x-3">
                <el-form-item label="Código" :error="err(`formatos.${i}.codigo`)">
                  <el-input v-model="f.codigo" maxlength="20" placeholder="Ej.: F-P-02-02" data-campo="codigo" />
                </el-form-item>
                <el-form-item label="Versión" :error="err(`formatos.${i}.version`)">
                  <el-input v-model="f.version" maxlength="10" placeholder="1" data-campo="version" />
                </el-form-item>
                <el-form-item label="Fecha de aprobación" :error="err(`formatos.${i}.fecha_aprobacion`)">
                  <el-date-picker v-model="f.fecha_aprobacion" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Fecha" class="!w-full" data-campo="fecha" />
                </el-form-item>
              </div>
            </el-form>
            <div class="text-xs text-gray-500 mb-1">Así se verá el encabezado:</div>
            <div class="flex border border-gray-400 dark:border-gray-600 text-sm" data-vista-previa>
              <div class="w-14 shrink-0 flex items-center justify-center border-r border-gray-400 dark:border-gray-600 text-gray-400">LOGO</div>
              <div class="flex-1 flex items-center justify-center text-center font-bold py-3 px-1">{{ f.texto.toUpperCase() }}</div>
              <div class="w-36 shrink-0 text-xs border-l border-gray-400 dark:border-gray-600 flex flex-col justify-center px-2 py-1 text-center">
                <div v-if="f.codigo">CÓDIGO: {{ (f.codigo || '').toUpperCase() }}</div>
                <div>Versión: {{ (f.version || '').toUpperCase() }}</div>
                <div>Fecha aprobación: {{ fechaTexto(f.fecha_aprobacion) }}</div>
              </div>
            </div>
          </div>
        </div>
        <el-button v-if="puedeEditar" class="mt-4" type="primary" :icon="Check" :loading="guardando === 'formatos'" data-boton="guardar-formatos" @click="guardar('formatos')">Guardar formatos</el-button>
      </el-tab-pane>

      <!-- ───────── Leyenda de tareo ───────── -->
      <el-tab-pane label="Leyenda de tareo" name="leyenda">
        <LeyendaTareo :datos="leyenda" :puede-editar="puedeEditar" @guardado="aplicar" />
      </el-tab-pane>

      <!-- ───────── Horario de trabajo ───────── -->
      <el-tab-pane label="Horario de trabajo" name="horario" lazy>
        <HorarioTrabajo :quien="quien" />
      </el-tab-pane>

      <!-- ───────── Rooster ───────── -->
      <el-tab-pane label="Ciclos de rooster" name="rooster">
        <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-4xl">
          Régimen de días: por ejemplo 14x7 = 14 días de trabajo y 7 libres. A cada trabajador le pones su rooster y el primer día de trabajo de su ciclo
          en «Trabajadores de obra»: con eso el tareo propone sus días libres (DL).
        </el-alert>
        <el-table :data="roosters" border size="small" empty-text="Todavía no hay roosters." class="max-w-4xl" data-tabla="roosters">
          <el-table-column label="Ítem" width="60" align="center">
            <template #default="{ $index }">{{ $index + 1 }}</template>
          </el-table-column>
          <el-table-column label="Nombre" min-width="100">
            <template #default="{ row, $index }">
              <el-input v-if="puedeEditar" v-model="row.nombre" maxlength="20" :placeholder="`${row.dias_trabajo || 14}X${row.dias_libres ?? 7}`" data-campo="nombre" />
              <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
              <div v-if="err(`roosters.${$index}.nombre`)" class="text-xs text-red-500 mt-1">{{ err(`roosters.${$index}.nombre`) }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Días trabajados" width="130" align="center">
            <template #default="{ row, $index }">
              <el-input-number v-if="puedeEditar" v-model="row.dias_trabajo" :min="1" :max="90" size="small" controls-position="right" class="!w-24" data-campo="dias_trabajo" />
              <span v-else>{{ row.dias_trabajo }}</span>
              <div v-if="err(`roosters.${$index}.dias_trabajo`)" class="text-xs text-red-500 mt-1">{{ err(`roosters.${$index}.dias_trabajo`) }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Días libres" width="130" align="center">
            <template #default="{ row, $index }">
              <el-input-number v-if="puedeEditar" v-model="row.dias_libres" :min="0" :max="90" size="small" controls-position="right" class="!w-24" data-campo="dias_libres" />
              <span v-else>{{ row.dias_libres }}</span>
              <div v-if="err(`roosters.${$index}.dias_libres`)" class="text-xs text-red-500 mt-1">{{ err(`roosters.${$index}.dias_libres`) }}</div>
            </template>
          </el-table-column>
          <el-table-column v-for="[campo, titulo] in DIAS_ROOSTER" :key="campo" :label="titulo" width="150" align="center">
            <template #default="{ row, $index }">
              <el-select v-if="puedeEditar" v-model="row[campo]" clearable placeholder="—" size="small" :data-campo="campo">
                <el-option v-for="d in diasSemana" :key="d.valor" :value="d.valor" :label="d.texto" />
              </el-select>
              <span v-else>{{ diaTexto(row[campo]) }}</span>
              <div v-if="err(`roosters.${$index}.${campo}`)" class="text-xs text-red-500 mt-1">{{ err(`roosters.${$index}.${campo}`) }}</div>
            </template>
          </el-table-column>
          <el-table-column label="Activo" width="80" align="center">
            <template #default="{ row }">
              <el-switch v-if="puedeEditar" v-model="row.activo" data-campo="activo" />
              <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
            </template>
          </el-table-column>
          <el-table-column v-if="puedeEditar" label="" width="60" align="center">
            <template #default="{ $index }">
              <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-rooster" @click="roosters.splice($index, 1)" />
            </template>
          </el-table-column>
        </el-table>
        <div class="text-xs text-gray-400 mt-1">Si dejas el nombre vacío se llama como sus días (por ejemplo 20X10). Un rooster que ya tiene trabajadores no se borra: queda inactivo.</div>
        <div v-if="err('roosters')" class="text-sm text-red-500 mt-2">{{ err('roosters') }}</div>
        <div v-if="puedeEditar" class="flex gap-2 mt-4">
          <el-button :icon="Plus" data-boton="agregar-rooster" @click="roosters.push({ id: null, nombre: '', dias_trabajo: 14, dias_libres: 7, dia_salida: null, dia_retorno: null, activo: true })">Agregar ítem</el-button>
          <el-button type="primary" :icon="Check" :loading="guardando === 'roosters'" data-boton="guardar-roosters" @click="guardar('roosters')">Guardar rooster</el-button>
        </div>
      </el-tab-pane>

      <!-- ───────── Leyenda del rooster ───────── -->
      <el-tab-pane label="Leyenda del rooster" name="leyenda-rooster">
        <LeyendaRooster :datos="leyendaRooster" :puede-editar="puedeEditar" @guardado="aplicar" />
      </el-tab-pane>

      <!-- ───────── Categorías ───────── -->
      <el-tab-pane label="Categorías" name="categorias">
        <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-2xl">
          Categorías de los trabajadores de <b>construcción civil</b> (operario, oficial, peón…). Salen en el tareo de construcción civil.
        </el-alert>
        <div class="max-w-2xl">
          <el-table :data="categorias" border size="small" empty-text="Todavía no hay categorías." data-tabla="categorias">
            <el-table-column label="N.°" width="60" align="center">
              <template #default="{ $index }">{{ $index + 1 }}</template>
            </el-table-column>
            <el-table-column label="Categoría">
              <template #default="{ row, $index }">
                <el-input v-if="puedeEditar" v-model="row.nombre" maxlength="40" placeholder="Ejemplo: OPERARIO" data-campo="nombre" />
                <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
                <div v-if="err(`categorias.${$index}.nombre`)" class="text-xs text-red-500 mt-1">{{ err(`categorias.${$index}.nombre`) }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Activo" width="90" align="center">
              <template #default="{ row }">
                <el-switch v-if="puedeEditar" v-model="row.activo" data-campo="activo" />
                <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column v-if="puedeEditar" label="" width="130" align="center">
              <template #default="{ $index }">
                <el-button size="small" :icon="Top" :disabled="$index === 0" title="Subir" @click="mover(categorias, $index, -1)" />
                <el-button size="small" :icon="Bottom" :disabled="$index === categorias.length - 1" title="Bajar" @click="mover(categorias, $index, 1)" />
                <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-categoria" @click="categorias.splice($index, 1)" />
              </template>
            </el-table-column>
          </el-table>
          <div class="text-xs text-gray-400 mt-1">Una categoría que ya tienen trabajadores no se borra: queda inactiva.</div>
          <div v-if="err('categorias')" class="text-sm text-red-500 mt-2">{{ err('categorias') }}</div>
          <div v-if="puedeEditar" class="flex gap-2 mt-4">
            <el-button :icon="Plus" data-boton="agregar-categoria" @click="categorias.push({ id: null, nombre: '', activo: true })">Agregar categoría</el-button>
            <el-button type="primary" :icon="Check" :loading="guardando === 'categorias'" data-boton="guardar-categorias" @click="guardar('categorias')">Guardar categorías</el-button>
          </div>
        </div>
      </el-tab-pane>

      <!-- ───────── Plazo y feriados ───────── -->
      <el-tab-pane label="Plazo y feriados" name="plazo">
        <div class="max-w-3xl">
          <el-alert type="info" :closable="false" show-icon class="!mb-4">
            El trabajador puede justificar una falta desde su pantalla solo dentro de este plazo, contado desde el día siguiente a la falta.
            Cuentan los días de <b>lunes a sábado</b>; los domingos y los feriados de esta lista no cuentan.
          </el-alert>
          <div class="flex items-center gap-2 mb-5">
            <span class="text-sm">Plazo para justificar una falta:</span>
            <el-input-number v-if="puedeEditar" v-model="plazo" :min="1" :max="30" size="small" controls-position="right" class="!w-24" data-campo="plazo" />
            <b v-else data-plazo>{{ plazo }}</b>
            <span class="text-sm">día(s) hábil(es)</span>
            <span v-if="err('plazo_justificacion')" class="text-xs text-red-500">{{ err('plazo_justificacion') }}</span>
          </div>
          <h3 class="font-semibold mb-2">Feriados</h3>
          <el-table :data="feriados" border size="small" empty-text="Todavía no hay feriados." data-tabla="feriados">
            <el-table-column label="Fecha" width="180">
              <template #default="{ row, $index }">
                <div v-if="puedeEditar" data-campo="fecha"><el-date-picker v-model="row.fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Fecha" class="!w-full" /></div>
                <span v-else>{{ fechaTexto(row.fecha) }}</span>
                <div v-if="err(`feriados.${$index}.fecha`)" class="text-xs text-red-500 mt-1">{{ err(`feriados.${$index}.fecha`) }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Descripción">
              <template #default="{ row, $index }">
                <el-input v-if="puedeEditar" v-model="row.descripcion" maxlength="100" placeholder="Ejemplo: NAVIDAD" data-campo="descripcion" />
                <span v-else>{{ row.descripcion }}</span>
                <div v-if="err(`feriados.${$index}.descripcion`)" class="text-xs text-red-500 mt-1">{{ err(`feriados.${$index}.descripcion`) }}</div>
              </template>
            </el-table-column>
            <el-table-column v-if="puedeEditar" label="" width="60" align="center">
              <template #default="{ $index }">
                <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-feriado" @click="feriados.splice($index, 1)" />
              </template>
            </el-table-column>
          </el-table>
          <div v-if="err('feriados')" class="text-sm text-red-500 mt-2">{{ err('feriados') }}</div>
          <div v-if="puedeEditar" class="flex gap-2 mt-4">
            <el-button :icon="Plus" data-boton="agregar-feriado" @click="feriados.push({ fecha: null, descripcion: '' })">Agregar feriado</el-button>
            <el-button type="primary" :icon="Check" :loading="guardando === 'plazo'" data-boton="guardar-plazo" @click="guardar('plazo')">Guardar plazo y feriados</el-button>
          </div>
        </div>
      </el-tab-pane>

      <!-- ───────── Estado de personal ───────── -->
      <el-tab-pane label="Estado de personal" name="estado-personal">
        <LeyendaEstado :leyenda="leyendaEstado" :puede-editar="puedeEditar" @guardado="aplicar" />
      </el-tab-pane>

      <!-- ───────── Indicadores para trabajador ───────── -->
      <el-tab-pane label="Indicadores" name="indicadores">
        <IndicadoresTrabajador :indicadores="indicadores.indicadores" :puntajes="indicadores.puntajes" :puede-editar="puedeEditar" @guardado="aplicar" />
      </el-tab-pane>
    </el-tabs>
  </div>
</template>
