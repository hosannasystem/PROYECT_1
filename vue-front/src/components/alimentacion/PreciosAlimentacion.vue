<script setup>
import { ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus } from '@element-plus/icons-vue'
import { listarPrecios, guardarPrecio, quitarPrecio } from '@/api/valorizacionAlimentacion'
import { fechaCorta } from '@/utils/requerimiento'
import { dinero } from '@/utils/orden'
import { errorDe } from '@/utils/trasladoAlmacen'

/** «Precios de alimentación»: lo que cobra cada proveedor por plato en cada obra, desde un día. Los registra el administrador corporativo. */
const props = defineProps({ quien: { type: String, required: true } })
const visible = defineModel({ type: Boolean, required: true })
const COMIDAS = { desayuno: 'Desayuno', almuerzo: 'Almuerzo', cena: 'Cena' }

const datos = ref(null)
const cargando = ref(false)
async function cargar() {
  cargando.value = true
  try {
    datos.value = await listarPrecios(props.quien)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los precios.'))
  } finally {
    cargando.value = false
  }
}
const numero = (x) => (x === null ? undefined : Number(x))
const form = ref(null) // null: se ve la lista
const guardando = ref(false)
function abrir(p) {
  form.value = p
    ? { ...p, desayuno: numero(p.desayuno), almuerzo: numero(p.almuerzo), cena: numero(p.cena), igv_pct: Number(p.igv_pct) }
    : { id: null, proyecto_id: null, proveedor_id: null, desde: null, desayuno: undefined, almuerzo: undefined, cena: undefined, incluye_igv: null, igv_pct: 18 }
}
async function guardar() {
  const f = form.value
  const falta = (!f.proyecto_id && 'Elige la obra.') || (!f.proveedor_id && 'Elige el proveedor.') || (!f.desde && 'Elige desde qué día vale.') || (!f.desayuno && !f.almuerzo && !f.cena && 'Escribe al menos un precio.') || (f.incluye_igv === null && 'Elige si los precios incluyen IGV.')
  if (falta) return ElMessage.warning(falta)
  guardando.value = true
  try {
    ElMessage.success((await guardarPrecio(props.quien, f.id, { proyecto_id: f.proyecto_id, proveedor_id: f.proveedor_id, desde: f.desde, desayuno: f.desayuno ?? null, almuerzo: f.almuerzo ?? null, cena: f.cena ?? null, incluye_igv: f.incluye_igv, igv_pct: f.igv_pct ?? 0 })).message)
    form.value = null
    await cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
async function quitar(p) {
  try {
    await ElMessageBox.confirm(`Precios de ${p.proveedor} en ${p.proyecto} desde el ${fechaCorta(p.desde)}. Lo que ya se envió a aprobar no cambia.`, '¿Borrar estos precios?', { confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar', type: 'warning', confirmButtonClass: 'el-button--danger' })
  } catch { return }
  try {
    ElMessage.success((await quitarPrecio(props.quien, p.id)).message)
    await cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo borrar.'))
  }
}
function alAbrir() {
  form.value = null
  cargar()
}
</script>

<template>
  <el-dialog v-model="visible" title="Precios de alimentación" width="min(900px, 96vw)" top="6vh" :close-on-click-modal="!form" @open="alAbrir">
    <template v-if="!form">
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-gray-500">Lo que cobra el proveedor por cada plato. Cada precio vale desde su fecha hasta que empiece otro.</p>
        <el-button v-if="datos?.registra" type="primary" size="small" :icon="Plus" data-nuevo-precio @click="abrir(null)">Nuevo precio</el-button>
      </div>
      <el-table v-loading="cargando" :data="datos?.precios || []" class="tabla-excel" size="small" border max-height="60vh" :empty-text="cargando ? ' ' : datos?.registra ? 'Todavía no hay precios.' : 'Todavía no hay precios. Los registra el administrador corporativo.'" data-precios>
        <el-table-column label="OBRA" width="86"><template #default="{ row }"><b :title="row.proyecto_nombre">{{ row.proyecto }}</b></template></el-table-column>
        <el-table-column label="PROVEEDOR" min-width="150"><template #default="{ row }">{{ row.proveedor }}<div class="text-[11px] leading-tight text-gray-500">{{ row.ruc }}</div></template></el-table-column>
        <el-table-column label="VALE DESDE" width="96"><template #default="{ row }">{{ fechaCorta(row.desde) }}</template></el-table-column>
        <el-table-column v-for="(t, c) in COMIDAS" :key="c" :label="`${t.toUpperCase()} S/`" width="100" align="right"><template #default="{ row }">{{ row[c] === null ? '—' : dinero(row[c]) }}</template></el-table-column>
        <el-table-column label="IGV" width="100"><template #default="{ row }">{{ row.incluye_igv ? 'Incluido' : `+ ${Number(row.igv_pct)}%` }}</template></el-table-column>
        <el-table-column v-if="datos?.registra" label="" width="130" align="center"><template #default="{ row }"><div class="flex justify-center gap-2"><el-link type="primary" class="!text-xs" @click="abrir(row)">Modificar</el-link><el-link type="danger" class="!text-xs" @click="quitar(row)">Borrar</el-link></div></template></el-table-column>
      </el-table>
    </template>
    <el-form v-else label-position="top" data-form-precio @submit.prevent>
      <div class="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
        <el-form-item label="Obra" required><el-select v-model="form.proyecto_id" filterable :disabled="!!form.id" placeholder="Elige la obra" class="w-full" data-precio-obra><el-option v-for="p in datos.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" /></el-select></el-form-item>
        <el-form-item label="Proveedor" required><el-select v-model="form.proveedor_id" filterable :disabled="!!form.id" placeholder="Elige el proveedor" class="w-full" data-precio-proveedor><el-option v-for="p in datos.proveedores" :key="p.id" :value="p.id" :label="`${p.razon_social} · ${p.ruc}`" /><el-option v-if="form.id && !datos.proveedores.some((p) => p.id === form.proveedor_id)" :value="form.proveedor_id" :label="form.proveedor" /></el-select></el-form-item>
      </div>
      <div class="grid grid-cols-1 gap-x-4 sm:grid-cols-4">
        <el-form-item label="Vale desde" required><el-date-picker v-model="form.desde" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Día" class="!w-full" data-precio-desde /></el-form-item>
        <el-form-item v-for="(t, c) in COMIDAS" :key="c" :label="`${t} S/`"><el-input-number v-model="form[c]" :min="0.01" :max="99999" :precision="2" :controls="false" :value-on-clear="null" placeholder="No da" class="!w-full" :data-precio="c" /></el-form-item>
      </div>
      <div class="flex flex-wrap items-end gap-x-6">
        <el-form-item label="¿Los precios incluyen IGV?" required><el-radio-group v-model="form.incluye_igv" data-precio-igv><el-radio :value="true">Sí, ya lo incluyen</el-radio><el-radio :value="false">No, se agrega aparte</el-radio></el-radio-group></el-form-item>
        <el-form-item label="IGV %"><el-input-number v-model="form.igv_pct" :min="0" :max="100" :precision="2" :controls="false" class="!w-24" /></el-form-item>
      </div>
      <p class="text-xs text-gray-500">Un proyecto adicional sin precios propios usa los de su proyecto principal. Si el proveedor no cobra IGV, escribe 0.</p>
    </el-form>
    <template v-if="form" #footer>
      <el-button @click="form = null">Volver</el-button>
      <el-button type="primary" :loading="guardando" data-guardar-precio @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) { background-color: #002060 !important; color: #fff; font-weight: 600; font-size: 11px; line-height: 1.2; }
</style>
