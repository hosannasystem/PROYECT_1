<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Plus, Search } from '@element-plus/icons-vue'
import { listarClientes, guardarCliente } from '@/api/clientes'
import QuienRegistraIngresos from './QuienRegistraIngresos.vue'

/** «Clientes y prestamistas»: a quién le vende la empresa y quién le presta (cajas y otros prestamistas). Se elige en Ingresos y Préstamos. */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'

const POR_PAGINA = 50
const NOMBRES = { CLIENTE: 'Cliente', CAJA: 'Prestamista – Caja', SOCIO: 'Otros prestamistas' }
const COLORES = { CLIENTE: 'primary', CAJA: 'warning', SOCIO: 'success' }
const clientes = ref([])
const tipos = ref([])
const realiza = ref(false)
const por = ref(null)
const cargando = ref(true)
const buscar = ref('')
const tipo = ref(null)
const estado = ref(null) // true activos, false inactivos
const pagina = ref(1)

const plano = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase()
const encontrados = computed(() => {
  const t = plano(buscar.value.trim())
  return clientes.value.filter((c) => (!tipo.value || c.tipo === tipo.value) && (estado.value === null || estado.value === '' || c.activo === estado.value)
    && (!t || plano([c.documento, c.razon_social, c.contacto].join(' | ')).includes(t)))
})
const visibles = computed(() => encontrados.value.slice((pagina.value - 1) * POR_PAGINA, pagina.value * POR_PAGINA))
watch([buscar, tipo, estado], () => { pagina.value = 1 })

async function cargar() {
  cargando.value = true
  try {
    const r = await listarClientes(props.quien)
    clientes.value = r.data
    tipos.value = r.tipos
    realiza.value = r.realiza
    por.value = r.ingresos_por
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los clientes y prestamistas.')
  } finally {
    cargando.value = false
  }
}

const visible = ref(false)
const id = ref(null)
const f = ref({})
const errores = ref({})
const guardando = ref(false)
const err = (k) => errores.value[k]?.[0]
function abrir(c) {
  id.value = c?.id ?? null
  f.value = c
    ? { tipo: c.tipo, documento: c.documento, razon_social: c.razon_social, direccion: c.direccion || '', contacto: c.contacto || '', telefono: c.telefono || '', correo: c.correo || '', activo: c.activo }
    : { tipo: 'CLIENTE', documento: '', razon_social: '', direccion: '', contacto: '', telefono: '', correo: '', activo: true }
  errores.value = {}
  visible.value = true
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    ElMessage.success((await guardarCliente(props.quien, id.value, f.value)).message)
    visible.value = false
    await cargar()
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(Object.values(errores.value)[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

onMounted(cargar)
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Clientes y prestamistas</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Clientes: a quién le vende la empresa. Prestamistas: las cajas y otros (socios, personas o empresas) que le prestan dinero.</p>
      </div>
      <el-button v-if="realiza" type="primary" :icon="Plus" data-nuevo-cliente @click="abrir(null)">Nuevo registro</el-button>
    </div>
    <QuienRegistraIngresos class="mb-3" :quien="quien" :por="por" @cambio="cargar" />

    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-input v-model="buscar" clearable :prefix-icon="Search" placeholder="Buscar por RUC, DNI, razón social o contacto" class="!w-96 max-w-full" data-buscar />
      <el-select v-model="tipo" clearable placeholder="Todos los tipos" class="!w-48" data-filtro="tipo"><el-option v-for="t in tipos" :key="t" :value="t" :label="NOMBRES[t]" /></el-select>
      <el-select v-model="estado" clearable placeholder="Activos e inactivos" class="!w-44" data-filtro="estado"><el-option :value="true" label="Solo activos" /><el-option :value="false" label="Solo inactivos" /></el-select>
      <span class="text-sm text-gray-500" data-cantidad>{{ encontrados.length }} {{ encontrados.length === 1 ? 'registro' : 'registros' }}</span>
    </div>

    <section v-loading="cargando" class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
      <el-table :data="visibles" row-key="id" class="tabla-excel" size="small" border :row-class-name="({ row }) => (row.activo ? '' : 'opacity-60')"
        :empty-text="cargando ? ' ' : clientes.length ? 'Nadie con esa búsqueda.' : 'Todavía no hay clientes ni prestamistas.'" data-tabla-clientes>
        <el-table-column label="ÍTEM" width="52" align="center"><template #default="{ $index }">{{ (pagina - 1) * POR_PAGINA + $index + 1 }}</template></el-table-column>
        <el-table-column label="TIPO" width="142"><template #default="{ row }"><el-tag size="small" :type="COLORES[row.tipo]">{{ NOMBRES[row.tipo] }}</el-tag></template></el-table-column>
        <el-table-column label="RUC O DNI" width="106" prop="documento" />
        <el-table-column label="RAZÓN SOCIAL" min-width="150" prop="razon_social" />
        <el-table-column label="DIRECCIÓN" min-width="115"><template #default="{ row }">{{ row.direccion || '—' }}</template></el-table-column>
        <el-table-column label="CONTACTO" min-width="105"><template #default="{ row }">{{ row.contacto || '—' }}</template></el-table-column>
        <el-table-column label="TELÉFONO" width="100"><template #default="{ row }">{{ row.telefono || '—' }}</template></el-table-column>
        <el-table-column label="CORREO" min-width="120"><template #default="{ row }"><span class="break-all">{{ row.correo || '—' }}</span></template></el-table-column>
        <el-table-column label="ESTADO" width="84" align="center"><template #default="{ row }"><el-tag size="small" :type="row.activo ? 'success' : 'info'">{{ row.activo ? 'Activo' : 'Inactivo' }}</el-tag></template></el-table-column>
        <el-table-column v-if="realiza" label="" width="82" align="center"><template #default="{ row }"><el-link type="primary" class="!text-xs" :data-modificar="row.documento" @click="abrir(row)">Modificar</el-link></template></el-table-column>
      </el-table>
      <div v-if="encontrados.length > POR_PAGINA" class="flex justify-end px-4 py-3"><el-pagination v-model:current-page="pagina" :page-size="POR_PAGINA" :total="encontrados.length" layout="total, prev, pager, next" /></div>
    </section>

    <el-dialog v-model="visible" :title="id ? 'Modificar' : 'Nuevo cliente o prestamista'" width="min(560px, 94vw)" :close-on-click-modal="false">
      <el-form label-position="top" @submit.prevent>
        <el-form-item label="Tipo" :error="err('tipo')"><el-radio-group v-model="f.tipo" data-tipo><el-radio-button v-for="t in tipos" :key="t" :value="t">{{ NOMBRES[t] }}</el-radio-button></el-radio-group></el-form-item>
        <div class="grid gap-x-4 sm:grid-cols-2">
          <el-form-item label="RUC o DNI" :error="err('documento')"><el-input v-model="f.documento" maxlength="15" placeholder="RUC de 11 dígitos o DNI de 8" data-documento /></el-form-item>
          <el-form-item label="Teléfono (opcional)" :error="err('telefono')"><el-input v-model="f.telefono" maxlength="20" data-telefono /></el-form-item>
          <el-form-item label="Razón social o nombre" :error="err('razon_social')" class="sm:col-span-2"><el-input v-model="f.razon_social" maxlength="200" data-razon /></el-form-item>
          <el-form-item label="Dirección (opcional)" :error="err('direccion')" class="sm:col-span-2"><el-input v-model="f.direccion" maxlength="200" /></el-form-item>
          <el-form-item label="Contacto (opcional)" :error="err('contacto')"><el-input v-model="f.contacto" maxlength="150" /></el-form-item>
          <el-form-item label="Correo (opcional)" :error="err('correo')"><el-input v-model="f.correo" maxlength="150" data-correo /></el-form-item>
          <el-form-item v-if="id" label="Estado"><el-switch v-model="f.activo" active-text="Activo" inactive-text="Inactivo" data-activo /></el-form-item>
        </div>
      </el-form>
      <template #footer>
        <el-button @click="visible = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-guardar-cliente @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
</style>
