<script setup>
import { ref, computed, onMounted } from 'vue'
import { Search } from '@element-plus/icons-vue'
import { partidasPresupuesto } from '@/api/actividadesControl'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Agregar desde presupuesto»: se marcan partidas (o un título, con todas las
 * suyas). Emite elegir([{ grupo, codigo, nombre }]): el grupo es el título que
 * las contiene y el código, su ítem.
 */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  codigos: { type: Array, default: () => [] }, // los que ya están en la lista
})
const emit = defineEmits(['elegir', 'cerrar'])
const cargando = ref(true)
const aviso = ref('')
const partidas = ref([])
const marcadas = ref(new Set())
const buscar = ref('')

onMounted(async () => {
  try {
    const titulos = [] // el título abierto en cada nivel
    partidas.value = (await partidasPresupuesto(props.proyectoId)).partidas.map((p) => {
      titulos.length = Math.max(0, p.nivel - 1)
      const grupo = titulos.filter(Boolean).at(-1)?.descripcion || 'PARTIDAS DEL PRESUPUESTO'
      if (p.es_titulo) titulos[p.nivel - 1] = p
      return { ...p, grupo, esta: !p.es_titulo && props.codigos.includes(p.item.toUpperCase()) }
    })
    if (!partidas.value.length) aviso.value = 'Este proyecto todavía no tiene presupuesto. Lo registran el residente de obra o el administrador corporativo en «Presupuesto base».'
  } catch (e) {
    aviso.value = errorDe(e, 'No se pudo cargar el presupuesto.')
  } finally {
    cargando.value = false
  }
})
const libres = (t) => (t.es_titulo ? partidas.value.filter((p) => !p.es_titulo && !p.esta && p.item.startsWith(`${t.item}.`)) : t.esta ? [] : [t])
const marcada = (p) => { const l = libres(p); return l.length > 0 && l.every((x) => marcadas.value.has(x.item)) }
function alternar(p) {
  const si = !marcada(p)
  const s = new Set(marcadas.value)
  libres(p).forEach((x) => (si ? s.add(x.item) : s.delete(x.item)))
  marcadas.value = s
}
// Al buscar se muestran las partidas que coinciden y los títulos que las contienen.
const visibles = computed(() => {
  const t = buscar.value.trim().toUpperCase()
  if (!t) return partidas.value
  const ok = partidas.value.filter((p) => `${p.item} ${p.descripcion}`.toUpperCase().includes(t))
  return partidas.value.filter((p) => ok.includes(p) || (p.es_titulo && ok.some((x) => x.item.startsWith(`${p.item}.`))))
})
const corto = (s, n) => s.toUpperCase().slice(0, n).trim()
const elegir = () => emit('elegir', partidas.value.filter((p) => marcadas.value.has(p.item)).map((p) => ({ grupo: corto(p.grupo, 150), codigo: p.item.toUpperCase(), nombre: corto(p.descripcion, 200) })))
</script>

<template>
  <el-dialog model-value title="Agregar desde presupuesto" width="min(760px, 96vw)" append-to-body @close="$emit('cerrar')">
    <div v-loading="cargando" class="min-h-32" data-presupuesto>
      <p v-if="aviso" class="text-sm text-amber-600" data-aviso>{{ aviso }}</p>
      <template v-else-if="partidas.length">
        <p class="text-sm text-gray-500 mb-2">Marca las partidas que se van a ejecutar. Si marcas un título, se marcan todas las suyas. El código será el ítem; después lo puedes cambiar.</p>
        <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Busca por ítem o nombre" class="mb-2" data-campo="buscar-partida" />
        <div class="max-h-[50vh] overflow-y-auto rounded-lg border border-gray-200 dark:border-gray-700 text-sm">
          <label v-for="p in visibles" :key="p.item" class="flex items-start gap-2 px-3 py-1.5 border-b last:border-b-0 border-gray-100 dark:border-gray-800" :class="[p.es_titulo ? 'font-semibold bg-gray-50 dark:bg-gray-800/60' : '', p.esta ? 'opacity-50' : 'cursor-pointer']" :data-partida="p.item">
            <input type="checkbox" class="mt-1" :checked="marcada(p)" :disabled="!libres(p).length" @change="alternar(p)" />
            <span class="w-24 shrink-0 break-all">{{ p.item }}</span>
            <span class="flex-1">{{ p.descripcion }}<span v-if="p.esta" class="text-xs text-gray-500"> (ya está)</span></span>
          </label>
          <p v-if="!visibles.length" class="p-3 text-gray-500">No se encontró.</p>
        </div>
      </template>
    </div>
    <template #footer>
      <el-button @click="$emit('cerrar')">Cancelar</el-button>
      <el-button type="success" :disabled="!marcadas.size" data-boton="agregar-partidas" @click="elegir">Agregar ({{ marcadas.size }})</el-button>
    </template>
  </el-dialog>
</template>
