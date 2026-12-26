<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import TablaActa from '@/components/equipos/TablaActa.vue'
import { guardarModeloActa } from '@/api/actasEquipos'
import { copiarContenido, quitarFilas } from '@/utils/actasEquipos'
import { errorDe } from '@/utils/trasladoAlmacen'

/** Lista modelo de un tipo de equipo: los ítems con que empieza cada acta nueva. */
const props = defineProps({ proyectoId: { type: Number, required: true }, tipo: { type: String, required: true }, modelo: { type: Object, required: true }, secciones: { type: Array, required: true }, puedeEditar: { type: Boolean, default: false } })
const emit = defineEmits(['cambio', 'guardado'])
const suyas = computed(() => props.secciones.filter((s) => s.modelo))
const f = ref(null) // la copia que se edita; null = solo ver
const errores = ref({})
const guardando = ref(false)
let base = ''
const cambios = computed(() => f.value !== null && JSON.stringify(f.value) !== base)
watch(cambios, (v) => emit('cambio', v))
function modificar() {
  errores.value = {}
  f.value = copiarContenido(suyas.value, props.modelo.contenido)
  base = JSON.stringify(f.value)
}
async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const r = await guardarModeloActa(props.proyectoId, props.tipo, f.value, props.modelo.version)
    f.value = null
    ElMessage.success(r.message)
    emit('guardado', r)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    const n = Object.keys(errores.value).length
    ElMessage.error(n > 1 ? `Faltan o están mal ${n} datos: mira lo marcado en rojo.` : errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
const alQuitar = async (x) => { if (await quitarFilas(x)) errores.value = {} }
</script>

<template>
  <div class="space-y-4" :data-modelo="tipo">
    <p class="text-sm text-gray-500 dark:text-gray-400">Cada acta nueva de equipo <b>{{ tipo }}</b> empieza con estos ítems. Cambiar la lista no toca las actas ya creadas.
      <template v-if="modelo.actualizado_nombre"> Último cambio: {{ modelo.actualizado_nombre }}.</template>
      <template v-else-if="puedeEditar"> Es una propuesta: agrega los ítems que revisas en tu obra y guárdala.</template>
    </p>
    <TablaActa v-for="(s, i) in suyas" :key="s.clave" :seccion="s" :numero="i + 1" :filas="(f || modelo.contenido)[s.clave] || []" :editando="!!f" modelo :errores="errores" @quitar="alQuitar" @movidas="errores = {}" />
    <div v-if="puedeEditar" class="flex flex-wrap gap-2 [&_.el-button]:!ml-0">
      <template v-if="f">
        <el-button type="primary" color="#002060" :loading="guardando" data-boton="guardar-modelo" @click="guardar">Guardar lista</el-button>
        <el-button :disabled="guardando" data-boton="cancelar" @click="f = null">Cancelar</el-button>
      </template>
      <el-button v-else type="warning" data-boton="modificar-modelo" @click="modificar">Modificar lista</el-button>
    </div>
  </div>
</template>
