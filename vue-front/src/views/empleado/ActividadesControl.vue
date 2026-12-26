<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Delete, Top, Bottom, Tickets } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TiemposEquipos from '@/components/equipos/TiemposEquipos.vue'
import PartidasPresupuesto from '@/components/equipos/PartidasPresupuesto.vue'
import { verTiempos, opcionesActividades, verActividades, guardarActividades, terminarActividad, reactivarActividad } from '@/api/actividadesControl'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Actividades de control» (hoja modelo): grupos numerados con sus
 * actividades y su vigencia (desde y hasta). Control de proyecto las digita o
 * las copia del presupuesto, y puede terminarlas antes o volver a activarlas.
 * En la segunda pestaña digita los tiempos no productivos. El parte diario de un equipo pesado
 * ofrece las que estaban activas ese día.
 */
const cargando = ref(true)
const proyectos = ref([])
const proyectoId = ref(null)
const datos = ref(null)
const ver = ref('todas')

const editando = ref(false)
const guardando = ref(false)
const grupos = ref([]) // copia que se edita
const quitarGrupos = ref([])
const quitarActividades = ref([])
const errores = ref({})
let clave = 0

// ── Tiempos no productivos ──
const paso = ref('actividades')
const tiempos = ref(null)
const editandoTiempos = ref(false)
watch([paso, proyectoId], async () => {
  tiempos.value = null
  if (paso.value !== 'tiempos' || !proyectoId.value) return
  const p = proyectoId.value
  try {
    const r = await verTiempos(p)
    if (p === proyectoId.value) tiempos.value = r
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los tiempos no productivos.'))
    paso.value = 'actividades'
  }
})

// ── Vigencia para varias a la vez ──
const vigencia = ref({ desde: null, hasta: null })
const marcadas = ref(new Set()) // claves de las actividades marcadas
const conFecha = (a) => a.estado !== 'terminada'
const todas = computed(() => grupos.value.flatMap((g) => g.actividades).filter(conFecha))
function marcar(lista, si) {
  const s = new Set(marcadas.value)
  lista.filter(conFecha).forEach((a) => (si ? s.add(a.clave) : s.delete(a.clave)))
  marcadas.value = s
}
const estan = (lista) => lista.some(conFecha) && lista.filter(conFecha).every((a) => marcadas.value.has(a.clave))
function ponerVigencia() {
  errores.value = {}
  const n = todas.value.filter((a) => marcadas.value.has(a.clave))
  n.forEach((a) => Object.assign(a, vigencia.value))
  marcadas.value = new Set()
  ElMessage.success(`Fechas puestas a ${n.length} ${n.length === 1 ? 'actividad' : 'actividades'}. Falta «Guardar».`)
}

const ESTADOS = { activa: { texto: 'Activa', tipo: 'success' }, programada: { texto: 'Programada', tipo: 'warning' }, terminada: { texto: 'Terminada', tipo: 'info' }, ultimo: { texto: 'Último día', tipo: 'warning' } }
// La que termina hoy todavía cuenta hoy: se muestra aparte y se puede deshacer.
const etiqueta = (a) => ESTADOS[a.estado === 'activa' && a.hasta === datos.value.hoy ? 'ultimo' : a.estado]

function poner(r) {
  datos.value = r
  editando.value = false
  errores.value = {}
  quitarGrupos.value = []
  quitarActividades.value = []
  marcadas.value = new Set()
}
async function cargar() {
  cargando.value = true
  try {
    poner(await verActividades(proyectoId.value))
  } catch (e) {
    datos.value = null
    ElMessage.error(errorDe(e, 'No se pudieron cargar las actividades.'))
  } finally {
    cargando.value = false
  }
}
onMounted(async () => {
  try {
    proyectos.value = (await opcionesActividades()).proyectos
    proyectoId.value = proyectos.value[0]?.id ?? null
    if (proyectoId.value) await cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar las actividades.'))
  } finally {
    cargando.value = false
  }
})

// Al mirar: con el filtro. Al editar: todo, porque los avisos van por posición.
const lista = computed(() => {
  if (editando.value) return grupos.value
  return (datos.value?.grupos || [])
    .map((g, i) => ({ ...g, numero: i + 1, actividades: g.actividades.filter((a) => ver.value === 'todas' || (ver.value === 'terminadas') === (a.estado === 'terminada')) }))
    .filter((g) => ver.value === 'todas' || g.actividades.length)
})

function empezar() {
  if (editando.value) return
  vigencia.value = { desde: datos.value.hoy, hasta: null }
  grupos.value = datos.value.grupos.map((g) => ({ ...g, clave: ++clave, actividades: g.actividades.map((a) => ({ ...a, clave: ++clave })) }))
  editando.value = true
}
function insertarGrupo() {
  empezar()
  errores.value = {}
  grupos.value.push({ id: null, nombre: '', clave: ++clave, actividades: [] })
}
function insertarActividad(grupo) {
  errores.value = {}
  grupo.actividades.push({ id: null, codigo: '', nombre: '', estado: null, ...vigencia.value, periodos: [], clave: ++clave })
}

// ── Desde el presupuesto ──
const eligiendo = ref(false)
const codigos = computed(() => (editando.value ? grupos.value : datos.value?.grupos || []).flatMap((g) => g.actividades.map((a) => a.codigo.trim().toUpperCase())))
/** elegidas: [{ grupo, codigo, nombre }]; las del mismo grupo van juntas. */
function agregarPartidas(elegidas) {
  empezar()
  errores.value = {}
  for (const p of elegidas) {
    let g = grupos.value.find((x) => x.nombre.trim().toUpperCase() === p.grupo)
    if (!g) {
      grupos.value.push({ id: null, nombre: p.grupo, clave: ++clave, actividades: [] })
      g = grupos.value.at(-1)
    }
    g.actividades.push({ id: null, codigo: p.codigo, nombre: p.nombre, estado: null, ...vigencia.value, periodos: [], clave: ++clave })
  }
  eligiendo.value = false
  ElMessage.success(`Se agregaron ${elegidas.length}. Revisa los códigos y las fechas, y pulsa «Guardar».`)
}
async function confirmarQuitar(texto) {
  try {
    await ElMessageBox.confirm(`${texto} Se aplica al pulsar «Guardar».`, 'Quitar', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
    return true
  } catch {
    return false
  }
}
async function quitarActividad(grupo, a) {
  if (a.id) {
    if (!(await confirmarQuitar(`¿Quitar «${a.codigo} ${a.nombre}»? Si ya se ejecutó, es mejor terminarla para que quede en el historial.`))) return
    quitarActividades.value.push(a.id)
  }
  errores.value = {}
  grupo.actividades.splice(grupo.actividades.indexOf(a), 1)
}
async function quitarGrupo(g) {
  const guardadas = g.actividades.filter((a) => a.id)
  if (g.id && !(await confirmarQuitar(`¿Quitar el grupo «${g.nombre}»${guardadas.length ? ` y sus ${guardadas.length} actividades` : ''}?`))) return
  if (g.id) quitarGrupos.value.push(g.id)
  quitarActividades.value.push(...guardadas.map((a) => a.id))
  errores.value = {}
  grupos.value.splice(grupos.value.indexOf(g), 1)
}
function mover(arreglo, i, paso) {
  errores.value = {}
  const [x] = arreglo.splice(i, 1)
  arreglo.splice(i + paso, 0, x)
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarActividades(
      proyectoId.value,
      grupos.value.map((g) => ({ id: g.id, nombre: g.nombre, actividades: g.actividades.map(({ id, codigo, nombre, desde, hasta }) => ({ id, codigo, nombre, desde, hasta })) })),
      quitarGrupos.value,
      quitarActividades.value
    )
    poner(r)
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
const err = (c) => errores.value[c]?.[0]

// ── Terminar / Activar otra vez ──
const cambio = ref(null) // { accion: 'terminar' | 'reactivar', actividad }
const fecha = ref(null)
const fechaHasta = ref(null)
const cambiando = ref(false)
function abrirCambio(accion, actividad) {
  cambio.value = { accion, actividad }
  fecha.value = datos.value.hoy
  fechaHasta.value = null
}
async function aplicarCambio() {
  cambiando.value = true
  try {
    const r = await (cambio.value.accion === 'terminar' ? terminarActividad : reactivarActividad)(proyectoId.value, cambio.value.actividad.id, fecha.value, fechaHasta.value)
    poner(r)
    cambio.value = null
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cambiar.'))
  } finally {
    cambiando.value = false
  }
}
const periodo = (p) => (p.hasta ? `${fechaCorta(p.desde)} al ${fechaCorta(p.hasta)}` : `desde ${fechaCorta(p.desde)}`)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Actividades de control</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Actividades que se ejecutan en la obra. El operador de equipo pesado verá en su parte diario las que estén vigentes ese día.
        <template v-if="datos && !datos.puede_editar">Solo para ver: las actividades y los tiempos los cambia Control de proyecto.</template>
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-select v-model="proyectoId" :disabled="editando || editandoTiempos" class="!w-full sm:!w-96" data-proyecto @change="cargar">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
      </el-select>
      <el-radio-group v-if="!editando && paso === 'actividades'" v-model="ver" size="small" data-ver>
        <el-radio-button value="todas">Todas</el-radio-button>
        <el-radio-button value="activas">Activas</el-radio-button>
        <el-radio-button value="terminadas">Terminadas</el-radio-button>
      </el-radio-group>
    </div>

    <el-tabs v-model="paso">
      <el-tab-pane label="1. Actividades de control" name="actividades" :disabled="editandoTiempos" />
      <el-tab-pane label="2. Tiempos no productivos" name="tiempos" :disabled="editando" />
    </el-tabs>
    <div v-if="paso === 'tiempos'" v-loading="!tiempos" class="min-h-40">
      <TiemposEquipos v-if="tiempos" :proyecto-id="proyectoId" :tiempos="tiempos.tiempos" :puede-editar="tiempos.puede_editar" @editando="(v) => (editandoTiempos = v)" @guardado="(r) => (tiempos = r)" />
    </div>
    <div v-else v-loading="cargando" class="min-h-40">
      <template v-if="datos">
        <div v-if="editando" class="rounded-xl border border-emerald-600/40 bg-emerald-50 dark:bg-emerald-950/30 p-3 mb-3 text-sm" data-vigencia>
          <div class="font-semibold mb-2">Fecha de vigencia para varias</div>
          <div class="flex flex-wrap items-center gap-2">
            <label class="flex items-center gap-2">Desde <el-date-picker v-model="vigencia.desde" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-40" data-campo="vigencia-desde" /></label>
            <label class="flex items-center gap-2">Hasta <el-date-picker v-model="vigencia.hasta" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" placeholder="Sin fecha" class="!w-40" data-campo="vigencia-hasta" /></label>
            <el-checkbox :model-value="estan(todas)" :disabled="!todas.length" data-marcar-todas @change="(v) => marcar(todas, v)">Marcar todas</el-checkbox>
            <el-button type="success" :disabled="!marcadas.size" data-boton="poner-vigencia" @click="ponerVigencia">Poner a las marcadas ({{ marcadas.size }})</el-button>
          </div>
          <p class="text-xs text-gray-500 mt-2">Las que agregues ahora empiezan con estas fechas. «Hasta» vacío es sin fecha de término.</p>
        </div>
        <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900">
          <table class="w-full text-sm" :class="editando ? 'min-w-[860px]' : 'min-w-[640px]'" data-tabla="actividades">
            <thead class="bg-[#1f7a4d] text-white text-left">
              <tr>
                <th class="px-3 py-2" :class="editando ? 'w-44' : 'w-32'">ÍTEM</th>
                <th class="px-3 py-2">ACTIVIDADES DE CONTROL</th>
                <th class="px-3 py-2" :class="editando ? 'w-52' : 'w-56'">{{ editando ? 'VIGENCIA (DESDE Y HASTA)' : 'VIGENCIA' }}</th>
                <th v-if="!editando" class="px-3 py-2 w-28">ESTADO</th>
                <th v-if="datos.puede_editar" class="px-3 py-2 w-36"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!lista.length">
                <td colspan="5" class="px-3 py-6 text-center text-gray-400">{{ datos.grupos.length ? 'No hay actividades con ese filtro.' : 'Todavía no hay actividades de control.' }}</td>
              </tr>
              <template v-for="(g, i) in lista" :key="g.clave ?? g.id">
                <tr class="bg-emerald-700/90 text-white font-semibold" :data-grupo="i + 1">
                  <td class="px-3 py-2 align-top"><el-checkbox v-if="editando && g.actividades.some(conFecha)" :model-value="estan(g.actividades)" class="!h-auto !mr-2 align-middle" title="Marcar las del ítem" @change="(v) => marcar(g.actividades, v)" />{{ editando ? i + 1 : g.numero }}</td>
                  <td class="px-3 py-2" :colspan="editando ? 2 : 3">
                    <template v-if="editando">
                      <el-input v-model="g.nombre" maxlength="150" placeholder="Ítem. Ejemplo: OBRAS PRELIMINARES" data-campo="grupo" />
                      <div v-if="err(`grupos.${i}.nombre`)" class="text-xs mt-1 bg-white text-red-600 rounded px-2 py-0.5 font-normal inline-block" data-error>{{ err(`grupos.${i}.nombre`) }}</div>
                    </template>
                    <template v-else>{{ g.nombre }}</template>
                  </td>
                  <td v-if="datos.puede_editar" class="px-3 py-2 align-top whitespace-nowrap text-right [&_.el-button]:!ml-1">
                    <template v-if="editando">
                      <el-button size="small" :icon="Top" :disabled="i === 0" title="Subir grupo" @click="mover(grupos, i, -1)" />
                      <el-button size="small" :icon="Bottom" :disabled="i === grupos.length - 1" title="Bajar grupo" @click="mover(grupos, i, 1)" />
                      <el-button size="small" type="danger" :icon="Delete" :disabled="g.actividades.some((a) => a.en_uso)" :title="g.actividades.some((a) => a.en_uso) ? 'Tiene actividades usadas en partes diarios' : 'Quitar grupo'" data-boton="quitar-grupo" @click="quitarGrupo(g)" />
                    </template>
                  </td>
                </tr>
                <tr v-for="(a, j) in g.actividades" :key="a.clave ?? a.id" class="border-t border-gray-100 dark:border-gray-800" :data-actividad="editando ? `${i + 1}.${j + 1}` : a.codigo">
                  <template v-if="editando">
                    <td class="px-3 py-2 align-top">
                      <div class="flex items-center gap-2"><el-checkbox v-if="conFecha(a)" :model-value="marcadas.has(a.clave)" class="!h-auto" data-marcar @change="(v) => marcar([a], v)" /><el-input v-model="a.codigo" maxlength="20" placeholder="Ej.: TR" data-campo="codigo" /></div>
                      <div v-if="err(`grupos.${i}.actividades.${j}.codigo`)" class="text-xs text-red-500 mt-1" data-error>{{ err(`grupos.${i}.actividades.${j}.codigo`) }}</div>
                    </td>
                    <td class="px-3 py-2 align-top">
                      <el-input v-model="a.nombre" maxlength="200" placeholder="Subítem. Ejemplo: TRAZO Y REPLANTEO" data-campo="nombre" />
                      <div v-if="err(`grupos.${i}.actividades.${j}.nombre`)" class="text-xs text-red-500 mt-1" data-error>{{ err(`grupos.${i}.actividades.${j}.nombre`) }}</div>
                    </td>
                    <td class="px-3 py-2 align-top">
                      <span v-if="a.estado === 'terminada'" class="text-gray-400">Terminada el {{ fechaCorta(a.hasta) }}</span>
                      <template v-else>
                        <el-date-picker v-model="a.desde" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-full" data-campo="desde" />
                        <el-date-picker v-model="a.hasta" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" placeholder="Hasta (opcional)" class="!w-full mt-1" data-campo="hasta" />
                      </template>
                      <div v-if="err(`grupos.${i}.actividades.${j}.desde`)" class="text-xs text-red-500 mt-1" data-error>{{ err(`grupos.${i}.actividades.${j}.desde`) }}</div>
                      <div v-if="err(`grupos.${i}.actividades.${j}.hasta`)" class="text-xs text-red-500 mt-1" data-error>{{ err(`grupos.${i}.actividades.${j}.hasta`) }}</div>
                    </td>
                    <td class="px-3 py-2 align-top whitespace-nowrap text-right [&_.el-button]:!ml-1">
                      <el-button size="small" :icon="Top" :disabled="j === 0" title="Subir" @click="mover(g.actividades, j, -1)" />
                      <el-button size="small" :icon="Bottom" :disabled="j === g.actividades.length - 1" title="Bajar" @click="mover(g.actividades, j, 1)" />
                      <el-button size="small" type="danger" plain :icon="Delete" :disabled="a.en_uso" :title="a.en_uso ? 'Ya se usó en partes diarios: puedes terminarla' : 'Quitar'" data-boton="quitar-actividad" @click="quitarActividad(g, a)" />
                    </td>
                  </template>
                  <template v-else>
                    <td class="px-3 py-2 font-semibold align-top">{{ a.codigo }}</td>
                    <td class="px-3 py-2 align-top">{{ a.nombre }}</td>
                    <td class="px-3 py-2 align-top text-xs text-gray-500"><div v-for="p in a.periodos" :key="p.desde">{{ periodo(p) }}</div></td>
                    <td class="px-3 py-2 align-top"><el-tag :type="etiqueta(a).tipo" size="small" data-estado>{{ etiqueta(a).texto }}</el-tag></td>
                    <td v-if="datos.puede_editar" class="px-3 py-2 align-top text-right">
                      <el-button v-if="etiqueta(a) === ESTADOS.activa" size="small" type="warning" plain data-boton="terminar" @click="abrirCambio('terminar', a)">Terminar</el-button>
                      <el-button v-else-if="a.estado !== 'programada'" size="small" type="success" plain data-boton="reactivar" @click="abrirCambio('reactivar', a)">Activar otra vez</el-button>
                    </td>
                  </template>
                </tr>
                <tr v-if="editando" class="border-t border-gray-100 dark:border-gray-800">
                  <td colspan="4" class="px-3 py-2">
                    <el-button size="small" type="success" plain :icon="Plus" :data-insertar-actividad="i + 1" @click="insertarActividad(g)">Agregar subítem</el-button>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <div v-if="err('grupos')" class="text-sm text-red-500 mt-2">{{ err('grupos') }}</div>

        <div v-if="datos.puede_editar" class="flex flex-wrap gap-2 mt-4 [&_.el-button]:!ml-0">
          <el-button type="success" :icon="Plus" :disabled="guardando" data-boton="insertar-grupo" @click="insertarGrupo">Agregar ítem</el-button>
          <el-button type="primary" plain :icon="Tickets" :disabled="guardando" data-boton="presupuesto" @click="eligiendo = true">Agregar desde presupuesto</el-button>
          <el-button v-if="!editando" type="warning" :icon="Edit" :disabled="!datos.grupos.length" data-boton="modificar" @click="empezar">Modificar</el-button>
          <template v-else>
            <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar" @click="guardar">Guardar</el-button>
            <el-button :disabled="guardando" data-boton="cancelar" @click="poner(datos)">Cancelar</el-button>
          </template>
        </div>
      </template>
    </div>

    <PartidasPresupuesto v-if="eligiendo" :proyecto-id="proyectoId" :codigos="codigos" @elegir="agregarPartidas" @cerrar="eligiendo = false" />

    <el-dialog :model-value="!!cambio" :title="cambio?.accion === 'terminar' ? 'Terminar actividad' : 'Activar otra vez'" width="min(420px, 94vw)" append-to-body @close="cambio = null">
      <template v-if="cambio">
        <p class="mb-3"><b>{{ cambio.actividad.codigo }}</b> — {{ cambio.actividad.nombre }}</p>
        <label class="block text-sm mb-1">{{ cambio.accion === 'terminar' ? 'Último día en que se ejecutó' : 'Se ejecuta otra vez desde' }}</label>
        <el-date-picker v-model="fecha" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" :clearable="false" class="!w-full" data-campo="fecha-cambio" />
        <template v-if="cambio.accion === 'reactivar'">
          <label class="block text-sm mt-3 mb-1">Hasta (opcional)</label>
          <el-date-picker v-model="fechaHasta" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" placeholder="Sin fecha de término" class="!w-full" data-campo="fecha-hasta" />
        </template>
      </template>
      <template #footer>
        <el-button :disabled="cambiando" @click="cambio = null">Cancelar</el-button>
        <el-button type="primary" color="#002060" :loading="cambiando" data-boton="aplicar-cambio" @click="aplicarCambio">{{ cambio?.accion === 'terminar' ? 'Terminar' : 'Activar' }}</el-button>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>
