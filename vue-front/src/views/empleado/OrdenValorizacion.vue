<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { ArrowLeft, Check } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import VerOrden from '@/components/ordenes/VerOrden.vue'
import { opcionesOrdenes, prepararOrdenValorizacion, generarOrdenValorizacion } from '@/api/ordenes'
import { VALORIZACION_DE } from '@/utils/orden'

/** «Generar orden» con la valorización (de equipos, de alimentación o de hospedaje) que el proveedor aprobó: los montos ya vienen; el logístico elige la condición de pago. */
const route = useRoute()
const router = useRouter()
const de = { 'empleado-orden-alimentacion': 'alimentacion', 'empleado-orden-hospedaje': 'hospedaje' }[route.name] || 'valorizacion'
const [nombre, fijo] = VALORIZACION_DE[de] || VALORIZACION_DE.equipos
const base = ref(null)
const condiciones = ref([])
const condicion = ref(null)
const cargando = ref(true)
const guardando = ref(false)
const error = ref('')
const vista = computed(() => base.value && { ...base.value, condicion_pago: condiciones.value.find((c) => c.id === condicion.value)?.nombre, estado: null })

onMounted(async () => {
  try {
    const [o, d] = await Promise.all([opcionesOrdenes(), prepararOrdenValorizacion(route.params.valorizacion, de)])
    condiciones.value = o.condiciones_pago
    base.value = d.data
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
})
async function generar() {
  error.value = condicion.value ? '' : 'Elige la condición de pago.'
  if (error.value) return
  guardando.value = true
  try {
    const r = await generarOrdenValorizacion(route.params.valorizacion, condicion.value, de)
    ElMessage.success(r.message)
    router.replace({ name: 'empleado-orden', params: { id: r.data.id } })
  } catch (e) {
    error.value = e?.response?.data?.errors?.condicion_pago_id?.[0] || ''
    ElMessage.error(error.value || e?.response?.data?.message || 'No se pudo generar.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4 flex items-center gap-3">
      <el-button :icon="ArrowLeft" circle @click="router.push({ name: 'empleado-ordenes', query: { tab: 'por_generar' } })" />
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Generar orden</h2>
        <p v-if="base" class="text-sm text-gray-500 dark:text-gray-400">Valorización de {{ nombre }} n.º {{ base.valorizacion.numero }} · {{ base.proveedor.razon_social }} · Orden de servicio</p>
      </div>
    </div>
    <div v-loading="cargando" class="min-h-40">
      <template v-if="base">
        <section class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4 mb-4 flex flex-col gap-4" data-form-orden-valorizacion>
          <el-alert type="info" :closable="false" :title="`${fijo} son los de la valorización que aprobó el proveedor: no se cambian aquí.`" show-icon />
          <el-form-item label="Condición de pago" class="!mb-0 md:w-80" :error="error">
            <el-select v-model="condicion" class="w-full" placeholder="Elige" data-condicion @change="error = ''"><el-option v-for="c in condiciones" :key="c.id" :value="c.id" :label="c.nombre" /></el-select>
          </el-form-item>
          <div class="flex flex-wrap items-center gap-3">
            <el-button type="primary" :icon="Check" :loading="guardando" data-generar-orden @click="generar">Generar orden</el-button>
            <span class="text-xs text-gray-500">Al generar, el número y la fecha salen solos. Luego la envías a aprobación.</span>
          </div>
        </section>
        <section class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-5">
          <div class="text-xs uppercase tracking-wide text-gray-400 mb-2">Vista previa</div>
          <VerOrden :orden="vista" />
        </section>
      </template>
    </div>
  </EmpleadoLayout>
</template>
