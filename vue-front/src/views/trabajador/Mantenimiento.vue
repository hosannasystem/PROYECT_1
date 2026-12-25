<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import CronogramaEquipo from '@/components/equipos/CronogramaEquipo.vue'
import ReporteTrabajo from '@/components/equipos/ReporteTrabajo.vue'
import FormReporte from '@/components/equipos/FormReporte.vue'
import { miMantenimiento, reportarEquipo, corregirReporte, borrarReporte } from '@/api/mantenimientoEquipos'
import { useAuthStore } from '@/stores/AuthStore'
import { errorDe } from '@/utils/trasladoAlmacen'

/** «Mantenimiento» del operador o conductor: ve el cronograma de su equipo y reporta lo que le pasa mientras trabaja. */
const authStore = useAuthStore()
const d = ref(null)
const cargando = ref(true)
const guardando = ref(false)
const errores = ref({})
const pestana = ref('cronograma')
const formulario = ref(null) // { reporte } abierto; reporte null = nuevo

onMounted(async () => {
  try {
    d.value = await miMantenimiento()
    authStore.fetchUser().catch(() => {})
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar el mantenimiento.'))
  } finally {
    cargando.value = false
  }
})
const abrir = (reporte) => { errores.value = {}; formulario.value = { reporte } }
async function enviar(peticion) {
  guardando.value = true
  errores.value = {}
  try {
    const r = await peticion()
    d.value = r
    formulario.value = null
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(e?.response ? errorDe(e, 'No se pudo guardar.') : 'No hay internet: no se guardó. No cierres esta página y vuelve a intentarlo cuando tengas señal.')
  } finally {
    guardando.value = false
  }
}
const guardar = ({ asignacion_id, items }) => enviar(() => (formulario.value.reporte ? corregirReporte(formulario.value.reporte.id, items, formulario.value.reporte.version) : reportarEquipo(asignacion_id, items)))
async function borrar(r) {
  if (await ElMessageBox.confirm('¿Borrar este reporte?', 'Reporte en trabajo', { confirmButtonText: 'Borrar', cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false)) enviar(() => borrarReporte(r.id))
}
</script>

<template>
  <TrabajadorLayout>
    <div v-loading="cargando" class="min-h-40" data-mantenimiento>
      <h1 class="text-lg font-semibold text-brand-primary dark:text-white mb-2">Mantenimiento de equipo</h1>
      <el-tabs v-if="d" v-model="pestana">
        <el-tab-pane name="cronograma" label="Ver cronograma">
          <el-alert v-if="!d.equipos.length" type="info" :closable="false" show-icon>No tienes un equipo asignado. Lo asigna el jefe de equipos o Producción.</el-alert>
          <section v-for="e in d.equipos" :key="e.id" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 mb-4" :data-equipo="e.codigo">
            <CronogramaEquipo v-if="e.enviado" :equipo="{ ...e, operadores: [e.proyecto] }" />
            <template v-else>
              <div class="font-semibold">{{ e.codigo }} — {{ e.nombre }}</div>
              <p class="text-sm text-gray-500" data-sin-cronograma>El área de equipos todavía no envió su cronograma.</p>
            </template>
          </section>
        </el-tab-pane>
        <el-tab-pane name="reportes" label="Reporte en trabajo">
          <div class="space-y-3">
            <FormReporte v-if="formulario" :key="formulario.reporte?.id ?? 0" :equipos="d.equipos" :reporte="formulario.reporte" :errores="errores" :guardando="guardando" @guardar="guardar" @cancelar="formulario = null" />
            <template v-else>
              <p class="text-sm text-gray-500">Si a tu equipo le pasa algo mientras trabajas (se cayó un faro, se rompió un espejo…), repórtalo aquí.</p>
              <el-button v-if="d.equipos.length" type="primary" color="#833c0b" size="large" data-boton="nuevo-reporte" @click="abrir(null)">Nuevo reporte</el-button>
            </template>
            <ReporteTrabajo v-for="r in d.reportes" :key="r.id" :reporte="r">
              <div v-if="!r.atendido && !formulario" class="flex gap-2 [&_.el-button]:!ml-0">
                <el-button type="warning" size="small" data-boton="editar-reporte" @click="abrir(r)">Editar</el-button>
                <el-button type="danger" plain size="small" :disabled="guardando" data-boton="borrar-reporte" @click="borrar(r)">Borrar</el-button>
              </div>
            </ReporteTrabajo>
          </div>
        </el-tab-pane>
      </el-tabs>
    </div>
  </TrabajadorLayout>
</template>
