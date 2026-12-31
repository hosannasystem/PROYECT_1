<script setup>
import { ref, computed, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Close, Lock } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { listarAreas, crearArea, renombrarArea, cambiarEstadoArea, cambiarModulosArea, cambiarCodigoArea } from '@/api/areas'

/**
 * Áreas de la empresa en dos listas separadas: corporativas (oficina
 * central) y de proyecto (una sola lista para todas las obras).
 * No se borran: se desactivan. «Gerente general» es del sistema.
 * Cada área marca los módulos que usa: eso decide qué ven sus empleados
 * al entrar al sistema.
 */
const LISTAS = [
  { tipo: 'corporativo', titulo: 'Áreas corporativas', ayuda: 'Oficina central.' },
  { tipo: 'proyecto', titulo: 'Áreas de proyecto', ayuda: 'Sirven para todos los proyectos y adicionales.' },
]

const areas = ref([])
const modulos = ref([]) // catálogo: [{ valor, texto }]
const soloProyecto = ref([]) // módulos que no puede usar un área corporativa
const soloCorporativo = ref([]) // y los que no puede usar una de proyecto
const guardandoModulo = ref(null) // 'areaId:modulo' mientras se guarda
const cargando = ref(true)
const nuevoNombre = reactive({ corporativo: '', proyecto: '' })
const errorNuevo = reactive({ corporativo: '', proyecto: '' })
const agregando = reactive({ corporativo: false, proyecto: false })
const renombrando = ref(null) // { id, nombre, error }

const deTipo = (tipo) => areas.value.filter((a) => a.tipo === tipo).sort((a, b) => b.del_sistema - a.del_sistema || a.codigo - b.codigo)
const modulosDe = (tipo) => modulos.value.filter((m) => !(tipo === 'proyecto' ? soloCorporativo : soloProyecto).value.includes(m.valor))
const formatoCodigo = (n) => String(n ?? '').padStart(4, '0')
const activas = (tipo) => deTipo(tipo).filter((a) => a.activo).length

async function cargar() {
  cargando.value = true
  try {
    const respuesta = await listarAreas()
    areas.value = respuesta.data
    modulos.value = respuesta.modulos || []
    soloProyecto.value = respuesta.modulos_solo_proyecto || []
    soloCorporativo.value = respuesta.modulos_solo_corporativo || []
  } catch {
    ElMessage.error('No se pudo cargar la lista de áreas.')
  } finally {
    cargando.value = false
  }
}

function reemplazar(area) {
  const i = areas.value.findIndex((a) => a.id === area.id)
  if (i >= 0) areas.value[i] = area
  else areas.value.push(area)
}

const mensajeDe = (e, porDefecto) => e?.response?.data?.errors?.nombre?.[0] || e?.response?.data?.message || porDefecto

async function agregar(tipo) {
  errorNuevo[tipo] = ''
  if (!nuevoNombre[tipo].trim()) {
    errorNuevo[tipo] = 'Escribe el nombre del área.'
    return
  }
  agregando[tipo] = true
  try {
    const { data } = await crearArea(tipo, nuevoNombre[tipo])
    reemplazar(data)
    nuevoNombre[tipo] = ''
    ElMessage.success(`Área «${data.nombre}» agregada.`)
  } catch (e) {
    errorNuevo[tipo] = mensajeDe(e, 'No se pudo agregar el área.')
  } finally {
    agregando[tipo] = false
  }
}

function empezarRenombrar(area) {
  renombrando.value = { id: area.id, nombre: area.nombre, error: '' }
}

async function guardarNombre(area) {
  const r = renombrando.value
  if (!r.nombre.trim()) {
    r.error = 'Escribe el nombre del área.'
    return
  }
  if (r.nombre.trim() === area.nombre) {
    renombrando.value = null
    return
  }
  try {
    const { data } = await renombrarArea(area.id, r.nombre)
    reemplazar(data)
    renombrando.value = null
    ElMessage.success('Nombre actualizado.')
  } catch (e) {
    r.error = mensajeDe(e, 'No se pudo renombrar el área.')
  }
}

async function alternarEstado(area) {
  const activar = !area.activo
  try {
    await ElMessageBox.confirm(
      activar
        ? `¿Activar el área «${area.nombre}»? Volverá a aparecer al registrar empleados.`
        : `¿Desactivar el área «${area.nombre}»? Ya no aparecerá al registrar empleados nuevos; quienes estuvieron en ella conservan su historia.`,
      activar ? 'Activar área' : 'Desactivar área',
      { confirmButtonText: activar ? 'Activar' : 'Desactivar', cancelButtonText: 'Cancelar', type: activar ? 'info' : 'warning' }
    )
  } catch {
    return
  }
  try {
    const { data } = await cambiarEstadoArea(area.id, activar)
    reemplazar(data)
    ElMessage.success(activar ? 'Área activada.' : 'Área desactivada.')
  } catch (e) {
    ElMessage.error(mensajeDe(e, 'No se pudo cambiar el estado.'))
  }
}

/** El código va en el número del requerimiento (0001-0007-2026). */
async function cambiarCodigo(area) {
  let valor
  try {
    ;({ value: valor } = await ElMessageBox.prompt(
      `Código del área «${area.nombre}». Va en el número de sus requerimientos (ej.: 0001-${formatoCodigo(area.codigo)}-2026). Los requerimientos ya creados conservan su número.`,
      'Cambiar código',
      {
        confirmButtonText: 'Guardar',
        cancelButtonText: 'Cancelar',
        inputValue: String(area.codigo),
        inputPattern: /^\d{1,4}$/,
        inputErrorMessage: 'Escribe un número de 1 a 9999.',
      }
    ))
  } catch {
    return
  }
  if (Number(valor) === area.codigo) return
  try {
    const { data } = await cambiarCodigoArea(area.id, Number(valor))
    reemplazar(data)
    ElMessage.success(`Código de «${data.nombre}»: ${formatoCodigo(data.codigo)}.`)
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.codigo?.[0] || mensajeDe(e, 'No se pudo cambiar el código.'))
  }
}

async function alternarModulo(area, modulo, marcado) {
  const nuevos = marcado ? [...(area.modulos || []), modulo.valor] : (area.modulos || []).filter((m) => m !== modulo.valor)
  guardandoModulo.value = `${area.id}:${modulo.valor}`
  try {
    const { data } = await cambiarModulosArea(area.id, nuevos)
    reemplazar(data)
    ElMessage.success(marcado ? `«${area.nombre}» ahora usa el módulo ${modulo.texto}.` : `«${area.nombre}» ya no usa el módulo ${modulo.texto}.`)
  } catch (e) {
    ElMessage.error(mensajeDe(e, 'No se pudo guardar el cambio.'))
  } finally {
    guardandoModulo.value = null
  }
}

onMounted(cargar)
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Áreas</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Áreas de trabajo de tu empresa. Las áreas no se borran: si una ya no se usa, desactívala.
        Marca los <strong>módulos</strong> que usa cada área: sus empleados los verán al entrar al sistema.
        El número gris (<span class="font-mono">0007</span>) es el <strong>código</strong> del área: va en el número de sus requerimientos.
      </p>
    </div>

    <div v-loading="cargando" class="grid grid-cols-1 xl:grid-cols-2 gap-4">
      <section
        v-for="lista in LISTAS"
        :key="lista.tipo"
        class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden flex flex-col"
      >
        <header class="px-4 py-3 bg-[#002060] text-white flex items-baseline justify-between gap-2">
          <div>
            <h3 class="font-semibold">{{ lista.titulo }}</h3>
            <p class="text-xs text-white/70">{{ lista.ayuda }}</p>
          </div>
          <span class="text-xs text-white/80 shrink-0">{{ activas(lista.tipo) }} activas</span>
        </header>

        <ul class="divide-y divide-gray-100 dark:divide-gray-800 flex-1">
          <li v-for="(area, i) in deTipo(lista.tipo)" :key="area.id" class="px-4 py-2 flex flex-wrap items-center gap-x-3 gap-y-2 min-h-12">
            <span class="w-6 text-right text-xs text-gray-400 shrink-0">{{ i + 1 }}</span>
            <el-tooltip content="Código del área (va en el número del requerimiento). Clic para cambiarlo." placement="top">
              <button type="button" class="font-mono text-xs px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:ring-1 hover:ring-brand-primary shrink-0" @click="cambiarCodigo(area)">
                {{ formatoCodigo(area.codigo) }}
              </button>
            </el-tooltip>

            <!-- Renombrando -->
            <div v-if="renombrando?.id === area.id" class="flex-1 min-w-0">
              <div class="flex items-center gap-2">
                <el-input v-model="renombrando.nombre" maxlength="100" size="small" @keyup.enter="guardarNombre(area)" @keyup.esc="renombrando = null" />
                <el-button size="small" type="primary" :icon="Check" circle @click="guardarNombre(area)" />
                <el-button size="small" :icon="Close" circle @click="renombrando = null" />
              </div>
              <div v-if="renombrando.error" class="text-xs text-red-500 mt-1">{{ renombrando.error }}</div>
            </div>

            <!-- Normal -->
            <template v-else>
              <span class="flex-1 min-w-[9rem] truncate" :class="{ 'text-gray-400 line-through': !area.activo }" :title="area.nombre">{{ area.nombre }}</span>
              <template v-if="!area.del_sistema">
                <el-checkbox
                  v-for="m in modulosDe(area.tipo)"
                  :key="m.valor"
                  :model-value="(area.modulos || []).includes(m.valor)"
                  :disabled="guardandoModulo === `${area.id}:${m.valor}`"
                  size="small"
                  border
                  class="!mr-0"
                  @change="(v) => alternarModulo(area, m, v)"
                >
                  {{ m.texto }}
                </el-checkbox>
              </template>
              <el-tag v-if="area.del_sistema" size="small" type="info"><el-icon class="mr-1 align-middle"><Lock /></el-icon>Del sistema</el-tag>
              <template v-else>
                <el-tag v-if="!area.activo" size="small" type="info">Inactiva</el-tag>
                <el-tooltip content="Renombrar" placement="top">
                  <el-button size="small" :icon="Edit" circle @click="empezarRenombrar(area)" />
                </el-tooltip>
                <el-button size="small" :type="area.activo ? 'danger' : 'success'" plain @click="alternarEstado(area)">
                  {{ area.activo ? 'Desactivar' : 'Activar' }}
                </el-button>
              </template>
            </template>
          </li>
        </ul>

        <footer class="px-4 py-3 border-t border-gray-100 dark:border-gray-800 bg-gray-50/60 dark:bg-gray-900">
          <div class="flex gap-2">
            <el-input
              v-model="nuevoNombre[lista.tipo]"
              maxlength="100"
              :placeholder="lista.tipo === 'corporativo' ? 'Nueva área corporativa…' : 'Nueva área de proyecto…'"
              @keyup.enter="agregar(lista.tipo)"
            />
            <el-button type="primary" :icon="Plus" :loading="agregando[lista.tipo]" @click="agregar(lista.tipo)">Agregar</el-button>
          </div>
          <div v-if="errorNuevo[lista.tipo]" class="text-xs text-red-500 mt-1">{{ errorNuevo[lista.tipo] }}</div>
        </footer>
      </section>
    </div>
  </StaffLayout>
</template>
