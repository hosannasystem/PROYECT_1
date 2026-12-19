<script setup>
import StaffLayout from '@/layouts/StaffLayout.vue'
import { ref } from 'vue'
import TablaStock from '@/components/stock/TablaStock.vue'
import InventarioInicial from '@/components/stock/InventarioInicial.vue'
import CodificacionInventario from '@/components/stock/CodificacionInventario.vue'

/**
 * «Stock de materiales» del gerente: todos los almacenes, solo para ver. En
 * la pestaña «Inventario inicial», lo que subieron los almaceneros desde Excel.
 */
const pestana = ref('stock')
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Stock de materiales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Lo que hay en todos los almacenes, por material, área que lo pidió y ubicación. Solo para ver: la ubicación la cambia el almacenero.
        Con el reloj ves el historial de cambios de ubicación.
      </p>
    </div>
    <el-tabs v-model="pestana" data-pestanas>
      <el-tab-pane label="Stock de materiales" name="stock">
        <TablaStock actor="staff" vista="consulta" sin-almacenes="Todavía no hay almacenes. Créalos en «Almacén de proyecto» o «Almacén sede central»." />
      </el-tab-pane>
      <el-tab-pane label="Inventario inicial" name="inventario" lazy>
        <InventarioInicial actor="staff" vista="consulta" sin-almacenes="Todavía no hay almacenes." />
      </el-tab-pane>
      <el-tab-pane label="Codificación" name="codificacion" lazy>
        <CodificacionInventario actor="staff" vista="consulta" sin-almacenes="La empresa todavía no tiene almacenes." />
      </el-tab-pane>
    </el-tabs>
  </StaffLayout>
</template>
