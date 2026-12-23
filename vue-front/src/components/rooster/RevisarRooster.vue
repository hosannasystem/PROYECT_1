<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Edit, Brush, Delete, Check, Close, FolderOpened, Back, Select, CircleCheck, Download } from '@element-plus/icons-vue'
import TablaRooster from './TablaRooster.vue'
import EstadoAreas from './EstadoAreas.vue'
import { opcionesRevisarRooster, listaRevisarRooster, verRevisarRooster, modificarRooster, aceptarRooster, aprobarRooster, excelRevisarRooster } from '@/api/revisarRooster'
import { estiloLetra, fechaCorta, TIPO_ESTADO } from '@/utils/rooster'
import { errorDe } from '@/utils/trasladoAlmacen'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * «Revisar rooster»: las áreas del proyecto (Producción, Residente,
 * Administración…) ven los roosters que Recursos Humanos envió. Cada área
 * lo ACEPTA o lo MODIFICA según su necesidad; si alguien lo modifica, solo
 * el Residente de obra lo APRUEBA, y luego las áreas lo aceptan.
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
const ocupado = ref('')
const cantidadPendientes = computed(() => Object.keys(pendientes.value).length)

async function bajarExcel() {
  ocupado.value = 'excel'
  try {
    const d = datos.value
    descargarArchivo(await excelRevisarRooster(d.id), `rooster-${d.proyecto.codigo}-${d.regimen === 'construccion_civil' ? 'rcc' : 'comun'}-${d.desde}-al-${d.hasta}`.toLowerCase() + '.xlsx')
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo bajar el Excel.'))
  } finally {
    ocupado.value = ''
  }
}

onMounted(async () => {
  try {
    opciones.value = await opcionesRevisarRooster()
    proyectoId.value = opciones.value.proyectos[0]?.id ?? null // el watch carga la lista
  } catch (e) {
    if (e?.response?.status !== 403) ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
})

async function confirmarDescartar() {
  if (!cantidadPendientes.value) return true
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
    lista.value = (await listaRevisarRooster(proyectoId.value, regimen.value)).roosters
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar la lista.'))
  } finally {
    cargandoLista.value = false
  }
}
watch([proyectoId, regimen], () => volver(true))

function mostrar(r) {
  datos.value = r
  pendientes.value = {}
}
async function abrir(id) {
  try {
    mostrar(await verRevisarRooster(id))
    editando.value = false
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir el rooster.'))
  }
}
async function volver(forzar = false) {
  if (!forzar && !(await confirmarDescartar())) return
  datos.value = null
  pendientes.value = {}
  editando.value = false
  cargarLista()
}

const leyendaActiva = computed(() => (datos.value?.leyenda || []).filter((l) => l.activo))
async function empezarEdicion() {
  try {
    await ElMessageBox.confirm('Si cambias casillas, el rooster queda «modificado»: Recursos Humanos lo verá y el residente de obra debe aprobarlo. ¿Modificar?', 'Modificar rooster', { confirmButtonText: 'Modificar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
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

async function accion(nombre, fn, error) {
  ocupado.value = nombre
  try {
    const r = await fn()
    mostrar(r)
    editando.value = false
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error({ message: errorDe(e, error), duration: 6000 })
  } finally {
    ocupado.value = ''
  }
}
const guardar = () => (cantidadPendientes.value ? accion('guardar', () => modificarRooster(datos.value.id, Object.values(pendientes.value)), 'No se pudo guardar.') : ElMessage.info('No hay cambios por guardar.'))
const aceptar = () => accion('aceptar', () => aceptarRooster(datos.value.id), 'No se pudo aceptar.')
async function aprobar() {
  try {
    await ElMessageBox.confirm(`Se aprueban los ${datos.value.historial.length} cambio(s) del historial. Después las áreas deben aceptar el rooster. ¿Aprobar?`, 'Aprobar cambios', { confirmButtonText: 'Aprobar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  accion('aprobar', () => aprobarRooster(datos.value.id), 'No se pudo aprobar.')
}
</script>

<template>
  <div class="space-y-4" data-pantalla-revisar-rooster>
    <div>
      <h1 class="text-xl font-semibold text-gray-800 dark:text-gray-100">Revisar rooster</h1>
      <p class="text-sm text-gray-500">Los roosters que Recursos Humanos envió a las áreas de tu proyecto. Tu área lo acepta o lo modifica según su necesidad; si alguien lo modifica, el residente de obra lo aprueba.</p>
    </div>

    <div v-if="cargando" class="text-gray-500">Cargando…</div>
    <template v-else-if="opciones">
      <div class="flex flex-wrap items-end gap-3 bg-white dark:bg-gray-900 p-3 rounded border border-gray-200 dark:border-gray-700">
        <div>
          <div class="text-xs text-gray-500 mb-1">Proyecto</div>
          <el-select v-model="proyectoId" filterable style="width: 300px" data-campo="proyecto">
            <el-option v-for="p in opciones.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
          </el-select>
        </div>
        <div>
          <div class="text-xs text-gray-500 mb-1">Régimen</div>
          <el-radio-group v-model="regimen" data-campo="regimen">
            <el-radio-button v-for="r in opciones.regimenes" :key="r.valor" :value="r.valor" :data-regimen="r.valor">{{ r.valor === 'construccion_civil' ? 'CIVIL' : 'COMÚN' }}</el-radio-button>
          </el-radio-group>
        </div>
      </div>

      <div v-if="!datos" v-loading="cargandoLista">
        <el-table :data="lista" border size="small" empty-text="Recursos Humanos todavía no envía roosters de este proyecto y régimen." data-tabla="roosters">
          <el-table-column label="Desde" width="120"><template #default="{ row }">{{ fechaCorta(row.desde) }}</template></el-table-column>
          <el-table-column label="Hasta" width="120"><template #default="{ row }">{{ fechaCorta(row.hasta) }}</template></el-table-column>
          <el-table-column label="Trabajadores" prop="trabajadores" width="120" align="center" />
          <el-table-column label="Estado" min-width="260">
            <template #default="{ row }">
              <el-tag :type="row.modificado ? 'danger' : TIPO_ESTADO[row.estado]" size="small">{{ row.estado_texto }}</el-tag>
              <el-tag v-if="row.falta_mi_aceptacion" type="warning" effect="plain" size="small" class="ml-2" data-falta-aceptar>Falta que tu área lo acepte</el-tag>
            </template>
          </el-table-column>
          <el-table-column label="" width="120" align="center">
            <template #default="{ row }"><el-button size="small" type="primary" plain :icon="FolderOpened" :data-abrir="row.desde" @click="abrir(row.id)">Abrir</el-button></template>
          </el-table-column>
        </el-table>
      </div>

      <template v-else>
        <div class="flex flex-wrap items-center gap-3">
          <el-button :icon="Back" data-boton="volver-lista" @click="volver()">Volver a la lista</el-button>
          <div class="font-semibold text-gray-800 dark:text-gray-100" data-titulo-rooster>
            {{ datos.proyecto.codigo }} — {{ datos.proyecto.nombre }} · {{ datos.regimen_texto }} · del {{ fechaCorta(datos.desde) }} al {{ fechaCorta(datos.hasta) }}
          </div>
          <el-tag :type="datos.modificado ? 'danger' : TIPO_ESTADO[datos.estado]" data-estado-rooster>{{ datos.estado_texto }}</el-tag>
          <span class="text-sm text-gray-500" data-mi-area>Tu área: <b>{{ datos.mi_area }}</b></span>
        </div>

        <el-alert v-if="datos.puede_aprobar" type="warning" :closable="false" show-icon data-aviso-aprobar
          title="Hay cambios de las áreas por aprobar: revisa el historial y apruébalos." />
        <el-alert v-else-if="datos.modificado" type="error" :closable="false" show-icon data-aviso-modificado
          title="Modificado: espera que el residente de obra apruebe los cambios; luego tu área podrá aceptarlo." />
        <el-alert v-else-if="datos.ya_acepte && datos.estado === 'revision'" type="success" :closable="false" show-icon data-aviso-aceptado
          title="Tu área ya aceptó este rooster." />
        <el-alert v-else-if="datos.estado === 'cerrado'" type="success" :closable="false" show-icon data-aviso-cerrado
          :title="`Cerrado por Recursos Humanos (${datos.cerrado?.nombre || ''}): ya no se puede cambiar.`" />

        <div class="flex flex-wrap items-center gap-2">
          <template v-if="!editando">
            <el-button v-if="datos.puede_aceptar" type="success" :icon="Select" :loading="ocupado === 'aceptar'" data-boton="aceptar-rooster" @click="aceptar">Aceptar</el-button>
            <el-button v-if="datos.puede_modificar" type="primary" plain :icon="Edit" data-boton="modificar-rooster" @click="empezarEdicion">Modificar</el-button>
            <el-button v-if="datos.puede_aprobar" type="warning" :icon="CircleCheck" :loading="ocupado === 'aprobar'" data-boton="aprobar-rooster" @click="aprobar">Aprobar cambios</el-button>
            <el-button :icon="Download" :loading="ocupado === 'excel'" data-boton="bajar-excel" @click="bajarExcel">Bajar Excel</el-button>
          </template>
          <template v-else>
            <el-button type="success" :icon="Check" :loading="ocupado === 'guardar'" data-boton="guardar-rooster" @click="guardar">Guardar{{ cantidadPendientes ? ` (${cantidadPendientes})` : '' }}</el-button>
            <el-button :icon="Close" data-boton="cancelar-rooster" @click="cancelarEdicion">Cancelar</el-button>
          </template>
        </div>

        <div v-if="editando" class="flex flex-wrap items-center gap-2 bg-indigo-50 dark:bg-gray-800 p-2 rounded" data-pinceles>
          <span class="text-sm text-gray-600 dark:text-gray-300 flex items-center gap-1"><el-icon><Brush /></el-icon> Pincel:</span>
          <button type="button" class="pincel" :class="{ activo: pincel === null }" data-pincel="teclado" title="El clic solo elige la casilla, para escribir la letra con el teclado" @click="pincel = null">Teclado</button>
          <button v-for="l in leyendaActiva" :key="l.id" type="button" class="pincel" :class="{ activo: pincel === l.id }" :style="estiloLetra(l)" :title="l.descripcion" :data-pincel="l.abreviatura" @click="pincel = l.id">{{ l.abreviatura }}</button>
          <button type="button" class="pincel" :class="{ activo: pincel === 'vaciar' }" data-pincel="vaciar" @click="pincel = 'vaciar'"><el-icon><Delete /></el-icon> Vaciar</button>
        </div>

        <TablaRooster :datos="datos" :pendientes="pendientes" :editando="editando" :pincel="pincel" @pintar="ponerVarias" />
        <div class="flex flex-wrap gap-3 text-xs" data-leyenda-rooster>
          <span v-for="l in datos.leyenda.filter((x) => x.activo)" :key="l.id" class="flex items-center gap-1">
            <span class="inline-block px-1.5 py-0.5 rounded font-bold border border-gray-300" :style="estiloLetra(l)">{{ l.abreviatura }}</span>{{ l.descripcion }}
          </span>
        </div>
        <EstadoAreas :datos="datos" />
      </template>
    </template>
    <el-empty v-else description="El rooster lo revisan las áreas de un proyecto: no trabajas en ninguno." data-sin-acceso />
  </div>
</template>

<style scoped>
.pincel { border: 1px solid #94a3b8; border-radius: 4px; padding: 2px 8px; font-size: 12px; font-weight: 700; background: #fff; display: inline-flex; align-items: center; gap: 4px; }
.pincel.activo { outline: 3px solid #4f46e5; outline-offset: 1px; }
</style>
