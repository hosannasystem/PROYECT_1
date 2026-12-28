<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { verHorasTym, enlazarHorasTym } from '@/api/presupuestos'
import { errorPresupuesto } from '@/utils/presupuesto'
import { mesTexto as mes, notasHoras } from '@/utils/horasObra'
import TablaHoras from '@/components/presupuesto/TablaHoras.vue'

/**
 * Horas presupuestadas contra reales de un presupuesto TYM: la mano de obra
 * (HH) sale del tareo y los equipos (HM), de los partes diarios. Cada cargo o
 * equipo se enlaza una vez con su fila del presupuesto.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyectoId: { type: Number, required: true }, puedeEditar: { type: Boolean, default: false } })
const datos = ref(null)
const cargando = ref(false)
const tipo = ref('hh') // hh | hm

async function cargar() {
  const id = props.proyectoId
  datos.value = null
  cargando.value = true
  try {
    const r = await verHorasTym(props.quien, id)
    if (id === props.proyectoId) datos.value = r
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las horas.')
  } finally {
    cargando.value = false
  }
}
watch(() => props.proyectoId, cargar, { immediate: true })

async function enlazar(enlaces, hecho) {
  cargando.value = true
  try {
    datos.value = await enlazarHorasTym(props.proyectoId, enlaces.map((e) => ({ tipo: tipo.value, ...e })))
    ElMessage.success(hecho)
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo guardar.'), duration: 7000 })
  } finally {
    cargando.value = false
  }
}
const notas = computed(() => notasHoras(datos.value, tipo.value))
</script>

<template>
  <div v-loading="cargando" class="min-h-40" data-horas-tym>
    <template v-if="datos">
      <el-radio-group v-model="tipo" class="mb-3" size="small" data-tipo-horas>
        <el-radio-button value="hh">Mano de obra (HH){{ datos.hh.sin_enlazar.length ? ` · ${datos.hh.sin_enlazar.length} sin enlazar` : '' }}</el-radio-button>
        <el-radio-button value="hm">Equipos (HM){{ datos.hm.sin_enlazar.length ? ` · ${datos.hm.sin_enlazar.length} sin enlazar` : '' }}</el-radio-button>
      </el-radio-group>
      <el-alert v-for="n in notas" :key="n" class="!mb-3" type="info" show-icon :closable="false" :title="n" data-nota-horas />
      <TablaHoras :key="`${proyectoId}-${tipo}`" :tipo="tipo" :datos="datos[tipo]" :moneda="datos.moneda" :puede-editar="puedeEditar" :mes="mes" @enlazar="enlazar" />
    </template>
  </div>
</template>
