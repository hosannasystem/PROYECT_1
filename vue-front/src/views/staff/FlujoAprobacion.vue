<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Plus } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import EditorFlujoAprobacion from '@/components/EditorFlujoAprobacion.vue'
import { listarFlujosAprobacion } from '@/api/aprobaciones'

/**
 * Quién aprueba los requerimientos, en orden (1 a 3 niveles):
 * - corporativos: los que pide la oficina central, también para una obra;
 * - de proyecto: los que piden las áreas de la obra; uno general y, si hace falta, uno propio para un proyecto.
 * Cambiar un flujo solo afecta a los requerimientos nuevos.
 */
const flujos = ref([])
const areas = ref([])
const proyectos = ref([])
const cargando = ref(true)
const nuevoProyectoId = ref(null) // proyecto elegido para agregarle un flujo propio

function poner(respuesta) {
  flujos.value = respuesta.data
  areas.value = respuesta.areas
  proyectos.value = respuesta.proyectos
}

async function cargar() {
  cargando.value = true
  try {
    poner(await listarFlujosAprobacion())
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}

function actualizado(respuesta) {
  poner(respuesta)
  nuevoProyectoId.value = null
}

const corporativo = computed(() => flujos.value.find((f) => f.ambito === 'corporativo'))
const general = computed(() => flujos.value.find((f) => f.ambito === 'proyecto' && !f.proyecto_id))
const propios = computed(() => flujos.value.filter((f) => f.proyecto_id))
const textoProyecto = (p) => (p ? `${p.codigo} — ${p.nombre}${p.proyecto_padre_id ? ' (adicional)' : ''}` : '')
const proyectosSinFlujo = computed(() => proyectos.value.filter((p) => !propios.value.some((f) => f.proyecto_id === p.id)))
const proyectoNuevo = computed(() => proyectos.value.find((p) => p.id === nuevoProyectoId.value))

onMounted(cargar)
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Flujo de aprobación</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Quién aprueba los requerimientos y en qué orden (hasta 3 niveles). El nivel 2 ve el requerimiento solo cuando el
        nivel 1 lo aprobó. «Gerente general» eres tú. Si alguien se ausenta, designa a quien lo reemplace en
        «Reemplazos por ausencia». Los cambios valen para los requerimientos nuevos.
      </p>
    </div>

    <div v-loading="cargando" class="space-y-4 max-w-5xl">
      <EditorFlujoAprobacion
        titulo="Requerimientos corporativos"
        ayuda="Los que piden las áreas de la oficina central, también cuando piden para un proyecto. Aprueban áreas corporativas. Lo que pides tú queda aprobado al enviarlo."
        ambito="corporativo"
        :flujo="corporativo"
        :areas="areas"
        @actualizado="actualizado"
      />
      <EditorFlujoAprobacion
        titulo="Requerimientos de proyecto (todos los proyectos)"
        ayuda="Los que piden las áreas del proyecto. Vale para todos los proyectos, salvo los que tengan un flujo propio (abajo). Alimentación y hospedaje no van por aquí: los aprueba siempre el gerente general."
        ambito="proyecto"
        :flujo="general"
        :areas="areas"
        @actualizado="actualizado"
      />

      <h3 class="pt-2 font-semibold text-gray-700 dark:text-gray-200">Flujos propios de un proyecto</h3>
      <p v-if="!propios.length && !proyectoNuevo" class="text-sm text-gray-500">
        Ningún proyecto tiene flujo propio: todos usan el general.
      </p>
      <EditorFlujoAprobacion
        v-for="f in propios"
        :key="f.id"
        :titulo="textoProyecto(f.proyecto)"
        ayuda="Solo para este proyecto. Si lo quitas, vuelve a usar el general. Alimentación y hospedaje los aprueba siempre el gerente general."
        ambito="proyecto"
        :proyecto-id="f.proyecto_id"
        :flujo="f"
        :areas="areas"
        eliminable
        @actualizado="actualizado"
      />
      <EditorFlujoAprobacion
        v-if="proyectoNuevo"
        :key="'nuevo' + proyectoNuevo.id"
        :titulo="textoProyecto(proyectoNuevo) + ' (nuevo)'"
        ayuda="Elige quién aprueba en este proyecto y guarda."
        ambito="proyecto"
        :proyecto-id="proyectoNuevo.id"
        :areas="areas"
        @actualizado="actualizado"
      />

      <div class="flex items-center gap-2">
        <el-select v-model="nuevoProyectoId" placeholder="Elige un proyecto" filterable clearable class="w-96" no-data-text="Todos los proyectos ya tienen flujo propio">
          <el-option v-for="p in proyectosSinFlujo" :key="p.id" :label="textoProyecto(p)" :value="p.id" />
        </el-select>
        <span class="text-sm text-gray-500 flex items-center gap-1"><el-icon><Plus /></el-icon> para darle un flujo propio</span>
      </div>
    </div>
  </StaffLayout>
</template>
