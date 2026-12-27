<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { verHorasTym, enlazarHorasTym } from '@/api/presupuestos'
import { errorPresupuesto } from '@/utils/presupuesto'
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
const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'setiembre', 'octubre', 'noviembre', 'diciembre']
const mes = (m) => `${MESES[Number(m.slice(5)) - 1]} ${m.slice(0, 4)}`
const notas = computed(() => {
  const d = datos.value
  if (tipo.value === 'hh') {
    return [
      d.es_adicional && 'El tareo es de toda la obra, no de cada adicional: las HH reales se ven en el presupuesto del proyecto principal.',
      d.tareos_abiertos.length && `El tareo de ${d.tareos_abiertos.map(mes).join(', ')} todavía no está cerrado: sus horas pueden cambiar.`,
    ].filter(Boolean)
  }
  return [
    d.partes_sin_terminar && `${d.partes_sin_terminar === 1 ? 'No se cuenta 1 parte' : `No se cuentan ${d.partes_sin_terminar} partes`} que el operador todavía no terminó o no aceptó.`,
    d.livianos.length && `Estos equipos marcan km, no horas, y no se cuentan: ${d.livianos.join(', ')}. Si alguno se cobra por hora, debe estar como PESADO en el máster de equipos.`,
  ].filter(Boolean)
})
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
