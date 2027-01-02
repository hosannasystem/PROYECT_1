<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, EditPen, Delete, Download, Upload, Search, Document } from '@element-plus/icons-vue'
import { opcionesTrabajadores, listarTrabajadores, crearTrabajador, guardarTrabajador, borrarTrabajador, importarTrabajadores, excelTrabajadores, modeloTrabajadores } from '@/api/trabajadores'
import { descargarArchivo } from '@/utils/descargarArchivo'
import HerramientasPorDevolver from '@/components/vales/HerramientasPorDevolver.vue'
import FichaTrabajador from '@/components/trabajadores/FichaTrabajador.vue'

/**
 * «Trabajadores de obra» de un proyecto (obreros que luego se eligen como
 * responsables en los vales). Recursos Humanos los registra, corrige, pasa
 * a inactivo o borra y sube Excel; el gerente y los administradores solo ven
 * y descargan. RRHH de obra maneja los de su proyecto; el corporativo, todos.
 * Cada trabajador tiene su ficha (se une por el DNI).
 * Los adicionales usan la lista de su proyecto.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const route = useRoute()
const router = useRouter()

const proyectos = ref([])
const editaAlguno = ref(false) // ¿maneja la lista de algún proyecto?
const puedeEditar = ref(false) // ¿maneja la del proyecto elegido?
const proyectoId = ref(null)
const filas = ref([])
const siguiente = ref('N01')
const cargando = ref(false)
const buscar = ref('')
const verInactivos = ref(true)
// Listas para los datos del tareo (régimen, tipo, categoría, rooster) y turnos del proyecto.
const listas = ref({ regimenes: [], tipos: [], categorias: [], cargos: [], roosters: [], operadores: [] })
const turnos = ref([])
const OPERADOR = { maquinaria_pesada: 'Operador', equipo_liviano: 'Conductor' }
const TIPO = { empleado: 'Empleado', obrero: 'Obrero' }
const nombreDe = (lista, id) => (id ? lista.find((x) => x.id === id)?.nombre : '')
// Lo activo, más lo que ya tenía elegido (aunque esté desactivado).
const opcionesDe = (lista, actual) => lista.filter((x) => x.activo || x.id === actual)
// Los cargos activos, más el que ya tenía (aunque esté desactivado).
const cargos = computed(() => [...new Set([...listas.value.cargos.filter((c) => c.activo).map((c) => c.nombre), editado.value?.cargo].filter(Boolean))])

const proyecto = computed(() => proyectos.value.find((p) => p.id === proyectoId.value))
const visibles = computed(() => {
  const t = buscar.value.trim().toUpperCase()
  return filas.value.filter((f) => (verInactivos.value || f.activo) && (!t || [f.codigo, f.nombre_completo, f.dni, f.cargo].some((x) => (x || '').toUpperCase().includes(t))))
})
const activos = computed(() => filas.value.filter((f) => f.activo).length)

async function cargarOpciones() {
  cargando.value = true
  try {
    const r = await opcionesTrabajadores(props.quien)
    proyectos.value = r.proyectos
    editaAlguno.value = r.puede_editar
    listas.value = { regimenes: r.regimenes || [], tipos: r.tipos || [], categorias: r.categorias || [], cargos: r.cargos || [], roosters: r.roosters || [], operadores: r.operadores || [] }
    const desdeUrl = Number(route.query.proyecto)
    proyectoId.value = proyectos.value.some((p) => p.id === desdeUrl) ? desdeUrl : proyectos.value[0]?.id ?? null
    if (!proyectoId.value) cargando.value = false
  } catch (e) {
    cargando.value = false
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista de proyectos.')
  }
}

async function cargar() {
  if (!proyectoId.value) return
  cargando.value = true
  try {
    const r = await listarTrabajadores(props.quien, proyectoId.value)
    filas.value = r.data
    siguiente.value = r.siguiente_codigo
    turnos.value = r.turnos || []
    puedeEditar.value = !!r.puede_editar
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}
watch(proyectoId, (id) => {
  if (id && Number(route.query.proyecto) !== id) router.replace({ query: { ...route.query, proyecto: id } })
  cargar()
})

// ── Agregar / corregir ──
const dialogo = ref(false)
const editado = ref(null) // fila que se corrige (null = nuevo)
const form = ref({})
const errores = ref({})
const guardando = ref(false)

function abrir(fila = null) {
  editado.value = fila
  const tareo = (f) => ({ regimen: f?.regimen ?? null, tipo_trabajador: f?.tipo_trabajador ?? null, rrhh_categoria_id: f?.rrhh_categoria_id ?? null, rrhh_turno_id: f?.rrhh_turno_id ?? null, rrhh_rooster_id: f?.rrhh_rooster_id ?? null, rooster_inicio: f?.rooster_inicio ?? null, operador_tipo: f?.operador_tipo ?? null })
  form.value = fila
    ? { codigo: fila.codigo, nombre_completo: fila.nombre_completo, dni: fila.dni || '', cargo: fila.cargo || '', activo: fila.activo, ...tareo(fila) }
    : { codigo: siguiente.value, nombre_completo: '', dni: '', cargo: '', activo: true, ...tareo(null) }
  errores.value = {}
  dialogo.value = true
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    if (editado.value) await guardarTrabajador(editado.value.id, form.value)
    else await crearTrabajador({ proyecto_id: proyectoId.value, ...form.value })
    ElMessage.success(editado.value ? 'Trabajador guardado.' : `Trabajador ${form.value.codigo || ''} registrado.`)
    dialogo.value = false
    await cargar()
    refrescarCuenta()
  } catch (e) {
    const errs = e?.response?.data?.errors
    if (errs) errores.value = Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0]]))
    else ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

async function cambiarActivo(fila, activo) {
  try {
    const r = await guardarTrabajador(fila.id, { codigo: fila.codigo, nombre_completo: fila.nombre_completo, dni: fila.dni || '', cargo: fila.cargo || '', activo })
    fila.activo = activo
    // Se permite pasarlo a inactivo aunque tenga herramientas, pero se avisa.
    if (r.message?.includes('OJO')) ElMessage({ type: 'warning', message: r.message, duration: 6000 })
    refrescarCuenta()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar.')
  }
}

async function borrar(fila) {
  try {
    await ElMessageBox.confirm(`¿Borrar a ${fila.codigo} ${fila.nombre_completo}? Si solo dejó de trabajar, mejor pásalo a inactivo.`, 'Borrar trabajador', { confirmButtonText: 'Borrar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  try {
    await borrarTrabajador(fila.id)
    ElMessage.success('Trabajador borrado.')
    await cargar()
    refrescarCuenta()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo borrar.')
  }
}

function refrescarCuenta() {
  if (proyecto.value) {
    proyecto.value.total = filas.value.length
    proyecto.value.activos = activos.value
  }
}

// ── Excel ──
async function descargar() {
  try {
    descargarArchivo(await excelTrabajadores(props.quien, proyectoId.value), `trabajadores-${proyecto.value?.codigo || ''}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  }
}
async function modelo() {
  try {
    descargarArchivo(await modeloTrabajadores(), 'modelo-trabajadores.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el modelo.')
  }
}

const subiendo = ref(false)
const revision = ref(null) // lo que dijo el servidor del Excel
const archivo = ref(null)
const entrada = ref(null)
const ACCION = { nuevo: ['success', 'Nuevo'], corrige: ['warning', 'Se corrige'], igual: ['info', 'Sin cambios'] }

async function elegirArchivo(e) {
  const f = e.target.files?.[0]
  e.target.value = ''
  if (!f) return
  archivo.value = f
  subiendo.value = true
  try {
    revision.value = await importarTrabajadores(proyectoId.value, f)
  } catch (err) {
    const errs = err?.response?.data?.errors?.archivo
    ElMessage.error(errs ? errs[0] : err?.response?.data?.message || 'No se pudo leer el Excel.')
  } finally {
    subiendo.value = false
  }
}

async function confirmarImportar() {
  subiendo.value = true
  try {
    const r = await importarTrabajadores(proyectoId.value, archivo.value, true)
    ElMessage.success(r.message)
    revision.value = null
    await cargar()
    refrescarCuenta()
  } catch (err) {
    ElMessage.error(err?.response?.data?.errors?.archivo?.[0] || err?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    subiendo.value = false
  }
}

// ── Herramientas que tiene en su poder (vales de salida retornables) ──
const verHerramientas = ref(null) // trabajador elegido
const num = (n) => Number(n || 0).toLocaleString('es-PE', { maximumFractionDigits: 3 })

// ── Ficha del trabajador ──
const verFicha = ref(null) // trabajador elegido
const ESTADO_FICHA = { sin_dni: ['info', 'Sin DNI'], sin_ficha: ['danger', 'Sin ficha'], incompleta: ['warning', 'Incompleta'], completa: ['success', 'Completa'] }
function fichaGuardada(estado) {
  if (!verFicha.value) return
  verFicha.value.ficha = estado
  verFicha.value.revision ??= 'pendiente' // ficha recién creada
  verFicha.value.induccion ??= 0
}
// Revisión de Recursos Humanos (requisitos y conformidad).
const REVISION = { pendiente: ['warning', 'Pendiente'], observado: ['danger', 'Observado'], conforme: ['success', 'Conforme'] }

const fecha = (iso) => (iso ? new Date(iso).toLocaleDateString('es-PE') : '')

onMounted(cargarOpciones)
</script>

<template>
  <div>
    <div class="mb-3">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Trabajadores de obra</h2>
      <p class="text-sm text-gray-500">
        Obreros de cada proyecto, con su código (N01, N02…). En los vales retornables se eligen como responsables.
        Los adicionales usan la lista de su proyecto.
        Con «Ficha» se ven y llenan sus datos personales (se une por el DNI).
        Para el tareo, cada trabajador necesita su régimen (y, si corresponde, tipo, categoría, turno y rooster).
        <span v-if="!puedeEditar" data-solo-ver> Los registra y corrige el área de Recursos Humanos{{ editaAlguno ? ' de este proyecto' : '' }}; tú solo los ves.</span>
      </p>
    </div>

    <el-empty v-if="!cargando && !proyectos.length" description="No tienes proyectos a tu cargo." />

    <template v-else>
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <span class="text-sm font-semibold">Proyecto:</span>
        <el-select v-model="proyectoId" style="width: 340px" data-proyecto>
          <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`">
            <span>{{ p.codigo }} — {{ p.nombre }}</span>
            <span class="text-xs text-gray-400 ml-2">({{ p.activos }} activos)</span>
          </el-option>
        </el-select>
        <span v-if="proyecto?.adicionales?.length" class="text-xs text-gray-500" data-adicionales>También para: {{ proyecto.adicionales.join(', ') }}</span>
        <div class="flex-1" />
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar código, nombre, DNI…" style="width: 280px" data-buscar />
        <el-checkbox v-model="verInactivos">Ver inactivos</el-checkbox>
      </div>

      <div class="flex flex-wrap items-center gap-2 mb-3">
        <template v-if="puedeEditar">
          <el-button type="primary" :icon="Plus" :disabled="!proyectoId" data-boton="agregar" @click="abrir()">Agregar trabajador</el-button>
          <el-button :icon="Upload" :loading="subiendo" :disabled="!proyectoId" data-boton="subir" @click="entrada.click()">Subir Excel</el-button>
          <input ref="entrada" type="file" accept=".xlsx,.xls" class="hidden" data-archivo @change="elegirArchivo" />
          <el-button link type="primary" @click="modelo">Descargar modelo</el-button>
        </template>
        <el-button :icon="Download" :disabled="!proyectoId" @click="descargar">Descargar Excel</el-button>
        <div class="flex-1" />
        <span class="text-sm text-gray-500" data-cuenta>{{ activos }} activos de {{ filas.length }}</span>
      </div>

      <el-table v-loading="cargando" :data="visibles" border stripe size="small" empty-text="Todavía no hay trabajadores en este proyecto." data-tabla="trabajadores">
        <el-table-column label="Código" prop="codigo" width="90">
          <template #default="{ row }"><strong :data-codigo="row.codigo">{{ row.codigo }}</strong></template>
        </el-table-column>
        <el-table-column label="Nombres y apellidos" prop="nombre_completo" min-width="240" />
        <el-table-column label="DNI" prop="dni" width="100" />
        <el-table-column label="Cargo" prop="cargo" min-width="140">
          <template #default="{ row }">
            {{ row.cargo }}
            <el-tag v-if="row.operador_tipo" size="small" type="success" :title="listas.operadores.find((o) => o.valor === row.operador_tipo)?.texto" :data-operador="row.codigo">{{ OPERADOR[row.operador_tipo] }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Para el tareo" min-width="190">
          <template #default="{ row }">
            <div v-if="row.regimen || row.tipo_trabajador" class="text-xs leading-5" :data-tareo="row.codigo">
              <el-tag v-if="row.regimen" size="small" :type="row.regimen === 'construccion_civil' ? 'warning' : 'primary'" class="mr-1">{{ row.regimen === 'construccion_civil' ? 'Constr. civil' : 'Rég. común' }}</el-tag>
              <span>{{ [TIPO[row.tipo_trabajador], nombreDe(listas.categorias, row.rrhh_categoria_id)].filter(Boolean).join(' · ') }}</span>
              <div class="text-gray-500">{{ [nombreDe(turnos, row.rrhh_turno_id), nombreDe(listas.roosters, row.rrhh_rooster_id)].filter(Boolean).join(' · ') }}</div>
            </div>
            <span v-else class="text-xs text-red-400" :data-sin-regimen="row.codigo">Sin régimen</span>
          </template>
        </el-table-column>
        <el-table-column label="Estado" width="120" align="center">
          <template #default="{ row }">
            <el-switch v-if="puedeEditar" :model-value="row.activo" inline-prompt active-text="Activo" inactive-text="Inactivo" style="--el-switch-off-color: #9ca3af" :data-activo="row.codigo" @change="(v) => cambiarActivo(row, v)" />
            <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Activo' : 'Inactivo' }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="Ficha" width="125" align="center">
          <template #default="{ row }">
            <el-button size="small" :type="ESTADO_FICHA[row.ficha][0]" plain :icon="Document" :data-ficha="row.codigo" @click="verFicha = row">{{ ESTADO_FICHA[row.ficha][1] }}</el-button>
          </template>
        </el-table-column>
        <el-table-column label="Revisión RRHH" width="120" align="center">
          <template #default="{ row }">
            <el-tag v-if="row.revision" :type="REVISION[row.revision][0]" size="small" :data-revision="row.codigo">{{ REVISION[row.revision][1] }}</el-tag>
            <span v-else class="text-xs text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="Inducción" width="100" align="center">
          <template #default="{ row }">
            <el-tag v-if="row.induccion !== null && row.induccion !== undefined" :type="row.induccion === 5 ? 'success' : 'info'" size="small" :data-induccion="row.codigo">{{ row.induccion }} de 5</el-tag>
            <span v-else class="text-xs text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="Por devolver" width="130" align="center">
          <template #default="{ row }">
            <el-button v-if="row.por_devolver > 0" size="small" :type="row.herramientas_vencidas ? 'danger' : 'warning'" plain :data-por-devolver="row.codigo" @click="verHerramientas = row">
              {{ num(row.por_devolver) }}<span v-if="row.herramientas_vencidas">&nbsp;· {{ row.herramientas_vencidas }} vencida(s)</span>
            </el-button>
            <span v-else class="text-xs text-gray-400">—</span>
          </template>
        </el-table-column>
        <el-table-column label="Último cambio" min-width="150">
          <template #default="{ row }"><span class="text-xs text-gray-500">{{ row.actualizado_nombre }} {{ fecha(row.actualizado_en) }}</span></template>
        </el-table-column>
        <el-table-column v-if="puedeEditar" label="" width="110" align="center">
          <template #default="{ row }">
            <el-button size="small" :icon="EditPen" :data-editar="row.codigo" @click="abrir(row)" />
            <el-button size="small" type="danger" plain :icon="Delete" :data-borrar="row.codigo" @click="borrar(row)" />
          </template>
        </el-table-column>
      </el-table>
    </template>

    <!-- Agregar / corregir -->
    <el-dialog v-model="dialogo" :title="editado ? `Corregir ${editado.codigo}` : 'Agregar trabajador'" width="620px" data-dialogo="trabajador">
      <el-form label-position="top" @submit.prevent="guardar">
        <el-form-item label="Código" :error="errores.codigo">
          <el-input v-model="form.codigo" maxlength="10" placeholder="Vacío = el siguiente (N01, N02…)" data-campo="codigo" />
        </el-form-item>
        <el-form-item label="Nombres y apellidos" :error="errores.nombre_completo" required>
          <el-input v-model="form.nombre_completo" maxlength="200" data-campo="nombre_completo" />
        </el-form-item>
        <div class="grid grid-cols-2 gap-3">
          <el-form-item label="DNI (opcional)" :error="errores.dni">
            <el-input v-model="form.dni" maxlength="8" data-campo="dni" />
          </el-form-item>
          <el-form-item label="Cargo (opcional)" :error="errores.cargo">
            <el-select v-model="form.cargo" clearable filterable placeholder="Elige" no-match-text="No está. Agrégalo en «Configuración de RRHH», pestaña «Cargos»." no-data-text="Agrega los cargos en «Configuración de RRHH»." class="!w-full" data-campo="cargo">
              <el-option v-for="c in cargos" :key="c" :value="c" :label="c" />
            </el-select>
          </el-form-item>
        </div>
        <div class="border-t border-gray-200 dark:border-gray-700 pt-3 mt-1">
          <div class="text-sm font-semibold mb-2">Para el tareo</div>
          <div class="grid grid-cols-2 gap-3">
            <el-form-item label="Régimen" :error="errores.regimen">
              <el-radio-group v-model="form.regimen" data-campo="regimen" @change="(v) => v !== 'construccion_civil' && (form.rrhh_categoria_id = null)">
                <el-radio v-for="o in listas.regimenes" :key="o.valor" :value="o.valor">{{ o.texto }}</el-radio>
              </el-radio-group>
            </el-form-item>
            <el-form-item label="Tipo de trabajador" :error="errores.tipo_trabajador">
              <el-radio-group v-model="form.tipo_trabajador" data-campo="tipo_trabajador">
                <el-radio v-for="o in listas.tipos" :key="o.valor" :value="o.valor">{{ o.texto }}</el-radio>
              </el-radio-group>
            </el-form-item>
            <el-form-item v-if="form.regimen === 'construccion_civil'" label="Categoría" :error="errores.rrhh_categoria_id">
              <el-select v-model="form.rrhh_categoria_id" clearable placeholder="Elige" class="!w-full" data-campo="categoria">
                <el-option v-for="c in opcionesDe(listas.categorias, form.rrhh_categoria_id)" :key="c.id" :value="c.id" :label="c.nombre" />
              </el-select>
            </el-form-item>
            <el-form-item label="Turno (horario de trabajo)" :error="errores.rrhh_turno_id">
              <el-select v-model="form.rrhh_turno_id" clearable :placeholder="turnos.length ? 'Elige' : 'El proyecto no tiene turnos'" class="!w-full" data-campo="turno">
                <el-option v-for="t in opcionesDe(turnos, form.rrhh_turno_id)" :key="t.id" :value="t.id" :label="`${t.nombre} (${t.ingreso} a ${t.salida})`" />
              </el-select>
            </el-form-item>
            <el-form-item label="Rooster" :error="errores.rrhh_rooster_id">
              <el-select v-model="form.rrhh_rooster_id" clearable placeholder="Sin rooster" class="!w-full" data-campo="rooster">
                <el-option v-for="r in opcionesDe(listas.roosters, form.rrhh_rooster_id)" :key="r.id" :value="r.id" :label="`${r.nombre} (${r.dias_trabajo} de trabajo, ${r.dias_libres} libres)`" />
              </el-select>
            </el-form-item>
            <el-form-item v-if="form.rrhh_rooster_id" label="Primer día de trabajo de su ciclo" :error="errores.rooster_inicio">
              <div class="w-full" data-campo="rooster_inicio"><el-date-picker v-model="form.rooster_inicio" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Fecha" class="!w-full" /></div>
            </el-form-item>
          </div>
          <div class="text-xs text-gray-400">El turno sirve para calcular las horas cuando cambian la entrada o la salida; con el rooster, el tareo propone sus días libres (DL).</div>
        </div>
        <div class="border-t border-gray-200 dark:border-gray-700 pt-3 mt-3">
          <div class="text-sm font-semibold mb-2">Para «Estado de personal»</div>
          <el-form-item label="¿Maneja un equipo?" :error="errores.operador_tipo" class="!mb-1">
            <el-select v-model="form.operador_tipo" clearable placeholder="No es operador ni conductor" class="!w-full" data-campo="operador_tipo">
              <el-option v-for="o in listas.operadores" :key="o.valor" :value="o.valor" :label="o.texto" />
            </el-select>
          </el-form-item>
          <div class="text-xs text-gray-400">Solo ellos indican si están trabajando o parados (sin equipo, sin frente de trabajo…).</div>
          <div v-if="form.operador_tipo && !form.dni" class="text-xs text-amber-600 mt-1" data-aviso-dni>Ponle su DNI: sin él no puede entrar con su cuenta a indicar su estado.</div>
        </div>
      </el-form>
      <template #footer>
        <el-button @click="dialogo = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-boton="guardar-trabajador" @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>

    <!-- Ficha del trabajador -->
    <el-dialog :model-value="!!verFicha" :title="verFicha ? `Ficha de ${verFicha.codigo} ${verFicha.nombre_completo}` : ''" width="1180px" top="4vh" destroy-on-close data-dialogo="ficha" @close="verFicha = null">
      <FichaTrabajador v-if="verFicha" :quien="quien === 'staff' ? 'staff' : 'empleado'" :trabajador-id="verFicha.id" @guardada="fichaGuardada" @revision="(r) => verFicha && (verFicha.revision = r)" @induccion="(n) => verFicha && (verFicha.induccion = n)" />
    </el-dialog>

    <!-- Herramientas que tiene en su poder -->
    <el-dialog :model-value="!!verHerramientas" :title="verHerramientas ? `Herramientas por devolver: ${verHerramientas.codigo} ${verHerramientas.nombre_completo}` : ''" width="1240px" data-dialogo="herramientas" @close="verHerramientas = null">
      <HerramientasPorDevolver v-if="verHerramientas" :quien="quien === 'staff' ? 'staff' : 'rrhh'" :trabajador-id="verHerramientas.id" />
    </el-dialog>

    <!-- Revisión del Excel -->
    <el-dialog :model-value="!!revision" title="Subir trabajadores desde Excel" width="760px" data-dialogo="importar" @close="revision = null">
      <template v-if="revision">
        <el-alert v-if="revision.errores.length" type="error" show-icon :closable="false" class="mb-3" data-alerta="errores" title="Corrige el Excel y vuelve a subirlo: no se guarda nada mientras haya errores.">
          <ul class="list-disc pl-5 mt-1">
            <li v-for="(e, i) in revision.errores.slice(0, 30)" :key="i">{{ e }}</li>
          </ul>
          <div v-if="revision.errores.length > 30">… y {{ revision.errores.length - 30 }} errores más.</div>
        </el-alert>
        <el-alert v-else type="success" show-icon :closable="false" class="mb-3" data-alerta="ok"
          :title="`${revision.nuevos} nuevos, ${revision.corrige} se corrigen, ${revision.iguales} sin cambios. No se quita a nadie de la lista.`" />
        <el-table :data="revision.filas" border size="small" max-height="360">
          <el-table-column label="Fila" prop="fila" width="60" />
          <el-table-column label="Código" prop="codigo" width="80" />
          <el-table-column label="Nombres y apellidos" prop="nombre_completo" min-width="200" />
          <el-table-column label="DNI" prop="dni" width="95" />
          <el-table-column label="Cargo" prop="cargo" min-width="110" />
          <el-table-column label="Régimen" width="110">
            <template #default="{ row }">{{ row.regimen ? (row.regimen === 'construccion_civil' ? 'Constr. civil' : 'Rég. común') : '' }}</template>
          </el-table-column>
          <el-table-column label="" width="110" align="center">
            <template #default="{ row }"><el-tag :type="ACCION[row.accion][0]" size="small">{{ ACCION[row.accion][1] }}</el-tag></template>
          </el-table-column>
        </el-table>
      </template>
      <template #footer>
        <el-button @click="revision = null">Cancelar</el-button>
        <el-button type="primary" :loading="subiendo" :disabled="!revision || revision.errores.length > 0 || revision.nuevos + revision.corrige === 0" data-boton="confirmar-importar" @click="confirmarImportar">Guardar</el-button>
      </template>
    </el-dialog>
  </div>
</template>
