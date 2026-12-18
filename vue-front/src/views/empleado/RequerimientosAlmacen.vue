<script setup>
import { ref } from 'vue'
import { Box } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaRequerimientos from '@/components/TablaRequerimientos.vue'

/**
 * «Requerimientos del proyecto» del almacenero (módulo Almacén, paso 1.2).
 * Ve los requerimientos de todas las áreas del proyecto de su almacén de
 * obra (el material que pidieron llegará a su almacén), los corporativos si
 * tiene el almacén de sede central, y cualquiera que el logístico le envió.
 * Solo ve, descarga el PDF y comenta.
 */
const almacenes = ref(null) // null = cargando
const TIPO = { proyecto: 'Obra', sede_central: 'Sede central', transito: 'Tránsito' }
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-2">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Requerimientos del proyecto</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Los requerimientos de las áreas cuyo material llegará a tu almacén, con su seguimiento. Ábrelos con el ojo para ver el detalle y descargar el PDF.
        Con <strong>Comentar</strong> le dejas una indicación a Logística (también la ven el gerente y el administrador).
      </p>
    </div>

    <div v-if="almacenes?.length" class="mb-3 flex flex-wrap items-center gap-2" data-mis-almacenes>
      <span class="text-sm text-gray-500 dark:text-gray-400">Tus almacenes:</span>
      <el-tag v-for="a in almacenes" :key="a.id" effect="plain" :data-almacen="a.codigo">
        <el-icon class="align-middle"><Box /></el-icon>
        {{ a.codigo }} — {{ a.nombre }}
        <span class="text-gray-400">({{ TIPO[a.tipo] }}<template v-if="a.proyecto">: {{ a.proyecto.codigo }}</template>)</span>
      </el-tag>
    </div>
    <el-alert v-else-if="almacenes" type="warning" :closable="false" show-icon class="!mb-3" data-sin-almacen
      title="No estás a cargo de ningún almacén"
      description="Aquí verás los requerimientos cuando el gerente te designe responsable de un almacén." />

    <TablaRequerimientos actor="almacen" @opciones="(op) => (almacenes = op.almacenes || [])" />
  </EmpleadoLayout>
</template>
