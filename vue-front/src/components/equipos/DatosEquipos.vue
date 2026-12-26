<script setup>
import { computed, watch } from 'vue'
import { Delete } from '@element-plus/icons-vue'
import { guardarDatosEquipos } from '@/api/equipos'
import { useListaEditable } from '@/composables/useListaEditable'
import BotonesLista from '@/components/equipos/BotonesLista.vue'

/** «1. Crear datos de equipos»: descripción, modelo, condición y su código (AL / PRO). */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  datos: { type: Array, default: () => [] },
  condiciones: { type: Array, default: () => [] },
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado', 'editando'])

const { filas, editando, guardando, restaurar, insertar, sacar, guardar, error } = useListaEditable({
  origen: () => props.datos,
  nueva: () => ({ descripcion: '', modelo: '', condicion: null, activo: true, equipos: 0 }),
  nombre: (f) => f.descripcion,
  enviar: (f, quitar) => guardarDatosEquipos(props.proyectoId, f.map(({ id, descripcion, modelo, condicion, activo }) => ({ id, descripcion, modelo, condicion, activo })), quitar),
  alGuardar: (r) => emit('guardado', r),
})
watch(editando, (v) => emit('editando', v))
const porValor = computed(() => Object.fromEntries(props.condiciones.map((c) => [c.valor, c])))
</script>

<template>
  <div class="max-w-5xl" data-lista="datos">
    <el-table :data="filas" row-key="clave" border size="small" empty-text="Todavía no hay equipos creados." header-cell-class-name="cab-verde">
      <el-table-column label="ITEM" type="index" width="60" align="center" />
      <el-table-column label="DESCRIPCIÓN" min-width="200">
        <template #default="{ row, $index }">
          <el-input v-if="editando" v-model="row.descripcion" maxlength="120" placeholder="Ejemplo: EXCAVADORA" data-campo="descripcion" />
          <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.descripcion }}</span>
          <div v-if="error($index, 'descripcion')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'descripcion') }}</div>
        </template>
      </el-table-column>
      <el-table-column label="MODELO" min-width="130">
        <template #default="{ row, $index }">
          <el-input v-if="editando" v-model="row.modelo" maxlength="60" placeholder="Ejemplo: 336" data-campo="modelo" />
          <span v-else>{{ row.modelo }}</span>
          <div v-if="error($index, 'modelo')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'modelo') }}</div>
        </template>
      </el-table-column>
      <el-table-column label="CONDICIÓN" min-width="150">
        <template #default="{ row, $index }">
          <el-select v-if="editando" v-model="row.condicion" placeholder="Elige" data-campo="condicion">
            <el-option v-for="c in condiciones" :key="c.valor" :value="c.valor" :label="c.texto" />
          </el-select>
          <span v-else>{{ porValor[row.condicion]?.texto }}</span>
          <div v-if="error($index, 'condicion')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'condicion') }}</div>
        </template>
      </el-table-column>
      <el-table-column label="CÓDIGO" width="90" align="center">
        <template #default="{ row }"><b>{{ porValor[row.condicion]?.codigo }}</b></template>
      </el-table-column>
      <el-table-column label="ACTIVO" width="80" align="center">
        <template #default="{ row }">
          <el-switch v-if="editando" v-model="row.activo" data-campo="activo" />
          <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column v-if="editando" width="70" align="center">
        <template #default="{ row, $index }">
          <el-button size="small" type="danger" plain :icon="Delete" :disabled="row.equipos > 0" :title="row.equipos ? 'Ya se usa en el máster: puedes desactivarlo' : 'Quitar'" data-boton="quitar" @click="sacar($index)" />
        </template>
      </el-table-column>
    </el-table>
    <p class="text-xs text-gray-400 mt-1">El código sale solo según la condición. Un equipo que ya está en el máster no se quita: se desactiva.</p>
    <BotonesLista v-if="puedeEditar" :editando="editando" :guardando="guardando" :hay-filas="filas.length > 0" @insertar="insertar" @modificar="editando = true" @guardar="guardar" @cancelar="restaurar" />
  </div>
</template>

<style scoped>
:deep(.cab-verde.el-table__cell) { background: #00b050 !important; color: #fff; }
</style>
