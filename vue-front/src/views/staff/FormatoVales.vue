<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Check } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { verFormatosVale, guardarFormatosVale } from '@/api/valesConfig'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Formato de vales» (gerente): la versión y la fecha de aprobación que
 * salen en el encabezado del vale impreso («version 1», «fecha de
 * aprobacion: 01/12/2026»), una para el vale de salida y otra para el de
 * entrada.
 */
const formatos = ref([])
const cargando = ref(true)
const guardando = ref(false)
const errores = ref({})

onMounted(async () => {
  try {
    formatos.value = (await verFormatosVale()).data
  } catch {
    ElMessage.error('No se pudo cargar el formato de los vales.')
  } finally {
    cargando.value = false
  }
})

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    formatos.value = (await guardarFormatosVale(formatos.value.map((f) => ({ tipo: f.tipo, version: f.version, fecha_aprobacion: f.fecha_aprobacion || null })))).data
    ElMessage.success('Formato de los vales guardado.')
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}

const err = (i, campo) => errores.value[`formatos.${i}.${campo}`]?.[0]
const fechaTexto = (f) => (f ? f.split('-').reverse().join('/') : '—')
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Formato de vales</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Versión y fecha de aprobación del formato que salen en el encabezado de cada vale impreso.
      </p>
    </div>

    <div v-loading="cargando" class="grid grid-cols-1 lg:grid-cols-2 gap-4 max-w-5xl">
      <div v-for="(f, i) in formatos" :key="f.tipo" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4" :data-formato="f.tipo">
        <h3 class="font-semibold mb-3">{{ f.texto }}</h3>
        <el-form label-position="top">
          <div class="grid grid-cols-2 gap-x-4">
            <el-form-item label="Versión" :error="err(i, 'version')">
              <el-input v-model="f.version" maxlength="10" placeholder="1" data-campo="version" />
            </el-form-item>
            <el-form-item label="Fecha de aprobación" :error="err(i, 'fecha_aprobacion')">
              <el-date-picker v-model="f.fecha_aprobacion" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Elige la fecha" class="!w-full" data-campo="fecha" />
            </el-form-item>
          </div>
        </el-form>
        <!-- Vista previa del encabezado, como la hoja -->
        <div class="text-xs text-gray-500 mb-1">Así se verá en el vale:</div>
        <div class="flex border border-gray-400 dark:border-gray-600 text-sm" data-vista-previa>
          <div class="w-14 shrink-0 flex items-center justify-center border-r border-gray-400 dark:border-gray-600 text-gray-400">LOGO</div>
          <div class="flex-1 flex items-center justify-center text-center font-bold text-base py-3 px-1">{{ f.texto.toUpperCase() }}</div>
          <div class="w-14 shrink-0 flex flex-col items-center justify-center border-x border-gray-400 dark:border-gray-600">
            <span class="text-xs">Nº</span><span class="font-bold text-lg text-brand-primary dark:text-white">01</span>
          </div>
          <div class="w-40 shrink-0 text-xs">
            <div class="px-2 py-1 border-b border-gray-400 dark:border-gray-600">version {{ (f.version || '').toUpperCase() }}</div>
            <div class="px-2 py-1">fecha de aprobacion: {{ fechaTexto(f.fecha_aprobacion) }}</div>
          </div>
        </div>
      </div>
    </div>

    <el-button class="mt-4" type="primary" :icon="Check" :loading="guardando" :disabled="cargando" data-boton="guardar-formatos" @click="guardar">Guardar</el-button>
  </StaffLayout>
</template>
