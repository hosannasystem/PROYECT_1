<script setup>
import { ref, onMounted } from 'vue'
import { Suitcase } from '@element-plus/icons-vue'
import { misHerramientas } from '@/api/misHerramientas'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Mis herramientas»: lo que cada uno tiene a su cargo (vales retornables de
 * todas sus obras), cuándo debe devolverlo y lo que ya devolvió, con el
 * estado en que lo recibió el almacén. Solo ver. Pensado para el celular.
 * quien: 'trabajador' | 'empleado' (staff).
 */
const props = defineProps({ quien: { type: String, default: 'trabajador' } })
const d = ref(null)
const error = ref('')
const cargando = ref(true)

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    d.value = await misHerramientas(props.quien)
  } catch (e) {
    error.value = errorDe(e, 'No se pudieron cargar tus herramientas.')
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const num = (n) => Number(n || 0).toLocaleString('es-PE', { maximumFractionDigits: 3 })
const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`
</script>

<template>
  <div v-loading="cargando" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 sm:p-7 min-h-40" data-mis-herramientas>
    <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
      <el-icon :size="20"><Suitcase /></el-icon>
      <h1 class="text-lg font-semibold">Mis herramientas</h1>
    </div>
    <p class="text-sm text-gray-500 mb-4">Lo que el almacén te entregó y tienes que devolver. Solo para ver: para devolver algo, avisa a tu área.</p>

    <div v-if="error" class="flex flex-wrap items-center gap-3">
      <el-alert type="error" :closable="false" show-icon :title="error" class="!w-auto" />
      <el-button @click="cargar">Volver a intentar</el-button>
    </div>

    <template v-else-if="d">
      <div v-if="d.a_cargo.length" class="flex flex-wrap gap-2 mb-5" data-resumen>
        <el-tag type="info" effect="plain">{{ num(d.resumen.por_devolver) }} por devolver</el-tag>
        <el-tag v-if="d.resumen.en_tramite" type="warning" effect="plain">{{ num(d.resumen.en_tramite) }} en trámite</el-tag>
        <el-tag :type="d.resumen.vencidas ? 'danger' : 'success'" :effect="d.resumen.vencidas ? 'dark' : 'plain'" data-vencidas>{{ d.resumen.vencidas ? plural(d.resumen.vencidas, 'vencida', 'vencidas') : 'Ninguna vencida' }}</el-tag>
      </div>

      <h2 class="font-semibold mb-2">Tengo a mi cargo</h2>
      <p v-if="!d.a_cargo.length" class="text-sm text-gray-500" data-sin-cargo>No tienes nada por devolver.</p>
      <ul v-else class="grid sm:grid-cols-2 gap-3" data-a-cargo>
        <li v-for="h in d.a_cargo" :key="h.vale_salida_responsable_id" class="rounded-xl border p-4" :class="h.dias_atraso ? 'border-red-300 dark:border-red-800' : 'border-gray-200 dark:border-gray-700'" :data-herramienta="h.descripcion">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="font-medium break-words">{{ h.descripcion }}</div>
              <div v-if="h.codigo_inventario" class="text-xs text-gray-500">Código {{ h.codigo_inventario }}</div>
            </div>
            <div class="font-semibold whitespace-nowrap">{{ num(h.tiene) }} {{ h.unidad }}</div>
          </div>
          <div class="text-sm mt-2" :class="h.dias_atraso ? 'text-red-600 font-medium' : ''">
            Devolver el {{ fechaCorta(h.fecha_devolucion) }}<template v-if="h.dias_atraso"> · {{ plural(h.dias_atraso, 'día', 'días') }} de atraso</template>
          </div>
          <div v-if="h.en_tramite" class="text-xs text-amber-700 dark:text-amber-500 mt-1">{{ num(h.en_tramite) }} en trámite: el almacén todavía no lo recibe.</div>
          <div class="text-xs text-gray-500 mt-2">Recibido el {{ fechaCorta(h.fecha_entrega) }} · Vale {{ h.vale_numero }} · Obra {{ h.proyecto }} · Almacén {{ h.almacen }}</div>
        </li>
      </ul>

      <template v-if="d.devuelto.length">
        <h2 class="font-semibold mt-6 mb-2">Ya devolví</h2>
        <ul class="divide-y divide-gray-200 dark:divide-gray-800" data-devuelto>
          <li v-for="h in d.devuelto" :key="h.id" class="py-2.5 flex items-start justify-between gap-3" :data-devolucion="h.descripcion">
            <div class="min-w-0">
              <div class="text-sm break-words">{{ num(h.cantidad) }} {{ h.unidad }} · {{ h.descripcion }}</div>
              <div class="text-xs text-gray-500">{{ fechaCorta(h.fecha) }} · Vale {{ h.vale_numero }} · Obra {{ h.proyecto }}<template v-if="h.codigo_inventario"> · Código {{ h.codigo_inventario }}</template></div>
            </div>
            <el-tag v-if="h.condicion" size="small" :type="h.condicion === 'operativo' ? 'success' : 'danger'">{{ h.condicion_texto }}</el-tag>
          </li>
        </ul>
        <p class="text-xs text-gray-500 mt-3">El estado es el que anotó el almacén al recibirlo.</p>
      </template>
    </template>
  </div>
</template>
