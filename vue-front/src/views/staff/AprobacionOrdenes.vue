<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { WarningFilled } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { verAprobacionOrdenes, guardarAprobacionOrdenes } from '@/api/ordenes'

/**
 * Quién aprueba las órdenes de compra y servicio: solo el gerente, solo el
 * administrador, o los dos (primero el administrador y luego el gerente).
 * Administrador = de obra del proyecto (órdenes de proyecto) o corporativo
 * (órdenes corporativas).
 */
const modo = ref('gerente') // lo guardado
const elegido = ref('gerente') // lo marcado en pantalla
const modos = ref([])
const corporativos = ref([])
const proyectos = ref([])
const porAprobar = ref(0)
const cargando = ref(true)
const guardando = ref(false)

const AYUDA = {
  gerente: 'Tú apruebas o rechazas cada orden.',
  administrador: 'El administrador aprueba o rechaza cada orden. Tú solo las ves.',
  ambos: 'Primero decide el administrador. Si la aprueba, pasa a ti y tú das la aprobación final. Si la rechaza, vuelve al logístico y no llega a ti.',
}

function poner(r) {
  modo.value = r.modo
  elegido.value = r.modo
  modos.value = r.modos
  corporativos.value = r.administradores_corporativos
  proyectos.value = r.proyectos
  porAprobar.value = r.por_aprobar
}

async function cargar() {
  cargando.value = true
  try {
    poner(await verAprobacionOrdenes())
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}

async function guardar() {
  guardando.value = true
  try {
    poner(await guardarAprobacionOrdenes(elegido.value))
    ElMessage.success('Guardado.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

const cambiado = computed(() => elegido.value !== modo.value)
const necesitaAdmin = computed(() => elegido.value === 'administrador' || elegido.value === 'ambos')
const proyectosSinAdmin = computed(() => proyectos.value.filter((p) => !p.administradores.length).length)

onMounted(cargar)
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Aprobación de órdenes</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Quién aprueba las órdenes de compra y de servicio que elabora el logístico. El cambio vale para las órdenes que
        se manden a aprobar desde ahora.
      </p>
    </div>

    <div v-loading="cargando" class="max-w-3xl space-y-4">
      <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
        <el-radio-group v-model="elegido" class="!flex !flex-col !items-stretch gap-3">
          <el-radio
            v-for="m in modos"
            :key="m.valor"
            :value="m.valor"
            border
            class="!h-auto !mr-0 !py-3 !items-start"
            :data-modo="m.valor"
          >
            <div class="whitespace-normal leading-snug">
              <div class="font-medium">
                {{ m.texto }}
                <el-tag v-if="m.valor === modo" size="small" type="success" class="ml-2">Actual</el-tag>
              </div>
              <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ AYUDA[m.valor] }}</div>
            </div>
          </el-radio>
        </el-radio-group>

        <div class="mt-4 flex items-center gap-3">
          <el-button type="primary" :disabled="!cambiado" :loading="guardando" data-guardar @click="guardar">Guardar</el-button>
          <span v-if="cambiado" class="text-sm text-gray-500">Hay un cambio sin guardar.</span>
        </div>
      </div>

      <div v-if="necesitaAdmin" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4" data-admins>
        <h3 class="font-semibold text-gray-700 dark:text-gray-200 mb-1">¿Quién es «el administrador»?</h3>
        <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
          Depende de la orden. Cuentan los empleados activos y con acceso al sistema de un área con el módulo
          Administración.
        </p>

        <h4 class="text-sm font-medium mb-1">Órdenes corporativas: administrador corporativo</h4>
        <el-alert
          v-if="!corporativos.length"
          type="warning"
          :closable="false"
          show-icon
          title="Hoy no hay ningún administrador corporativo con acceso al sistema."
          class="mb-3"
        />
        <ul v-else class="text-sm space-y-1 mb-3" data-admins-corporativos>
          <li v-for="a in corporativos" :key="a.id">
            <span class="font-medium">{{ a.nombre_completo }}</span>
            <span class="text-gray-500"> — {{ a.area }}</span>
          </li>
        </ul>

        <h4 class="text-sm font-medium mb-1">Órdenes de proyecto: administrador de obra de ese proyecto</h4>
        <p v-if="!proyectos.length" class="text-sm text-gray-500">Aún no hay proyectos.</p>
        <table v-else class="w-full text-sm" data-admins-obra>
          <tbody>
            <tr v-for="p in proyectos" :key="p.id" class="border-t border-gray-100 dark:border-gray-700" :data-proyecto="p.codigo">
              <td class="py-1.5 pr-4 align-top w-2/5">
                <div class="font-medium">{{ p.codigo }}</div>
                <div class="text-xs text-gray-500 line-clamp-2" :title="p.nombre">{{ p.nombre }}</div>
              </td>
              <td class="py-1.5">
                <template v-if="p.administradores.length">
                  <div v-for="a in p.administradores" :key="a.id">{{ a.nombre_completo }}</div>
                </template>
                <span v-else class="text-amber-600">Sin administrador de obra con acceso</span>
              </td>
            </tr>
          </tbody>
        </table>
        <p v-if="proyectosSinAdmin" class="mt-2 text-xs text-amber-600">
          Las órdenes de un proyecto sin administrador de obra quedarán esperando hasta que des acceso a uno.
        </p>
      </div>

      <p v-if="porAprobar && cambiado" class="text-sm text-amber-600 flex items-center gap-1">
        <el-icon><WarningFilled /></el-icon>
        Hay {{ porAprobar }} orden(es) por aprobar: siguen con la opción con que se mandaron.
      </p>
    </div>
  </StaffLayout>
</template>
