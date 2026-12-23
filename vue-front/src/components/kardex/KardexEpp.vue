<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Plus, Edit, Check, Back, Clock, Delete, FirstAidKit, Printer } from '@element-plus/icons-vue'
import { opcionesKardex, personasKardex, verKardex, guardarFolio, borrarFolio, pdfKardex } from '@/api/kardexEpp'
import { errorDe } from '@/utils/trasladoAlmacen'
import { abrirPdf } from '@/utils/abrirPdf'
import TablaFolio from '@/components/kardex/TablaFolio.vue'

/**
 * «Kardex de EPP» (hoja modelo de Almacén de proyecto): el almacenero busca a
 * la persona por nombre o DNI, escribe el número de folio, agrega los EPP uno
 * por uno y llena hasta 6 entregas (fecha, FIRMADO y N.º de vale). El folio se
 * guarda completo; lo corregido o borrado queda en el historial.
 * quien: 'almacen' (lo llena) | 'empleado' (residente, Producción, RRHH y
 * administrador corporativo) | 'staff' (gerente): solo ven.
 */
const props = defineProps({ quien: { type: String, default: 'almacen' } })
const soloVer = computed(() => props.quien !== 'almacen')
const cargando = ref(true)
const sinAcceso = ref('')
const op = ref(null)
const proyectoId = ref(null)

// Buscador
const por = ref('nombre')
const buscar = ref('')
const personas = ref([])
const total = ref(0)
const buscando = ref(false)

// Kardex abierto
const k = ref(null)
const abriendo = ref(false)
const folioId = ref(null) // null = folio nuevo
const numero = ref('')
const items = ref([])
const editando = ref(false)
const guardando = ref(false)
const errores = ref({})
const verHistorial = ref(false)

const obra = computed(() => op.value?.proyectos.find((p) => p.id === proyectoId.value))
const folio = computed(() => k.value?.folios.find((f) => f.id === folioId.value) || null)
const conEntregas = computed(() => !!folio.value?.items.some((i) => i.entregas.length))
const listaErrores = computed(() => [...new Set(Object.values(errores.value).flat())])
const hora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', dateStyle: 'short', timeStyle: 'short' }) : '')

onMounted(async () => {
  window.addEventListener('beforeunload', alCerrarPestana)
  try {
    op.value = await opcionesKardex(props.quien)
    proyectoId.value = op.value.proyectos[0]?.id ?? null
    if (proyectoId.value) await cargarPersonas()
  } catch (e) {
    if (e?.response?.status === 403) sinAcceso.value = errorDe(e, 'No tienes acceso a esta pantalla.')
    else ElMessage.error(errorDe(e, 'No se pudo cargar el kardex de EPP.'))
  } finally {
    cargando.value = false
  }
})

// ───────── Buscador ─────────
let turno = 0
async function cargarPersonas() {
  const mio = ++turno
  buscando.value = true
  try {
    const r = await personasKardex(props.quien, proyectoId.value, por.value, buscar.value.trim())
    if (mio !== turno) return // ya se buscó otra cosa
    personas.value = r.data
    total.value = r.total
  } catch (e) {
    if (mio === turno) ElMessage.error(errorDe(e, 'No se pudo buscar.'))
  } finally {
    if (mio === turno) buscando.value = false
  }
}
let reloj = null
watch(buscar, () => {
  clearTimeout(reloj)
  reloj = setTimeout(cargarPersonas, 350)
})
function buscarYa() {
  clearTimeout(reloj)
  cargarPersonas()
}

async function abrir(p) {
  abriendo.value = true
  try {
    k.value = await verKardex(props.quien, proyectoId.value, p.dni)
    mostrarFolio(k.value.folios.at(-1)?.id ?? null)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir el kardex.'))
  } finally {
    abriendo.value = false
  }
}
async function volver() {
  if (!(await confirmarDescartar())) return
  k.value = null
  cargarPersonas()
}

// ───────── Folio ─────────
let clave = 0
function fila(it = { descripcion: '', entregas: [] }) {
  const entregas = {}
  for (let n = 1; n <= op.value.max_entregas; n++) {
    const e = it.entregas.find((x) => x.numero === n)
    entregas[n] = { fecha: e?.fecha || '', vale: e?.vale || '' }
  }
  return { clave: ++clave, id: it.id, descripcion: it.descripcion, entregas }
}
/** Pone en pantalla un folio guardado o, con null, uno nuevo en blanco listo para llenar. */
function mostrarFolio(id) {
  folioId.value = id
  errores.value = {}
  numero.value = folio.value ? String(folio.value.numero) : ''
  items.value = (folio.value?.items || []).map(fila)
  editando.value = !folio.value && !soloVer.value
  original.value = foto()
}
const datos = () => ({
  numero: numero.value.trim(),
  items: items.value.map((i) => ({
    id: i.id,
    descripcion: i.descripcion.trim(),
    entregas: Object.entries(i.entregas).filter(([, e]) => e.fecha || e.vale.trim()).map(([n, e]) => ({ numero: Number(n), fecha: e.fecha, vale: e.vale.trim() })),
  })),
})
const foto = () => JSON.stringify(datos())
const original = ref('')
const sinGuardar = () => !!k.value && editando.value && foto() !== original.value

async function confirmarDescartar() {
  if (!sinGuardar()) return true
  try {
    await ElMessageBox.confirm('Este folio tiene cambios sin guardar. ¿Descartarlos?', 'Cambios sin guardar', { confirmButtonText: 'Descartar', cancelButtonText: 'Seguir editando', type: 'warning' })
    return true
  } catch {
    return false
  }
}
onBeforeRouteLeave(() => confirmarDescartar())
function alCerrarPestana(e) {
  if (sinGuardar()) e.preventDefault()
}
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', alCerrarPestana)
  clearTimeout(reloj)
})

async function cambiarFolio(id) {
  if (id === folioId.value) return
  if (await confirmarDescartar()) mostrarFolio(id)
}
async function cancelar() {
  if (!(await confirmarDescartar())) return
  mostrarFolio(folioId.value ?? k.value.folios.at(-1)?.id ?? null)
}
function agregarItem() {
  if (items.value.length >= op.value.max_items) return ElMessage.warning(`Un folio puede tener hasta ${op.value.max_items} EPP.`)
  editando.value = true
  errores.value = {} // los avisos van por número de ítem
  items.value.push(fila())
}
async function quitarItem(i) {
  const it = items.value[i]
  if (Object.values(it.entregas).some((e) => e.fecha || e.vale)) {
    try {
      await ElMessageBox.confirm(`¿Quitar «${it.descripcion || `ítem ${i + 1}`}» con sus entregas? Se borra al pulsar «Guardar».`, 'Quitar ítem', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
    } catch {
      return
    }
  }
  errores.value = {}
  items.value.splice(i, 1)
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarFolio(proyectoId.value, k.value.persona.dni, { id: folioId.value, version: folio.value?.version, ...datos() })
    k.value = r
    mostrarFolio(r.folio_id)
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
async function borrar() {
  try {
    await ElMessageBox.confirm(`¿Borrar el folio ${folio.value.numero}? No tiene entregas.`, 'Borrar folio', { confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar', type: 'warning' })
  } catch {
    return
  }
  try {
    const r = await borrarFolio(proyectoId.value, k.value.persona.dni, folioId.value)
    k.value = r
    mostrarFolio(r.folios.at(-1)?.id ?? null)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo borrar.'))
  }
}

const imprimiendo = ref('')
async function imprimir(todos) {
  imprimiendo.value = todos ? 'todos' : 'folio'
  const { dni } = k.value.persona
  try {
    await abrirPdf(() => pdfKardex(props.quien, proyectoId.value, dni, todos ? null : folioId.value), `kardex-epp-${dni}${todos ? '' : `-folio-${folio.value.numero}`}.pdf`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo generar el PDF.'))
  } finally {
    imprimiendo.value = ''
  }
}
</script>

<template>
  <div v-loading="cargando || abriendo">
    <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
      <el-icon :size="20"><FirstAidKit /></el-icon>
      <h2 class="text-lg font-semibold">{{ soloVer ? 'Ver kardex de EPP' : 'Kardex de EPP' }}</h2>
    </div>

    <el-alert v-if="sinAcceso" type="info" :closable="false" show-icon :title="sinAcceso" data-sin-acceso />

    <el-empty v-else-if="op && !op.proyectos.length" description="Todavía no hay proyectos." :image-size="70" data-sin-proyectos />

    <!-- ───────── Buscar a la persona ───────── -->
    <template v-else-if="op && !k">
      <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Busca al trabajador o al personal de la obra y abre su kardex.<span v-if="soloVer" class="text-amber-600" data-solo-ver> Solo puedes verlo: lo llena el almacenero de la obra.</span></p>
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <el-select v-if="op.proyectos.length > 1" v-model="proyectoId" class="!w-72" data-campo="proyecto" @change="buscarYa">
          <el-option v-for="p in op.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
        </el-select>
        <span v-else class="text-sm font-semibold" data-obra>{{ obra.codigo }} — {{ obra.nombre }}</span>
        <el-radio-group v-model="por" data-campo="por" @change="buscarYa">
          <el-radio-button value="nombre">Por nombre</el-radio-button>
          <el-radio-button value="dni">Por DNI</el-radio-button>
        </el-radio-group>
        <el-input v-model="buscar" clearable maxlength="200" class="!w-72" :prefix-icon="Search" :placeholder="por === 'dni' ? 'Escribe el DNI' : 'Escribe el nombre'" data-campo="buscar" @keyup.enter="buscarYa" />
        <el-button type="primary" :icon="Search" :loading="buscando" data-boton="buscar" @click="buscarYa">Buscar</el-button>
      </div>
      <el-alert v-if="obra?.sin_dni" type="warning" :closable="false" show-icon class="!mb-3" data-sin-dni
        :title="`${obra.sin_dni} trabajador(es) activo(s) de esta obra no tienen DNI y no salen aquí: Recursos Humanos debe registrarlo.`" />

      <el-table :data="personas" border data-tabla-personas empty-text="No se encontró a nadie." @row-click="abrir">
        <el-table-column label="DNI" prop="dni" width="130" />
        <el-table-column label="Nombres y apellidos" min-width="230">
          <template #default="{ row }">{{ row.nombre_completo }} <el-tag v-if="!row.activo" size="small" type="info" class="ml-1">Inactivo</el-tag></template>
        </el-table-column>
        <el-table-column label="Cargo" min-width="160"><template #default="{ row }">{{ row.cargo || '—' }}</template></el-table-column>
        <el-table-column label="Tipo" width="120"><template #default="{ row }">{{ row.tipo === 'staff' ? 'Staff' : 'Trabajador' }}</template></el-table-column>
        <el-table-column label="Folios" prop="folios" width="80" align="center" />
        <el-table-column width="140" align="center">
          <template #default="{ row }"><el-button size="small" type="primary" plain :data-abrir="row.dni" @click.stop="abrir(row)">Abrir kardex</el-button></template>
        </el-table-column>
      </el-table>
      <p v-if="total > personas.length" class="text-xs text-gray-500 mt-2">Se muestran {{ personas.length }} de {{ total }}: escribe más letras para encontrar a la persona.</p>
    </template>

    <!-- ───────── Kardex de la persona ───────── -->
    <template v-else-if="k">
      <div class="flex flex-wrap items-center gap-3 my-3">
        <el-button :icon="Back" data-boton="volver" @click="volver">Buscar a otra persona</el-button>
        <div data-persona>
          <div class="font-semibold">{{ k.persona.nombre_completo }} <el-tag v-if="!k.persona.activo" size="small" type="info">Inactivo</el-tag></div>
          <div class="text-xs text-gray-500 dark:text-gray-400">DNI {{ k.persona.dni }} · {{ k.persona.cargo || 'Sin cargo' }} · {{ obra.codigo }} — {{ obra.nombre }}</div>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 mb-3" data-folios>
        <el-button v-for="f in k.folios" :key="f.id" size="small" :type="f.id === folioId ? 'primary' : ''" :data-folio="f.numero" @click="cambiarFolio(f.id)">Folio {{ f.numero }}</el-button>
        <el-button v-if="!soloVer" size="small" :icon="Plus" :type="folioId === null ? 'primary' : ''" data-boton="nuevo-folio" @click="cambiarFolio(null)">Nuevo folio</el-button>
      </div>

      <el-empty v-if="soloVer && !folio" description="El almacenero todavía no llenó el kardex de esta persona." :image-size="70" data-sin-kardex />
      <template v-else>
        <div class="inline-flex items-center gap-3 rounded-md px-4 py-2 mb-3 text-sm font-bold numero-folio">
          <label for="numero-folio">NÚMERO DE FOLIO</label>
          <input v-if="editando" id="numero-folio" v-model="numero" type="text" inputmode="numeric" maxlength="6" class="w-24 rounded px-2 py-1 text-center bg-white text-gray-900" :class="{ 'ring-2 ring-red-600': errores.numero }" data-campo="numero" />
          <span v-else class="text-lg" data-numero>{{ numero }}</span>
        </div>

        <el-alert v-if="listaErrores.length" type="error" :closable="false" show-icon class="!mb-3" title="Corrige esto y vuelve a guardar:" data-errores>
          <ul class="list-disc pl-4"><li v-for="t in listaErrores" :key="t">{{ t }}</li></ul>
        </el-alert>

        <TablaFolio :items="items" :editando="editando" :max="op.max_entregas" :condicion="op.condicion" :hoy="op.hoy" :errores="errores" :sugerencias="k.sugerencias" @quitar="quitarItem" />
      </template>
      <p v-if="editando" class="text-xs text-gray-500 mt-2">Al poner la fecha, la condición sale sola: {{ op.condicion }}. El N.º de vale es opcional.</p>

      <div class="flex flex-wrap items-center gap-2 mt-4">
        <template v-if="!soloVer">
          <el-button type="primary" :icon="Plus" :disabled="guardando" data-boton="agregar-item" @click="agregarItem">Agregar ítem</el-button>
          <el-button v-if="!editando" type="success" :icon="Edit" data-boton="editar-item" @click="editando = true">Editar ítem</el-button>
          <template v-else>
            <el-button type="warning" :icon="Check" :loading="guardando" data-boton="guardar" @click="guardar">Guardar</el-button>
            <el-button v-if="folio || k.folios.length || items.length" :disabled="guardando" data-boton="cancelar" @click="cancelar">Cancelar</el-button>
          </template>
        </template>
        <div class="flex-1" />
        <template v-if="folio && !editando">
          <el-button :icon="Printer" :loading="imprimiendo === 'folio'" data-boton="pdf-folio" @click="imprimir(false)">Imprimir folio {{ folio.numero }}</el-button>
          <el-button v-if="k.folios.length > 1" :icon="Printer" :loading="imprimiendo === 'todos'" data-boton="pdf-todos" @click="imprimir(true)">Imprimir todos</el-button>
        </template>
        <el-button v-if="!soloVer && folio && !editando && !conEntregas" :icon="Delete" type="danger" plain data-boton="borrar-folio" @click="borrar">Borrar folio</el-button>
        <el-button v-if="k.historial.length" :icon="Clock" data-boton="historial" @click="verHistorial = true">Correcciones ({{ k.historial.length }})</el-button>
      </div>
      <p v-if="folio" class="text-xs text-gray-400 mt-3" data-actualizado>Abierto en {{ folio.proyecto }} · último cambio: {{ folio.actualizado_nombre }} · {{ hora(folio.actualizado_en) }}</p>

      <el-dialog v-model="verHistorial" title="Correcciones del kardex" width="min(860px, 95vw)">
        <el-table :data="k.historial" border max-height="60vh" data-historial>
          <el-table-column label="Cuándo" width="130"><template #default="{ row }">{{ hora(row.en) }}</template></el-table-column>
          <el-table-column label="Quién" min-width="130"><template #default="{ row }">{{ row.nombre || 'El sistema' }}</template></el-table-column>
          <el-table-column label="Folio" prop="folio" width="65" align="center" />
          <el-table-column label="Qué hizo" min-width="190">
            <template #default="{ row }">{{ row.accion }}<span v-if="row.entrega"> {{ row.entrega }}</span><div v-if="row.descripcion" class="text-xs text-gray-500">{{ row.descripcion }}</div></template>
          </el-table-column>
          <el-table-column label="Antes" min-width="140"><template #default="{ row }">{{ row.antes || '—' }}</template></el-table-column>
          <el-table-column label="Ahora" min-width="140"><template #default="{ row }">{{ row.despues || '—' }}</template></el-table-column>
        </el-table>
      </el-dialog>
    </template>
  </div>
</template>

<style scoped>
.numero-folio { background: #46b1e1; color: #0f172a; }
:deep(.el-table__row) { cursor: pointer; }
</style>
