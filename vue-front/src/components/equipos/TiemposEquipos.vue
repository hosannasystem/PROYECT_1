<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Edit, Check, Delete, Top, Bottom } from '@element-plus/icons-vue'
import { guardarTiempos } from '@/api/actividadesControl'
import { porGrupo } from '@/utils/partesEquipos'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Tiempos no productivos» (hoja modelo): ítems de nombre libre (MAQUINARIA,
 * MANO DE OBRA…) con sus subítems (FM FALLAS MECÁNICAS). Los digita Control de
 * proyecto; el área de equipos los ve; el operador los anota en su parte.
 */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  tiempos: { type: Array, default: () => [] },
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado', 'editando'])

const editando = ref(false)
const guardando = ref(false)
const copia = ref([]) // ítems que se editan: [{ clave, nombre, filas }]
const quitar = ref([])
const errores = ref({})
let clave = 0
watch(editando, (v) => emit('editando', v))

const guardados = computed(() => porGrupo(props.tiempos).map(([nombre, filas]) => ({ clave: nombre, nombre, filas })))
const items = computed(() => (editando.value ? copia.value : guardados.value))
// Los avisos vienen por posición en la lista seguida: cuántos subítems hay antes de cada ítem.
const antes = computed(() => { let n = 0; return items.value.map((g) => { const x = n; n += g.filas.length; return x }) })
// Sin el «Ítem 7:» del servidor: cuenta los subítems seguidos y aquí confunde.
const limpio = (t) => t && t.replace(/^Ítem \d+: (.)/, (_, c) => c.toUpperCase())
const err = (i, j, campo) => limpio(errores.value[`filas.${antes.value[i] + j}.${campo}`]?.[0])
const errItem = (i) => errores.value[`item.${i}`]?.[0] || items.value[i].filas.map((_, j) => err(i, j, 'grupo')).find(Boolean)
const errGeneral = computed(() => errores.value.filas?.[0] || errores.value.quitar?.[0] || limpio(Object.entries(errores.value).find(([c]) => c.endsWith('.id'))?.[1]?.[0]))

function empezar() {
  if (editando.value) return
  copia.value = guardados.value.map((g) => ({ clave: ++clave, nombre: g.nombre, filas: g.filas.map((t) => ({ ...t, clave: ++clave })) }))
  quitar.value = []
  editando.value = true
}
function cancelar() {
  errores.value = {}
  editando.value = false
}
const nuevo = () => ({ id: null, codigo: '', nombre: '', activo: true, en_uso: false, clave: ++clave })
function agregarItem() {
  empezar()
  errores.value = {}
  copia.value.push({ clave: ++clave, nombre: '', filas: [nuevo()] })
}
function agregarSubitem(g) {
  errores.value = {}
  g.filas.push(nuevo())
}
async function seguro(texto) {
  try {
    await ElMessageBox.confirm(`${texto} Se aplica al pulsar «Guardar».`, 'Eliminar', { confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning' })
    return true
  } catch {
    return false
  }
}
async function quitarSubitem(g, t) {
  if (t.id && !(await seguro(`¿Eliminar «${t.codigo} ${t.nombre}»?`))) return
  if (t.id) quitar.value.push(t.id)
  errores.value = {}
  g.filas.splice(g.filas.indexOf(t), 1)
}
async function quitarItem(g) {
  const ids = g.filas.map((t) => t.id).filter(Boolean)
  if (ids.length && !(await seguro(`¿Eliminar el ítem «${g.nombre}» y ${ids.length === 1 ? 'su subítem' : `sus ${ids.length} subítems`}?`))) return
  quitar.value.push(...ids)
  errores.value = {}
  copia.value.splice(copia.value.indexOf(g), 1)
}
function mover(arreglo, i, paso) {
  errores.value = {}
  const [x] = arreglo.splice(i, 1)
  arreglo.splice(i + paso, 0, x)
}
/** Lo que el servidor no puede ver: ítems vacíos y dos ítems con el mismo nombre. */
function revisarItems() {
  const vistos = new Set()
  const e = {}
  copia.value.forEach((g, i) => {
    const n = g.nombre.trim().replace(/\s+/g, ' ').toUpperCase()
    if (!g.filas.length) e[`item.${i}`] = ['Agrega por lo menos un subítem (o elimina el ítem).']
    else if (n && vistos.has(n)) e[`item.${i}`] = [`El ítem «${n}» está repetido.`]
    vistos.add(n)
  })
  errores.value = e
  return !Object.keys(e).length
}
async function guardar() {
  if (!revisarItems()) return ElMessage.error('Revisa los ítems marcados en rojo.')
  guardando.value = true
  try {
    const r = await guardarTiempos(props.proyectoId, copia.value.flatMap((g) => g.filas.map(({ id, codigo, nombre, activo }) => ({ id, grupo: g.nombre, codigo, nombre, activo }))), quitar.value)
    editando.value = false
    emit('guardado', r)
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(limpio(errorDe(e, 'No se pudo guardar.')))
  } finally {
    guardando.value = false
  }
}
const usado = (g) => g.filas.some((t) => t.en_uso)
</script>

<template>
  <div class="max-w-5xl" data-lista="tiempos">
    <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900">
      <table class="w-full text-sm" :class="editando ? 'min-w-[720px]' : ''" data-tabla="tiempos-control">
        <thead class="bg-[#8a7a55] text-white text-left">
          <tr>
            <th class="px-3 py-2 w-28">CÓDIGO</th>
            <th class="px-3 py-2">TIEMPO NO PRODUCTIVO</th>
            <th class="px-3 py-2 w-24 text-center">ACTIVO</th>
            <th v-if="editando" class="w-36"></th>
          </tr>
        </thead>
        <tbody>
          <template v-for="(g, i) in items" :key="g.clave">
            <tr class="bg-[#2e75b6] text-white font-semibold" :data-item="i + 1">
              <td class="px-3 py-2 align-top">{{ i + 1 }}</td>
              <td class="px-3 py-2" colspan="2">
                <template v-if="editando">
                  <el-input v-model="g.nombre" maxlength="60" placeholder="Ítem. Ejemplo: MAQUINARIA" data-campo="item" />
                  <div v-if="errItem(i)" class="text-xs mt-1 bg-white text-red-600 rounded px-2 py-0.5 font-normal inline-block" data-error>{{ errItem(i) }}</div>
                </template>
                <template v-else>{{ g.nombre }}</template>
              </td>
              <td v-if="editando" class="px-3 py-2 align-top whitespace-nowrap text-right [&_.el-button]:!ml-1">
                <el-button size="small" :icon="Top" :disabled="i === 0" title="Subir ítem" @click="mover(copia, i, -1)" />
                <el-button size="small" :icon="Bottom" :disabled="i === copia.length - 1" title="Bajar ítem" @click="mover(copia, i, 1)" />
                <el-button size="small" type="danger" :icon="Delete" :disabled="usado(g)" :title="usado(g) ? 'Tiene subítems usados en partes diarios: puedes desactivarlos' : 'Eliminar ítem'" data-boton="quitar-item" @click="quitarItem(g)" />
              </td>
            </tr>
            <tr v-for="(t, j) in g.filas" :key="t.clave ?? t.id" class="border-t border-gray-100 dark:border-gray-800" :data-tiempo="editando ? `${i + 1}.${j + 1}` : t.codigo">
              <template v-if="editando">
                <td class="px-3 py-2 align-top">
                  <el-input v-model="t.codigo" maxlength="5" placeholder="Ej.: FM" data-campo="codigo" />
                  <div v-if="err(i, j, 'codigo')" class="text-xs text-red-500 mt-1" data-error>{{ err(i, j, 'codigo') }}</div>
                </td>
                <td class="px-3 py-2 align-top">
                  <el-input v-model="t.nombre" maxlength="120" placeholder="Subítem. Ejemplo: FALLAS MECÁNICAS" data-campo="nombre" />
                  <div v-if="err(i, j, 'nombre')" class="text-xs text-red-500 mt-1" data-error>{{ err(i, j, 'nombre') }}</div>
                </td>
                <td class="px-3 py-2 align-top text-center"><el-switch v-model="t.activo" data-campo="activo" /></td>
                <td class="px-3 py-2 align-top whitespace-nowrap text-right [&_.el-button]:!ml-1">
                  <el-button size="small" :icon="Top" :disabled="j === 0" title="Subir" @click="mover(g.filas, j, -1)" />
                  <el-button size="small" :icon="Bottom" :disabled="j === g.filas.length - 1" title="Bajar" @click="mover(g.filas, j, 1)" />
                  <el-button size="small" type="danger" plain :icon="Delete" :disabled="t.en_uso" :title="t.en_uso ? 'Ya se usó en partes diarios: puedes desactivarlo' : 'Eliminar'" data-boton="quitar" @click="quitarSubitem(g, t)" />
                </td>
              </template>
              <template v-else>
                <td class="px-3 py-2 font-semibold">{{ t.codigo }}</td>
                <td class="px-3 py-2" :class="{ 'text-gray-400 line-through': !t.activo }">{{ t.nombre }}</td>
                <td class="px-3 py-2 text-center"><el-tag :type="t.activo ? 'success' : 'info'" size="small">{{ t.activo ? 'Sí' : 'No' }}</el-tag></td>
              </template>
            </tr>
            <tr v-if="editando" class="border-t border-gray-100 dark:border-gray-800">
              <td colspan="4" class="px-3 py-2"><el-button size="small" type="success" plain :icon="Plus" :data-agregar-subitem="i + 1" @click="agregarSubitem(g)">Agregar subítem</el-button></td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
    <div v-if="errGeneral" class="text-sm text-red-500 mt-2" data-error>{{ errGeneral }}</div>
    <p class="text-xs text-gray-500 mt-2">
      El operador los anota en su parte diario y el código pasa a ser el estado del equipo. Por defecto el estado es <b>T</b> (trabajando).
      <template v-if="!puedeEditar">Solo para ver: los digita Control de proyecto.</template>
    </p>

    <div v-if="puedeEditar" class="flex flex-wrap gap-2 mt-4 [&_.el-button]:!ml-0">
      <el-button type="success" :icon="Plus" :disabled="guardando" data-boton="agregar-item" @click="agregarItem">Agregar ítem</el-button>
      <el-button v-if="!editando" type="warning" :icon="Edit" data-boton="modificar" @click="empezar">Modificar</el-button>
      <template v-else>
        <el-button type="primary" color="#002060" :icon="Check" :loading="guardando" data-boton="guardar" @click="guardar">Guardar</el-button>
        <el-button :disabled="guardando" data-boton="cancelar" @click="cancelar">Cancelar</el-button>
      </template>
    </div>
  </div>
</template>
