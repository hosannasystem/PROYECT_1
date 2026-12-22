<script setup>
import { Plus, Delete } from '@element-plus/icons-vue'

/**
 * Tabla editable de una lista de la ficha (estudios, experiencia,
 * familiares…): agregar y quitar filas.
 * columnas: [{ campo, titulo, tipo: 'texto'|'anio'|'fecha'|'opcion', opciones?: [{ valor, texto }], ancho?, max? }]
 * errores: los del servidor; se buscan como «lista.fila.campo».
 */
const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  nombre: { type: String, required: true },
  titulo: { type: String, required: true },
  columnas: { type: Array, required: true },
  max: { type: Number, default: 10 },
  disabled: { type: Boolean, default: false },
  errores: { type: Object, default: () => ({}) },
  ayuda: { type: String, default: '' },
})
const emit = defineEmits(['update:modelValue'])

function agregar() {
  const fila = Object.fromEntries(props.columnas.map((c) => [c.campo, null]))
  emit('update:modelValue', [...props.modelValue, fila])
}
function quitar(i) {
  emit('update:modelValue', props.modelValue.filter((_, j) => j !== i))
}
const err = (i, campo) => props.errores[`${props.nombre}.${i}.${campo}`]?.[0]
const errFila = (i) => props.columnas.map((c) => err(i, c.campo)).filter(Boolean)
</script>

<template>
  <div class="mb-5" :data-lista="nombre">
    <div class="flex items-center gap-2 mb-1">
      <h4 class="font-semibold text-sm">{{ titulo }}</h4>
      <span class="text-xs text-gray-400">({{ modelValue.length }} de {{ max }})</span>
      <span v-if="ayuda" class="text-xs text-gray-400">· {{ ayuda }}</span>
    </div>
    <el-table :data="modelValue" border size="small" empty-text="Sin filas.">
      <el-table-column label="N.°" width="48" align="center">
        <template #default="{ $index }">{{ $index + 1 }}</template>
      </el-table-column>
      <el-table-column v-for="c in columnas" :key="c.campo" :label="c.titulo" :width="c.ancho" :min-width="c.ancho ? undefined : 130">
        <template #default="{ row, $index }">
          <el-select v-if="c.tipo === 'opcion'" v-model="row[c.campo]" clearable placeholder="—" size="small" :disabled="disabled" :data-campo="c.campo">
            <el-option v-for="o in c.opciones" :key="o.valor" :value="o.valor" :label="o.texto" />
          </el-select>
          <el-date-picker v-else-if="c.tipo === 'fecha'" v-model="row[c.campo]" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="—" size="small" class="!w-full" :disabled="disabled" :data-campo="c.campo" />
          <el-input v-else v-model="row[c.campo]" size="small" :maxlength="c.tipo === 'anio' ? 4 : c.max" :placeholder="c.tipo === 'anio' ? 'Año' : ''" :disabled="disabled" :data-campo="c.campo" />
          <div v-if="err($index, c.campo)" class="text-[11px] leading-tight text-red-500 mt-0.5">{{ err($index, c.campo).replace(/^.*?: /, '') }}</div>
        </template>
      </el-table-column>
      <el-table-column v-if="!disabled" label="" width="50" align="center">
        <template #default="{ $index }">
          <el-button size="small" type="danger" plain :icon="Delete" title="Quitar fila" @click="quitar($index)" />
        </template>
      </el-table-column>
    </el-table>
    <div v-if="errores[nombre]" class="text-xs text-red-500 mt-1">{{ errores[nombre][0] }}</div>
    <el-button v-if="!disabled && modelValue.length < max" class="mt-2" size="small" :icon="Plus" :data-agregar="nombre" @click="agregar">Agregar fila</el-button>
  </div>
</template>
