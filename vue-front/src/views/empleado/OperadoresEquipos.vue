<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Clock, WarningFilled } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import RevisionEquipo from '@/components/equipos/RevisionEquipo.vue'
import DetalleRecepcion from '@/components/equipos/DetalleRecepcion.vue'
import ElegirFrente from '@/components/equipos/ElegirFrente.vue'
import { opcionesOperadoresEquipos, verOperadoresEquipos, historialEquipo, asignarOperador, cambiarFrente, terminarAsignacion, entregarPorOperador, confirmarEntrega } from '@/api/operadoresEquipos'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'
import { fechaHora as horaParada } from '@/utils/estadoPersonal'

/**
 * «Operadores de equipos»: quién maneja cada equipo de día y de noche, quién
 * lo tiene ahora y las entregas por confirmar. Asignan el jefe de equipos, su
 * asistente y Producción, y eligen a qué actividad (frente) va cada operador
 * entre las que designó Control de proyecto; confirman el jefe y su asistente; el controlador mira.
 */
const cargando = ref(true)
const proyectos = ref([])
const proyectoId = ref(null)
const d = ref(null)
const guardando = ref(false)
const errores = ref({})
const err = (c) => errores.value[c]?.[0]
const activos = computed(() => (d.value?.equipos || []).filter((e) => e.activo || e.lo_tiene || e.por_confirmar.length))

async function cargar() {
  cargando.value = true
  try {
    d.value = await verOperadoresEquipos(proyectoId.value)
  } catch (e) {
    d.value = null
    ElMessage.error(errorDe(e, 'No se pudieron cargar los operadores.'))
  } finally {
    cargando.value = false
  }
}
onMounted(async () => {
  try {
    proyectos.value = (await opcionesOperadoresEquipos()).proyectos
    proyectoId.value = proyectos.value[0]?.id ?? null
    if (proyectoId.value) await cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los operadores.'))
  } finally {
    cargando.value = false
  }
})
async function enviar(peticion, alTerminar = () => {}) {
  guardando.value = true
  errores.value = {}
  try {
    const r = await peticion()
    d.value = r
    alTerminar()
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}

// ── A qué actividad va: las que designó Control al equipo y se ejecutan hoy; si no hay, todas las de la obra ──
const designadasHoy = (e) => e.actividades.filter((a) => !a.programada)
const opcionesFrente = (e) => (designadasHoy(e).length ? designadasHoy(e) : d.value.actividades)
// Propone lo que ya tenía, o la única que hay designada.
function proponer(equipo, asignacion) {
  const tenia = (asignacion?.frentes || []).filter((f) => !f.aviso).map((f) => f.actividad_id)
  const suyas = designadasHoy(equipo)
  return tenia.length ? tenia : suyas.length === 1 ? [suyas[0].id] : []
}
const horasDe = (asignacion) => Object.fromEntries((asignacion?.frentes || []).map((f) => [f.actividad_id, f.horas === null ? '' : String(f.horas)]))
const conFrente = (a) => a.frentes.some((f) => !f.aviso)
const frente = ref(null) // { equipo, asignacion, actividades, desde }
function abrirFrente(equipo, asignacion) {
  errores.value = {}
  frente.value = { equipo, asignacion, actividades: proponer(equipo, asignacion), horas: horasDe(asignacion), desde: d.value.hoy }
}
const guardarFrente = () => enviar(() => cambiarFrente(frente.value.asignacion.id, { actividades: frente.value.actividades, horas: frente.value.horas, desde: frente.value.desde }), () => (frente.value = null))

// ── Asignar o cambiar ──
const asignar = ref(null) // { equipo, turno, actual, trabajador_id, desde }
function abrirAsignar(equipo, t) {
  errores.value = {}
  asignar.value = { equipo, turno: t, actual: t.asignacion, trabajador_id: null, desde: d.value.hoy, actividades: proponer(equipo, t.asignacion), horas: horasDe(t.asignacion) }
}
// Primero los que manejan ese tipo de equipo.
const operadores = computed(() => [...(d.value?.operadores || [])].sort((a, b) => (b.maneja === asignar.value?.equipo.tipo) - (a.maneja === asignar.value?.equipo.tipo)))
const guardarAsignar = () => enviar(() => asignarOperador(asignar.value.equipo.id, { trabajador_id: asignar.value.trabajador_id, turno: asignar.value.turno.turno, desde: asignar.value.desde, actividades: asignar.value.actividades, horas: asignar.value.horas }), () => (asignar.value = null))

// ── Dejar el turno sin operador ──
const terminar = ref(null) // { equipo, asignacion, hasta }
function abrirTerminar(equipo, asignacion) {
  errores.value = {}
  terminar.value = { equipo, asignacion, hasta: d.value.hoy }
}
const guardarTerminar = () => enviar(() => terminarAsignacion(terminar.value.asignacion.id, terminar.value.hasta), () => (terminar.value = null))

// ── Entrega y confirmación ──
const entrega = ref(null) // { equipo, recepcion, accion: 'confirmar' | 'entregar' }
function abrirEntrega(equipo, recepcion, accion) {
  errores.value = {}
  entrega.value = { equipo, recepcion, accion }
}
const confirmar = () => enviar(() => confirmarEntrega(entrega.value.recepcion.id), () => (entrega.value = null))
async function entregarPor(datos) {
  try {
    await ElMessageBox.confirm(`Vas a anotar la entrega por ${entrega.value.recepcion.operador}. Quedará confirmada con tu nombre.`, 'Anotar entrega', { confirmButtonText: 'Anotar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  enviar(() => entregarPorOperador(entrega.value.recepcion.id, datos), () => (entrega.value = null))
}
const paraEntregar = (r) => r.items.map((i) => ({ id: i.id, descripcion: i.descripcion, cantidad: i.cantidad, condicion: i.recibe_condicion, recibido: [i.recibe ? 'OK' : 'FALTA', i.recibe_condicion, i.recibe_comentario].filter(Boolean).join(' · ') }))

// ── Historial ──
const historial = ref(null)
async function abrirHistorial(e) {
  try {
    historial.value = await historialEquipo(e.id)
  } catch (er) {
    ElMessage.error(errorDe(er, 'No se pudo cargar el historial.'))
  }
}
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Operadores de equipos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Quién maneja cada equipo y quién lo tiene ahora. El operador lo recibe y lo entrega desde su celular.</p>
    </div>
    <el-select v-model="proyectoId" class="!w-full sm:!w-96 mb-3" data-proyecto @change="cargar">
      <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
    </el-select>

    <div v-loading="cargando" class="min-h-40">
      <template v-if="d">
        <el-alert v-if="d.puede_asignar && !d.operadores.length" type="warning" show-icon :closable="false" class="!mb-3" data-alerta="sin-operadores" title="No hay operadores para asignar. Recursos Humanos los marca en «Trabajadores de obra» («¿Maneja un equipo?») y deben tener su DNI." />
        <el-table :data="activos" border size="small" empty-text="No hay equipos activos en el máster." header-cell-class-name="cab-verde" data-tabla="operadores">
          <el-table-column label="EQUIPO" min-width="140">
            <template #default="{ row }">
              <div :data-equipo="row.codigo"><b>{{ row.codigo }}</b> <el-tag v-if="!row.activo" size="small" type="info">Inactivo</el-tag></div>
              <div class="text-xs text-gray-500">{{ row.descripcion }} {{ row.modelo }}</div>
              <div v-if="row.parado" class="text-xs font-medium text-red-600" :data-parado="row.codigo">PARADO desde el {{ horaParada(row.parado.inicio) }} · {{ row.parado.motivos }}</div>
            </template>
          </el-table-column>
          <el-table-column label="ACTIVIDAD O FRENTE DE TRABAJO" min-width="215">
            <template #default="{ row }">
              <div :data-actividades="row.codigo">
                <div v-for="a in row.actividades" :key="a.id" class="mb-1">
                  <b>{{ a.codigo }}</b> {{ a.nombre }}
                  <div class="text-xs" :class="a.programada ? 'text-amber-600' : 'text-gray-500'">{{ a.programada ? 'empieza' : 'desde' }} el {{ fechaCorta(a.desde) }}{{ a.hasta ? ` hasta el ${fechaCorta(a.hasta)}` : '' }}{{ a.horas_control ? ` · ${a.horas_control} h por día` : '' }}</div>
                </div>
                <span v-if="!row.actividades.length" class="text-gray-400">Control de proyecto todavía no designó ninguna</span>
              </div>
            </template>
          </el-table-column>
          <el-table-column v-for="(t, i) in ['DÍA', 'NOCHE']" :key="t" :label="`OPERADOR TURNO ${t}`" min-width="235">
            <template #default="{ row }">
              <div :data-turno="`${row.codigo}-${row.turnos[i].turno}`">
                <template v-if="row.turnos[i].asignacion">
                  <div class="font-medium">{{ row.turnos[i].asignacion.nombre }}</div>
                  <div class="text-xs text-gray-500">desde el {{ fechaCorta(row.turnos[i].asignacion.desde) }} · asignó {{ row.turnos[i].asignacion.asignado_nombre }}</div>
                  <div v-if="!row.turnos[i].asignacion.trabajador_activo" class="text-xs text-amber-600"><el-icon class="align-middle"><WarningFilled /></el-icon> Ya no está activo en la obra</div>
                  <div class="mt-1 text-xs" data-frente>
                    <div v-for="f in row.turnos[i].asignacion.frentes" :key="f.codigo">
                      <span class="text-gray-500">Va a</span> <b>{{ f.codigo }}</b> {{ f.nombre }}<b v-if="f.horas"> · {{ f.horas }} h por día</b>
                      <span v-if="f.aviso" class="text-amber-600">({{ f.aviso }}: elige otra)</span>
                    </div>
                    <div v-if="!conFrente(row.turnos[i].asignacion)" class="text-amber-600"><el-icon class="align-middle"><WarningFilled /></el-icon> Sin frente designado</div>
                  </div>
                </template>
                <span v-else class="text-gray-400">Sin operador</span>
                <div v-if="d.puede_asignar && row.activo" class="mt-1 [&_.el-button]:!ml-0 flex flex-wrap gap-1.5">
                  <el-button v-if="row.turnos[i].asignacion" size="small" type="primary" plain data-boton="frente" @click="abrirFrente(row, row.turnos[i].asignacion)">{{ conFrente(row.turnos[i].asignacion) ? 'Cambiar frente' : 'Elegir frente' }}</el-button>
                  <el-button size="small" :type="row.turnos[i].asignacion ? 'warning' : 'success'" plain data-boton="asignar" @click="abrirAsignar(row, row.turnos[i])">{{ row.turnos[i].asignacion ? 'Cambiar operador' : 'Asignar' }}</el-button>
                  <el-button v-if="row.turnos[i].asignacion" size="small" plain data-boton="terminar" @click="abrirTerminar(row, row.turnos[i].asignacion)">Quitar</el-button>
                </div>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="LO TIENE AHORA" min-width="180">
            <template #default="{ row }">
              <div :data-tiene="row.codigo">
                <template v-if="row.lo_tiene">
                  <div class="font-medium">{{ row.lo_tiene.operador }}</div>
                  <div class="text-xs text-gray-500">lo recibió el {{ fechaCorta(row.lo_tiene.recibido_el) }}</div>
                  <el-button v-if="d.puede_confirmar" size="small" link type="primary" data-boton="entregar-por" @click="abrirEntrega(row, row.lo_tiene, 'entregar')">Anotar su entrega</el-button>
                </template>
                <span v-else class="text-gray-400">Nadie</span>
                <div v-for="r in row.por_confirmar" :key="r.id" class="mt-1 text-xs text-amber-700 dark:text-amber-400">
                  {{ r.operador }} lo entregó el {{ fechaCorta(r.entregado_el) }}.
                  <el-button size="small" type="warning" plain data-boton="ver-entrega" @click="abrirEntrega(row, r, 'confirmar')">{{ d.puede_confirmar ? 'Revisar y confirmar' : 'Ver' }}</el-button>
                </div>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="HISTORIAL" width="100" align="center">
            <template #default="{ row }"><el-button size="small" :icon="Clock" :data-historial="row.codigo" @click="abrirHistorial(row)" /></template>
          </el-table-column>
        </el-table>
      </template>
    </div>

    <el-dialog :model-value="!!asignar" :title="asignar ? `${asignar.equipo.codigo} · turno ${asignar.turno.texto}` : ''" width="min(480px, 94vw)" append-to-body @close="asignar = null">
      <div v-if="asignar" class="space-y-3">
        <p v-if="asignar.actual" class="text-sm">Ahora lo maneja <b>{{ asignar.actual.nombre }}</b>: al guardar, su asignación termina y queda en el historial.</p>
        <div>
          <label class="block text-sm mb-1">Operador</label>
          <el-select v-model="asignar.trabajador_id" filterable placeholder="Elige al operador" class="w-full" data-campo="trabajador">
            <el-option v-for="o in operadores" :key="o.id" :value="o.id" :label="`${o.nombre} — ${o.tipo}`" />
          </el-select>
          <div v-if="err('trabajador_id')" class="text-xs text-red-500 mt-1" data-error>{{ err('trabajador_id') }}</div>
        </div>
        <div>
          <label class="block text-sm mb-1">Desde</label>
          <el-date-picker v-model="asignar.desde" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-full" />
          <div v-if="err('desde')" class="text-xs text-red-500 mt-1" data-error>{{ err('desde') }}</div>
        </div>
        <ElegirFrente v-model="asignar.actividades" v-model:horas="asignar.horas" :error-horas="err('horas')" :opciones="opcionesFrente(asignar.equipo)" :designadas="!!designadasHoy(asignar.equipo).length" :error="err('actividades')" />
      </div>
      <template #footer>
        <el-button :disabled="guardando" @click="asignar = null">Cancelar</el-button>
        <el-button type="primary" color="#002060" :loading="guardando" data-boton="guardar-asignar" @click="guardarAsignar">Guardar</el-button>
      </template>
    </el-dialog>

    <el-dialog :model-value="!!frente" :title="frente ? `Frente de trabajo · ${frente.equipo.codigo}` : ''" width="min(480px, 94vw)" append-to-body @close="frente = null">
      <div v-if="frente" class="space-y-3" data-ventana="frente">
        <p class="text-sm"><b>{{ frente.asignacion.nombre }}</b> sigue con el equipo en el turno {{ frente.asignacion.turno }}: solo cambia a dónde va.</p>
        <ElegirFrente v-model="frente.actividades" v-model:horas="frente.horas" :error-horas="err('horas')" :opciones="opcionesFrente(frente.equipo)" :designadas="!!designadasHoy(frente.equipo).length" :error="err('actividades')" />
        <div>
          <label class="block text-sm mb-1">Desde</label>
          <el-date-picker v-model="frente.desde" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-full" />
          <div v-if="err('desde')" class="text-xs text-red-500 mt-1" data-error>{{ err('desde') }}</div>
        </div>
      </div>
      <template #footer>
        <el-button :disabled="guardando" @click="frente = null">Cancelar</el-button>
        <el-button type="primary" color="#002060" :loading="guardando" data-boton="guardar-frente" @click="guardarFrente">Guardar</el-button>
      </template>
    </el-dialog>

    <el-dialog :model-value="!!terminar" title="Quitar operador" width="min(440px, 94vw)" append-to-body @close="terminar = null">
      <div v-if="terminar" class="space-y-3">
        <p class="text-sm"><b>{{ terminar.asignacion.nombre }}</b> dejará de manejar {{ terminar.equipo.codigo }}. Si todavía tiene el equipo, le seguirá saliendo para que lo entregue.</p>
        <label class="block text-sm">Último día</label>
        <el-date-picker v-model="terminar.hasta" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-full" />
        <div v-if="err('hasta')" class="text-xs text-red-500" data-error>{{ err('hasta') }}</div>
      </div>
      <template #footer>
        <el-button :disabled="guardando" @click="terminar = null">Cancelar</el-button>
        <el-button type="danger" :loading="guardando" data-boton="guardar-terminar" @click="guardarTerminar">Quitar</el-button>
      </template>
    </el-dialog>

    <el-dialog :model-value="!!entrega" :title="entrega ? `Entrega de ${entrega.equipo.codigo}` : ''" width="min(860px, 96vw)" append-to-body destroy-on-close @close="entrega = null">
      <template v-if="entrega">
        <template v-if="entrega.accion === 'confirmar'">
          <DetalleRecepcion :recepcion="entrega.recepcion" />
          <el-button v-if="d.puede_confirmar" class="mt-4" type="success" :loading="guardando" data-boton="confirmar-entrega" @click="confirmar">Confirmar entrega</el-button>
        </template>
        <template v-else>
          <p class="text-sm mb-3">Solo si <b>{{ entrega.recepcion.operador }}</b> no puede entregarlo desde su celular.</p>
          <RevisionEquipo modo="entregar" :accesorios="paraEntregar(entrega.recepcion)" :motivos="d.motivos" :hoy="d.hoy" :desde="entrega.recepcion.recibido_el" :errores="errores" :guardando="guardando" @guardar="entregarPor" @cancelar="entrega = null" />
        </template>
      </template>
    </el-dialog>

    <el-dialog :model-value="!!historial" :title="historial ? `Historial de ${historial.codigo} — ${historial.descripcion}` : ''" width="min(900px, 96vw)" append-to-body @close="historial = null">
      <div v-if="historial" class="space-y-5" data-historial-equipo>
        <div>
          <h4 class="font-semibold mb-2">Operadores</h4>
          <p v-if="!historial.asignaciones.length" class="text-sm text-gray-400">Todavía no tuvo operadores.</p>
          <ul class="text-sm space-y-1">
            <li v-for="a in historial.asignaciones" :key="a.id"><b>{{ a.nombre }}</b> ({{ a.turno }}) · {{ a.hasta ? `del ${fechaCorta(a.desde)} al ${fechaCorta(a.hasta)}` : `desde el ${fechaCorta(a.desde)}` }} · asignó {{ a.asignado_nombre }}<span v-if="a.terminado_nombre">, terminó {{ a.terminado_nombre }}</span>
              <div v-for="(f, n) in a.frentes" :key="n" class="pl-4 text-xs text-gray-500" data-frente-historial>Frente <b>{{ f.codigo }}</b> {{ f.nombre }}{{ f.horas ? ` · ${f.horas} h por día` : '' }} · {{ f.hasta ? `del ${fechaCorta(f.desde)} al ${fechaCorta(f.hasta)}` : `desde el ${fechaCorta(f.desde)}` }} · designó {{ f.designado_nombre }}{{ f.terminado_nombre ? ` · cambió ${f.terminado_nombre}` : '' }}</div>
            </li>
          </ul>
        </div>
        <div>
          <h4 class="font-semibold mb-2">Entregas y recepciones</h4>
          <p v-if="!historial.recepciones.length" class="text-sm text-gray-400">Todavía no hay.</p>
          <DetalleRecepcion v-for="r in historial.recepciones" :key="r.id" class="mb-4" :recepcion="r" />
        </div>
      </div>
    </el-dialog>
  </EmpleadoLayout>
</template>

<style scoped>
:deep(.cab-verde.el-table__cell) { background: #00b050 !important; color: #fff; }
</style>
