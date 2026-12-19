<script setup>
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { ref } from 'vue'
import TablaStock from '@/components/stock/TablaStock.vue'
import InventarioInicial from '@/components/stock/InventarioInicial.vue'
import CodificacionInventario from '@/components/stock/CodificacionInventario.vue'

/**
 * «Stock de materiales» solo para ver: el residente y el administrador de
 * obra ven los almacenes de su obra; el administrador corporativo, todos.
 * En la pestaña «Inventario inicial», lo que subió el almacenero desde Excel.
 * En la pestaña «Codificación», los códigos de inventario que puso el almacenero (solo ver).
 */
const pestana = ref('stock')
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Stock de materiales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Lo que hay en los almacenes, por material, área que lo pidió y ubicación. Solo para ver: la ubicación la cambia el almacenero.
        Con el reloj ves el historial de cambios de ubicación.
      </p>
    </div>
    <el-tabs v-model="pestana" data-pestanas>
      <el-tab-pane label="Stock de materiales" name="stock">
        <TablaStock actor="empleado" vista="consulta" sin-almacenes="Tu obra todavía no tiene almacén." />
      </el-tab-pane>
      <el-tab-pane label="Inventario inicial" name="inventario" lazy>
        <InventarioInicial actor="empleado" vista="consulta" sin-almacenes="Tu obra todavía no tiene almacén." />
      </el-tab-pane>
      <el-tab-pane label="Codificación" name="codificacion" lazy>
        <CodificacionInventario actor="empleado" vista="consulta" sin-almacenes="Tu obra todavía no tiene almacén." />
      </el-tab-pane>
    </el-tabs>
  </EmpleadoLayout>
</template>
