<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Plus, View, Right } from '@element-plus/icons-vue'
import { opcionesInventarioFinal, listarInventariosFinales, crearInventarioFinal } from '@/api/inventarioFinal'
import { ESTADO_TIPO } from '@/utils/inventarioFinal'
import { fechaHora } from '@/utils/requerimiento'

/**
 * Lista de inventarios finales que ve quien entra. El responsable de un
 * almacén de obra ve además sus almacenes, con «Elaborar inventario» (o
 * «Continuar» si ya tiene uno en curso).
 */
const props = defineProps({
  actor: { type: String, default: 'empleado' }, // 'empleado' | 'staff'
  rutaDetalle: { type: String, required: true }, // nombre de la ruta del detalle (param id)
  elaborar: { type: Boolean, default: false }, // muestra mis almacenes y «Elaborar inventario»
  vacio: { type: String, default: 'Todavía no hay inventarios finales.' },
})

const router = useRouter()
const cargando = ref(true)
const lista = ref([])
const opciones = ref({ almacenes: [], tipos: [] })
const soloPendientes = ref(false) // solo los que me toca revisar, recibir o corregir

const crear = reactive({ visible: false, guardando: false, almacen: null, tipo: 'final', motivo: 'TÉRMINO DE PROYECTO', nuevo_responsable_id: null, errores: {} })

async function cargar() {
  cargando.value = true
  try {
    const [l, o] = await Promise.all([
      listarInventariosFinales(props.actor, soloPendientes.value ? { pendientes: 1 } : {}),
      props.elaborar ? opcionesInventarioFinal() : Promise.resolve(null),
    ])
    lista.value = l.data
    if (o) opciones.value = o
  } catch {
    ElMessage.error('No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}

function abrir(id) {
  router.push({ name: props.rutaDetalle, params: { id } })
}

function elaborar(almacen) {
  Object.assign(crear, { visible: true, guardando: false, almacen, tipo: 'final', motivo: 'TÉRMINO DE PROYECTO', nuevo_responsable_id: null, errores: {} })
}

function alCambiarTipo(t) {
  if (t === 'final' && !crear.motivo) crear.motivo = 'TÉRMINO DE PROYECTO'
  if (t === 'transferencia' && crear.motivo === 'TÉRMINO DE PROYECTO') crear.motivo = ''
}

const sinCandidatos = computed(() => crear.tipo === 'transferencia' && !crear.almacen?.candidatos?.length)

async function confirmarCrear() {
  crear.guardando = true
  crear.errores = {}
  try {
    const { data } = await crearInventarioFinal({
      almacen_id: crear.almacen.id,
      tipo: crear.tipo,
      motivo: crear.motivo,
      nuevo_responsable_id: crear.tipo === 'transferencia' ? crear.nuevo_responsable_id : null,
    })
    crear.visible = false
    ElMessage.success('Inventario creado con el stock actual del almacén.')
    abrir(data.id)
  } catch (e) {
    if (e?.response?.status === 422) {
      crear.errores = Object.fromEntries(Object.entries(e.response.data.errors || {}).map(([k, v]) => [k, v[0]]))
      if (crear.errores.almacen) ElMessage.error(crear.errores.almacen)
    } else {
      ElMessage.error(e?.response?.data?.message || 'No se pudo crear el inventario.')
    }
  } finally {
    crear.guardando = false
  }
}

onMounted(cargar)
defineExpose({ cargar })
</script>

<template>
  <div>
    <!-- Mis almacenes (responsable) -->
    <div v-if="elaborar && !cargando" class="mb-5" data-mis-almacenes>
      <el-alert
        v-if="!opciones.almacenes.length"
        type="info"
        show-icon
        :closable="false"
        title="No eres responsable de ningún almacén de obra abierto. El inventario final lo elabora el responsable del almacén."
      />
      <div v-else class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div
          v-for="a in opciones.almacenes"
          :key="a.id"
          class="bg-white dark:bg-gray-900 rounded-xl ring-1 ring-gray-200 dark:ring-gray-800 p-4 flex flex-col gap-2"
          :data-almacen="a.codigo"
        >
          <div>
            <div class="font-semibold text-brand-primary dark:text-white">{{ a.codigo }} · {{ a.nombre }}</div>
            <div class="text-xs text-gray-500">Proyecto {{ a.proyecto?.codigo }} — {{ a.proyecto?.nombre }}</div>
          </div>
          <div class="mt-auto">
            <el-button v-if="a.inventario_abierto_id" type="warning" plain :icon="Right" data-continuar @click="abrir(a.inventario_abierto_id)">
              Continuar el inventario en curso
            </el-button>
            <el-button v-else type="primary" :icon="Plus" data-elaborar @click="elaborar(a)">Elaborar inventario</el-button>
          </div>
        </div>
      </div>
    </div>

    <div class="flex items-center gap-2 mb-2">
      <el-switch v-model="soloPendientes" data-solo-pendientes @change="cargar" />
      <span class="text-sm text-gray-600 dark:text-gray-300">Solo los que me toca atender</span>
    </div>
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table :data="lista" v-loading="cargando" border class="tabla-inv" :empty-text="vacio" data-lista-inventarios>
        <el-table-column label="N.º" width="60" align="center">
          <template #default="{ row }">{{ row.numero }}</template>
        </el-table-column>
        <el-table-column label="Almacén" min-width="170">
          <template #default="{ row }">
            <div class="font-medium">{{ row.almacen.codigo }}</div>
            <div class="text-xs text-gray-500">{{ row.almacen.nombre }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Proyecto" width="110">
          <template #default="{ row }">{{ row.proyecto?.codigo }}</template>
        </el-table-column>
        <el-table-column label="Tipo" width="140">
          <template #default="{ row }">
            <div class="font-medium">{{ row.tipo_texto }}</div>
            <div v-if="row.nuevo_responsable_nombre" class="text-xs text-gray-500">a {{ row.nuevo_responsable_nombre }}</div>
          </template>
        </el-table-column>
        <el-table-column label="Motivo" min-width="150" prop="motivo" />
        <el-table-column label="Elaborado por" min-width="140" prop="responsable_nombre" />
        <el-table-column label="Materiales" width="100" align="center" prop="items_count" />
        <el-table-column label="Creado" width="150">
          <template #default="{ row }">{{ fechaHora(row.creado_en).texto }}</template>
        </el-table-column>
        <el-table-column label="Estado" width="190">
          <template #default="{ row }">
            <el-tag :type="ESTADO_TIPO[row.estado]" size="small">{{ row.estado_texto }}</el-tag>
            <div v-if="row.acciones.revisar" class="text-xs text-amber-600 mt-1">Te toca revisarlo</div>
            <div v-else-if="row.acciones.recibir" class="text-xs text-amber-600 mt-1">Te toca recibirlo</div>
            <div v-else-if="row.acciones.editar && row.estado === 'observado'" class="text-xs text-red-500 mt-1">Devuelto: corrígelo</div>
          </template>
        </el-table-column>
        <el-table-column label="" width="90" align="center" fixed="right">
          <template #default="{ row }">
            <el-button size="small" type="primary" plain :icon="View" data-ver @click="abrir(row.id)">Ver</el-button>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <el-dialog v-model="crear.visible" title="Elaborar inventario" width="520px" append-to-body data-dialogo-crear>
      <div v-if="crear.almacen" class="text-sm mb-4">
        Almacén <b>{{ crear.almacen.codigo }}</b> · {{ crear.almacen.nombre }}. Las cantidades se toman del stock actual; luego escribes el estado y la condición de cada material.
      </div>
      <el-form label-position="top">
        <el-form-item label="Tipo de inventario">
          <el-radio-group v-model="crear.tipo" data-tipo @change="alCambiarTipo">
            <el-radio value="final">1. FINAL (cierra el almacén)</el-radio>
            <el-radio value="transferencia">2. TRANSFERENCIA (pasa a otro almacenero)</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item v-if="crear.tipo === 'transferencia'" label="Nuevo almacenero" :error="crear.errores.nuevo_responsable_id">
          <el-select v-model="crear.nuevo_responsable_id" filterable placeholder="Elegir" class="w-full" data-nuevo :no-data-text="'Nadie más del proyecto puede quedar a cargo.'">
            <el-option v-for="c in crear.almacen?.candidatos || []" :key="c.id" :label="c.nombre_completo" :value="c.id">
              <div class="flex items-baseline gap-2">
                <span class="font-medium">{{ c.nombre_completo }}</span>
                <span class="text-xs text-gray-500">{{ c.area }}</span>
                <span v-if="!c.tiene_acceso" class="text-xs text-amber-600 ml-auto">Sin acceso al sistema</span>
              </div>
            </el-option>
          </el-select>
          <div v-if="sinCandidatos" class="text-xs text-amber-600 mt-1 leading-tight">
            Nadie más del proyecto tiene un área con el módulo Almacén. Pide al gerente que lo registre.
          </div>
        </el-form-item>
        <el-form-item label="Motivo" :error="crear.errores.motivo">
          <el-input v-model="crear.motivo" maxlength="200" placeholder="Ej.: TÉRMINO DE PROYECTO o RENUNCIA" data-motivo @input="crear.motivo = crear.motivo.toUpperCase()" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="crear.visible = false">Cancelar</el-button>
        <el-button type="primary" :loading="crear.guardando" data-crear @click="confirmarCrear">Crear inventario</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-inv {
  --el-table-header-bg-color: #bfbfbf;
  --el-table-header-text-color: #111827;
}
.tabla-inv :deep(.el-table__header th.el-table__cell) {
  background-color: #bfbfbf !important;
  color: #111827;
  font-weight: 700;
}
</style>
