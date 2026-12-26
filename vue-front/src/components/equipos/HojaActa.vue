<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowLeft } from '@element-plus/icons-vue'
import TablaActa from '@/components/equipos/TablaActa.vue'
import { verActa, guardarActa, borrarActa } from '@/api/actasEquipos'
import { copiarContenido, quitarFilas } from '@/utils/actasEquipos'
import { useSinGuardar } from '@/composables/useSinGuardar'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/** Un acta de inspección: se llena por partes y se puede guardar a medias. */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff' (gerente: solo ver)
const route = useRoute()
const router = useRouter()
const cargando = ref(true)
const d = ref(null)
const f = ref(null) // { fecha, contenido, observaciones }; null = solo ver
const errores = ref({})
const guardando = ref(false)
const base = ref('')
const acta = computed(() => d.value?.acta)
const cambios = computed(() => f.value !== null && JSON.stringify(f.value) !== base.value)
useSinGuardar(cambios, 'Acta de inspección')

function poner(r) {
  d.value = r
  errores.value = {}
  f.value = r.puede_editar ? { fecha: r.acta.fecha, contenido: copiarContenido(r.secciones, r.acta.contenido), observaciones: r.acta.observaciones || '' } : null
  base.value = JSON.stringify(f.value)
}
onMounted(async () => {
  try {
    poner(await verActa(props.quien, route.params.id))
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir el acta.'))
  } finally {
    cargando.value = false
  }
})
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarActa(acta.value.id, { ...f.value, version: acta.value.version })
    poner(r)
    ElMessage.success(r.acta.faltan ? `Acta guardada. Faltan ${r.acta.faltan} filas por llenar.` : 'Acta guardada y llenada.')
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    const n = Object.keys(errores.value).length
    ElMessage.error(n > 1 ? `Faltan o están mal ${n} datos: mira lo marcado en rojo.` : errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
async function borrar() {
  if (!(await ElMessageBox.confirm(`¿Eliminar el acta de ${acta.value.clase} N.° ${acta.value.numero}? No se puede recuperar.`, 'Eliminar acta', { confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false))) return
  guardando.value = true
  try {
    const r = await borrarActa(acta.value.id, acta.value.version)
    f.value = null // nada que cuidar: el acta ya no existe
    ElMessage.success(r.message)
    router.push('/empleado/actas-equipos')
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo eliminar.'))
  } finally {
    guardando.value = false
  }
}
const alQuitar = async (x) => { if (await quitarFilas(x)) errores.value = {} }
</script>

<template>
  <div>
    <router-link :to="`/${quien}/actas-equipos`" class="inline-flex items-center gap-1 text-sm text-brand-primary dark:text-white mb-3"><el-icon><ArrowLeft /></el-icon> Actas de inspección</router-link>
    <div v-loading="cargando" class="min-h-40">
      <div v-if="acta" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 space-y-5" data-acta-abierta>
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 class="text-lg font-semibold text-brand-primary dark:text-white" data-titulo>ACTA DE {{ acta.clase_texto }} N.° {{ acta.numero }}</h2>
            <div class="text-sm font-medium">{{ acta.equipo_codigo }} — {{ acta.equipo_nombre }}</div>
            <div class="text-xs text-gray-500">{{ acta.proyecto }} · Equipo {{ acta.tipo }}</div>
          </div>
          <el-tag :type="acta.faltan ? 'warning' : 'success'" data-faltan>{{ acta.faltan ? `Faltan ${acta.faltan} filas por llenar` : 'Todo llenado' }}</el-tag>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-sm">
          <b>FECHA DE {{ acta.clase_texto }}</b>
          <input v-if="f" v-model="f.fecha" type="date" :max="d.hoy" class="rounded border bg-white dark:bg-gray-900 px-2 py-1" :class="errores.fecha ? 'border-red-500' : 'border-gray-300 dark:border-gray-600'" data-campo="fecha" />
          <span v-else>{{ fechaCorta(acta.fecha) }}</span>
          <span v-if="errores.fecha" class="text-red-500 text-xs" data-error>{{ errores.fecha[0] }}</span>
        </div>

        <TablaActa v-for="(s, i) in d.secciones" :key="s.clave" :seccion="s" :numero="i + 1" :filas="(f?.contenido || acta.contenido)[s.clave] || []" :rotulo="acta.clase_texto" :editando="!!f" :errores="errores" @quitar="alQuitar" @movidas="errores = {}" />

        <div>
          <div class="font-semibold text-sm mb-1">OBSERVACIONES ENTREGADAS POR EL PROVEEDOR</div>
          <el-input v-if="f" v-model="f.observaciones" type="textarea" :rows="3" maxlength="2000" show-word-limit data-campo="observaciones" />
          <p v-else class="text-sm whitespace-pre-line">{{ acta.observaciones || '—' }}</p>
          <div v-if="errores.observaciones" class="text-red-500 text-xs" data-error>{{ errores.observaciones[0] }}</div>
        </div>
        <p class="text-xs text-gray-500">Elaborado por {{ acta.elaborado_nombre }}, {{ fechaHora(acta.actualizado_en).texto }}</p>

        <div v-if="f" class="sticky bottom-0 -mx-4 sm:-mx-6 px-4 sm:px-6 py-3 bg-white/95 dark:bg-gray-900/95 border-t border-gray-200 dark:border-gray-800 flex flex-wrap items-center gap-2 [&_.el-button]:!ml-0 rounded-b-2xl">
          <el-button type="primary" color="#002060" :loading="guardando" :disabled="!cambios" data-boton="guardar" @click="guardar">Guardar</el-button>
          <el-button type="danger" plain :disabled="guardando" data-boton="borrar" @click="borrar">Eliminar acta</el-button>
          <span v-if="cambios" class="text-xs text-amber-600" data-cambios>Hay cambios sin guardar</span>
        </div>
      </div>
    </div>
  </div>
</template>
