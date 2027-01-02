<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowRight, ArrowDown } from '@element-plus/icons-vue'
import { opcionesQuienPide, verQuienPide, guardarQuienPide } from '@/api/quienPide'
import { nombreProyecto } from '@/utils/presupuesto'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * Quién puede hacer requerimientos a cada grupo del presupuesto. Lo elige el
 * gerente (se guarda al elegir); el administrador corporativo solo lo ve. Lo que
 * se pone a un grupo vale para todo lo de abajo; abriéndolo, una partida puede
 * ser distinta.
 */
const props = defineProps({ quien: { type: String, required: true } })
const puede = computed(() => props.quien === 'staff')
const proyectos = ref([])
const proyectoId = ref(null)
const datos = ref(null)
const clase = ref('partida')
const cargando = ref(true)
const guardando = ref(null) // id de la fila que se guarda
const abiertos = ref(new Set()) // ítems de los grupos abiertos
const eligiendo = ref(null) // { fila, areas }: «Solo estas áreas»

const todas = computed(() => datos.value?.[clase.value === 'partida' ? 'partidas' : 'gastos'] || [])
const debajo = (f) => todas.value.filter((x) => x.item.startsWith(`${f.item}.`))
const conHijos = computed(() => new Set(todas.value.flatMap((f) => { const p = f.item.split('.'); return p.slice(1).map((_, i) => p.slice(0, i + 1).join('.')) })))
/** Un grupo cerrado esconde lo suyo. */
const visibles = computed(() => todas.value.filter((f) => {
  const p = f.item.split('.')
  return p.slice(1).every((_, i) => { const de = p.slice(0, i + 1).join('.'); return abiertos.value.has(de) || !todas.value.some((x) => x.item === de) })
}))
const sangria = (f) => (f.item.split('.').length - 1) * 18
const firma = (f) => `${f.pide}|${[...f.areas].sort().join()}`
const distintas = (f) => debajo(f).filter((x) => x.propia && firma(x) !== firma(f)).length
const areas = computed(() => datos.value?.areas[clase.value] || [])
const texto = (f) => (f.pide === 'areas' ? `Solo: ${f.areas.map((id) => areas.value.find((a) => a.id === id)?.nombre || '—').join(', ')}` : datos.value.opciones.find((o) => o.valor === f.pide)?.texto)
const COLOR = { siempre: 'info', areas: 'primary', A: 'warning', B: 'warning', C: 'warning', nadie: 'danger' }
const fecha = (iso) => new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
const resumen = computed(() => ({ siempre: areas.value.map((a) => a.nombre).join(', ') }))

function alternar(f) {
  const s = new Set(abiertos.value)
  if (!s.delete(f.item)) s.add(f.item)
  abiertos.value = s
}
async function cargar() {
  cargando.value = true
  datos.value = null
  abiertos.value = new Set()
  try {
    datos.value = await verQuienPide(props.quien, proyectoId.value)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
}
onMounted(async () => {
  try {
    proyectos.value = (await opcionesQuienPide(props.quien)).proyectos
    proyectoId.value = proyectos.value[0]?.id ?? null
    if (proyectoId.value) return cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  }
  cargando.value = false
})
function elegir(f, pide) {
  if (pide === 'areas') eligiendo.value = { fila: f, areas: [...f.areas] }
  else guardar(f, pide, [])
}
async function guardar(f, pide, lista) {
  const n = distintas(f)
  if (n) {
    try {
      await ElMessageBox.confirm(`Dentro de «${f.item} ${f.descripcion}» hay ${n === 1 ? '1 que es distinta' : `${n} que son distintas`}. También ${n === 1 ? 'cambiará' : 'cambiarán'}.`, 'Cambiar todo el grupo', { confirmButtonText: 'Cambiar', cancelButtonText: 'Volver', type: 'warning' })
    } catch {
      return
    }
  }
  guardando.value = f.id
  try {
    datos.value = await guardarQuienPide(proyectoId.value, { clase: clase.value, id: f.id, pide, areas: lista })
    eligiendo.value = null
    ElMessage.success(`${f.item}: guardado.`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = null
  }
}
</script>

<template>
  <div>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Quién puede pedir</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        <template v-if="puede">Elige, en cada grupo del presupuesto, quién puede hacer requerimientos. Vale para todo lo que está dentro del grupo; ábrelo si una partida debe ser distinta. Se guarda al elegir.</template>
        <template v-else>Quién puede hacer requerimientos a cada grupo del presupuesto. Lo elige el gerente.</template>
        Lo ya pedido no cambia.
      </p>
    </div>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-select v-model="proyectoId" filterable placeholder="Elige la obra" class="!w-full sm:!w-96" data-obra @change="cargar"><el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="nombreProyecto(p)" /></el-select>
      <el-radio-group v-model="clase" data-clase>
        <el-radio-button value="partida">Costo directo</el-radio-button>
        <el-radio-button value="gasto">Gastos generales</el-radio-button>
      </el-radio-group>
    </div>
    <p v-if="datos && todas.length" class="mb-2 text-xs text-gray-500">«Áreas de siempre»: {{ resumen.siempre }}.</p>
    <div v-loading="cargando" class="min-h-32">
      <el-empty v-if="!cargando && !proyectos.length" description="Todavía no hay obras con presupuesto" />
      <el-empty v-else-if="datos && !todas.length" :description="clase === 'partida' ? 'Esta obra no tiene partidas' : 'Esta obra no tiene gastos generales'" />
      <el-table v-else-if="datos" :data="visibles" row-key="id" border size="small" data-quien-pide>
        <el-table-column label="GRUPO O PARTIDA" min-width="320">
          <template #default="{ row }">
            <div class="flex items-start gap-1" :style="{ paddingLeft: `${sangria(row)}px` }">
              <el-button v-if="conHijos.has(row.item)" link size="small" :icon="abiertos.has(row.item) ? ArrowDown : ArrowRight" :aria-label="abiertos.has(row.item) ? 'Cerrar' : 'Abrir'" :data-abrir="row.item" @click="alternar(row)" />
              <span v-else class="inline-block w-4 shrink-0" />
              <span :class="{ 'font-semibold': row.es_titulo }">{{ row.item }} {{ row.descripcion }}</span>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="QUIÉN PUEDE PEDIR" min-width="300">
          <template #default="{ row }">
            <span v-if="row.no_se_pide" class="text-xs text-gray-500">No se pide: no se valoriza o no se compra</span>
            <template v-else>
              <el-select v-if="puede" :model-value="row.pide" size="small" class="w-full" :loading="guardando === row.id" :disabled="guardando !== null" :data-pide="row.item" @change="(v) => elegir(row, v)"><el-option v-for="o in datos.opciones" :key="o.valor" :value="o.valor" :label="o.texto" /></el-select>
              <el-tag v-else size="small" :type="COLOR[row.pide]" :data-pide="row.item">{{ texto(row) }}</el-tag>
              <div v-if="puede && row.pide === 'areas'" class="mt-0.5 flex flex-wrap items-center gap-1 text-xs">{{ texto(row) }}<el-button link type="primary" size="small" @click="elegir(row, 'areas')">Cambiar</el-button></div>
              <div v-if="distintas(row)" class="mt-0.5 text-[11px] leading-tight text-amber-600" data-distintas>{{ distintas(row) === 1 ? '1 de adentro es distinta' : `${distintas(row)} de adentro son distintas` }}</div>
            </template>
          </template>
        </el-table-column>
        <el-table-column label="LO CAMBIÓ" width="190">
          <template #default="{ row }"><div v-if="row.propia" class="text-[11px] leading-tight text-gray-500">{{ row.nombre }}<br />{{ fecha(row.en) }}</div></template>
        </el-table-column>
      </el-table>
    </div>
    <el-dialog :model-value="!!eligiendo" title="Solo estas áreas" width="min(460px, 94vw)" @close="eligiendo = null">
      <template v-if="eligiendo">
        <p class="mb-3 text-sm">{{ eligiendo.fila.item }} {{ eligiendo.fila.descripcion }}</p>
        <el-checkbox-group v-model="eligiendo.areas" class="flex flex-col" data-areas><el-checkbox v-for="a in areas" :key="a.id" :value="a.id">{{ a.nombre }}</el-checkbox></el-checkbox-group>
      </template>
      <template #footer>
        <el-button @click="eligiendo = null">Volver</el-button>
        <el-button type="primary" :disabled="!eligiendo?.areas.length" :loading="guardando !== null" data-guardar-areas @click="guardar(eligiendo.fila, 'areas', eligiendo.areas)">Guardar</el-button>
      </template>
    </el-dialog>
  </div>
</template>
