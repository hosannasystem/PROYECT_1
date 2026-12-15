<script setup>
import { computed } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { CopyDocument } from '@element-plus/icons-vue'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * Muestra UNA sola vez los datos para que un empleado entre al sistema
 * (correo y clave temporal), con botón para copiarlos y entregárselos.
 * `datos`: { titulo, nombre, correo, password_temporal, lugares? }.
 */
const visible = defineModel({ type: Boolean, default: false })
const props = defineProps({
  datos: { type: Object, default: null },
})

const authStore = useAuthStore()
const empresa = computed(() => authStore.user?.empresa?.razon_social || '')
const pagina = window.location.origin

const texto = computed(() =>
  props.datos
    ? `Acceso a HOSANNA SYSTEM — ${empresa.value}\n` +
      `Página: ${pagina}  (pestaña «Empleado»)\n` +
      `Correo: ${props.datos.correo}\n` +
      (props.datos.lugares?.length > 1 ? `Lugares de trabajo: ${props.datos.lugares.join(', ')}\n` : '') +
      `Contraseña temporal: ${props.datos.password_temporal}\n` +
      `Al ingresar por primera vez, el sistema te pedirá cambiarla.`
    : ''
)

// Respaldo para navegadores que bloquean navigator.clipboard (sin HTTPS, por ejemplo).
function copiarConRespaldo(valor) {
  const area = document.createElement('textarea')
  area.value = valor
  area.setAttribute('readonly', '')
  area.style.position = 'fixed'
  area.style.opacity = '0'
  document.body.appendChild(area)
  area.select()
  const ok = document.execCommand('copy')
  document.body.removeChild(area)
  return ok
}

let copiado = false

async function copiar() {
  let ok = false
  try {
    await navigator.clipboard.writeText(texto.value)
    ok = true
  } catch {
    ok = copiarConRespaldo(texto.value)
  }
  if (ok) {
    copiado = true
    ElMessage.success('Datos de acceso copiados.')
  } else {
    ElMessage.warning('No se pudo copiar automáticamente: selecciona el texto y cópialo a mano.')
  }
}

async function cerrar() {
  if (!copiado) {
    try {
      await ElMessageBox.confirm('La contraseña temporal no se volverá a mostrar. ¿Ya la anotaste o copiaste?', 'Cerrar', {
        confirmButtonText: 'Sí, cerrar',
        cancelButtonText: 'Volver',
        type: 'warning',
      })
    } catch {
      return
    }
  }
  copiado = false
  visible.value = false
}
</script>

<template>
  <el-dialog
    v-model="visible"
    :title="datos?.titulo || 'Acceso al sistema'"
    width="95%"
    style="max-width: 480px"
    :close-on-click-modal="false"
    :close-on-press-escape="false"
    :show-close="false"
    append-to-body
  >
    <template v-if="datos">
      <el-alert type="warning" :closable="false" show-icon class="mb-4">
        Copia estos datos y entrégaselos al empleado. La contraseña temporal <b>solo se muestra ahora</b>.
      </el-alert>
      <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
        <dt class="text-gray-500">Empleado</dt>
        <dd class="font-medium">{{ datos.nombre }}</dd>
        <dt class="text-gray-500">Página</dt>
        <dd>{{ pagina }} <span class="text-gray-500">(pestaña «Empleado»)</span></dd>
        <dt class="text-gray-500">Correo</dt>
        <dd class="font-mono">{{ datos.correo }}</dd>
        <dt class="text-gray-500">Contraseña</dt>
        <dd class="font-mono text-base font-semibold tracking-wider">{{ datos.password_temporal }}</dd>
        <template v-if="datos.lugares?.length > 1">
          <dt class="text-gray-500">Lugares</dt>
          <dd>
            {{ datos.lugares.join(', ') }}
            <div class="text-xs text-gray-500">Con este mismo usuario entra en todos.</div>
          </dd>
        </template>
      </dl>
    </template>
    <template #footer>
      <el-button :icon="CopyDocument" type="primary" @click="copiar">Copiar datos</el-button>
      <el-button @click="cerrar">Cerrar</el-button>
    </template>
  </el-dialog>
</template>
