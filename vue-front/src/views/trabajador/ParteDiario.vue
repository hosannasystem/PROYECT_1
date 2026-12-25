<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import FormParteLiviano from '@/components/equipos/FormParteLiviano.vue'
import HojaParte from '@/components/equipos/HojaParte.vue'
import { verParte, guardarParte, borrarParte } from '@/api/partesEquipos'
import { useAuthStore } from '@/stores/AuthStore'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/** Un parte diario del operador: lo llena durante el turno, lo termina y, si se equivocó, lo corrige. */
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const parte = ref(null)
const cargando = ref(true)
const guardando = ref(false)
const editando = ref(false)
const cambios = ref(false)
const errores = ref({})
const logo = computed(() => authStore.trabajador?.empresa?.logo_url || null)

const alCerrar = (e) => { if (cambios.value) e.preventDefault() }
onMounted(async () => {
  window.addEventListener('beforeunload', alCerrar)
  try {
    parte.value = (await verParte(route.params.id)).parte
    editando.value = !parte.value.terminado
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el parte.'))
    router.replace({ name: 'trabajador-partes' })
  } finally {
    cargando.value = false
  }
})
onBeforeUnmount(() => window.removeEventListener('beforeunload', alCerrar))
const preguntar = (texto, si) => ElMessageBox.confirm(texto, 'Parte diario', { confirmButtonText: si, cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false)
onBeforeRouteLeave(async () => !cambios.value || (await preguntar('Hay cambios sin guardar. ¿Salir y perderlos?', 'Salir')))

async function guardar(datos) {
  if (guardando.value) return
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarParte(parte.value.id, datos)
    parte.value = r.parte
    cambios.value = false
    if (r.parte.terminado) editando.value = false
    window.scrollTo({ top: 0 })
    ElMessage.success(r.message)
    authStore.fetchUser().catch(() => {}) // el aviso del Inicio
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    const n = Object.keys(errores.value).length
    ElMessage.error(!e?.response ? 'No hay internet: no se guardó. No cierres esta página y vuelve a intentarlo cuando tengas señal.' : n > 1 ? `Faltan o están mal ${n} datos: mira lo marcado en rojo.` : errorDe(e, 'No se pudo guardar.'))
    setTimeout(() => document.querySelector('[data-form] [data-error]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 50)
  } finally {
    guardando.value = false
  }
}
async function borrar() {
  if (!(await preguntar(`¿Borrar el parte n.º ${parte.value.numero}? Se pierde lo que llenaste.`, 'Borrar'))) return
  try {
    ElMessage.success((await borrarParte(parte.value.id)).message)
    cambios.value = false
    router.replace({ name: 'trabajador-partes' })
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo borrar.'))
  }
}
async function cancelar() {
  if (cambios.value && !(await preguntar('Hay cambios sin guardar. ¿Descartarlos?', 'Descartar'))) return
  cambios.value = false
  errores.value = {}
  editando.value = false
}
</script>

<template>
  <TrabajadorLayout>
    <div v-loading="cargando" class="space-y-4 min-h-40" data-parte-diario>
      <template v-if="parte">
        <div class="flex items-center justify-between gap-3">
          <router-link :to="{ name: 'trabajador-partes' }" class="text-sm text-brand-primary dark:text-sky-400" data-boton="volver">← Mis partes</router-link>
          <el-tag :type="parte.terminado ? 'success' : 'warning'" data-situacion>{{ parte.terminado ? 'Terminado' : 'Sin terminar' }}</el-tag>
        </div>
        <template v-if="editando">
          <div class="rounded-2xl bg-[#0070c0] text-white p-4" data-cabecera>
            <div class="text-xs text-white/80">PARTE DE EQUIPO DIARIO · N.º {{ parte.numero }}</div>
            <div class="font-semibold text-lg">{{ parte.equipo }} ({{ parte.codigo }})</div>
            <div class="text-sm">{{ fechaCorta(parte.fecha) }} · turno {{ parte.turno }} · {{ parte.operador }}</div>
            <div class="text-xs text-white/80">{{ parte.proyecto.codigo }} — {{ parte.proyecto.nombre }}</div>
          </div>
          <FormParteLiviano :parte="parte" :errores="errores" :guardando="guardando" @guardar="guardar" @cambio="(v) => (cambios = v)">
            <template #botones>
              <el-button v-if="parte.terminado" size="large" :disabled="guardando" data-boton="cancelar" @click="cancelar">Cancelar</el-button>
              <el-button v-else size="large" type="danger" plain :disabled="guardando" data-boton="borrar" @click="borrar">Borrar parte</el-button>
            </template>
          </FormParteLiviano>
        </template>
        <template v-else>
          <HojaParte :parte="parte" :logo="logo" />
          <el-button type="warning" size="large" class="!w-full sm:!w-auto" data-boton="editar" @click="editando = true">Editar</el-button>
        </template>
      </template>
    </div>
  </TrabajadorLayout>
</template>
