<script setup>
import { useRouter } from 'vue-router'
import { Plus } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import TablaTraslados from '@/components/traslados/TablaTraslados.vue'

// «Movimiento entre almacenes» del logístico: lo que pidió, con el estado de
// cada material; anula lo que todavía no salió y hace nuevas solicitudes.
const router = useRouter()
</script>

<template>
  <EmpleadoLayout>
    <TablaTraslados quien="logistica">
      <template #acciones>
        <el-button type="primary" :icon="Plus" data-nueva-solicitud @click="router.push({ name: 'empleado-traslado-nuevo' })">Nueva solicitud</el-button>
      </template>
    </TablaTraslados>
  </EmpleadoLayout>
</template>
