<script setup>
import { Plus, Edit, Check } from '@element-plus/icons-vue'

/** Insertar ítem / Modificar / Guardar / Cancelar de las listas de equipos. */
defineProps({
  editando: { type: Boolean, default: false },
  guardando: { type: Boolean, default: false },
  hayFilas: { type: Boolean, default: false },
  sinInsertar: { type: Boolean, default: false },
})
defineEmits(['insertar', 'modificar', 'guardar', 'cancelar'])
</script>

<template>
  <div class="flex flex-wrap gap-2 mt-4 [&_.el-button]:!ml-0">
    <el-button type="success" :icon="Plus" :disabled="guardando || sinInsertar" data-boton="insertar" @click="$emit('insertar')">Insertar ítem</el-button>
    <el-button v-if="!editando" type="warning" :icon="Edit" :disabled="!hayFilas" data-boton="modificar" @click="$emit('modificar')">Modificar</el-button>
    <template v-else>
      <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar" @click="$emit('guardar')">Guardar</el-button>
      <el-button :disabled="guardando" data-boton="cancelar" @click="$emit('cancelar')">Cancelar</el-button>
    </template>
  </div>
</template>
