<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, FolderAdd, Edit, Delete } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import DecidirFuera from '@/components/presupuesto/DecidirFuera.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { obrasCentros, verCentros, guardarCentro, eliminarCentro } from '@/api/centrosAdicionales'
import { numeroS10 } from '@/utils/presupuesto'
import { useVentanaConCambios } from '@/composables/useVentanaConCambios'

/**
 * «Centros de costo adicionales» (administrador corporativo): un cuadro parecido
 * al presupuesto, sin precios, con lo que se compra y no está en él. Las áreas
 * lo eligen al pedir; si falta uno, llaman para que lo cree aquí. También decide
 * aquí, si quiere, de dónde sale el dinero de cada uno.
 */
const authStore = useAuthStore()
const obras = ref([])
const unidades = ref([])
const areas = ref([]) // las de proyecto
const obraId = ref(null)
const centros = ref([])
const cargando = ref(true)
const editando = ref(false)
const actual = ref(null) // el que se modifica, o null si es nuevo
const form = ref({})
const errores = ref({})
const guardando = ref(false)
const obra = computed(() => obras.value.find((o) => o.id === obraId.value))
const grupos = computed(() => centros.value.filter((c) => c.es_titulo))
const { marcar, alCerrar } = useVentanaConCambios(() => form.value)

onMounted(async () => {
  try {
    const r = await obrasCentros()
    obras.value = r.obras
    unidades.value = r.unidades
    areas.value = r.areas
    if (obras.value.length === 1) {
      obraId.value = obras.value[0].id
      await cargar()
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las obras.')
  } finally {
    cargando.value = false
  }
})
async function cargar() {
  const id = obraId.value
  cargando.value = true
  centros.value = []
  try {
    const r = await verCentros(id)
    if (id === obraId.value) centros.value = r.centros
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el cuadro.')
  } finally {
    cargando.value = false
  }
}
const nombresAreas = (ids) => areas.value.filter((a) => ids.includes(a.id)).map((a) => a.nombre).join(', ')
/** Una desactivada solo sale si el centro ya la tenía. */
const areasElegibles = computed(() => areas.value.filter((a) => a.activo || form.value.areas?.includes(a.id)))
/** El número que sigue: F3 para un grupo, F1.4 dentro de F1. */
function siguiente(grupo) {
  const inicio = grupo ? `${grupo}.` : 'F'
  const usados = centros.value.map((c) => c.item).filter((i) => i.startsWith(inicio)).map((i) => parseInt(i.slice(inicio.length), 10) || 0)
  return `${inicio}${Math.max(0, ...usados) + 1}`
}
function abrir(centro, es_titulo = false) {
  actual.value = centro
  errores.value = {}
  const grupo = es_titulo ? '' : grupos.value.at(-1)?.item || ''
  form.value = centro
    ? { item: centro.item, descripcion: centro.descripcion, cantidad: centro.cantidad ? String(Number(centro.cantidad)) : '', unidad: centro.unidad || '', centro_costo: centro.centro_costo || '', es_titulo: centro.es_titulo, activo: centro.activo, areas: [...centro.areas] }
    : { grupo, item: siguiente(grupo), descripcion: '', cantidad: '', unidad: '', centro_costo: '', es_titulo, activo: true, areas: [] }
  marcar()
  editando.value = true
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    centros.value = (await guardarCentro(obraId.value, actual.value?.id, form.value)).centros
    ElMessage.success('Guardado.')
    editando.value = false
  } catch (e) {
    errores.value = Object.fromEntries(Object.entries(e?.response?.data?.errors || {}).map(([k, v]) => [k.split('.')[0], v[0]]))
    if (!Object.keys(errores.value).length) ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}
const decide = ref(null) // el centro de la ventana «¿De dónde sale?»
const decidiendo = ref(false)
function decidir(c) {
  decide.value = { ...c, presupuesto_id: obraId.value, moneda: obra.value.moneda }
  decidiendo.value = true
}
function decidido(r) {
  centros.value = r.centros
  const n = (x) => (x === 1 ? '1 compra que esperaba' : `${x} compras que esperaban`)
  if (r.aplicadas) ElMessage.info(`Se aplicó también a ${n(r.aplicadas)}.`)
  if (r.esperan) ElMessage.warning({ message: `Sigue sin decidirse ${n(r.esperan)}: no alcanza el saldo o falta el tipo de cambio. Míralo en «Fuera de presupuesto».`, duration: 8000 })
  if (r.aplicadas) authStore.fetchUser().catch(() => {}) // el aviso del menú
}
async function activar(c) {
  try {
    centros.value = (await guardarCentro(obraId.value, c.id, { ...c, activo: !c.activo })).centros
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cambiar.')
  }
}
async function quitar(c) {
  try {
    await ElMessageBox.confirm(`¿Eliminar ${c.item} ${c.descripcion}?`, 'Eliminar', { confirmButtonText: 'Eliminar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  try {
    centros.value = (await eliminarCentro(obraId.value, c.id)).centros
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo eliminar.')
  }
}
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Centros de costo adicionales</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Lo que se compra para la obra y no está en su presupuesto. Cada área elige, al hacer su requerimiento, entre los suyos y los que son para todas; el residente ve todos. No lleva precios. En «Sale de» decides de dónde sale el dinero de lo que se pida.</p>
      </div>
      <el-select v-model="obraId" filterable placeholder="Elige la obra" class="!w-96 max-w-full" data-obra-centros @change="cargar">
        <el-option v-for="o in obras" :key="o.id" :value="o.id" :label="`${o.codigo} — ${o.nombre}`" />
      </el-select>
    </div>
    <template v-if="obra">
      <el-alert v-if="!obra.conforme" class="!mb-3" type="warning" show-icon :closable="false" title="El presupuesto de esta obra está en borrador: las áreas podrán elegir estos centros cuando tenga su conformidad." />
      <el-alert v-else-if="!cargando && !centros.some((c) => !c.es_titulo && c.activo)" class="!mb-3" type="info" show-icon :closable="false" title="Cuando agregues el primer centro, las áreas que lo puedan usar deberán elegir a qué se carga cada producto que pidan." data-aviso-primero />
      <div class="mb-3 flex flex-wrap gap-2">
        <el-button type="primary" :icon="Plus" data-nuevo-centro @click="abrir(null)">Agregar centro de costo</el-button>
        <el-button :icon="FolderAdd" data-nuevo-grupo @click="abrir(null, true)">Agregar grupo</el-button>
      </div>
      <el-table v-loading="cargando" :data="centros" row-key="id" border size="small" empty-text="Este cuadro todavía está vacío" :row-class-name="({ row }) => (row.es_titulo ? 'font-semibold bg-gray-50 dark:bg-gray-800' : '')" data-tabla-centros>
        <el-table-column label="Ítem" prop="item" width="75" />
        <el-table-column label="Descripción" min-width="180"><template #default="{ row }"><span :class="{ 'pl-4': !row.es_titulo, 'text-gray-400': !row.activo }">{{ row.descripcion }}</span></template></el-table-column>
        <el-table-column label="Cantidad" width="80" align="right"><template #default="{ row }">{{ numeroS10(row.cantidad, 4) }}</template></el-table-column>
        <el-table-column label="Unidad de medida" prop="unidad" width="90" />
        <el-table-column label="Centro de costo" prop="centro_costo" width="90" />
        <el-table-column label="Áreas que lo pueden usar" min-width="150"><template #default="{ row }"><template v-if="!row.es_titulo"><span v-if="row.areas.length">{{ nombresAreas(row.areas) }}</span><span v-else class="text-gray-400">Todas</span></template></template></el-table-column>
        <el-table-column label="Sale de" min-width="230">
          <template #default="{ row }">
            <div v-if="!row.es_titulo" class="flex items-center justify-between gap-2">
              <span v-if="row.decision" :title="row.decision.nota || ''" :data-sale-de="row.item">{{ row.decision.texto }}</span>
              <span v-else class="text-gray-400" :data-sale-de="row.item">En cada compra</span>
              <el-button size="small" plain :type="row.decision ? '' : 'primary'" :disabled="!obra.conforme" :data-decidir-centro="row.item" @click="decidir(row)">{{ row.decision ? 'Cambiar' : 'Decidir' }}</el-button>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Pedidos" width="75" align="right"><template #default="{ row }">{{ row.es_titulo ? '' : row.pedidos }}</template></el-table-column>
        <el-table-column label="Se puede elegir" width="85" align="center"><template #default="{ row }"><el-switch v-if="!row.es_titulo" :model-value="row.activo" size="small" :aria-label="`Se puede elegir ${row.descripcion}`" @change="activar(row)" /></template></el-table-column>
        <el-table-column width="90" fixed="right" align="center">
          <template #default="{ row }">
            <el-button :icon="Edit" circle size="small" title="Modificar" :data-editar-centro="row.item" @click="abrir(row)" />
            <el-button v-if="!row.pedidos" :icon="Delete" circle plain type="danger" size="small" title="Eliminar" :data-eliminar-centro="row.item" @click="quitar(row)" />
          </template>
        </el-table-column>
      </el-table>
    </template>
    <el-empty v-else-if="!cargando" :description="obras.length ? 'Elige una obra' : 'Todavía no hay obras con presupuesto'" />
    <DecidirFuera v-model="decidiendo" :centro="decide" @guardado="decidido" />

    <el-dialog v-model="editando" :title="`${actual ? 'Modificar' : 'Agregar'} ${form.es_titulo ? 'grupo' : 'centro de costo'}`" width="min(560px, 96vw)" top="8vh" :before-close="alCerrar" data-editar-centros>
      <el-form label-position="top" @submit.prevent="guardar">
        <el-form-item v-if="!actual && !form.es_titulo && grupos.length" label="Dentro del grupo">
          <el-select v-model="form.grupo" class="w-full" data-campo-grupo @change="form.item = siguiente(form.grupo)">
            <el-option v-for="g in grupos" :key="g.id" :value="g.item" :label="`${g.item} ${g.descripcion}`" />
            <el-option value="" label="Sin grupo" />
          </el-select>
        </el-form-item>
        <el-form-item label="Ítem" :error="errores.item"><el-input v-model="form.item" maxlength="20" class="!w-40" data-campo-centro="item" @input="(v) => (form.item = v.toUpperCase())" /></el-form-item>
        <el-form-item label="Descripción" :error="errores.descripcion"><el-input v-model="form.descripcion" maxlength="300" data-campo-centro="descripcion" @input="(v) => (form.descripcion = v.toUpperCase())" /></el-form-item>
        <div v-if="!form.es_titulo" class="grid grid-cols-2 gap-4">
          <el-form-item label="Cantidad (opcional)" :error="errores.cantidad"><el-input v-model="form.cantidad" inputmode="decimal" maxlength="13" placeholder="Ej.: 2" data-campo-centro="cantidad" @input="(v) => (form.cantidad = v.replace(',', '.').replace(/[^\d.]/g, ''))" /></el-form-item>
          <el-form-item label="Unidad de medida (opcional)" :error="errores.unidad">
            <el-select v-model="form.unidad" filterable clearable placeholder="Elige" class="w-full" data-campo-centro="unidad" @clear="form.unidad = ''">
              <el-option v-for="u in unidades" :key="u.abreviatura" :value="u.abreviatura" :label="`${u.nombre} (${u.abreviatura})`" />
            </el-select>
          </el-form-item>
          <el-form-item label="Centro de costo (opcional)" class="col-span-2" :error="errores.centro_costo"><el-input v-model="form.centro_costo" maxlength="50" placeholder="Vacío: se usa el ítem" data-campo-centro="centro_costo" @input="(v) => (form.centro_costo = v.toUpperCase())" /></el-form-item>
          <el-form-item label="Áreas que lo pueden usar" class="col-span-2" :error="errores.areas">
            <el-select v-model="form.areas" multiple filterable clearable placeholder="Vacío: todas las áreas" class="w-full" data-campo-centro="areas">
              <el-option v-for="a in areasElegibles" :key="a.id" :value="a.id" :label="a.nombre" />
            </el-select>
          </el-form-item>
        </div>
      </el-form>
      <template #footer>
        <el-button @click="alCerrar(() => (editando = false))">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-guardar-centro @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>
