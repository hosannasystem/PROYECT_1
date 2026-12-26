<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import DatosEquipos from '@/components/equipos/DatosEquipos.vue'
import MasterEquipos from '@/components/equipos/MasterEquipos.vue'
import TiemposEquipos from '@/components/equipos/TiemposEquipos.vue'
import { opcionesEquipos, verEquipos } from '@/api/equipos'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Equipos» (hoja modelo): 1. Crear datos de equipos, 2. Máster de equipos
 * y 3. Tiempos no productivos, por proyecto. Digita el asistente del jefe de equipos (o el jefe, si no hay
 * asistente); los demás solo miran.
 */
const cargando = ref(true)
const opciones = ref(null)
const proyectoId = ref(null)
const datos = ref(null)
const paso = ref('datos')
const editando = ref({ datos: false, master: false, tiempos: false })
const ocupado = computed(() => Object.values(editando.value).some(Boolean))
const bloqueado = (nombre) => ocupado.value && !editando.value[nombre]

async function cargar() {
  cargando.value = true
  datos.value = null
  try {
    const r = await verEquipos(proyectoId.value)
    datos.value = r
    paso.value = r.equipos.length || !r.puede_editar ? 'master' : 'datos'
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los equipos.'))
  } finally {
    cargando.value = false
  }
}

onMounted(async () => {
  try {
    opciones.value = await opcionesEquipos()
    proyectoId.value = opciones.value.proyectos[0]?.id ?? null
    if (proyectoId.value) await cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los equipos.'))
  } finally {
    cargando.value = false
  }
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Equipos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Equipos del proyecto. <template v-if="datos && !datos.puede_editar">Solo para ver: los digita el asistente del jefe de equipos (o el jefe, si no hay asistente).</template>
      </p>
    </div>

    <div v-if="opciones" class="mb-3">
      <el-select v-model="proyectoId" :disabled="ocupado" class="!w-full sm:!w-96" data-proyecto @change="cargar">
        <el-option v-for="p in opciones.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
      </el-select>
      <span v-if="ocupado" class="block sm:inline sm:ml-3 text-xs text-gray-500">Guarda o cancela los cambios para pasar a otro paso o proyecto.</span>
    </div>

    <div v-loading="cargando" class="min-h-40">
      <el-tabs v-if="datos" v-model="paso">
        <el-tab-pane label="1. Crear datos de equipos" name="datos" :disabled="bloqueado('datos')">
          <DatosEquipos :proyecto-id="proyectoId" :datos="datos.datos" :condiciones="opciones.condiciones" :puede-editar="datos.puede_editar" @editando="(v) => (editando.datos = v)" @guardado="(r) => (datos = r)" />
        </el-tab-pane>
        <el-tab-pane label="2. Máster de equipos" name="master" :disabled="bloqueado('master')">
          <MasterEquipos :proyecto-id="proyectoId" :datos="datos.datos" :equipos="datos.equipos" :tipos="opciones.tipos" :condiciones="opciones.condiciones" :puede-editar="datos.puede_editar" @editando="(v) => (editando.master = v)" @guardado="(r) => (datos = r)" />
        </el-tab-pane>
        <el-tab-pane label="3. Tiempos no productivos" name="tiempos" :disabled="bloqueado('tiempos')">
          <TiemposEquipos :proyecto-id="proyectoId" :tiempos="datos.tiempos" :grupos="opciones.grupos_tiempo" :puede-editar="datos.puede_editar" @editando="(v) => (editando.tiempos = v)" @guardado="(r) => (datos = r)" />
        </el-tab-pane>
      </el-tabs>
    </div>
  </EmpleadoLayout>
</template>
