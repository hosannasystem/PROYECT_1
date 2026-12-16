<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Delete, Check, Right } from '@element-plus/icons-vue'
import { guardarFlujoAprobacion, eliminarFlujoAprobacion } from '@/api/aprobaciones'

/**
 * Edita un flujo de aprobación: de 1 a 3 niveles, cada uno un área.
 * «Gerente general» = el gerente. Guarda solo este flujo y devuelve la
 * respuesta completa del backend (evento «actualizado»).
 */
const props = defineProps({
  titulo: { type: String, required: true },
  ayuda: { type: String, default: '' },
  ambito: { type: String, required: true }, // corporativo | proyecto
  proyectoId: { type: Number, default: null },
  flujo: { type: Object, default: null },
  areas: { type: Array, default: () => [] },
  eliminable: { type: Boolean, default: false },
})
const emit = defineEmits(['actualizado'])

const MAXIMO = 3
const niveles = ref([])
const guardando = ref(false)
const error = ref('')

function desdeFlujo() {
  niveles.value = props.flujo ? props.flujo.niveles.map((n) => n.area_id) : [null]
  error.value = ''
}
watch(() => props.flujo, desdeFlujo, { immediate: true })

const original = computed(() => JSON.stringify(props.flujo ? props.flujo.niveles.map((n) => n.area_id) : []))
const cambiado = computed(() => JSON.stringify(niveles.value) !== original.value)

const formato = (n) => String(n ?? '').padStart(4, '0')
const textoArea = (a) => (a.del_sistema ? 'Gerente general (el gerente)' : `${formato(a.codigo)} · ${a.nombre}`)

/** Opciones de un nivel: activas (o la que ya tenía), sin repetir las de otros niveles. */
function opciones(indice) {
  const otras = niveles.value.filter((id, i) => i !== indice)
  const yaTenia = props.flujo?.niveles.map((n) => n.area_id) || []
  return props.areas.filter(
    (a) =>
      (a.activo || yaTenia.includes(a.id)) &&
      !otras.includes(a.id) &&
      (props.ambito === 'proyecto' || a.tipo === 'corporativo')
  )
}
const grupos = (indice) => {
  const lista = opciones(indice)
  const g = [{ titulo: 'Corporativas', areas: lista.filter((a) => a.tipo === 'corporativo') }]
  if (props.ambito === 'proyecto') g.push({ titulo: 'De proyecto (la persona de esa área en el mismo proyecto)', areas: lista.filter((a) => a.tipo === 'proyecto') })
  return g.filter((x) => x.areas.length)
}

function agregarNivel() {
  if (niveles.value.length < MAXIMO) niveles.value.push(null)
}
function quitarNivel(i) {
  niveles.value.splice(i, 1)
}

async function guardar() {
  error.value = ''
  if (niveles.value.some((id) => !id)) {
    error.value = 'Elige el área de cada nivel (o quita el nivel vacío).'
    return
  }
  guardando.value = true
  try {
    const respuesta = await guardarFlujoAprobacion(props.ambito, props.proyectoId, niveles.value)
    emit('actualizado', respuesta)
    ElMessage.success('Flujo de aprobación guardado.')
  } catch (e) {
    const errores = e?.response?.data?.errors
    error.value = errores ? Object.values(errores)[0][0] : e?.response?.data?.message || 'No se pudo guardar.'
  } finally {
    guardando.value = false
  }
}

async function eliminar() {
  try {
    await ElMessageBox.confirm('¿Quitar este flujo? El proyecto volverá a usar el flujo general de proyectos.', 'Quitar flujo', {
      confirmButtonText: 'Quitar',
      cancelButtonText: 'Cancelar',
      type: 'warning',
    })
  } catch {
    return
  }
  try {
    emit('actualizado', await eliminarFlujoAprobacion(props.flujo.id))
    ElMessage.success('Flujo quitado.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo quitar.')
  }
}
</script>

<template>
  <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
    <header class="px-4 py-3 bg-[#002060] text-white flex items-center justify-between gap-2">
      <div>
        <h3 class="font-semibold">{{ titulo }}</h3>
        <p v-if="ayuda" class="text-xs text-white/70">{{ ayuda }}</p>
      </div>
      <el-button v-if="eliminable && flujo" size="small" type="danger" :icon="Delete" @click="eliminar">Quitar</el-button>
    </header>

    <div class="p-4">
      <div class="flex flex-wrap items-start gap-2">
        <template v-for="(areaId, i) in niveles" :key="i">
          <el-icon v-if="i > 0" class="mt-8 text-gray-400"><Right /></el-icon>
          <div class="w-64">
            <div class="text-xs font-semibold text-gray-500 mb-1 flex items-center justify-between">
              <span>Nivel {{ i + 1 }}{{ i === 0 ? ' (aprueba primero)' : '' }}</span>
              <el-button v-if="niveles.length > 1" link type="danger" size="small" @click="quitarNivel(i)">Quitar</el-button>
            </div>
            <el-select v-model="niveles[i]" placeholder="Elige quién aprueba" filterable class="w-full">
              <el-option-group v-for="g in grupos(i)" :key="g.titulo" :label="g.titulo">
                <el-option v-for="a in g.areas" :key="a.id" :label="textoArea(a) + (a.activo ? '' : ' — inactiva')" :value="a.id" />
              </el-option-group>
            </el-select>
          </div>
        </template>
        <el-button v-if="niveles.length < MAXIMO" class="mt-5" :icon="Plus" plain @click="agregarNivel">Agregar nivel</el-button>
      </div>

      <div v-if="error" class="text-sm text-red-500 mt-3">{{ error }}</div>
      <div class="mt-4 flex items-center gap-3">
        <el-button type="primary" :icon="Check" :loading="guardando" :disabled="!cambiado" @click="guardar">Guardar</el-button>
        <el-button v-if="cambiado && flujo" @click="desdeFlujo">Deshacer</el-button>
        <span v-if="cambiado" class="text-sm text-amber-600 dark:text-amber-400">Hay cambios sin guardar.</span>
        <span v-else-if="!flujo" class="text-sm text-gray-500">Aún no está configurado.</span>
      </div>
    </div>
  </section>
</template>
