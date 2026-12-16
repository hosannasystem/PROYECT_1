<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { WarningFilled } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { verAprobacionPrecios, guardarAprobacionPrecios } from '@/api/aprobaciones'

/**
 * Quién aprueba los precios que envían los proveedores:
 * solo el gerente, solo el administrador corporativo, o los dos
 * (primero el administrador corporativo y luego el gerente).
 */
const modo = ref('gerente') // lo guardado
const elegido = ref('gerente') // lo marcado en pantalla
const modos = ref([])
const administradores = ref([])
const porAprobar = ref(0)
const cargando = ref(true)
const guardando = ref(false)

const AYUDA = {
  gerente: 'Tú apruebas o no aceptas cada precio.',
  administrador: 'El administrador corporativo aprueba o no acepta cada precio. Tú solo los ves.',
  ambos: 'Primero decide el administrador corporativo. Si lo aprueba, pasa a ti y tú das la aprobación final. Si no lo acepta, queda no aceptado y no llega a ti.',
}

function poner(r) {
  modo.value = r.modo
  elegido.value = r.modo
  modos.value = r.modos
  administradores.value = r.administradores
  porAprobar.value = r.por_aprobar
}

async function cargar() {
  cargando.value = true
  try {
    poner(await verAprobacionPrecios())
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}

async function guardar() {
  guardando.value = true
  try {
    poner(await guardarAprobacionPrecios(elegido.value))
    ElMessage.success('Guardado.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

const cambiado = computed(() => elegido.value !== modo.value)
const necesitaAdmin = computed(() => elegido.value === 'administrador' || elegido.value === 'ambos')

onMounted(cargar)
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Aprobación de precios</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Quién aprueba los precios que envían los proveedores (los primeros precios y cada actualización). El cambio vale
        para los precios que se envíen desde ahora.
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
          <el-button type="primary" :disabled="!cambiado" :loading="guardando" @click="guardar">Guardar</el-button>
          <span v-if="cambiado" class="text-sm text-gray-500">Hay un cambio sin guardar.</span>
        </div>
      </div>

      <div v-if="necesitaAdmin" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
        <h3 class="font-semibold text-gray-700 dark:text-gray-200 mb-1">Administradores corporativos</h3>
        <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
          Empleados activos, con acceso al sistema, de un área corporativa con el módulo Administración. El administrador
          de obra no aprueba precios.
        </p>
        <el-alert
          v-if="!administradores.length"
          type="warning"
          :closable="false"
          show-icon
          title="Hoy no hay ningún administrador corporativo con acceso al sistema."
          description="Los precios quedarán esperando hasta que des acceso a un empleado del área «Administrador corporativo»."
        />
        <ul v-else class="text-sm space-y-1" data-admins>
          <li v-for="a in administradores" :key="a.id">
            <span class="font-medium">{{ a.nombre_completo }}</span>
            <span class="text-gray-500"> — {{ a.area }}</span>
          </li>
        </ul>
      </div>

      <p v-if="porAprobar && cambiado" class="text-sm text-amber-600 flex items-center gap-1">
        <el-icon><WarningFilled /></el-icon>
        Hay {{ porAprobar }} precio(s) por aprobar: siguen con la opción con que se enviaron.
      </p>
    </div>
  </StaffLayout>
</template>
