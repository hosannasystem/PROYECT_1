<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Search, WarningFilled } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { verFlujoValorizacionProveedor, guardarFlujoValorizacionProveedor } from '@/api/valorizacionProveedor'
import { nombreProyecto } from '@/utils/presupuesto'
import { coincideTexto } from '@/utils/texto'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Valorización a proveedores»: el gerente elige, por proyecto o adicional,
 * quién la elabora y quién la aprueba (A a E). Se guarda al elegir. Un
 * adicional puede usar la opción de su proyecto principal.
 */
const PRINCIPAL = 'principal' // valor del select para «la del proyecto principal»
const opciones = ref([])
const proyectos = ref([])
const cargando = ref(true)
const guardando = ref(null) // id del proyecto que se guarda
const buscar = ref('')

const visibles = computed(() => proyectos.value.filter((p) => coincideTexto(nombreProyecto(p), buscar.value)))
const sinElegir = computed(() => proyectos.value.filter((p) => !p.opcion_efectiva).map((p) => p.codigo))

function poner(r) {
  opciones.value = r.opciones
  proyectos.value = r.proyectos
}
onMounted(async () => {
  try {
    poner(await verFlujoValorizacionProveedor())
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
})
async function cambiar(proyecto, valor) {
  guardando.value = proyecto.id
  try {
    poner(await guardarFlujoValorizacionProveedor(proyecto.id, valor === PRINCIPAL ? null : valor))
    ElMessage.success(valor === PRINCIPAL ? `${proyecto.codigo}: usa la opción de su proyecto principal.` : `${proyecto.codigo}: opción ${valor} guardada.`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = null
  }
}
const elegido = (p) => p.opcion ?? (p.es_adicional ? PRINCIPAL : undefined)
const etiqueta = (o) => `${o.valor}: ${[o.elabora, ...o.aprueban].join(' → ')}`
const papeles = (p) => (p.elabora ? [{ que: 'Elabora', ...p.elabora }, ...p.aprueban.map((a, i) => ({ que: p.aprueban.length > 1 ? `Aprueba ${i + 1}.º` : 'Aprueba', ...a }))] : [])
const fechaHora = (iso) => new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Valorización a proveedores</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Elige, para cada proyecto, quién <b>elabora</b> y quién <b>aprueba</b> la valorización de los equipos alquilados.</p>
    </div>

    <div v-loading="cargando">
      <div class="overflow-x-auto mb-4 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 max-w-3xl">
        <table class="w-full text-sm" data-opciones>
          <thead class="bg-[#002060] text-white text-left">
            <tr><th v-for="t in ['Opción', 'Elabora', 'Aprueba primero', 'Aprueba después']" :key="t" class="px-3 py-2">{{ t }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="o in opciones" :key="o.valor" class="border-t border-gray-100 dark:border-gray-800">
              <td class="px-3 py-2 font-semibold">{{ o.valor }}</td>
              <td class="px-3 py-2">{{ o.elabora }}</td>
              <td class="px-3 py-2">{{ o.aprueban[0] }}</td>
              <td class="px-3 py-2">{{ o.aprueban[1] || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <el-alert v-if="sinElegir.length" class="mb-3" type="warning" show-icon :closable="false" :title="`Falta elegir la opción en: ${sinElegir.join(', ')}.`" data-alerta="sin-elegir" />
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar proyecto" class="!w-full sm:!w-80 mb-3" data-buscar />

      <el-table :data="visibles" border size="small" empty-text="No hay proyectos." data-tabla>
        <el-table-column label="Proyecto" min-width="230">
          <template #default="{ row }">
            <div :class="row.es_adicional ? 'pl-4' : ''" :data-proyecto="row.codigo">
              <b>{{ row.codigo }}</b> — {{ row.nombre }}
              <el-tag v-if="row.es_adicional" size="small" type="info" class="ml-1">adicional de {{ row.padre_codigo }}</el-tag>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Opción" min-width="380">
          <template #default="{ row }">
            <el-select :model-value="elegido(row)" :loading="guardando === row.id" :disabled="guardando !== null" placeholder="Elige de la A a la E" class="w-full" :data-opcion="row.codigo" @change="(v) => cambiar(row, v)">
              <el-option v-if="row.es_adicional" :value="PRINCIPAL" :label="`La misma de ${row.padre_codigo}`" />
              <el-option v-for="o in opciones" :key="o.valor" :value="o.valor" :label="etiqueta(o)" />
            </el-select>
            <div v-if="row.actualizado_nombre" class="text-[11px] text-gray-400 mt-1">Cambiado por {{ row.actualizado_nombre }} · {{ fechaHora(row.actualizado_en) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Personas que lo harían hoy" min-width="330">
          <template #default="{ row }">
            <div :data-personas="row.codigo">
              <span v-if="!row.elabora" class="text-gray-400">Todavía sin opción.</span>
              <div v-for="p in papeles(row)" :key="p.que">
                {{ p.que }} — {{ p.texto }}:
                <b v-if="p.personas.length" class="font-medium">{{ p.personas.join(', ') }}</b>
                <span v-else class="text-amber-600 dark:text-amber-400"><el-icon class="align-middle"><WarningFilled /></el-icon> nadie con acceso</span>
              </div>
            </div>
          </template>
        </el-table-column>
      </el-table>
    </div>
  </StaffLayout>
</template>
