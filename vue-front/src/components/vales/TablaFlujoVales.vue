<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Search, WarningFilled } from '@element-plus/icons-vue'
import { listarFlujosVale, guardarFlujoVale } from '@/api/valesConfig'
import { nombreProyecto } from '@/utils/presupuesto'
import { coincideTexto } from '@/utils/texto'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Flujo de vales»: por cada proyecto o adicional y cada tipo de vale
 * (salida / entrada), si el vale necesita autorización antes de que el
 * almacenero lo atienda, y de qué área es quien autoriza.
 * quien = 'empleado' (administrador corporativo: cambia, se guarda al
 * elegir) | 'staff' (gerente: solo ve).
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })

const SIN = 0 // valor del select para «Sin autorización»
const datos = ref(null)
const cargando = ref(true)
const guardando = ref({}) // "proyecto-tipo" => true
const buscar = ref('')

const puedeEditar = computed(() => !!datos.value?.puede_editar)
const tipos = computed(() => datos.value?.tipos || [])
const areasProyecto = computed(() => (datos.value?.areas || []).filter((a) => a.tipo === 'proyecto'))
const areasCorporativas = computed(() => (datos.value?.areas || []).filter((a) => a.tipo !== 'proyecto'))
const proyectos = computed(() => (datos.value?.proyectos || []).filter((p) => coincideTexto(nombreProyecto(p), buscar.value)))
const sinAutorizador = computed(() =>
  (datos.value?.proyectos || []).flatMap((p) => tipos.value.filter((t) => p.flujos[t.valor].area_id && !p.flujos[t.valor].autorizadores.length).map((t) => `${p.codigo} (${t.texto.toLowerCase()})`))
)

onMounted(async () => {
  try {
    datos.value = await listarFlujosVale(props.quien)
  } catch {
    ElMessage.error('No se pudo cargar el flujo de los vales.')
  } finally {
    cargando.value = false
  }
})

async function cambiar(proyecto, tipo, valor) {
  const clave = `${proyecto.id}-${tipo}`
  const anterior = { ...proyecto.flujos[tipo] }
  guardando.value[clave] = true
  try {
    proyecto.flujos[tipo] = await guardarFlujoVale(proyecto.id, tipo, valor === SIN ? null : valor)
    const f = proyecto.flujos[tipo]
    ElMessage.success(f.area_id ? `${proyecto.codigo}: el ${tipoTexto(tipo).toLowerCase()} lo autoriza «${f.area}».` : `${proyecto.codigo}: el ${tipoTexto(tipo).toLowerCase()} va sin autorización.`)
  } catch (e) {
    proyecto.flujos[tipo] = anterior
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value[clave] = false
  }
}

const tipoTexto = (t) => tipos.value.find((x) => x.valor === t)?.texto || t
const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' }) : '')
</script>

<template>
  <div>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Flujo de vales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Elige, para cada proyecto, si los vales necesitan <b>autorización</b> antes de que el almacenero los atienda.
        <b>Sin autorización</b>: el área solicita y el almacenero despacha. <b>Con autorización</b>: primero lo autoriza alguien del área elegida (por ejemplo el Residente de obra).
        <template v-if="!puedeEditar && datos"> Solo para ver: lo configura el administrador corporativo.</template>
      </p>
    </div>

    <el-alert
      v-if="sinAutorizador.length"
      class="mb-3"
      type="warning"
      show-icon
      :closable="false"
      :title="`Nadie ocupa el área que autoriza en: ${sinAutorizador.join(', ')}. Esos vales quedarán esperando hasta que haya alguien en esa área (o cambia a «Sin autorización»).`"
      data-alerta="sin-autorizador"
    />

    <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar proyecto" class="w-full sm:w-80 mb-3" data-buscar />

    <el-table v-loading="cargando" :data="proyectos" border size="small" empty-text="No hay proyectos." data-tabla-flujos>
      <el-table-column label="Proyecto" min-width="260">
        <template #default="{ row }">
          <div :class="row.es_adicional ? 'pl-4' : ''" :data-proyecto="row.codigo">
            <b>{{ row.codigo }}</b> — {{ row.nombre }}
            <el-tag v-if="row.es_adicional" size="small" type="info" class="ml-1">adicional de {{ row.padre_codigo }}</el-tag>
          </div>
        </template>
      </el-table-column>
      <el-table-column v-for="t in tipos" :key="t.valor" :label="t.texto.toUpperCase()" min-width="300">
        <template #default="{ row }">
          <el-select
            v-if="puedeEditar"
            :model-value="row.flujos[t.valor].area_id ?? SIN"
            :loading="guardando[`${row.id}-${t.valor}`]"
            :disabled="guardando[`${row.id}-${t.valor}`]"
            class="w-full"
            :data-flujo="`${row.codigo}-${t.valor}`"
            @change="(v) => cambiar(row, t.valor, v)"
          >
            <el-option :value="SIN" label="Sin autorización (el almacenero despacha)" />
            <el-option-group label="Autoriza un área del proyecto">
              <el-option v-for="a in areasProyecto" :key="a.id" :value="a.id" :label="`Autoriza: ${a.nombre}`" />
            </el-option-group>
            <el-option-group label="Autoriza un área corporativa">
              <el-option v-for="a in areasCorporativas" :key="a.id" :value="a.id" :label="`Autoriza: ${a.nombre}`" />
            </el-option-group>
          </el-select>
          <span v-else :data-flujo-texto="`${row.codigo}-${t.valor}`">{{ row.flujos[t.valor].area ? `Autoriza: ${row.flujos[t.valor].area}` : 'Sin autorización' }}</span>
          <div class="text-xs mt-1" :data-autorizadores="`${row.codigo}-${t.valor}`">
            <template v-if="row.flujos[t.valor].area_id">
              <span v-if="row.flujos[t.valor].autorizadores.length" class="text-gray-500">Autorizaría: {{ row.flujos[t.valor].autorizadores.join(', ') }}</span>
              <span v-else class="text-amber-600 dark:text-amber-400"><el-icon class="align-middle"><WarningFilled /></el-icon> Nadie ocupa esa área en este proyecto.</span>
            </template>
            <span v-else class="text-gray-400">El área solicita y el almacenero despacha.</span>
          </div>
          <div v-if="row.flujos[t.valor].actualizado_nombre" class="text-[11px] text-gray-400">Cambiado por {{ row.flujos[t.valor].actualizado_nombre }} · {{ fechaHora(row.flujos[t.valor].actualizado_en) }}</div>
        </template>
      </el-table-column>
    </el-table>
  </div>
</template>
