<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Delete, Top, Bottom } from '@element-plus/icons-vue'
import { onBeforeRouteLeave } from 'vue-router'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import {
  listarTerminosOrden, guardarTerminosOrden,
  listarCondicionesPago, guardarCondicionesPago, eliminarCondicionPago,
} from '@/api/ordenes'

/**
 * Logística: términos y condiciones de cada tipo de orden (hoja «Crear
 * términos y condiciones para orden»: Agregar ítem, Editar, Guardar) y la
 * lista de condiciones de pago que se elige al hacer una orden.
 */

// ---------- Términos y condiciones ----------
const tipos = ref([]) // [{ id, nombre, abreviatura, activo, terminos: [texto] }]
const pestana = ref('')
const editando = ref(false)
const borrador = ref([]) // [{ texto }] del tipo elegido mientras se edita
const errores = ref({})
const cargandoTerminos = ref(true)
const guardandoTerminos = ref(false)

const tipoActual = computed(() => tipos.value.find((t) => String(t.id) === pestana.value))

async function cargarTerminos() {
  cargandoTerminos.value = true
  try {
    const r = await listarTerminosOrden()
    tipos.value = r.data
    if (!tipoActual.value && tipos.value.length) pestana.value = String(tipos.value[0].id)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar los términos.')
  } finally {
    cargandoTerminos.value = false
  }
}

function editar() {
  borrador.value = (tipoActual.value?.terminos || []).map((texto) => ({ texto }))
  errores.value = {}
  editando.value = true
}

function agregar() {
  if (!editando.value) editar()
  borrador.value.push({ texto: '' })
}

function quitar(i) {
  borrador.value.splice(i, 1)
  errores.value = {}
}

function mover(i, paso) {
  const j = i + paso
  if (j < 0 || j >= borrador.value.length) return
  const fila = borrador.value.splice(i, 1)[0]
  borrador.value.splice(j, 0, fila)
}

function cancelar() {
  editando.value = false
  borrador.value = []
  errores.value = {}
}

const hayCambios = computed(() => {
  if (!editando.value) return false
  const antes = tipoActual.value?.terminos || []
  const ahora = borrador.value.map((f) => f.texto.trim().toUpperCase())
  return ahora.length !== antes.length || ahora.some((t, i) => t !== antes[i])
})

async function guardarTerminos() {
  guardandoTerminos.value = true
  errores.value = {}
  try {
    const r = await guardarTerminosOrden(tipoActual.value.id, borrador.value.map((f) => f.texto))
    tipos.value = r.data
    editando.value = false
    ElMessage.success('Términos guardados.')
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    errores.value = errs
    ElMessage.error(Object.keys(errs).length ? 'Revisa los puntos marcados.' : e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardandoTerminos.value = false
  }
}

async function cambiarPestana(nueva) {
  if (hayCambios.value) {
    try {
      await ElMessageBox.confirm('Tienes cambios sin guardar en los términos. ¿Salir sin guardar?', 'Cambios sin guardar', {
        confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Seguir editando', type: 'warning',
      })
    } catch {
      // Rechazar la promesa impide cambiar de pestaña.
      throw new Error('seguir editando')
    }
  }
  cancelar()
  return true
}

// ---------- Condiciones de pago ----------
const condiciones = ref([]) // [{ id?, nombre, activo, en_uso }]
const original = ref('[]')
const erroresCond = ref({})
const cargandoCond = ref(true)
const guardandoCond = ref(false)

function ponerCondiciones(data) {
  condiciones.value = data.map((c) => ({ ...c }))
  original.value = JSON.stringify(data.map(({ id, nombre, dias, activo }) => ({ id, nombre, dias, activo })))
  erroresCond.value = {}
}

const condCambiadas = computed(() =>
  JSON.stringify(condiciones.value.map(({ id, nombre, dias, activo }) => ({ id, nombre, dias, activo }))) !== original.value)

async function cargarCondiciones() {
  cargandoCond.value = true
  try {
    ponerCondiciones((await listarCondicionesPago()).data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las condiciones de pago.')
  } finally {
    cargandoCond.value = false
  }
}

function agregarCondicion() {
  condiciones.value.push({ nombre: '', dias: null, activo: true, en_uso: false })
}

async function quitarCondicion(i) {
  const c = condiciones.value[i]
  if (!c.id) {
    condiciones.value.splice(i, 1)
    return
  }
  try {
    await ElMessageBox.confirm(`¿Eliminar la condición «${c.nombre}»?`, 'Eliminar', {
      confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning',
    })
  } catch {
    return
  }
  try {
    const r = await eliminarCondicionPago(c.id)
    // Las filas nuevas sin guardar se mantienen.
    const nuevas = condiciones.value.filter((x) => !x.id)
    ponerCondiciones(r.data)
    condiciones.value.push(...nuevas)
    ElMessage.success('Eliminada.')
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo eliminar.')
  }
}

async function guardarCondiciones() {
  guardandoCond.value = true
  erroresCond.value = {}
  try {
    const filas = condiciones.value.map(({ id, nombre, dias, activo }) => (id ? { id, nombre, dias, activo } : { nombre, dias, activo }))
    ponerCondiciones((await guardarCondicionesPago(filas)).data)
    ElMessage.success('Condiciones de pago guardadas.')
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    erroresCond.value = errs
    ElMessage.error(errs.filas?.[0] || (Object.keys(errs).length ? 'Revisa las filas marcadas.' : e?.response?.data?.message || 'No se pudo guardar.'))
  } finally {
    guardandoCond.value = false
  }
}

onBeforeRouteLeave(async () => {
  if (!hayCambios.value && !condCambiadas.value) return true
  try {
    await ElMessageBox.confirm('Hay cambios sin guardar. ¿Salir sin guardar?', 'Cambios sin guardar', {
      confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Quedarme', type: 'warning',
    })
    return true
  } catch {
    return false
  }
})

onMounted(() => {
  cargarTerminos()
  cargarCondiciones()
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Términos y condiciones</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Lo que va al pie de cada orden, según su tipo, y las condiciones de pago que eliges al hacer una orden. Cada orden
        guarda su copia: si cambias algo aquí, las órdenes ya hechas no cambian.
      </p>
    </div>

    <div class="grid gap-4 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] items-start">
      <!-- Términos y condiciones por tipo de orden -->
      <section v-loading="cargandoTerminos" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4" data-terminos>
        <div class="bg-[#0070c0] text-white font-semibold rounded px-3 py-2 mb-3">CREAR TÉRMINOS Y CONDICIONES PARA ORDEN</div>

        <p v-if="!cargandoTerminos && !tipos.length" class="text-sm text-gray-500">
          Aún no hay tipos de orden. Créalos en «Tipos de orden».
        </p>

        <el-tabs v-else v-model="pestana" :before-leave="cambiarPestana">
          <el-tab-pane v-for="t in tipos" :key="t.id" :name="String(t.id)">
            <template #label>
              <span :data-tab-tipo="t.abreviatura">
                {{ t.nombre }}
                <el-tag v-if="!t.activo" size="small" type="info" class="ml-1">Inactivo</el-tag>
              </span>
            </template>
          </el-tab-pane>
        </el-tabs>

        <template v-if="tipoActual">
          <!-- Vista -->
          <ol v-if="!editando" class="space-y-1.5 text-sm" data-lista>
            <li v-for="(texto, i) in tipoActual.terminos" :key="i" class="flex gap-2">
              <span class="font-medium w-6 text-right shrink-0">{{ i + 1 }}.</span>
              <span class="whitespace-pre-line">{{ texto }}</span>
            </li>
            <li v-if="!tipoActual.terminos.length" class="text-gray-500">
              La orden de {{ tipoActual.nombre.toLowerCase() }} aún no tiene términos. Presiona «Agregar ítem».
            </li>
          </ol>

          <!-- Edición -->
          <div v-else class="space-y-2" data-edicion>
            <div v-for="(fila, i) in borrador" :key="i" class="flex items-start gap-2" :data-fila="i">
              <span class="font-medium w-6 text-right pt-1.5 shrink-0 text-sm">{{ i + 1 }}.</span>
              <div class="flex-1">
                <el-input
                  v-model="fila.texto"
                  type="textarea"
                  :autosize="{ minRows: 1, maxRows: 4 }"
                  maxlength="500"
                  placeholder="Ej.: ADJUNTAR GUÍA DE REMISIÓN"
                  class="mayusculas"
                />
                <div v-if="errores[`terminos.${i}`]" class="text-xs text-red-500 mt-0.5">{{ errores[`terminos.${i}`][0] }}</div>
              </div>
              <el-button :icon="Top" circle size="small" :disabled="i === 0" title="Subir" @click="mover(i, -1)" />
              <el-button :icon="Bottom" circle size="small" :disabled="i === borrador.length - 1" title="Bajar" @click="mover(i, 1)" />
              <el-button :icon="Delete" circle size="small" type="danger" plain title="Quitar" data-quitar @click="quitar(i)" />
            </div>
            <p v-if="!borrador.length" class="text-sm text-gray-500">Sin puntos. Si guardas así, la orden no tendrá términos.</p>
            <div v-if="errores.terminos" class="text-xs text-red-500">{{ errores.terminos[0] }}</div>
          </div>

          <div class="mt-4 flex flex-wrap gap-2">
            <el-button type="primary" :icon="Plus" data-agregar @click="agregar">1. Agregar ítem</el-button>
            <el-button v-if="!editando" type="success" :icon="Edit" data-editar @click="editar">2. Editar</el-button>
            <template v-else>
              <el-button type="warning" :icon="Check" :loading="guardandoTerminos" data-guardar @click="guardarTerminos">3. Guardar</el-button>
              <el-button @click="cancelar">Cancelar</el-button>
            </template>
          </div>
        </template>
      </section>

      <!-- Condiciones de pago -->
      <section v-loading="cargandoCond" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4" data-condiciones>
        <div class="bg-[#0070c0] text-white font-semibold rounded px-3 py-2 mb-3">CONDICIONES DE PAGO</div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">
          Se eligen al hacer cada orden. Una condición que ya se usó no se elimina: pásala a «Inactivo». Los días de crédito (0 si es al
          contado) dan el vencimiento de cada factura en «Programar pagos».
        </p>

        <div class="space-y-2">
          <div v-for="(c, i) in condiciones" :key="c.id || `n${i}`" class="flex items-start gap-2" :data-condicion="i">
            <div class="flex-1">
              <el-input v-model="c.nombre" maxlength="100" placeholder="Ej.: CRÉDITO A 45 DÍAS" class="mayusculas" />
              <div v-if="erroresCond[`filas.${i}.nombre`]" class="text-xs text-red-500 mt-0.5">{{ erroresCond[`filas.${i}.nombre`][0] }}</div>
            </div>
            <div class="w-28">
              <el-input-number v-model="c.dias" :min="0" :max="365" :precision="0" :controls="false" placeholder="Días" class="!w-full" data-dias>
                <template #suffix>días</template>
              </el-input-number>
              <div v-if="erroresCond[`filas.${i}.dias`]" class="text-xs text-red-500 mt-0.5">{{ erroresCond[`filas.${i}.dias`][0] }}</div>
            </div>
            <el-switch v-model="c.activo" inline-prompt active-text="Activo" inactive-text="Inactivo" class="pt-1" style="--el-switch-off-color: #9ca3af" />
            <el-button
              :icon="Delete"
              circle
              size="small"
              type="danger"
              plain
              class="mt-1"
              :disabled="c.en_uso"
              :title="c.en_uso ? 'Ya se usó en una orden' : 'Eliminar'"
              data-eliminar
              @click="quitarCondicion(i)"
            />
          </div>
        </div>

        <div class="mt-4 flex flex-wrap gap-2 items-center">
          <el-button :icon="Plus" data-agregar-condicion @click="agregarCondicion">Agregar</el-button>
          <el-button type="primary" :disabled="!condCambiadas" :loading="guardandoCond" data-guardar-condiciones @click="guardarCondiciones">Guardar</el-button>
          <span v-if="condCambiadas" class="text-sm text-gray-500">Hay cambios sin guardar.</span>
        </div>
      </section>
    </div>
  </EmpleadoLayout>
</template>

<style scoped>
.mayusculas :deep(input),
.mayusculas :deep(textarea) {
  text-transform: uppercase;
}
</style>
