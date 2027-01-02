<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Delete, EditPen } from '@element-plus/icons-vue'
import { verCorporativo, guardarCorporativo, eliminarCorporativo, accionCorporativo, archivoCorporativo } from '@/api/presupuestosCorporativos'
import { useAuthStore } from '@/stores/AuthStore'
import { abrirPdf } from '@/utils/abrirPdf'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { fechaHora } from '@/utils/requerimiento'
import ControlCorporativo from './ControlCorporativo.vue'
import { soles, multiplicar, TIPO_ESTADO } from '@/utils/presupuestoCorporativo'

/** Un presupuesto corporativo: se ve y, en borrador, se corrige (grupos y partidas). */
const props = defineProps({ id: { type: Number, default: null }, unidades: { type: Array, required: true } })
const visible = defineModel({ type: Boolean, required: true })
const emit = defineEmits(['cambio'])

const esGerente = useAuthStore().actor === 'staff'
const p = ref(null) // como está en el servidor; null = nuevo
const f = ref(null) // lo que se escribe
const editando = ref(false)
const vista = ref('presupuesto') // presupuesto | control
const cargando = ref(false)
const errores = ref({})
let limpio = ''
let mandado = null // lo último que se quiso guardar
let clave = 0

const ACCIONES = { enviado: 'Enviado al gerente', aprobado: 'Aprobado', devuelto: 'Devuelto', reabierto: 'Reabierto' }
const partidaNueva = () => ({ _key: ++clave, id: null, nombre: '', tipo_personal: null, unidad_medida_id: null, cantidad: undefined, precio: undefined })
const grupoNuevo = () => ({ _key: ++clave, id: null, nombre: '', partidas: [partidaNueva()] })
const totalGrupo = (g) => g.partidas.reduce((s, x) => s + Math.round(multiplicar(x.cantidad, x.precio) * 100), 0) / 100
const total = computed(() => Math.round(f.value.grupos.reduce((s, g) => s + totalGrupo(g), 0) * 100) / 100)
/** El aviso de una casilla, hasta que se cambia lo que se mandó en ella. */
const valorEn = (o, campo) => {
  const v = campo.split('.').reduce((x, k) => x?.[k], o)
  return Array.isArray(v) ? v.length : v
}
const err = (campo) => (errores.value[campo] && valorEn(f.value, campo) === valorEn(mandado, campo) ? errores.value[campo][0] : '')
const unidadDe = (id) => props.unidades.find((u) => u.id === id)?.abreviatura || ''
/** Lo que ya tiene requerimientos se corrige, pero no se quita. */
const usada = (x) => !!x.id && !!p.value?.usadas?.includes(x.id)
const sinGuardar = () => editando.value && JSON.stringify(f.value) !== limpio

function poner(data) {
  p.value = data
  errores.value = {}
  f.value = data
    ? {
        codigo: data.codigo, nombre: data.nombre,
        grupos: data.grupos.map((g) => ({
          _key: ++clave, id: g.id, nombre: g.nombre,
          partidas: g.partidas.map((x) => ({ _key: ++clave, id: x.id, nombre: x.nombre, tipo_personal: x.tipo_personal, unidad_medida_id: x.unidad_medida_id, unidad: x.unidad, cantidad: x.cantidad ?? undefined, precio: x.precio ?? undefined })),
        })),
      }
    : { codigo: '', nombre: '', grupos: [grupoNuevo()] }
  editando.value = !data
  limpio = JSON.stringify(f.value)
}
watch(visible, async (v) => {
  if (!v) return
  f.value = null
  vista.value = 'presupuesto'
  if (!props.id) return poner(null)
  cargando.value = true
  try {
    poner((await verCorporativo(props.id)).data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir.')
    visible.value = false
  } finally {
    cargando.value = false
  }
})

const textoError = (e, otro) => Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || otro
async function hacer(accion, mensaje) {
  mandado = JSON.parse(JSON.stringify(f.value))
  cargando.value = true
  try {
    const { data } = await accion()
    poner(data)
    ElMessage.success(mensaje(data))
    emit('cambio')
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(textoError(e, 'No se pudo guardar. Inténtalo otra vez.'))
  } finally {
    cargando.value = false
  }
}
const preguntar = (texto, titulo, boton) => ElMessageBox.confirm(texto, titulo, { confirmButtonText: boton, cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true).catch(() => false)
async function pedirMotivo(titulo, texto, boton) {
  try {
    return (await ElMessageBox.prompt(texto, titulo, {
      confirmButtonText: boton, cancelButtonText: 'Cancelar', inputType: 'textarea',
      inputValidator: (v) => (!(v || '').trim() ? 'Escribe el motivo.' : v.trim().length > 300 ? 'Máximo 300 letras.' : true),
    })).value.trim()
  } catch { return null }
}

async function guardar(cerrar) {
  if (cerrar && !(await preguntar(
    esGerente ? `Total: ${soles(total.value)}. Quedará aprobado y ya no se podrá cambiar, salvo que lo reabras.` : `Total: ${soles(total.value)}. Se enviará al gerente para que lo apruebe y ya no podrás cambiarlo.`,
    '¿Guardar el presupuesto?', 'Guardar',
  ))) return
  const datos = {
    codigo: f.value.codigo, nombre: f.value.nombre, version: p.value?.version, cerrar,
    grupos: f.value.grupos.map((g) => ({ id: g.id, nombre: g.nombre, partidas: g.partidas.map((x) => ({ id: x.id, nombre: x.nombre, tipo_personal: llevaTipo(x) ? x.tipo_personal : null, unidad_medida_id: x.unidad_medida_id, cantidad: x.cantidad, precio: x.precio })) })),
  }
  await hacer(() => guardarCorporativo(p.value?.id, datos), (d) => ({ borrador: `Borrador ${d.codigo} guardado.`, por_aprobar: `Presupuesto ${d.codigo} enviado. Lo aprueba el gerente general.`, aprobado: `Presupuesto ${d.codigo} guardado y aprobado.` })[d.estado])
}
async function aprobar() {
  if (await preguntar(`${p.value.codigo} ${p.value.nombre}: ${soles(p.value.total)}.`, '¿Aprobar este presupuesto?', 'Aprobar')) hacer(() => accionCorporativo(p.value.id, 'aprobar', { version: p.value.version }), (d) => `Presupuesto ${d.codigo} aprobado.`)
}
async function devolver() {
  const motivo = await pedirMotivo('Devolver para corregir', '¿Qué debe corregir el administrador corporativo?', 'Devolver')
  if (motivo) hacer(() => accionCorporativo(p.value.id, 'devolver', { version: p.value.version, motivo }), (d) => `Presupuesto ${d.codigo} devuelto.`)
}
async function reabrir() {
  const motivo = await pedirMotivo('Reabrir presupuesto', 'Volverá a borrador para corregirlo. ¿Por qué lo reabres?', 'Reabrir')
  if (motivo) hacer(() => accionCorporativo(p.value.id, 'reabrir', { version: p.value.version, motivo }), (d) => `Presupuesto ${d.codigo} reabierto.`)
}
async function eliminar() {
  if (!(await preguntar(`Se borrará el borrador ${p.value.codigo} ${p.value.nombre}.`, '¿Eliminar este borrador?', 'Eliminar'))) return
  try {
    await eliminarCorporativo(p.value.id)
    ElMessage.success('Borrador eliminado.')
    visible.value = false
    emit('cambio')
  } catch (e) {
    ElMessage.error(textoError(e, 'No se pudo eliminar.'))
  }
}
async function quitarGrupo(i) {
  const g = f.value.grupos[i]
  if (g.partidas.some((x) => x.nombre) && !(await preguntar(`Se quitará «${g.nombre || 'sin nombre'}» con sus ${g.partidas.length} partidas.`, '¿Quitar el grupo?', 'Quitar'))) return
  f.value.grupos.splice(i, 1)
  errores.value = {}
}
// La mano de obra va por persona y dice de qué tipo es; las demás partidas no.
const TIPOS = ['MAESTRO', 'OFICIAL', 'PEÓN']
const persona = computed(() => props.unidades.find((u) => u.nombre === 'PERSONA')?.id)
const esManoDeObra = (x) => /^\s*mano\s+de\s+obra(\s|$|[^\p{L}\p{N}])/iu.test(x.nombre)
const llevaTipo = (x) => !!persona.value && x.unidad_medida_id === persona.value && esManoDeObra(x)
const hayTipo = computed(() => f.value.grupos.some((g) => g.partidas.some(llevaTipo)))
const unidadesPara = (x) => (esManoDeObra(x) ? props.unidades : props.unidades.filter((u) => u.id !== persona.value))
function alCambiarNombre(x) {
  if (esManoDeObra(x)) x.unidad_medida_id = x.unidad_medida_id || persona.value || null
  else if (x.unidad_medida_id === persona.value) x.unidad_medida_id = null
}
function quitarPartida(g, j) {
  g.partidas.splice(j, 1)
  errores.value = {}
}
async function archivo(tipo) {
  const nombre = `presupuesto-${p.value.codigo}`
  try {
    if (tipo === 'pdf') await abrirPdf(() => archivoCorporativo(p.value.id, 'pdf'), `${nombre}.pdf`)
    else descargarArchivo(await archivoCorporativo(p.value.id, 'excel'), `${nombre}.xlsx`)
  } catch {
    ElMessage.error('No se pudo preparar el archivo. Inténtalo otra vez.')
  }
}
async function cerrarVentana(listo) {
  if (sinGuardar() && !(await preguntar('Hay cambios sin guardar. Si cierras, se pierden.', '¿Cerrar sin guardar?', 'Cerrar sin guardar'))) return
  listo()
}
async function dejarDeEditar() {
  if (sinGuardar() && !(await preguntar('Se perderá lo que cambiaste desde la última vez que guardaste.', '¿Dejar de editar?', 'Dejar de editar'))) return
  if (p.value) poner(p.value)
  else visible.value = false
}
</script>

<template>
  <el-dialog v-model="visible" :title="!id && !p ? 'Crear presupuesto' : 'Presupuesto corporativo'" width="980px" class="max-w-[96vw]" top="4vh" :close-on-click-modal="false" :before-close="cerrarVentana" data-editor>
    <div v-loading="cargando" class="min-h-40">
      <template v-if="f">
        <div v-if="p?.observacion && p.estado === 'borrador'" class="mb-3 rounded bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-200" data-observacion>Por corregir: {{ p.observacion }}</div>

        <el-radio-group v-if="p && !editando" v-model="vista" size="small" class="mb-3">
          <el-radio-button value="presupuesto" data-vista-presupuesto>Presupuesto</el-radio-button>
          <el-radio-button value="control" data-vista-control>Control del gasto</el-radio-button>
        </el-radio-group>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_160px_210px]">
          <div>
            <div class="azul">NOMBRE DE GASTOS</div>
            <el-input v-if="editando" v-model="f.nombre" maxlength="200" placeholder="Ejemplo: ADECUACIÓN DE OFICINA" data-nombre />
            <div v-else class="py-1 font-semibold" data-ver-nombre>{{ f.nombre }}</div>
            <div v-if="err('nombre')" class="malo">{{ err('nombre') }}</div>
          </div>
          <div>
            <div class="azul">CÓDIGO</div>
            <el-input v-if="editando" v-model="f.codigo" maxlength="20" placeholder="Ejemplo: AD001" data-codigo />
            <div v-else class="py-1 font-semibold">{{ f.codigo }} <el-tag size="small" class="ml-1" :type="TIPO_ESTADO[p.estado]" data-estado>{{ p.estado_texto }}</el-tag></div>
            <div v-if="err('codigo')" class="malo">{{ err('codigo') }}</div>
          </div>
          <div>
            <div class="azul">TOTAL DE PRESUPUESTO</div>
            <div class="py-1 text-right text-lg font-bold" data-total>{{ soles(total) }}</div>
          </div>
        </div>

        <ControlCorporativo v-if="p && !editando && vista === 'control'" :id="p.id" class="mt-3" />
        <div v-else class="mt-3 max-h-[54vh] overflow-auto rounded border border-gray-300 dark:border-gray-700">
          <table class="tabla w-full min-w-[760px] text-sm">
            <thead>
              <tr><th class="w-14">ÍTEM</th><th>NOMBRE DE PARTIDAS</th><th :class="editando && hayTipo ? 'w-56' : 'w-28'">UNIDAD</th><th class="w-28 !text-right">CANTIDAD</th><th class="w-32 !text-right">PRECIO (CON IGV)</th><th class="w-32 !text-right">PRECIO TOTAL</th><th v-if="editando" class="w-10"></th></tr>
            </thead>
            <tbody v-for="(g, i) in f.grupos" :key="g._key" :data-grupo="i + 1">
              <tr class="grupo">
                <td>{{ i + 1 }}</td>
                <td colspan="4">
                  <el-input v-if="editando" v-model="g.nombre" maxlength="200" placeholder="Nombre del grupo. Ejemplo: PINTADO DE OFICINA" data-grupo-nombre />
                  <template v-else>{{ g.nombre }}</template>
                  <div v-if="err(`grupos.${i}.nombre`) || err(`grupos.${i}.partidas`)" class="malo">{{ err(`grupos.${i}.nombre`) || err(`grupos.${i}.partidas`) }}</div>
                </td>
                <td class="text-right" data-grupo-total>{{ soles(totalGrupo(g)) }}</td>
                <td v-if="editando" class="text-center"><el-button v-if="!g.partidas.some(usada)" link type="danger" :icon="Delete" title="Quitar el grupo" aria-label="Quitar el grupo" @click="quitarGrupo(i)" /></td>
              </tr>
              <tr v-for="(x, j) in g.partidas" :key="x._key" :data-partida="`${i + 1}.${j + 1}`">
                <td>{{ i + 1 }}.{{ j + 1 }}</td>
                <template v-if="editando">
                  <td><el-input v-model="x.nombre" maxlength="200" placeholder="Ejemplo: MANO DE OBRA" data-partida-nombre @change="alCambiarNombre(x)" /><div v-if="err(`grupos.${i}.partidas.${j}.nombre`)" class="malo">{{ err(`grupos.${i}.partidas.${j}.nombre`) }}</div></td>
                  <td>
                    <div class="flex gap-1">
                    <el-select v-model="x.unidad_medida_id" filterable clearable placeholder="Elige" data-unidad>
                      <el-option v-if="x.unidad && !unidadDe(x.unidad.id)" :value="x.unidad.id" :label="x.unidad.abreviatura" />
                      <el-option v-for="u in unidadesPara(x)" :key="u.id" :value="u.id" :label="u.abreviatura">{{ u.abreviatura }} — {{ u.nombre }}</el-option>
                    </el-select>
                    <el-select v-if="llevaTipo(x)" v-model="x.tipo_personal" placeholder="Tipo" class="!w-[120px] shrink-0" data-tipo>
                      <el-option v-for="t in TIPOS" :key="t" :value="t" :label="t" />
                    </el-select>
                    </div>
                    <div v-if="err(`grupos.${i}.partidas.${j}.tipo_personal`)" class="malo text-right">{{ err(`grupos.${i}.partidas.${j}.tipo_personal`) }}</div>
                    <div v-if="err(`grupos.${i}.partidas.${j}.unidad_medida_id`)" class="malo">{{ err(`grupos.${i}.partidas.${j}.unidad_medida_id`) }}</div>
                  </td>
                  <td><el-input-number v-model="x.cantidad" :controls="false" :min="0" :max="999999" class="!w-full" data-cantidad /><div v-if="err(`grupos.${i}.partidas.${j}.cantidad`)" class="malo">{{ err(`grupos.${i}.partidas.${j}.cantidad`) }}</div></td>
                  <td><el-input-number v-model="x.precio" :controls="false" :min="0" :max="9999999.99" class="!w-full" data-precio /><div v-if="err(`grupos.${i}.partidas.${j}.precio`)" class="malo">{{ err(`grupos.${i}.partidas.${j}.precio`) }}</div></td>
                </template>
                <template v-else>
                  <td>{{ x.nombre }}{{ x.tipo_personal ? ` - ${x.tipo_personal}` : '' }}</td>
                  <td>{{ x.unidad?.abreviatura }}</td>
                  <td class="text-right">{{ x.cantidad?.toLocaleString('en-US', { maximumFractionDigits: 3 }) }}</td>
                  <td class="text-right">{{ x.precio === undefined ? '' : soles(x.precio) }}</td>
                </template>
                <td class="text-right" data-partida-total>{{ soles(multiplicar(x.cantidad, x.precio)) }}</td>
                <td v-if="editando" class="text-center"><el-button v-if="!usada(x)" link type="danger" :icon="Delete" title="Quitar la partida" aria-label="Quitar la partida" @click="quitarPartida(g, j)" /></td>
              </tr>
              <tr v-if="editando"><td></td><td colspan="6"><el-button size="small" link type="primary" :icon="Plus" data-agregar-item @click="g.partidas.push(partidaNueva())">Agregar ítem</el-button></td></tr>
            </tbody>
            <tbody v-if="!f.grupos.length"><tr><td colspan="7" class="py-4 text-center text-gray-500">Todavía no tiene grupos.</td></tr></tbody>
          </table>
        </div>
        <p v-if="editando && p?.usadas?.length" class="mt-1 text-xs text-gray-500" data-aviso-usadas>Las partidas sin el botón de quitar ya tienen requerimientos: puedes corregirlas, pero no quitarlas.</p>
        <div v-if="err('grupos')" class="malo">{{ err('grupos') }}</div>
        <el-button v-if="editando" class="mt-2" :icon="Plus" data-agregar-grupo @click="f.grupos.push(grupoNuevo())">Agregar grupo</el-button>

        <div v-if="!editando && vista === 'presupuesto' && p?.historial.length" class="mt-3 text-xs text-gray-500" data-historial>
          <div v-for="(h, i) in p.historial" :key="i">{{ ACCIONES[h.accion] }} el {{ fechaHora(h.en).texto }} por {{ h.nombre }}, {{ h.cargo }} · {{ soles(h.total) }}<template v-if="h.motivo"> · Motivo: {{ h.motivo }}</template></div>
        </div>
      </template>
    </div>

    <template v-if="f" #footer>
      <div class="flex flex-wrap justify-end gap-y-2">
        <template v-if="editando">
          <el-button :disabled="cargando" @click="dejarDeEditar">Cancelar</el-button>
          <el-button :disabled="cargando" data-guardar-borrador @click="guardar(false)">Guardar borrador</el-button>
          <el-button type="primary" :disabled="cargando" data-guardar @click="guardar(true)">{{ esGerente ? 'Guardar y aprobar' : 'Guardar y enviar al gerente' }}</el-button>
        </template>
        <template v-else-if="p">
          <el-button v-if="p.puedo_eliminar" type="danger" plain :disabled="cargando" data-eliminar @click="eliminar">Eliminar</el-button>
          <el-button data-excel @click="archivo('excel')">Excel</el-button>
          <el-button data-pdf @click="archivo('pdf')">PDF</el-button>
          <el-button v-if="p.puedo_reabrir" type="warning" :disabled="cargando" data-reabrir @click="reabrir">Reabrir</el-button>
          <template v-if="p.puedo_decidir">
            <el-button type="danger" :disabled="cargando" data-devolver @click="devolver">Devolver</el-button>
            <el-button type="success" :disabled="cargando" data-aprobar @click="aprobar">Aprobar</el-button>
          </template>
          <el-button v-if="p.puedo_editar" type="primary" :icon="EditPen" data-editar @click="editando = true">Editar</el-button>
        </template>
      </div>
    </template>
  </el-dialog>
</template>

<style scoped>
.azul { background: #002060; color: #fff; font-weight: 600; font-size: 12px; padding: 2px 8px; margin-bottom: 3px; }
.malo { font-size: 12px; line-height: 1.3; color: var(--el-color-danger); }
.tabla th { position: sticky; top: 0; z-index: 2; background: #002060; color: #fff; font-size: 11px; font-weight: 600; text-align: left; padding: 6px 8px; }
.tabla td { padding: 4px 8px; border-bottom: 1px solid var(--el-border-color-lighter); vertical-align: top; line-height: 1.7; }
.grupo td { font-weight: 600; color: #c00000; background: var(--el-fill-color-light); }
</style>
