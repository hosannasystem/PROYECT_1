<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Checked, CircleCheckFilled, Clock } from '@element-plus/icons-vue'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import { misRequisitosTrabajador } from '@/api/auth'

/**
 * «Mis requisitos»: los requisitos que pide Recursos Humanos (las copias se
 * entregan en físico) con cuáles ya entregó, su inducción por áreas y cómo va su revisión:
 * pendiente, observada (con lo que debe corregir) o conforme.
 */
const cargando = ref(true)
const d = ref(null)
const TIPO = { pendiente: 'warning', observado: 'danger', conforme: 'success' }
const fechaCorta = (f) => f.split('-').reverse().join('/')
const fecha = (iso) => (iso ? new Date(iso).toLocaleDateString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric' }) : '')

onMounted(async () => {
  try {
    d.value = (await misRequisitosTrabajador()).data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar tus requisitos.')
  } finally {
    cargando.value = false
  }
})
</script>

<template>
  <TrabajadorLayout>
    <div class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 sm:p-7" v-loading="cargando">
      <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
        <el-icon :size="20"><Checked /></el-icon>
        <h1 class="text-lg font-semibold">Mis requisitos</h1>
      </div>
      <p class="text-sm text-gray-500 mb-5">Entrega las copias de estos documentos <b>en físico</b> a Recursos Humanos. Ellos marcan lo que recibieron y revisan tu ficha.</p>

      <template v-if="d">
        <!-- Revisión -->
        <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 p-4 mb-5" data-mi-revision>
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm font-semibold">Revisión de Recursos Humanos:</span>
            <el-tag :type="TIPO[d.revision.estado]" size="large" data-estado-revision>{{ d.revision.estado_texto }}</el-tag>
          </div>
          <p v-if="d.revision.estado === 'pendiente'" class="text-sm text-gray-500 mt-2">Recursos Humanos aún no termina de revisar tu ficha y tus requisitos.</p>
          <el-alert v-else-if="d.revision.estado === 'observado'" type="error" :closable="false" show-icon class="!mt-3" data-mi-observacion
            title="Recursos Humanos te pide corregir esto (en «Mi ficha»):" :description="d.revision.observacion" />
          <p v-else class="text-sm text-green-700 dark:text-green-400 mt-2 flex items-center gap-1">
            <el-icon><CircleCheckFilled /></el-icon> ¡Todo conforme! Recursos Humanos revisó tu ficha el {{ fecha(d.revision.revisado_en) }}.
          </p>
        </div>

        <!-- Requisitos -->
        <el-empty v-if="!d.requisitos.length" description="Recursos Humanos aún no ha puesto requisitos." :image-size="70" />
        <ul v-else class="space-y-2" data-lista="mis-requisitos">
          <li v-for="r in d.requisitos" :key="r.id" class="flex items-center gap-3 rounded-xl ring-1 ring-gray-200/70 dark:ring-gray-800 p-3" :data-mi-requisito="r.nombre">
            <span class="shrink-0 w-7 h-7 rounded-full bg-brand-primary text-white text-sm font-semibold flex items-center justify-center">{{ r.numero }}</span>
            <span class="flex-1 text-sm">{{ r.nombre }}</span>
            <el-tag v-if="r.recibido" type="success" size="small"><el-icon class="mr-1"><CircleCheckFilled /></el-icon>Entregado {{ fecha(r.recibido_en) }}</el-tag>
            <el-tag v-else type="info" size="small"><el-icon class="mr-1"><Clock /></el-icon>Por entregar</el-tag>
          </li>
        </ul>

        <!-- Inducción: fechas por área que pone Recursos Humanos -->
        <template v-if="d.induccion?.length">
          <h2 class="text-base font-semibold text-brand-primary dark:text-white mt-7 mb-1">Mi inducción</h2>
          <p class="text-sm text-gray-500 mb-3">Recursos Humanos anota el día en que recibiste la inducción de cada área. Al final firmas el registro impreso.</p>
          <ul class="space-y-2" data-lista="mi-induccion">
            <li v-for="a in d.induccion" :key="a.area" class="flex items-center gap-3 rounded-xl ring-1 ring-gray-200/70 dark:ring-gray-800 p-3" :data-mi-induccion="a.area">
              <span class="flex-1 text-sm">{{ a.nombre }}<span class="block text-xs text-gray-400">{{ a.temas.length }} {{ a.temas.length === 1 ? 'tema' : 'temas' }}</span></span>
              <el-tag v-if="a.fecha" type="success" size="small"><el-icon class="mr-1"><CircleCheckFilled /></el-icon>Recibida {{ fechaCorta(a.fecha) }}</el-tag>
              <el-tag v-else type="info" size="small"><el-icon class="mr-1"><Clock /></el-icon>Pendiente</el-tag>
            </li>
          </ul>
        </template>
      </template>
    </div>
  </TrabajadorLayout>
</template>
