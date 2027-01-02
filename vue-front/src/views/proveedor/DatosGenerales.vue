<script setup>
import { ref, reactive, onMounted } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Edit, Check, Close } from '@element-plus/icons-vue'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import FormDatosProveedor from '@/components/FormDatosProveedor.vue'
import { verMisDatos, guardarMisDatos } from '@/api/misDatosProveedor'
import { datosVacios } from '@/utils/proveedor'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * «Datos generales» del proveedor (hoja 1): los ve y, con «Editar», los
 * corrige; «Guardar» los guarda. El RUC no cambia.
 */
const authStore = useAuthStore()
const cargando = ref(true)
const guardando = ref(false)
const editando = ref(false)
const errores = ref({})
const datos = reactive(datosVacios())
const fechaCreacion = ref('')
const rubros = ref([])
let guardados = {}

function poner(d) {
  const limpio = Object.fromEntries(Object.keys(datosVacios()).map((k) => [k, d[k] ?? '']))
  Object.assign(datos, limpio)
  guardados = { ...limpio }
  rubros.value = d.rubros || []
  fechaCreacion.value = d.created_at ? new Date(d.created_at).toLocaleDateString('es-PE', { day: '2-digit', month: '2-digit', year: 'numeric' }) : ''
}
const hayCambios = () => Object.keys(guardados).some((k) => (datos[k] ?? '') !== (guardados[k] ?? ''))

onMounted(async () => {
  try {
    poner((await verMisDatos()).data.datos)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar tus datos.')
  } finally {
    cargando.value = false
  }
})

function cancelar() {
  Object.assign(datos, guardados)
  errores.value = {}
  editando.value = false
}

async function guardar() {
  errores.value = {}
  guardando.value = true
  try {
    const { ruc, ...resto } = datos // eslint-disable-line no-unused-vars
    const r = await guardarMisDatos(resto)
    poner(r.data.datos)
    if (r.proveedor) authStore.setUserProveedor(r.proveedor)
    editando.value = false
    ElMessage.success('Datos guardados.')
  } catch (e) {
    if (e?.response?.status === 422) {
      errores.value = e.response.data.errors || {}
      ElMessage.error('Revisa los datos marcados en rojo.')
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudieron guardar tus datos.')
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
    <div class="flex flex-wrap items-start gap-3 mb-4">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Datos generales</h2>
        <p class="text-sm text-gray-500">Tus datos tal como figuran en SUNAT. Pulsa «Editar» para corregirlos.</p>
      </div>
      <div v-if="fechaCreacion" class="ml-auto fecha-creacion">
        <span>Fecha de creación de proveedor</span>
        <b>{{ fechaCreacion }}</b>
      </div>
    </div>

    <div v-loading="cargando" class="tarjeta">
      <p v-if="rubros.length" class="mb-3 text-sm" data-mis-rubros>
        <b>Rubros:</b> <el-tag v-for="r in rubros" :key="r" size="small" class="mr-1">{{ r }}</el-tag>
        <span class="text-xs text-gray-500">Los pone la empresa.</span>
      </p>
      <FormDatosProveedor :datos="datos" :errores="errores" :disabled="!editando" :ruc-editable="false" />
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2">
      <el-button v-if="!editando" :icon="Edit" class="boton-editar" :disabled="cargando" @click="editando = true">Editar</el-button>
      <template v-else>
        <el-button :icon="Check" class="boton-guardar" :loading="guardando" @click="guardar">Guardar</el-button>
        <el-button :icon="Close" :disabled="guardando" @click="cancelar">Cancelar</el-button>
      </template>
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
.fecha-creacion {
  display: flex;
  border-radius: 6px;
  overflow: hidden;
  font-size: 13px;
}
.fecha-creacion span {
  background: #002060;
  color: #fff;
  padding: 6px 12px;
  font-weight: 600;
}
.fecha-creacion b {
  background: #0f6b94;
  color: #fff;
  padding: 6px 12px;
}
/* Colores de los botones de sus hojas. */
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
