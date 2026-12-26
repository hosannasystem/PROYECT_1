<script setup>
import { ref } from 'vue'
import { Plus, Delete } from '@element-plus/icons-vue'
import CampoParte from '@/components/equipos/CampoParte.vue'

/** «Reporte en trabajo»: qué le pasó al equipo. Emite guardar({ asignacion_id, items }). */
const props = defineProps({
  equipos: { type: Array, required: true },
  reporte: { type: Object, default: null }, // el que se corrige; null = uno nuevo
  errores: { type: Object, default: () => ({}) },
  guardando: { type: Boolean, default: false },
})
const emit = defineEmits(['guardar', 'cancelar'])
const vacio = () => ({ descripcion: '', unidad: 'UNIDAD', cantidad: '1' })
const asignacion = ref(props.equipos.length === 1 ? props.equipos[0].asignacion_id : null)
const items = ref(props.reporte ? props.reporte.items.map((x) => ({ ...x, cantidad: String(x.cantidad) })) : [vacio()])
const err = (c) => props.errores[c]?.[0] || ''
</script>

<template>
  <form class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 space-y-3" data-form="reporte" @submit.prevent="emit('guardar', { asignacion_id: asignacion, items })">
    <h2 class="font-semibold text-[#0070c0] dark:text-sky-400">{{ reporte ? `Corregir reporte de ${reporte.codigo}` : 'Reporte en trabajo' }}</h2>
    <el-select v-if="!reporte" v-model="asignacion" placeholder="Elige el equipo" class="w-full" data-campo="equipo">
      <el-option v-for="e in equipos" :key="e.asignacion_id" :value="e.asignacion_id" :label="`${e.codigo} — ${e.nombre}`" />
    </el-select>
    <div v-if="err('items')" class="text-xs text-red-500" data-error>{{ err('items') }}</div>
    <div v-for="(x, i) in items" :key="i" class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2" :data-item="i + 1">
      <div class="flex items-center justify-between">
        <span class="text-sm font-semibold">Ítem {{ i + 1 }}</span>
        <el-button v-if="items.length > 1" size="small" type="danger" plain :icon="Delete" title="Quitar" @click="items.splice(i, 1)" />
      </div>
      <CampoParte v-model="x.descripcion" etiqueta="DESCRIPCIÓN" ejemplo="CAÍDA DE FARO DELANTERO" campo="descripcion" :error="err(`items.${i}.descripcion`)" />
      <div class="grid grid-cols-2 gap-3">
        <CampoParte v-model="x.unidad" etiqueta="U.M." :largo="20" campo="unidad" :error="err(`items.${i}.unidad`)" />
        <CampoParte v-model="x.cantidad" etiqueta="CANTIDAD" numerico :largo="8" campo="cantidad" :error="err(`items.${i}.cantidad`)" />
      </div>
    </div>
    <el-button type="success" plain :icon="Plus" data-boton="agregar-item" :disabled="items.length >= 60" @click="items.push(vacio())">Agregar ítem</el-button>
    <div class="flex flex-col sm:flex-row gap-2 [&_.el-button]:!ml-0">
      <el-button native-type="submit" type="primary" color="#002060" size="large" :loading="guardando" :disabled="!reporte && !asignacion" data-boton="reportar">{{ reporte ? 'Guardar cambios' : 'Reportar' }}</el-button>
      <el-button size="large" :disabled="guardando" data-boton="cancelar" @click="emit('cancelar')">Cancelar</el-button>
    </div>
  </form>
</template>
