<script setup>
import { ref, computed, onMounted } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Close } from '@element-plus/icons-vue'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import CuentasBancariasProveedor from '@/components/CuentasBancariasProveedor.vue'
import { verMisDatos, guardarMisCuentas } from '@/api/misDatosProveedor'
import { cuentaNueva, cuentaDesdeApi, cuentaParaApi, sinErroresDeCuentas } from '@/utils/proveedor'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * «Datos bancarios» del proveedor (hoja 3): Agregar ítem, Editar y
 * Guardar (toda la lista de una vez). Debe quedar al menos una cuenta.
 * Si ya está aprobado y cambia sus cuentas, vuelve a «Pendiente» hasta que
 * Logística revise el cambio (se le avisa antes de guardar).
 */
const authStore = useAuthStore()
const cargando = ref(true)
const guardando = ref(false)
const editando = ref(false)
const errores = ref({})
const cuentas = ref([])
const listas = ref({})
let guardadas = []

const firma = (lista) => JSON.stringify(lista.map(cuentaParaApi))
const hayCambios = () => firma(cuentas.value) !== firma(guardadas)
const err = (k) => errores.value[k]?.[0] || ''
const hayErrores = computed(() => Object.keys(errores.value).some((k) => k.startsWith('cuentas.')))

function poner(lista) {
  cuentas.value = lista.map(cuentaDesdeApi)
  guardadas = lista.map(cuentaDesdeApi)
}

onMounted(async () => {
  try {
    const { data } = await verMisDatos()
    listas.value = data.listas
    poner(data.cuentas)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar tus cuentas.')
  } finally {
    cargando.value = false
  }
})

function agregar() {
  editando.value = true
  if (cuentas.value.length < (listas.value.max_cuentas || 20)) cuentas.value.push(cuentaNueva(listas.value))
}

function cancelar() {
  cuentas.value = guardadas.map((c) => ({ ...c }))
  errores.value = {}
  editando.value = false
}

async function guardar() {
  if (!hayCambios()) {
    editando.value = false
    return
  }
  if (authStore.proveedor?.estado === 'aprobado') {
    try {
      await ElMessageBox.confirm(
        'Por seguridad, al cambiar tus cuentas bancarias vuelves a «Pendiente de aprobación» hasta que el área de Logística revise el cambio. ¿Guardar?',
        'Cambiar cuentas bancarias',
        { confirmButtonText: 'Sí, guardar', cancelButtonText: 'Volver', type: 'warning' },
      )
    } catch {
      return
    }
  }
  errores.value = {}
  guardando.value = true
  try {
    const r = await guardarMisCuentas(cuentas.value.map(cuentaParaApi))
    poner(r.data.cuentas)
    if (r.proveedor) authStore.setUserProveedor(r.proveedor)
    editando.value = false
    ElMessage({ type: r.volvio_a_pendiente ? 'warning' : 'success', message: r.message, duration: r.volvio_a_pendiente ? 8000 : 3000, showClose: true })
  } catch (e) {
    if (e?.response?.status === 422) {
      errores.value = e.response.data.errors || {}
      ElMessage.error('Revisa las cuentas marcadas en rojo.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudieron guardar tus cuentas.')
    }
  } finally {
    guardando.value = false
  }
}

onBeforeRouteLeave(async () => {
  if (!editando.value || !hayCambios()) return true
  try {
    await ElMessageBox.confirm('Tienes cambios sin guardar. Si sales, se pierden. ¿Salir?', 'Cambios sin guardar', {
      confirmButtonText: 'Sí, salir',
      cancelButtonText: 'Volver',
      type: 'warning',
    })
    return true
  } catch {
    return false
  }
})
</script>

<template>
  <ProveedorLayout>
    <div class="flex flex-wrap items-start gap-2 mb-4">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Cuentas bancarias</h2>
        <p class="text-sm text-gray-500">Donde la empresa te paga. Pulsa «Editar» para corregirlas o «Agregar ítem» para sumar una.</p>
      </div>
      <div class="ml-auto flex flex-wrap gap-2">
        <el-button type="primary" :icon="Plus" class="boton-agregar" :disabled="cargando || cuentas.length >= (listas.max_cuentas || 20)" @click="agregar">
          Agregar ítem
        </el-button>
        <el-button v-if="!editando" :icon="Edit" class="boton-editar" :disabled="cargando" @click="editando = true">Editar</el-button>
        <template v-else>
          <el-button :icon="Check" class="boton-guardar" :loading="guardando" @click="guardar">Guardar</el-button>
          <el-button :icon="Close" :disabled="guardando" @click="cancelar">Cancelar</el-button>
        </template>
      </div>
    </div>

    <div v-loading="cargando" class="tarjeta">
      <div v-if="err('cuentas')" class="msg-error mb-2">{{ err('cuentas') }}</div>
      <CuentasBancariasProveedor
        :cuentas="cuentas"
        :listas="listas"
        :errores="errores"
        :disabled="!editando"
        @quitada="errores = sinErroresDeCuentas(errores)"
      />
      <p v-if="hayErrores" class="msg-error mt-2">Revisa las cuentas marcadas en rojo.</p>
    </div>
  </ProveedorLayout>
</template>

<style scoped>
.tarjeta {
  background: var(--el-bg-color);
  border-radius: 1rem;
  border: 1px solid var(--el-border-color-lighter);
  padding: 1.25rem;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
}
/* Colores de los botones de su hoja. */
.boton-agregar {
  --el-button-bg-color: #0070c0;
  --el-button-border-color: #0070c0;
  --el-button-hover-bg-color: #005a9e;
  --el-button-hover-border-color: #005a9e;
}
.boton-editar {
  --el-button-bg-color: #00b050;
  --el-button-border-color: #00b050;
  --el-button-text-color: #fff;
  --el-button-hover-bg-color: #009944;
  --el-button-hover-border-color: #009944;
  --el-button-hover-text-color: #fff;
}
.boton-guardar {
  --el-button-bg-color: #c55a11;
  --el-button-border-color: #c55a11;
  --el-button-text-color: #fff;
  --el-button-hover-bg-color: #a84c0e;
  --el-button-hover-border-color: #a84c0e;
  --el-button-hover-text-color: #fff;
}
</style>
