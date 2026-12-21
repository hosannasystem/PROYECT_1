<script setup>
import { ElMessage } from 'element-plus'
import { Printer } from '@element-plus/icons-vue'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta } from '@/utils/requerimiento'
import { cantidadTexto } from '@/utils/vale'

/**
 * Entregas del almacén de un vale de salida (salida 1, salida 2…), con lo
 * que salió en cada una y el botón para imprimir su vale en A5.
 * `pedirPdf(numero)` devuelve la promesa del PDF (Blob).
 */
const props = defineProps({
  numeroVale: { type: String, required: true },
  despachos: { type: Array, default: () => [] },
  items: { type: Array, default: () => [] },
  pedirPdf: { type: Function, required: true },
})

const material = (id) => {
  const i = props.items.find((x) => x.id === id)
  return i ? `${i.descripcion}${i.unidad ? ' (' + i.unidad + ')' : ''}` : ''
}

async function imprimir(numero) {
  try {
    await abrirPdf(() => props.pedirPdf(numero), `vale-salida-${props.numeroVale}-salida-${numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo abrir el PDF.')
  }
}
</script>

<template>
  <section v-if="despachos.length" class="bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 p-4" data-entregas>
    <h3 class="font-semibold text-sm mb-2">Entregas del almacén</h3>
    <div v-for="d in despachos" :key="d.numero" class="border-t border-gray-100 dark:border-gray-800 py-2 first:border-0 flex flex-wrap gap-3 items-start" :data-salida="d.numero">
      <div class="min-w-[120px]">
        <strong>Salida {{ d.numero }}</strong>
        <div class="text-xs text-gray-500">{{ fechaCorta(d.fecha) }}</div>
      </div>
      <div class="flex-1 text-sm">
        <div v-for="i in d.items" :key="i.vale_salida_item_id">
          Ítem {{ i.item }} · {{ material(i.vale_salida_item_id) }}: <strong>{{ cantidadTexto(i.cantidad) }}</strong>
          <span v-if="i.estado_material_texto" class="text-xs text-gray-500"> ({{ i.estado_material_texto }} · {{ i.condicion_texto }})</span>
          <div v-if="i.responsables?.length" class="text-xs text-gray-600 pl-3" :data-reciben="`${d.numero}-${i.item}`">
            Recibe: <span v-for="(r, k) in i.responsables" :key="k">{{ k ? ', ' : '' }}{{ r.codigo }} {{ r.nombre }} ({{ cantidadTexto(r.cantidad) }})</span>
          </div>
        </div>
        <div class="text-xs text-gray-500 mt-0.5">
          Entregó: {{ d.empleado_nombre }}<template v-if="d.recibe_nombre"> · Recibió: {{ d.recibe_nombre }}</template>
          <template v-if="d.observaciones"> · {{ d.observaciones }}</template>
        </div>
      </div>
      <el-button size="small" :icon="Printer" :data-pdf="d.numero" @click="imprimir(d.numero)">Vale A5</el-button>
    </div>
  </section>
</template>
