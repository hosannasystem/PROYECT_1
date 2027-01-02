<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, CopyDocument, EditPen, Delete, Check, Close, Key } from '@element-plus/icons-vue'
import { opcionesTrabajadores } from '@/api/trabajadores'
import {
  listarIngreso, crearEnlaceTrabajador, crearLinkDeTrabajador, actualizarEnlaceTrabajador, eliminarEnlaceTrabajador,
  aprobarCuentaTrabajador, rechazarCuentaTrabajador, activarCuentaTrabajador, darClaveTrabajador,
} from '@/api/ingresoTrabajadores'

/**
 * «Ingreso de trabajadores» de un proyecto: los links de registro y los
 * registros que llegan con ellos. Recursos Humanos (de ese proyecto o
 * corporativo) crea links y aprueba o rechaza; al aprobar, el trabajador
 * entra a «Trabajadores de obra» y se crea su ficha. Administradores y
 * gerente solo ven.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const route = useRoute()
const router = useRouter()

const proyectos = ref([])
const proyectoId = ref(null)
const cargando = ref(false)
const datos = ref({ enlaces: [], cuentas: [], pendientes: 0, faltan: [], puede_editar: false })
const pestana = ref('registros')
const filtro = ref('pendiente')

const puedeEditar = computed(() => datos.value.puede_editar)
const ESTADO = { pendiente: ['warning', 'Pendiente'], aprobado: ['success', 'Aprobado'], rechazado: ['danger', 'Rechazado'], inactivo: ['info', 'Inactivo'] }
const cuentas = computed(() => datos.value.cuentas.filter((c) => filtro.value === 'todos' || c.estado === filtro.value))
const cuantos = (e) => datos.value.cuentas.filter((c) => c.estado === e).length

async function cargarOpciones() {
  cargando.value = true
  try {
    const r = await opcionesTrabajadores(props.quien)
    proyectos.value = r.proyectos
    cargos.value = (r.cargos || []).filter((c) => c.activo).map((c) => c.nombre)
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
    datos.value = await listarIngreso(props.quien, proyectoId.value)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
watch(proyectoId, (id) => {
  if (id && Number(route.query.proyecto) !== id) router.replace({ query: { ...route.query, proyecto: id } })
  cargar()
})
onMounted(cargarOpciones)

// ── Links ──
const nuevoNombre = ref('')
const nuevoRegimen = ref(null)
const REGIMENES = [{ valor: 'regimen_comun', texto: 'Régimen común' }, { valor: 'construccion_civil', texto: 'Construcción civil' }]
const creando = ref(false)
async function crearEnlace() {
  creando.value = true
  try {
    const r = await crearEnlaceTrabajador(proyectoId.value, nuevoNombre.value, nuevoRegimen.value)
    ElMessage.success(r.message)
    nuevoNombre.value = ''
    nuevoRegimen.value = null
    await cargar()
  } catch (e) {
    const errs = e?.response?.data?.errors
    ElMessage.error(errs?.regimen?.[0] || errs?.nombre?.[0] || e?.response?.data?.message || 'No se pudo crear el link.')
  } finally {
    creando.value = false
  }
}
// Los de «Trabajadores de obra» que aún no tienen cuenta.
const faltan = computed(() => datos.value.faltan || [])
const sinLink = computed(() => faltan.value.filter((f) => f.falta === 'link' || f.falta === 'dni').length)
const FALTA = {
  link: ['danger', 'Falta crear su link'],
  dni: ['danger', 'Falta su DNI'],
  registro: ['warning', 'Falta que se registre'],
  rechazado: ['warning', 'Rechazado: que se registre otra vez'],
  otro_dni: ['warning', 'Se registraron con otro DNI: revísalo'],
}
const creandoDe = ref(null) // trabajador al que se le crea su link
async function crearLinkDe(f) {
  creandoDe.value = f.trabajador_id
  try {
    const r = await crearLinkDeTrabajador(proyectoId.value, f.trabajador_id, f.regimen)
    ElMessage.success(r.message)
    await cargar()
  } catch (e) {
    const errs = e?.response?.data?.errors
    ElMessage.error(errs?.trabajador_id?.[0] || errs?.regimen?.[0] || e?.response?.data?.message || 'No se pudo crear el link.')
  } finally {
    creandoDe.value = null
  }
}
async function copiar(url) {
  let ok = false
  try {
    await navigator.clipboard.writeText(url)
    ok = true
  } catch {
    const a = document.createElement('textarea')
    a.value = url
    a.style.position = 'fixed'
    a.style.opacity = '0'
    document.body.appendChild(a)
    a.select()
    ok = document.execCommand('copy')
    a.remove()
  }
  ok ? ElMessage.success('Link copiado: pégalo en WhatsApp o en un correo.') : ElMessage.warning('No se pudo copiar: selecciona el link y cópialo a mano.')
}
async function cambiarEnlace(e, activo) {
  try {
    const r = await actualizarEnlaceTrabajador(e.id, { activo })
    e.activo = r.data.activo
    ElMessage.success(r.message)
  } catch (err) {
    ElMessage.error(err?.response?.data?.message || 'No se pudo cambiar.')
  }
}
async function eliminarEnlace(e) {
  try {
    await ElMessageBox.confirm('¿Eliminar este link? Ya nadie podrá registrarse con él (los registros que llegaron se quedan).', 'Eliminar link', { confirmButtonText: 'Eliminar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  try {
    ElMessage.success((await eliminarEnlaceTrabajador(e.id)).message)
    await cargar()
  } catch (err) {
    ElMessage.error(err?.response?.data?.message || 'No se pudo eliminar.')
  }
}

// ── Registros ──
const aprobando = ref(null) // cuenta
const cargo = ref('')
const cargos = ref([]) // nombres para elegir
const rechazando = ref(null)
const motivo = ref('')
const errMotivo = ref('')
const trabajando = ref(false)

function abrirAprobar(c) {
  aprobando.value = c
  cargo.value = ''
}
async function aprobar() {
  trabajando.value = true
  try {
    const r = await aprobarCuentaTrabajador(aprobando.value.id, cargo.value)
    ElMessage({ type: 'success', message: r.message, duration: 6000 })
    aprobando.value = null
    await cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors ? Object.values(e.response.data.errors)[0][0] : e?.response?.data?.message || 'No se pudo aprobar.')
  } finally {
    trabajando.value = false
  }
}
function abrirRechazar(c) {
  rechazando.value = c
  motivo.value = ''
  errMotivo.value = ''
}
async function rechazar() {
  trabajando.value = true
  errMotivo.value = ''
  try {
    ElMessage.success((await rechazarCuentaTrabajador(rechazando.value.id, motivo.value)).message)
    rechazando.value = null
    await cargar()
  } catch (e) {
    errMotivo.value = e?.response?.data?.errors?.motivo?.[0] || ''
    if (!errMotivo.value) ElMessage.error(e?.response?.data?.message || 'No se pudo rechazar.')
  } finally {
    trabajando.value = false
  }
}
async function cambiarCuenta(c, activo) {
  try {
    ElMessage.success((await activarCuentaTrabajador(c.id, activo)).message)
    await cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar.')
  }
}

// Nueva clave (el trabajador olvidó la suya): se muestra una sola vez.
const claveDada = ref(null)
async function nuevaClave(c) {
  try {
    await ElMessageBox.confirm(
      `Se creará una clave temporal para ${c.nombre_completo} (DNI ${c.numero_documento}). Su clave anterior dejará de servir y se cerrarán sus sesiones abiertas. Al entrar deberá crear una nueva.`,
      'Nueva clave',
      { confirmButtonText: 'Crear clave', cancelButtonText: 'Cancelar', type: 'warning' },
    )
  } catch {
    return
  }
  try {
    const r = await darClaveTrabajador(c.id)
    claveDada.value = r.data
    await cargar()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo crear la clave.')
  }
}
async function copiarClave() {
  try {
    await navigator.clipboard.writeText(claveDada.value.password_temporal)
    ElMessage.success('Clave copiada.')
  } catch {
    ElMessage.warning('No se pudo copiar: anótala.')
  }
}

const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')
</script>

<template>
  <div>
    <div class="mb-3">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Ingreso de trabajadores</h2>
      <p class="text-sm text-gray-500">
        Crea un link por proyecto y envíalo a los trabajadores: con él se registran con su DNI y una clave. Cuando apruebas un registro,
        el trabajador pasa a «Trabajadores de obra» de ese proyecto y se crea su ficha.
        <span v-if="!puedeEditar && proyectoId" data-solo-ver> Los aprueba el área de Recursos Humanos; tú solo los ves.</span>
      </p>
    </div>

    <el-empty v-if="!cargando && !proyectos.length" description="No tienes proyectos a tu cargo." />

    <template v-else>
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <span class="text-sm font-semibold">Proyecto:</span>
        <el-select v-model="proyectoId" style="width: 340px" data-proyecto>
          <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
        </el-select>
      </div>

      <el-tabs v-model="pestana" v-loading="cargando">
        <el-tab-pane name="registros">
          <template #label>
            <span data-pestana="registros">Registros</span>
            <el-badge v-if="datos.pendientes" :value="datos.pendientes" type="warning" class="ml-2" data-pendientes />
          </template>
          <el-radio-group v-model="filtro" size="small" class="mb-3">
            <el-radio-button value="pendiente" data-filtro="pendiente">Pendientes ({{ cuantos('pendiente') }})</el-radio-button>
            <el-radio-button value="aprobado">Aprobados ({{ cuantos('aprobado') }})</el-radio-button>
            <el-radio-button value="rechazado">Rechazados ({{ cuantos('rechazado') }})</el-radio-button>
            <el-radio-button value="inactivo">Inactivos ({{ cuantos('inactivo') }})</el-radio-button>
            <el-radio-button value="todos" data-filtro="todos">Todos ({{ datos.cuentas.length }})</el-radio-button>
          </el-radio-group>
          <el-table :data="cuentas" border stripe size="small" :empty-text="filtro === 'pendiente' ? 'No hay registros pendientes.' : 'No hay registros.'" data-tabla="cuentas">
            <el-table-column label="DNI" prop="numero_documento" width="95" />
            <el-table-column label="Apellidos y nombres" min-width="220">
              <template #default="{ row }"><span :data-cuenta="row.numero_documento">{{ row.apellido_paterno }} {{ row.apellido_materno }}, {{ row.nombres }}</span></template>
            </el-table-column>
            <el-table-column label="Celular" prop="celular" width="110" />
            <el-table-column label="Correo" prop="correo" min-width="170" />
            <el-table-column label="Registrado" width="160"><template #default="{ row }"><span class="text-xs">{{ fechaHora(row.registrado_en) }}</span></template></el-table-column>
            <el-table-column label="Estado" width="110" align="center">
              <template #default="{ row }"><el-tag :type="ESTADO[row.estado][0]" size="small" :data-estado-cuenta="row.numero_documento">{{ ESTADO[row.estado][1] }}</el-tag></template>
            </el-table-column>
            <el-table-column label="Revisión" min-width="180">
              <template #default="{ row }">
                <div v-if="row.revisado_nombre" class="text-xs text-gray-500">{{ row.revisado_nombre }} · {{ fechaHora(row.revisado_en) }}</div>
                <div v-if="row.motivo_rechazo" class="text-xs text-red-500">Motivo: {{ row.motivo_rechazo }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Ingreso al sistema" min-width="200">
              <template #default="{ row }">
                <div :data-ingreso="row.numero_documento">
                  <div v-if="row.ultimo_ingreso_en" class="text-xs">Último ingreso: {{ fechaHora(row.ultimo_ingreso_en) }}</div>
                  <div v-else-if="row.estado === 'aprobado'" class="text-xs text-gray-400">Aún no entra</div>
                  <div v-if="row.mensajes_aceptados_en" class="text-xs text-green-700 dark:text-green-400">Aceptó los mensajes: {{ fechaHora(row.mensajes_aceptados_en) }}</div>
                  <div v-if="row.clave_temporal_en" class="text-xs" :class="row.debe_cambiar_password ? 'text-amber-600' : 'text-gray-500'">
                    Clave temporal: {{ row.clave_temporal_nombre }} · {{ fechaHora(row.clave_temporal_en) }}{{ row.debe_cambiar_password ? ' (aún no la cambia)' : '' }}
                  </div>
                </div>
              </template>
            </el-table-column>
            <el-table-column v-if="puedeEditar" label="" width="260" align="center">
              <template #default="{ row }">
                <template v-if="row.estado === 'pendiente'">
                  <el-button size="small" type="success" :icon="Check" :data-aprobar="row.numero_documento" @click="abrirAprobar(row)">Aprobar</el-button>
                  <el-button size="small" type="danger" plain :icon="Close" :data-rechazar="row.numero_documento" @click="abrirRechazar(row)">Rechazar</el-button>
                </template>
                <div v-else-if="row.estado === 'aprobado' || row.estado === 'inactivo'" class="flex items-center justify-center gap-2">
                  <el-switch :model-value="row.estado === 'aprobado'" inline-prompt active-text="Activa" inactive-text="Inactiva"
                    style="--el-switch-off-color: #9ca3af" :data-activa="row.numero_documento" @change="(v) => cambiarCuenta(row, v)" />
                  <el-button size="small" :icon="Key" title="El trabajador olvidó su clave" :data-nueva-clave="row.numero_documento" @click="nuevaClave(row)">Nueva clave</el-button>
                </div>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane name="enlaces">
          <template #label>
            <span data-pestana="enlaces">Links de registro ({{ datos.enlaces.length }})</span>
            <el-badge v-if="sinLink" :value="sinLink" type="warning" class="ml-2" title="Trabajadores a los que les falta su link" data-sin-link />
          </template>

          <!-- Los de la lista que aún no tienen cuenta -->
          <template v-if="faltan.length">
            <h3 class="text-sm font-semibold mb-1">Trabajadores que aún no tienen cuenta ({{ faltan.length }})</h3>
            <p class="text-xs text-gray-500 mb-2">Salen solos de «Trabajadores de obra». Crea su link, cópialo y envíaselo; cuando se registre con su DNI, deja de salir aquí.</p>
            <el-table :data="faltan" border size="small" class="mb-5" data-tabla="faltan">
              <el-table-column label="Código" prop="codigo" width="80" />
              <el-table-column label="Nombres y apellidos" prop="nombre_completo" min-width="200" />
              <el-table-column label="DNI" width="95"><template #default="{ row }">{{ row.dni || '—' }}</template></el-table-column>
              <el-table-column label="Cargo" width="140"><template #default="{ row }">{{ row.cargo || '—' }}</template></el-table-column>
              <el-table-column label="Régimen" width="190">
                <template #default="{ row }">
                  <el-tag v-if="row.regimen && !row.elige" size="small" :type="row.regimen === 'construccion_civil' ? 'warning' : 'primary'">{{ REGIMENES.find((o) => o.valor === row.regimen)?.texto }}</el-tag>
                  <el-select v-else-if="puedeEditar && row.falta === 'link'" v-model="row.regimen" size="small" placeholder="Elige" :data-regimen-de="row.codigo" @change="row.elige = true">
                    <el-option v-for="o in REGIMENES" :key="o.valor" :value="o.valor" :label="o.texto" />
                  </el-select>
                  <span v-else class="text-xs text-gray-400">Sin régimen</span>
                </template>
              </el-table-column>
              <el-table-column label="Qué falta" min-width="200">
                <template #default="{ row }"><el-tag :type="FALTA[row.falta][0]" size="small" :data-falta="row.codigo">{{ FALTA[row.falta][1] }}</el-tag></template>
              </el-table-column>
              <el-table-column label="" width="150" align="center">
                <template #default="{ row }">
                  <el-button v-if="row.url" size="small" :icon="CopyDocument" :data-copiar-de="row.codigo" @click="copiar(row.url)">Copiar link</el-button>
                  <el-button v-else-if="puedeEditar && row.falta === 'link'" size="small" type="primary" :icon="Plus" :loading="creandoDe === row.trabajador_id" :disabled="!row.regimen" :title="row.regimen ? '' : 'Elige primero el régimen'" :data-crear-link="row.codigo" @click="crearLinkDe(row)">Crear link</el-button>
                  <el-button v-else-if="puedeEditar && row.falta === 'dni'" size="small" :icon="EditPen" @click="router.push({ path: '/empleado/trabajadores', query: { proyecto: proyectoId } })">Poner DNI</el-button>
                </template>
              </el-table-column>
            </el-table>
          </template>

          <h3 v-if="puedeEditar" class="text-sm font-semibold mb-1">Crear un link para varios trabajadores</h3>
          <p v-if="puedeEditar" class="text-xs text-gray-500 mb-2">Para los que todavía no están en la lista: el mismo link sirve para todos los del mismo régimen.</p>
          <div v-if="puedeEditar" class="flex flex-wrap items-center gap-2 mb-3">
            <el-input v-model="nuevoNombre" maxlength="100" placeholder="Nombre del link (opcional). Ej.: OBREROS ENERO" style="width: 340px" data-campo="nombre-enlace" />
            <el-select v-model="nuevoRegimen" placeholder="Régimen de los trabajadores" style="width: 230px" data-campo="regimen-enlace">
              <el-option v-for="o in REGIMENES" :key="o.valor" :value="o.valor" :label="o.texto" />
            </el-select>
            <el-button type="primary" :icon="Plus" :loading="creando" :disabled="!proyectoId || !nuevoRegimen" data-boton="crear-enlace" :title="nuevoRegimen ? '' : 'Elige primero el régimen'" @click="crearEnlace">Crear link</el-button>
          </div>
          <el-table :data="datos.enlaces" border size="small" empty-text="Todavía no hay links para este proyecto." data-tabla="enlaces">
            <el-table-column label="Nombre" width="180"><template #default="{ row }">{{ row.nombre || '—' }}</template></el-table-column>
            <el-table-column label="Link" min-width="320">
              <template #default="{ row }">
                <div class="flex items-center gap-2">
                  <span class="text-xs break-all" :class="row.activo ? '' : 'line-through text-gray-400'" data-url>{{ row.url }}</span>
                  <el-button size="small" :icon="CopyDocument" title="Copiar link" data-copiar @click="copiar(row.url)" />
                </div>
              </template>
            </el-table-column>
            <el-table-column label="Régimen" width="150">
              <template #default="{ row }">
                <el-tag v-if="row.regimen" size="small" :type="row.regimen === 'construccion_civil' ? 'warning' : 'primary'" :data-regimen-enlace="row.regimen">{{ row.regimen_texto }}</el-tag>
                <span v-else class="text-xs text-gray-400">Sin régimen</span>
              </template>
            </el-table-column>
            <el-table-column label="Registros" prop="registros" width="90" align="center" />
            <el-table-column label="Creado" width="170"><template #default="{ row }"><span class="text-xs text-gray-500">{{ row.creado_nombre }} {{ fechaHora(row.created_at) }}</span></template></el-table-column>
            <el-table-column label="Estado" width="110" align="center">
              <template #default="{ row }">
                <el-switch v-if="puedeEditar" :model-value="row.activo" inline-prompt active-text="Activo" inactive-text="Inactivo" style="--el-switch-off-color: #9ca3af" data-activo-enlace @change="(v) => cambiarEnlace(row, v)" />
                <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Activo' : 'Inactivo' }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column v-if="puedeEditar" label="" width="60" align="center">
              <template #default="{ row }"><el-button size="small" type="danger" plain :icon="Delete" data-eliminar-enlace @click="eliminarEnlace(row)" /></template>
            </el-table-column>
          </el-table>
        </el-tab-pane>
      </el-tabs>
    </template>

    <!-- Aprobar -->
    <el-dialog :model-value="!!aprobando" title="Aprobar registro" width="460px" data-dialogo="aprobar" @close="aprobando = null">
      <template v-if="aprobando">
        <p class="mb-3"><b>{{ aprobando.nombre_completo }}</b> · DNI {{ aprobando.numero_documento }}</p>
        <p class="text-sm text-gray-500 mb-3">Pasará a «Trabajadores de obra» de este proyecto (si no estaba) y se creará su ficha con sus nombres. Podrá entrar con su DNI y su clave.</p>
        <el-form label-position="top" @submit.prevent>
          <el-form-item label="Cargo (opcional)">
            <el-select v-model="cargo" clearable filterable placeholder="Elige" no-match-text="No está. Agrégalo en «Configuración de RRHH», pestaña «Cargos»." no-data-text="Agrega los cargos en «Configuración de RRHH»." class="!w-full" data-campo="cargo">
              <el-option v-for="c in cargos" :key="c" :value="c" :label="c" />
            </el-select>
          </el-form-item>
        </el-form>
      </template>
      <template #footer>
        <el-button @click="aprobando = null">Cancelar</el-button>
        <el-button type="success" :loading="trabajando" data-boton="confirmar-aprobar" @click="aprobar">Aprobar</el-button>
      </template>
    </el-dialog>

    <!-- Rechazar -->
    <el-dialog :model-value="!!rechazando" title="Rechazar registro" width="460px" data-dialogo="rechazar" @close="rechazando = null">
      <template v-if="rechazando">
        <p class="mb-3"><b>{{ rechazando.nombre_completo }}</b> · DNI {{ rechazando.numero_documento }}</p>
        <el-form label-position="top" @submit.prevent>
          <el-form-item label="Motivo" required :error="errMotivo">
            <el-input v-model="motivo" type="textarea" :rows="3" maxlength="300" show-word-limit placeholder="Ej.: El DNI no coincide con el nombre." data-campo="motivo" />
          </el-form-item>
        </el-form>
        <p class="text-xs text-gray-500">Podrá volver a registrarse con el link.</p>
      </template>
      <template #footer>
        <el-button @click="rechazando = null">Cancelar</el-button>
        <el-button type="danger" :loading="trabajando" data-boton="confirmar-rechazar" @click="rechazar">Rechazar</el-button>
      </template>
    </el-dialog>

    <!-- Clave temporal (una sola vez) -->
    <el-dialog :model-value="!!claveDada" title="Clave temporal" width="440px" :close-on-click-modal="false" data-dialogo="clave" @close="claveDada = null">
      <template v-if="claveDada">
        <p class="mb-3"><b>{{ claveDada.nombre }}</b> · DNI {{ claveDada.numero_documento }}</p>
        <div class="flex items-center gap-2 rounded-lg bg-gray-100 dark:bg-gray-800 px-4 py-3">
          <span class="flex-1 font-mono text-lg tracking-wider select-all" data-clave-temporal>{{ claveDada.password_temporal }}</span>
          <el-button size="small" :icon="CopyDocument" @click="copiarClave">Copiar</el-button>
        </div>
        <p class="text-sm text-gray-500 mt-3">
          Dásela al trabajador. Entrará con su <b>DNI</b> y esta clave, y el sistema le pedirá crear una nueva.
          <b>Esta clave no se vuelve a mostrar</b>: si se pierde, crea otra.
        </p>
      </template>
      <template #footer>
        <el-button type="primary" data-boton="cerrar-clave" @click="claveDada = null">Listo, ya la anoté</el-button>
      </template>
    </el-dialog>
  </div>
</template>
