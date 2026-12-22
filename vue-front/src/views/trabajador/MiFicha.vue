<script setup>
import { Document } from '@element-plus/icons-vue'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import FichaTrabajador from '@/components/trabajadores/FichaTrabajador.vue'

/**
 * «Mi ficha»: el trabajador llena su ficha (la misma que ve Recursos
 * Humanos) y, cuando está completa, descarga sus 5 formatos en PDF.
 */
</script>

<template>
  <TrabajadorLayout ancho>
    <div class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6">
      <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
        <el-icon :size="20"><Document /></el-icon>
        <h1 class="text-lg font-semibold">Mi ficha y mis formatos</h1>
      </div>
      <p class="text-sm text-gray-500 mb-4">
        Llena tus datos tal como figuran en tus documentos, sección por sección, y pulsa «Guardar ficha». Cuando esté completa podrás descargar tus
        formatos para imprimirlos, firmarlos y poner tu huella.
      </p>
      <FichaTrabajador quien="trabajador" />
    </div>
  </TrabajadorLayout>
</template>
