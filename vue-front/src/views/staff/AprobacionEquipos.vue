<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Search, WarningFilled } from '@element-plus/icons-vue'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { verAprobacionEquipos, guardarAprobacionEquipos, guardarCorreoEquipos } from '@/api/equipos'
import { nombreProyecto } from '@/utils/presupuesto'
import { coincideTexto } from '@/utils/texto'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Aprobación de equipos»: el gerente elige, por proyecto o adicional, quién
 * aprueba los partes diarios y las hojas de parada (A, B o C). Se guarda al
 * elegir. Un adicional puede usar la opción de su proyecto principal.
 * También registra a qué correo se envían las actas de inspección.
 */
const PRINCIPAL = 'principal' // valor del select para «la del proyecto principal»
const opciones = ref([])
const proyectos = ref([])
const cargando = ref(true)
const guardando = ref(null) // id del proyecto que se guarda
const buscar = ref('')

const visibles = computed(() => proyectos.value.filter((p) => coincideTexto(nombreProyecto(p), buscar.value)))
const sinElegir = computed(() => proyectos.value.filter((p) => !p.opcion_efectiva).map((p) => p.codigo))

function poner(r) {
  opciones.value = r.opciones
  proyectos.value = r.proyectos
}

onMounted(async () => {
  try {
    poner(await verAprobacionEquipos())
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
})

async function cambiar(proyecto, valor) {
  guardando.value = proyecto.id
  try {
    poner(await guardarAprobacionEquipos(proyecto.id, valor === PRINCIPAL ? null : valor))
    ElMessage.success(valor === PRINCIPAL ? `${proyecto.codigo}: usa la opción de su proyecto principal.` : `${proyecto.codigo}: opción ${valor} guardada.`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = null
  }
}

const correos = ref({}) // lo que se está escribiendo, por proyecto
const errorCorreo = ref({})
async function guardarCorreo(p) {
  const correo = (correos.value[p.id] ?? '').trim()
  guardando.value = p.id
  errorCorreo.value = {}
  try {
    poner(await guardarCorreoEquipos(p.id, correo))
    delete correos.value[p.id]
    ElMessage.success(correo ? `${p.codigo}: correo guardado.` : `${p.codigo}: correo quitado.`)
  } catch (e) {
    errorCorreo.value = { [p.id]: errorDe(e, 'No se pudo guardar.') }
  } finally {
    guardando.value = null
  }
}
const cambioCorreo = (p) => correos.value[p.id] !== undefined && correos.value[p.id].trim() !== (p.correo ?? '')

const elegido = (p) => p.opcion ?? (p.es_adicional ? PRINCIPAL : undefined)
const etiqueta = (o) => `${o.valor}: ${o.pasos.map((p) => p.texto).join(' → ')}`
const fechaHora = (iso) => new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
</script>

<template>
  <StaffLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Aprobación de equipos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Elige, según el tamaño de cada proyecto, quién aprueba los <b>partes diarios</b> y las <b>hojas de parada</b>. Siempre los realiza el operador o conductor. Registra también el <b>correo de equipos</b>: ahí llegarán las actas de inspección en PDF.
      </p>
    </div>

    <div v-loading="cargando">
      <div class="overflow-x-auto mb-4 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 max-w-3xl">
        <table class="w-full text-sm" data-opciones>
          <thead class="bg-[#002060] text-white text-left">
            <tr>
              <th class="px-3 py-2">Opción</th>
              <th class="px-3 py-2">Realiza</th>
              <th class="px-3 py-2">Aprueba primero</th>
              <th class="px-3 py-2">Aprueba después</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="o in opciones" :key="o.valor" class="border-t border-gray-100 dark:border-gray-800">
              <td class="px-3 py-2 font-semibold">{{ o.valor }}</td>
              <td class="px-3 py-2">Operador</td>
              <td class="px-3 py-2">{{ o.pasos[0].texto }}</td>
              <td class="px-3 py-2">{{ o.pasos[1]?.texto || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <el-alert v-if="sinElegir.length" class="mb-3" type="warning" show-icon :closable="false" :title="`Falta elegir la opción en: ${sinElegir.join(', ')}.`" data-alerta="sin-elegir" />

      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar proyecto" class="w-full sm:w-80 mb-3" data-buscar />

      <el-table :data="visibles" border size="small" empty-text="No hay proyectos." data-tabla>
        <el-table-column label="Proyecto" min-width="230">
          <template #default="{ row }">
            <div :class="row.es_adicional ? 'pl-4' : ''" :data-proyecto="row.codigo">
              <b>{{ row.codigo }}</b> — {{ row.nombre }}
              <el-tag v-if="row.es_adicional" size="small" type="info" class="ml-1">adicional de {{ row.padre_codigo }}</el-tag>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Quién aprueba" min-width="300">
          <template #default="{ row }">
            <el-select
              :model-value="elegido(row)"
              :loading="guardando === row.id"
              :disabled="guardando !== null"
              placeholder="Elige A, B o C"
              class="w-full"
              :data-opcion="row.codigo"
              @change="(v) => cambiar(row, v)"
            >
              <el-option v-if="row.es_adicional" :value="PRINCIPAL" :label="`La misma de ${row.padre_codigo}`" />
              <el-option v-for="o in opciones" :key="o.valor" :value="o.valor" :label="etiqueta(o)" />
            </el-select>
            <div v-if="row.actualizado_nombre" class="text-[11px] text-gray-400 mt-1">Cambiado por {{ row.actualizado_nombre }} · {{ fechaHora(row.actualizado_en) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Correo de equipos (actas)" min-width="270">
          <template #default="{ row }">
            <div class="flex gap-1.5">
              <el-input :model-value="correos[row.id] ?? row.correo ?? ''" maxlength="150" :placeholder="row.correo_principal || 'equipos@empresa.com'" :data-correo="row.codigo" @update:model-value="(v) => (correos[row.id] = v)" @keyup.enter="cambioCorreo(row) && guardarCorreo(row)" />
              <el-button v-if="cambioCorreo(row)" type="primary" :loading="guardando === row.id" :data-guardar-correo="row.codigo" @click="guardarCorreo(row)">Guardar</el-button>
            </div>
            <div v-if="errorCorreo[row.id]" class="text-xs text-red-500 mt-1" data-error-correo>{{ errorCorreo[row.id] }}</div>
            <div v-else-if="!row.correo && row.correo_principal" class="text-[11px] text-gray-400 mt-1">Vacío: usa el de {{ row.padre_codigo }}.</div>
          </template>
        </el-table-column>
        <el-table-column label="Personas que aprobarían hoy" min-width="280">
          <template #default="{ row }">
            <div :data-personas="row.codigo">
              <span v-if="!row.pasos.length" class="text-gray-400">Todavía sin opción.</span>
              <div v-for="(p, i) in row.pasos" :key="p.texto">
                {{ i + 1 }}. {{ p.texto }}:
                <b v-if="p.personas.length" class="font-medium">{{ p.personas.join(', ') }}</b>
                <span v-else class="text-amber-600 dark:text-amber-400"><el-icon class="align-middle"><WarningFilled /></el-icon> nadie con acceso</span>
              </div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="Quién digita los equipos" min-width="170">
          <template #default="{ row }">
            <span :data-digita="row.codigo">{{ row.tiene_asistente ? 'Asistente del jefe de equipos' : 'Jefe de equipos (sin asistente)' }}</span>
          </template>
        </el-table-column>
      </el-table>
    </div>
  </StaffLayout>
</template>
