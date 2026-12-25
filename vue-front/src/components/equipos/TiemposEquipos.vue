<script setup>
import { watch } from 'vue'
import { Delete } from '@element-plus/icons-vue'
import { guardarTiemposEquipos } from '@/api/equipos'
import { useListaEditable } from '@/composables/useListaEditable'
import BotonesLista from '@/components/equipos/BotonesLista.vue'

/** «Tiempos no productivos»: por qué no trabajó el equipo (FM, CE… / RO, FO…). Los anota el operador en su parte diario. */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  tiempos: { type: Array, default: () => [] },
  grupos: { type: Array, default: () => [] },
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado', 'editando'])

const { filas, editando, guardando, restaurar, insertar, sacar, guardar, error } = useListaEditable({
  origen: () => props.tiempos,
  nueva: () => ({ grupo: null, codigo: '', nombre: '', activo: true }),
  nombre: (f) => `${f.codigo} ${f.nombre}`,
  enviar: (f, quitar) => guardarTiemposEquipos(props.proyectoId, f.map(({ id, grupo, codigo, nombre, activo }) => ({ id, grupo, codigo, nombre, activo })), quitar),
  alGuardar: (r) => emit('guardado', r),
})
watch(editando, (v) => emit('editando', v))
const grupoTexto = (v) => props.grupos.find((g) => g.valor === v)?.texto
</script>

<template>
  <div class="max-w-4xl" data-lista="tiempos">
    <el-table :data="filas" row-key="clave" border size="small" empty-text="Todavía no hay tiempos." header-cell-class-name="cab-verde">
      <el-table-column label="ITEM" type="index" width="60" align="center" />
      <el-table-column label="GRUPO" width="170">
        <template #default="{ row, $index }">
          <el-select v-if="editando" v-model="row.grupo" placeholder="Elige" data-campo="grupo">
            <el-option v-for="g in grupos" :key="g.valor" :value="g.valor" :label="g.texto" />
          </el-select>
          <span v-else>{{ grupoTexto(row.grupo) }}</span>
          <div v-if="error($index, 'grupo')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'grupo') }}</div>
        </template>
      </el-table-column>
      <el-table-column label="TIEMPO NO PRODUCTIVO" min-width="220">
        <template #default="{ row, $index }">
          <el-input v-if="editando" v-model="row.nombre" maxlength="120" placeholder="Ejemplo: FALLAS MECÁNICAS" data-campo="nombre" />
          <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
          <div v-if="error($index, 'nombre')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'nombre') }}</div>
        </template>
      </el-table-column>
      <el-table-column label="CÓDIGO" width="115">
        <template #default="{ row, $index }">
          <el-input v-if="editando" v-model="row.codigo" maxlength="5" placeholder="Ej.: FM" data-campo="codigo" />
          <b v-else>{{ row.codigo }}</b>
          <div v-if="error($index, 'codigo')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'codigo') }}</div>
        </template>
      </el-table-column>
      <el-table-column label="ACTIVO" width="80" align="center">
        <template #default="{ row }">
          <el-switch v-if="editando" v-model="row.activo" data-campo="activo" />
          <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column v-if="editando" width="65" align="center">
        <template #default="{ row, $index }">
          <el-button size="small" type="danger" plain :icon="Delete" :disabled="row.en_uso" :title="row.en_uso ? 'Ya se usó en partes diarios: puedes desactivarlo' : 'Quitar'" data-boton="quitar" @click="sacar($index)" />
        </template>
      </el-table-column>
    </el-table>
    <p class="text-xs text-gray-400 mt-1">El operador los anota en su parte diario y el código pasa a ser el estado del equipo. Por defecto el estado es <b>T</b> (trabajando).</p>
    <BotonesLista v-if="puedeEditar" :editando="editando" :guardando="guardando" :hay-filas="filas.length > 0" @insertar="insertar" @modificar="editando = true" @guardar="guardar" @cancelar="restaurar" />
  </div>
</template>

<style scoped>
:deep(.cab-verde.el-table__cell) { background: #00b050 !important; color: #fff; }
</style>
