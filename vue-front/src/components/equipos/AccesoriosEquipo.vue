<script setup>
import { Delete } from '@element-plus/icons-vue'
import { ElMessageBox } from 'element-plus'
import { guardarAccesoriosEquipo } from '@/api/equipos'
import { useListaEditable } from '@/composables/useListaEditable'
import BotonesLista from '@/components/equipos/BotonesLista.vue'

/** Ventana con los accesorios de un equipo (radios, conos, linterna…). equipo null = cerrada. */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  equipo: { type: Object, default: null },
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['cerrar', 'guardado'])

const { filas, editando, guardando, restaurar, insertar, sacar, guardar, error } = useListaEditable({
  origen: () => props.equipo?.accesorios || [],
  nueva: () => ({ descripcion: '', cantidad: 1, condicion: '', comentario: '' }),
  nombre: (f) => f.descripcion,
  enviar: (f, quitar) => guardarAccesoriosEquipo(props.proyectoId, props.equipo.id, f.map(({ id, descripcion, cantidad, condicion, comentario }) => ({ id, descripcion, cantidad, condicion, comentario })), quitar),
  alGuardar: (r) => emit('guardado', r),
})

async function cerrar() {
  if (guardando.value) return
  if (editando.value) {
    try {
      await ElMessageBox.confirm('Hay cambios sin guardar en los accesorios. ¿Cerrar y perderlos?', 'Cerrar', { confirmButtonText: 'Cerrar sin guardar', cancelButtonText: 'Seguir editando', type: 'warning' })
    } catch {
      return
    }
    restaurar()
  }
  emit('cerrar')
}
</script>

<template>
  <el-dialog :model-value="!!equipo" :title="equipo ? `Accesorios de ${equipo.codigo} — ${equipo.descripcion}` : ''" width="min(860px, 96vw)" :before-close="cerrar" append-to-body>
    <div v-if="equipo" data-lista="accesorios">
      <el-table :data="filas" row-key="clave" border size="small" empty-text="Este equipo todavía no tiene accesorios." header-cell-class-name="cab-verde">
        <el-table-column label="ITEM" type="index" width="55" align="center" />
        <el-table-column label="ACCESORIO" min-width="190">
          <template #default="{ row, $index }">
            <el-input v-if="editando" v-model="row.descripcion" maxlength="120" placeholder="Ejemplo: RADIO" data-campo="descripcion" />
            <span v-else>{{ row.descripcion }}</span>
            <div v-if="error($index, 'descripcion')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'descripcion') }}</div>
          </template>
        </el-table-column>
        <el-table-column label="CANTIDAD" width="125" align="center">
          <template #default="{ row, $index }">
            <el-input-number v-if="editando" v-model="row.cantidad" :min="1" :max="9999" :precision="0" size="small" class="!w-full" data-campo="cantidad" />
            <span v-else>{{ row.cantidad }}</span>
            <div v-if="error($index, 'cantidad')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'cantidad') }}</div>
          </template>
        </el-table-column>
        <el-table-column label="CONDICIÓN" min-width="120">
          <template #default="{ row, $index }">
            <el-input v-if="editando" v-model="row.condicion" maxlength="40" placeholder="Ej.: NUEVO" data-campo="condicion" />
            <span v-else>{{ row.condicion }}</span>
            <div v-if="error($index, 'condicion')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'condicion') }}</div>
          </template>
        </el-table-column>
        <el-table-column label="COMENTARIO" min-width="170">
          <template #default="{ row, $index }">
            <el-input v-if="editando" v-model="row.comentario" maxlength="200" data-campo="comentario" />
            <span v-else>{{ row.comentario }}</span>
            <div v-if="error($index, 'comentario')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'comentario') }}</div>
          </template>
        </el-table-column>
        <el-table-column v-if="editando" width="65" align="center">
          <template #default="{ $index }">
            <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar" @click="sacar($index)" />
          </template>
        </el-table-column>
      </el-table>
      <BotonesLista v-if="puedeEditar" :editando="editando" :guardando="guardando" :hay-filas="filas.length > 0" @insertar="insertar" @modificar="editando = true" @guardar="guardar" @cancelar="restaurar" />
    </div>
  </el-dialog>
</template>

<style scoped>
:deep(.cab-verde.el-table__cell) { background: #00b050 !important; color: #fff; }
</style>
