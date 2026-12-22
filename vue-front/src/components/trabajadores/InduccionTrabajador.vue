<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Check } from '@element-plus/icons-vue'
import { induccionTrabajador, guardarInduccionTrabajador } from '@/api/trabajadores'

/**
 * «Inducción» de un trabajador (dentro de su ficha): la fecha en que
 * recibió la inducción de cada área del formato «Registro de inducción de
 * ingreso» (una fecha por área; áreas y temas fijos). Las pone Recursos
 * Humanos y salen impresas en el PDF; las firmas van a mano. Es aparte de
 * la conformidad. Administradores y gerente solo ven.
 */
const props = defineProps({
  quien: { type: String, default: 'empleado' },
  trabajadorId: { type: Number, required: true },
})
const emit = defineEmits(['cambio'])

const cargando = ref(true)
const guardando = ref(false)
const d = ref(null)
const fechas = ref({}) // área => 'aaaa-mm-dd' | null (lo que se está editando)
const errores = ref({})
const puedeEditar = computed(() => !!d.value?.puede_editar)
const cambios = computed(() => !!d.value && d.value.induccion.some((a) => (fechas.value[a.area] || null) !== a.fecha))

const hoy = new Date().toLocaleDateString('en-CA', { timeZone: 'America/Lima' }) // aaaa-mm-dd
const noFutura = (dia) => dia.toLocaleDateString('en-CA') > hoy
const fechaCorta = (f) => (f ? f.split('-').reverse().join('/') : '')
const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')

function aplicar(r) {
  d.value = r
  fechas.value = Object.fromEntries(r.induccion.map((a) => [a.area, a.fecha]))
  errores.value = {}
  emit('cambio', r.avance.hechas)
}

async function cargar() {
  cargando.value = true
  try {
    aplicar(await induccionTrabajador(props.quien, props.trabajadorId))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la inducción.')
  } finally {
    cargando.value = false
  }
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const envio = Object.fromEntries(d.value.induccion.map((a) => [a.area, fechas.value[a.area] || '']))
    const r = await guardarInduccionTrabajador(props.trabajadorId, envio)
    aplicar(r)
    ElMessage.success(r.message)
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    errores.value = Object.fromEntries(Object.entries(errs).map(([k, v]) => [k.replace('induccion.', ''), v[0]]))
    ElMessage({ type: 'error', message: Object.values(errs)[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.', duration: 7000, showClose: true })
  } finally {
    guardando.value = false
  }
}

onMounted(cargar)
</script>

<template>
  <div v-loading="cargando" class="min-h-[200px]" data-induccion>
    <template v-if="d">
      <div class="flex flex-wrap items-center gap-3 mb-1">
        <span class="text-sm font-semibold">Recorrido de áreas</span>
        <el-tag :type="d.avance.hechas === d.avance.total ? 'success' : 'warning'" data-avance-induccion>{{ d.avance.hechas }} de {{ d.avance.total }} áreas</el-tag>
      </div>
      <p class="text-xs text-gray-500 mb-3">
        Pon el día en que el trabajador recibió la inducción de cada área. Las fechas salen en el «Registro de inducción de ingreso»; las firmas se ponen a mano en el papel.
      </p>

      <el-table :data="d.induccion" border size="small" class="mb-4" data-tabla="induccion">
        <el-table-column label="Área" width="150">
          <template #default="{ row }"><span class="font-medium">{{ row.nombre }}</span></template>
        </el-table-column>
        <el-table-column label="Temas de inducción" min-width="240">
          <template #default="{ row }">
            <ol class="list-decimal pl-4 text-xs text-gray-600 dark:text-gray-300"><li v-for="t in row.temas" :key="t">{{ t }}</li></ol>
          </template>
        </el-table-column>
        <el-table-column label="Fecha" width="170" align="center">
          <template #default="{ row }">
            <template v-if="puedeEditar">
              <div :data-fecha-induccion="row.area"><el-date-picker v-model="fechas[row.area]" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Sin fecha"
                :disabled-date="noFutura" :disabled="guardando" class="!w-[140px]" /></div>
              <div v-if="errores[row.area]" class="text-xs text-red-500 mt-1 leading-tight">{{ errores[row.area] }}</div>
            </template>
            <span v-else-if="row.fecha" :data-fecha-induccion="row.area">{{ fechaCorta(row.fecha) }}</span>
            <span v-else class="text-xs text-gray-400" :data-fecha-induccion="row.area">Sin fecha</span>
          </template>
        </el-table-column>
        <el-table-column label="Registrado por" min-width="170">
          <template #default="{ row }"><span v-if="row.fecha" class="text-xs text-gray-500">{{ row.registrado_nombre }} · {{ fechaHora(row.registrado_en) }}</span></template>
        </el-table-column>
      </el-table>

      <div v-if="puedeEditar" class="flex justify-end">
        <el-button type="primary" :icon="Check" :loading="guardando" :disabled="!cambios" data-boton="guardar-induccion" @click="guardar">Guardar inducción</el-button>
      </div>
    </template>
  </div>
</template>
