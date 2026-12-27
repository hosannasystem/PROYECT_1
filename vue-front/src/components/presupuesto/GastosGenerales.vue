<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Upload, EditPen } from '@element-plus/icons-vue'
import { verGastos, guardarResumenPresupuesto } from '@/api/presupuestos'
import { numeroS10, simboloMoneda, errorPresupuesto } from '@/utils/presupuesto'
import TablaGastos from '@/components/presupuesto/TablaGastos.vue'
import ImportarGastos from '@/components/presupuesto/ImportarGastos.vue'

/** Gastos generales del presupuesto y su resumen: costo directo + gastos generales + utilidad + otros costos + IGV. */
const props = defineProps({
  quien: { type: String, default: 'empleado' },
  proyecto: { type: Object, required: true },
  puedeEditar: { type: Boolean, default: false },
})

const datos = ref(null)
const cargando = ref(false)
const importando = ref(false)
const simbolo = computed(() => simboloMoneda(datos.value?.moneda))
const r = computed(() => datos.value?.resumen)
const lineas = computed(() => [
  { id: 'costo_directo', texto: 'Costo directo', monto: r.value.costo_directo },
  { id: 'gastos_generales', texto: 'Gastos generales', detalle: r.value.gastos_generales && r.value.gastos_porcentaje ? `${numeroS10(r.value.gastos_porcentaje)} %` : '', monto: r.value.gastos_generales, falta: 'sin subir' },
  { id: 'utilidad', texto: 'Utilidad', detalle: r.value.utilidad_porcentaje ? `${numeroS10(r.value.utilidad_porcentaje, 4)} %` : '', monto: r.value.utilidad_porcentaje === null ? null : r.value.utilidad, falta: 'sin escribir' },
  { id: 'otros_costos', texto: 'Otros costos', monto: r.value.otros_costos },
  { id: 'subtotal', texto: 'Subtotal', monto: r.value.subtotal, fuerte: true },
  { id: 'igv', texto: 'IGV', detalle: '18 %', monto: r.value.igv },
  { id: 'total', texto: 'Total', monto: r.value.total, fuerte: true },
])

async function cargar() {
  cargando.value = true
  try {
    datos.value = await verGastos(props.quien, props.proyecto.id)
  } catch {
    ElMessage.error('No se pudieron cargar los gastos generales.')
  } finally {
    cargando.value = false
  }
}
watch(() => props.proyecto.id, cargar, { immediate: true })

const editando = ref(false)
const guardando = ref(false)
const form = ref({})
function abrirResumen() {
  form.value = { utilidad_porcentaje: r.value.utilidad_porcentaje === null ? '' : String(Number(r.value.utilidad_porcentaje)), otros_costos: String(Number(r.value.otros_costos)) }
  editando.value = true
}
async function guardarResumen() {
  guardando.value = true
  try {
    datos.value = await guardarResumenPresupuesto(props.proyecto.id, form.value)
    editando.value = false
    ElMessage.success('Resumen guardado.')
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo guardar.'), duration: 7000 })
  } finally {
    guardando.value = false
  }
}
const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' }) : '')
</script>

<template>
  <div v-loading="cargando" class="min-h-40" data-gastos-generales>
    <template v-if="datos">
      <div v-if="puedeEditar" class="mb-3">
        <el-button type="success" :icon="Upload" data-boton="importar-gastos" @click="importando = true">Subir gastos generales desde Excel</el-button>
      </div>
      <div class="grid gap-4 min-[1750px]:grid-cols-[minmax(0,1fr)_360px] items-start">
        <TablaGastos v-if="datos.gastos.length" :filas="datos.gastos" :simbolo="simbolo" class="order-2 min-[1750px]:order-1" />
        <el-empty v-else class="order-2 min-[1750px]:order-1" :description="puedeEditar ? 'Todavía no hay gastos generales. Súbelos desde Excel.' : 'Todavía no hay gastos generales.'" />

        <div class="order-1 min-[1750px]:order-2 w-full max-w-xl rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 text-sm" data-resumen>
          <div class="flex items-center justify-between mb-2">
            <h3 class="font-semibold">Resumen del presupuesto</h3>
            <el-button v-if="puedeEditar" size="small" :icon="EditPen" data-boton="editar-resumen" @click="abrirResumen">Editar</el-button>
          </div>
          <div v-for="l in lineas" :key="l.id" class="flex justify-between gap-3 py-1.5 border-t border-gray-100 dark:border-gray-700" :class="l.fuerte ? 'font-bold' : ''">
            <span>{{ l.texto }} <span v-if="l.detalle" class="text-xs text-gray-500 font-normal">({{ l.detalle }})</span></span>
            <span v-if="l.monto === null" class="text-gray-400" :data-resumen-monto="l.id">{{ l.falta }}</span>
            <span v-else class="whitespace-nowrap" :data-resumen-monto="l.id">{{ simbolo }} {{ numeroS10(l.monto) }}</span>
          </div>
          <p v-if="datos.actualizado_nombre" class="text-xs text-gray-400 mt-2">Actualizado por {{ datos.actualizado_nombre }} · {{ fechaHora(datos.actualizado_en) }}</p>
        </div>
      </div>
    </template>

    <el-dialog v-model="editando" title="Utilidad y otros costos" width="min(420px, 95vw)" :close-on-click-modal="false">
      <el-form label-position="top" @submit.prevent="guardarResumen">
        <el-form-item label="Utilidad (% del costo directo)">
          <el-input v-model="form.utilidad_porcentaje" inputmode="decimal" data-resumen-campo="utilidad"><template #append>%</template></el-input>
        </el-form-item>
        <el-form-item :label="`Otros costos ${simbolo}`">
          <el-input v-model="form.otros_costos" inputmode="decimal" data-resumen-campo="otros" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="editando = false">Cancelar</el-button>
        <el-button type="primary" :loading="guardando" data-boton="guardar-resumen" @click="guardarResumen">Guardar</el-button>
      </template>
    </el-dialog>
    <ImportarGastos v-if="puedeEditar" v-model="importando" :proyecto="proyecto" :resumen="r" :simbolo="simbolo" @guardado="(d) => (datos = d)" />
  </div>
</template>
