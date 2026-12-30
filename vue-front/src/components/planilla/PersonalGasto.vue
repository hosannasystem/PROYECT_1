<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { guardarPersonalMensual } from '@/api/planillas'
import { numeroS10, sumarMontos } from '@/utils/presupuesto'

/** A qué gasto general del presupuesto va cada persona de la planilla mensual. Se elige una vez; el sistema propone según el cargo y una persona confirma. */
const props = defineProps({ datos: { type: Object, required: true } }) // de verPlanillasMensuales
const emit = defineEmits(['guardado'])
const SIN_LINEA = 0
const elegidos = ref({}) // dni → id de la línea, SIN_LINEA o null (por elegir)
const guardando = ref(false)

const guardado = (p) => (p.gasto.elegido ? p.gasto.gasto_id ?? SIN_LINEA : null)
watch(() => props.datos, (d) => (elegidos.value = Object.fromEntries(d.personas.map((p) => [p.dni, guardado(p) ?? p.gasto.sugerido]))), { immediate: true })

const grupos = computed(() => {
  const g = new Map()
  for (const l of props.datos.lineas) g.set(l.grupo || 'Gastos generales', [...(g.get(l.grupo || 'Gastos generales') || []), l])
  return [...g]
})
const linea = (id) => props.datos.lineas.find((l) => l.id === id)
const textoDe = (p) => (!p.gasto.elegido ? 'Por elegir' : p.gasto.gasto_id ? `${linea(p.gasto.gasto_id)?.item} ${linea(p.gasto.gasto_id)?.descripcion}` : 'Sin línea en el presupuesto')
const cambiadas = computed(() => props.datos.personas.filter((p) => (elegidos.value[p.dni] ?? null) !== guardado(p)))
const propuesta = (p) => !p.gasto.elegido && p.gasto.sugerido !== null && elegidos.value[p.dni] === p.gasto.sugerido

async function guardar() {
  guardando.value = true
  try {
    emit('guardado', await guardarPersonalMensual(props.datos.proyecto.id, cambiadas.value.map((p) => {
      const v = elegidos.value[p.dni] ?? null
      return { dni: p.dni, elegido: v !== null, gasto_id: v || null }
    })))
    ElMessage.success('Guardado.')
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div data-personal-gasto-general>
    <el-alert v-if="!datos.lineas.length" class="!mb-3" type="warning" show-icon :closable="false" title="Esta obra todavía no tiene gastos generales en su presupuesto: todo su personal sale sin línea." />
    <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
      Se elige una sola vez y vale para todos los meses de esa persona. Quien no tenga una línea en el presupuesto, o siga por elegir, sale aparte en Control del gasto y también suma.
    </p>
    <el-table :data="datos.personas" row-key="dni" border size="small" max-height="60vh" data-elegir-gasto>
      <el-table-column label="Apellidos y nombres" prop="nombre" min-width="220" />
      <el-table-column label="Cargo" min-width="160"><template #default="{ row }">{{ row.cargo }}<span v-if="!row.cargo" class="text-amber-600 dark:text-amber-400">Sin cargo</span></template></el-table-column>
      <el-table-column label="Acumulado obra" width="125" align="right"><template #default="{ row }">{{ numeroS10(sumarMontos(row.pagos.map((x) => x.monto))) }}</template></el-table-column>
      <el-table-column label="Va a" min-width="360">
        <template #default="{ row }">
          <span v-if="!datos.puede_subir">{{ textoDe(row) }}</span>
          <div v-else class="flex items-center gap-2">
            <el-select v-model="elegidos[row.dni]" filterable clearable :value-on-clear="null" size="small" placeholder="Elige" class="w-full" :data-va-a="row.dni">
              <el-option :value="SIN_LINEA" label="Sin línea en el presupuesto" />
              <el-option-group v-for="[g, ls] in grupos" :key="g" :label="g"><el-option v-for="l in ls" :key="l.id" :value="l.id" :label="`${l.item} ${l.descripcion}`" /></el-option-group>
            </el-select>
            <el-tag v-if="propuesta(row)" size="small" type="warning" data-propuesto>Propuesto</el-tag>
          </div>
        </template>
      </el-table-column>
    </el-table>
    <div v-if="datos.puede_subir" class="mt-3 flex items-center gap-3">
      <el-button type="primary" :disabled="!cambiadas.length" :loading="guardando" data-boton="guardar-gastos" @click="guardar">Guardar{{ cambiadas.length ? ` (${cambiadas.length})` : '' }}</el-button>
      <span v-if="cambiadas.length" class="text-sm text-amber-600 dark:text-amber-400">Lo propuesto no vale hasta que lo guardes.</span>
    </div>
  </div>
</template>
