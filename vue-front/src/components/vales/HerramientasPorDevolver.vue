<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Search, Refresh, Download } from '@element-plus/icons-vue'
import { porDevolverArea } from '@/api/valesSalida'
import { porDevolverAlmacen } from '@/api/valesDespacho'
import { porDevolverTrabajador } from '@/api/trabajadores'
import { fechaCorta } from '@/utils/requerimiento'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * «Herramientas por devolver», por persona (trabajador o staff): lo que cada una tiene en su
 * poder de los vales de salida RETORNABLES (entregado menos lo ya recibido
 * de vuelta), con lo que está en trámite y los días de atraso.
 * quien: 'area' (sus vales; puede hacer el vale de entrada), 'almacen'
 * (sus almacenes), 'rrhh' / 'staff' (un trabajador: prop trabajadorId),
 * 'consulta' (solo ver: cargarFn trae los datos y excelFn el Excel).
 */
const props = defineProps({
  quien: { type: String, default: 'area' },
  trabajadorId: { type: Number, default: null },
  almacenes: { type: Array, default: () => [] },
  cargarFn: { type: Function, default: null },
  excelFn: { type: Function, default: null },
})
const router = useRouter()

const grupos = ref([])
const totales = ref({ trabajadores: 0, herramientas: 0, por_devolver: 0, en_tramite: 0, vencidas: 0 })
const hoy = ref('')
const buscar = ref('')
const vencidas = ref(false)
const almacenId = ref(null)
const cargando = ref(false)
const unTrabajador = computed(() => !!props.trabajadorId)
// Con pocas personas se ven abiertos.
const abiertos = computed(() => (unTrabajador.value || grupos.value.length <= 5 ? grupos.value.map((g) => g.persona) : []))

const num = (n) => Number(n || 0).toLocaleString('es-PE', { maximumFractionDigits: 3 })

const filtros = () => ({ buscar: buscar.value.trim() || undefined, vencidas: vencidas.value ? 1 : undefined, almacen_id: almacenId.value || undefined })

const descargando = ref(false)
async function descargar() {
  descargando.value = true
  try {
    descargarArchivo(await props.excelFn(filtros()), 'herramientas-por-devolver.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    descargando.value = false
  }
}

async function cargar() {
  cargando.value = true
  const params = filtros()
  try {
    const r = props.cargarFn ? await props.cargarFn(params)
      : props.quien === 'almacen' ? await porDevolverAlmacen(params)
        : props.trabajadorId ? await porDevolverTrabajador(props.quien === 'staff' ? 'staff' : 'empleado', props.trabajadorId, params)
          : await porDevolverArea(params)
    grupos.value = r.data
    totales.value = r.totales
    hoy.value = r.hoy
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la lista.')
  } finally {
    cargando.value = false
  }
}
let espera
watch(buscar, () => {
  clearTimeout(espera)
  espera = setTimeout(cargar, 350)
})
watch([vencidas, almacenId], cargar)
watch(() => props.trabajadorId, cargar)

const devolver = (f) => router.push({ name: 'empleado-vale-entrada-nuevo', query: { salida: f.vale_salida_id } })

onMounted(cargar)
</script>

<template>
  <div data-por-devolver-vista>
    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-input v-if="!unTrabajador" v-model="buscar" :prefix-icon="Search" clearable placeholder="Persona, herramienta, código o N.° de vale" style="width: 300px" data-buscar-pendiente />
      <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable :placeholder="quien === 'consulta' ? 'Todos los almacenes' : 'Todos mis almacenes'" style="width: 200px" data-filtro-almacen>
        <el-option v-for="a in almacenes" :key="a.id" :value="a.id" :label="`${a.codigo} — ${a.nombre}`" />
      </el-select>
      <el-checkbox v-model="vencidas" data-solo-vencidas>Solo vencidas</el-checkbox>
      <div class="flex-1" />
      <el-button :icon="Refresh" :loading="cargando" @click="cargar">Actualizar</el-button>
      <el-button v-if="excelFn" :icon="Download" :loading="descargando" :disabled="!grupos.length" data-boton="excel-por-devolver" @click="descargar">Excel</el-button>
    </div>

    <div class="flex flex-wrap gap-2 mb-3 text-sm" data-totales>
      <el-tag v-if="!unTrabajador" type="info" effect="plain">{{ totales.trabajadores }} persona(s)</el-tag>
      <el-tag type="info" effect="plain">{{ totales.herramientas }} herramienta(s) · {{ num(totales.por_devolver + totales.en_tramite) }} en su poder</el-tag>
      <el-tag v-if="totales.en_tramite > 0" type="warning" effect="plain" data-total-tramite>{{ num(totales.en_tramite) }} en trámite de devolución</el-tag>
      <el-tag :type="totales.vencidas ? 'danger' : 'success'" effect="plain" data-total-vencidas>{{ totales.vencidas ? `${totales.vencidas} vencida(s)` : 'Ninguna vencida' }}</el-tag>
    </div>

    <el-table v-loading="cargando" :data="grupos" row-key="persona" :expand-row-keys="abiertos" border size="small"
      :empty-text="vencidas ? 'No hay herramientas vencidas.' : 'Nadie tiene herramientas por devolver.'" data-tabla="por-devolver">
      <el-table-column type="expand">
        <template #default="{ row: g }">
          <div class="px-3 py-2">
            <el-table :data="g.filas" border size="small" :data-detalle="g.codigo">
              <el-table-column label="Vale de salida" width="95">
                <template #default="{ row: f }">
                  <strong>{{ f.vale_numero }}</strong>
                  <div class="text-xs text-gray-500">Ítem {{ f.item }}</div>
                </template>
              </el-table-column>
              <el-table-column v-if="quien !== 'area' || unTrabajador" label="Área · obra" min-width="120">
                <template #default="{ row: f }">{{ f.area }} · {{ f.proyecto }} <span class="text-xs text-gray-500">({{ f.almacen }})</span></template>
              </el-table-column>
              <el-table-column label="Herramienta" min-width="170">
                <template #default="{ row: f }">
                  <span v-if="f.codigo" class="text-xs text-gray-500">{{ f.codigo }} · </span>{{ f.descripcion }}
                  <el-tag v-if="f.es_reposicion" size="small" type="warning" effect="plain" class="ml-1">Reposición</el-tag>
                </template>
              </el-table-column>
              <el-table-column label="U.M." prop="unidad" width="55" />
              <el-table-column label="Cód. inv." width="90">
                <template #default="{ row: f }">{{ f.codigo_inventario || '—' }}</template>
              </el-table-column>
              <el-table-column label="Entregado el" width="92">
                <template #default="{ row: f }">{{ fechaCorta(f.fecha_entrega) }}</template>
              </el-table-column>
              <el-table-column label="Devolver el" width="92">
                <template #default="{ row: f }"><span :class="{ 'text-red-600 font-semibold': f.dias_atraso > 0 }">{{ fechaCorta(f.fecha_devolucion) }}</span></template>
              </el-table-column>
              <el-table-column label="Recibió" width="70" align="right">
                <template #default="{ row: f }">{{ num(f.entregado) }}</template>
              </el-table-column>
              <el-table-column label="Devolvió" width="72" align="right">
                <template #default="{ row: f }">{{ num(f.devuelto) }}</template>
              </el-table-column>
              <el-table-column label="En trámite" width="78" align="right">
                <template #default="{ row: f }"><span :class="{ 'text-amber-600': f.en_tramite > 0 }">{{ num(f.en_tramite) }}</span></template>
              </el-table-column>
              <el-table-column label="Por devolver" width="88" align="right">
                <template #default="{ row: f }"><strong :data-fila-pendiente="`${f.trabajador_codigo}-${f.vale_numero}-${f.item}`">{{ num(f.por_devolver) }}</strong></template>
              </el-table-column>
              <el-table-column label="Atraso" width="80" align="center">
                <template #default="{ row: f }">
                  <el-tag v-if="f.dias_atraso > 0" type="danger" size="small" :data-atraso="`${f.trabajador_codigo}-${f.item}`">{{ f.dias_atraso }} día(s)</el-tag>
                  <span v-else class="text-xs text-gray-400">—</span>
                </template>
              </el-table-column>
              <el-table-column v-if="quien === 'area'" label="" width="105" align="center">
                <template #default="{ row: f }">
                  <el-tooltip placement="left"
                    :content="!f.almacen_activo ? 'El almacén no está activo.' : f.por_devolver <= 0 ? 'Ya está todo en trámite de devolución.' : 'Hacer el vale de entrada de este vale de salida.'">
                    <span>
                      <el-button size="small" type="primary" plain :disabled="!f.almacen_activo || f.por_devolver <= 0" :data-hacer-entrada="`${f.trabajador_codigo}-${f.vale_numero}-${f.item}`" @click="devolver(f)">
                        Devolver
                      </el-button>
                    </span>
                  </el-tooltip>
                </template>
              </el-table-column>
            </el-table>
          </div>
        </template>
      </el-table-column>
      <el-table-column label="Código" width="80">
        <template #default="{ row: g }"><strong :data-trabajador="g.codigo">{{ g.codigo }}</strong></template>
      </el-table-column>
      <el-table-column label="Responsable" min-width="200">
        <template #default="{ row: g }">
          {{ g.nombre }}
          <el-tag v-if="g.es_staff" size="small" effect="plain" class="ml-1" :data-staff="g.codigo">Staff</el-tag>
          <el-tag v-if="!g.activo" size="small" type="info" class="ml-1" :data-inactivo="g.codigo">Inactivo</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="Obra" width="100">
        <template #default="{ row: g }">{{ g.proyectos.join(', ') }}</template>
      </el-table-column>
      <el-table-column label="Vales" prop="vales" width="65" align="center" />
      <el-table-column label="Herramientas" prop="herramientas" width="100" align="center" />
      <el-table-column label="En su poder" width="95" align="right">
        <template #default="{ row: g }"><span :data-tiene="g.codigo">{{ num(g.tiene) }}</span></template>
      </el-table-column>
      <el-table-column label="En trámite" width="90" align="right">
        <template #default="{ row: g }"><span :class="{ 'text-amber-600': g.en_tramite > 0 }" :data-tramite="g.codigo">{{ num(g.en_tramite) }}</span></template>
      </el-table-column>
      <el-table-column label="Por devolver" width="95" align="right">
        <template #default="{ row: g }"><strong :data-pendiente="g.codigo">{{ num(g.por_devolver) }}</strong></template>
      </el-table-column>
      <el-table-column label="Atraso" width="150" align="center">
        <template #default="{ row: g }">
          <el-tag v-if="g.vencidas" type="danger" size="small" :data-vencidas="g.codigo">{{ g.vencidas }} vencida(s) · {{ g.mayor_atraso }} día(s)</el-tag>
          <el-tag v-else type="success" size="small" effect="plain">Al día</el-tag>
        </template>
      </el-table-column>
    </el-table>
    <p class="text-xs text-gray-500 mt-2">
      «En su poder» = lo que recibió menos lo que el almacén ya recibió de vuelta. «En trámite» = está en un vale de entrada que todavía no recibe el almacén.
      Se cuenta como vencido lo que queda por devolver después de la fecha de devolución del vale.
    </p>
  </div>
</template>
