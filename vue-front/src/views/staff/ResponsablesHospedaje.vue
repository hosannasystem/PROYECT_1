<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Search, WarningFilled } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { listarResponsables, guardarResponsable, guardarFlujoHospedaje } from '@/api/pedidosHospedaje'
import { nombreProyecto } from '@/utils/presupuesto'
import { coincideTexto } from '@/utils/texto'
import { errorDe } from '@/utils/trasladoAlmacen'

/** «Responsables de hospedaje»: el gerente designa, por obra, a quien pide las habitaciones del personal y elige quién elabora y aprueba la valorización. Se guarda al elegir. */
const PRINCIPAL = 'principal' // valor del select para «la del proyecto principal»
const opcionesValorizacion = ref([])
const proyectos = ref([])
const cargando = ref(true)
const guardando = ref(null) // id del proyecto que se guarda
const buscar = ref('')

const visibles = computed(() => proyectos.value.filter((p) => coincideTexto(nombreProyecto(p), buscar.value)))
const faltan = computed(() => proyectos.value.filter((p) => !p.puede && p.estado === 'en_ejecucion').map((p) => p.codigo))
const fechaHora = (iso) => new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
// Si el designado ya no está en la lista (renunció o perdió su acceso), igual se ve su nombre.
const opciones = (p) => (p.empleado_id && !p.empleados.some((e) => e.id === p.empleado_id) ? [{ id: p.empleado_id, texto: p.responsable, no: true }, ...p.empleados] : p.empleados)

onMounted(async () => {
  try {
    const r = await listarResponsables()
    proyectos.value = r.proyectos
    opcionesValorizacion.value = r.opciones_valorizacion
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
})
async function cambiar(p, id) {
  guardando.value = p.id
  try {
    proyectos.value = (await guardarResponsable(p.id, id ?? null)).proyectos
    ElMessage.success(id ? `${p.codigo}: responsable guardado.` : `${p.codigo}: quedó sin responsable.`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = null
  }
}
async function cambiarFlujo(p, valor) {
  guardando.value = `valorizacion-${p.id}`
  try {
    proyectos.value = (await guardarFlujoHospedaje(p.id, valor === PRINCIPAL ? null : valor)).proyectos
    ElMessage.success(valor === PRINCIPAL ? `${p.codigo}: usa la opción de ${p.padre_codigo}.` : `${p.codigo}: opción ${valor} guardada.`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = null
  }
}
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Responsables de hospedaje</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Elige, en cada obra, <b>quién pide</b> las habitaciones para el personal. Puede ser la misma persona de alimentación u otra. Elige también <b>quién elabora y aprueba la valorización</b>.</p>
    </div>

    <div v-loading="cargando">
      <el-alert v-if="faltan.length" class="mb-3" type="warning" show-icon :closable="false" :title="`Nadie puede pedir hospedaje en: ${faltan.join(', ')}. Elige a una persona.`" data-alerta />
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar obra" class="!w-full sm:!w-80 mb-3" data-buscar />
      <el-table :data="visibles" border size="small" :empty-text="cargando ? ' ' : 'No hay obras.'" data-tabla>
        <el-table-column label="Obra" min-width="200">
          <template #default="{ row }">
            <div :class="row.es_adicional ? 'pl-4' : ''">
              <b>{{ row.codigo }}</b> — {{ row.nombre }}
              <el-tag v-if="row.es_adicional" size="small" type="info" class="ml-1">adicional de {{ row.padre_codigo }}</el-tag>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Quién pide el hospedaje" min-width="280">
          <template #default="{ row }">
            <el-select :model-value="row.empleado_id ?? undefined" filterable clearable :loading="guardando === row.id" :disabled="guardando !== null" :placeholder="row.empleados.length ? 'Elige a la persona' : 'No hay empleados con acceso en esta obra'" class="w-full" :data-responsable="row.codigo" @change="(v) => cambiar(row, v)">
              <el-option v-for="e in opciones(row)" :key="e.id" :value="e.id" :label="e.texto" :disabled="e.no" />
            </el-select>
            <div v-if="row.empleado_id && !row.puede" class="mt-1 text-xs text-amber-600 dark:text-amber-400"><el-icon class="align-middle"><WarningFilled /></el-icon> Ya no tiene acceso. Elige a otra persona.</div>
            <div v-if="row.actualizado_nombre" class="mt-1 text-[11px] text-gray-400">Cambiado por {{ row.actualizado_nombre }} · {{ fechaHora(row.actualizado_en) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Valorización: elabora → aprueba" min-width="270">
          <template #default="{ row }">
            <el-select :model-value="row.valorizacion ?? (row.es_adicional ? PRINCIPAL : undefined)" :loading="guardando === `valorizacion-${row.id}`" :disabled="guardando !== null" placeholder="Elige A o B" class="w-full" :data-valorizacion="row.codigo" @change="(v) => cambiarFlujo(row, v)">
              <el-option v-if="row.es_adicional" :value="PRINCIPAL" :label="`La misma de ${row.padre_codigo}`" />
              <el-option v-for="o in opcionesValorizacion" :key="o.valor" :value="o.valor" :label="`${o.valor}: ${o.texto}`" />
            </el-select>
            <div class="mt-1 text-xs" :data-personas-valorizacion="row.codigo">
              <template v-if="row.valorizacion_personas"><div v-for="(x, k) in row.valorizacion_personas" :key="k" :class="x.personas.length ? 'text-gray-500' : 'text-amber-600 dark:text-amber-400'">{{ k === 'elabora' ? 'Elabora' : 'Aprueba' }}: {{ x.personas.length ? x.personas.join(', ') : `${x.papel}, nadie con acceso al sistema` }}</div></template>
              <span v-else class="text-gray-500">Sin elegir: todavía no se puede valorizar</span>
            </div>
          </template>
        </el-table-column>
      </el-table>
    </div>
  </StaffLayout>
</template>
