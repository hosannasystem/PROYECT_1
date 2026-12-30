<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, EditPen, Download } from '@element-plus/icons-vue'
import PagoValorizacion from './PagoValorizacion.vue'
import CuadroValorizaciones from './CuadroValorizaciones.vue'
import ProgramadoEjecutado from './ProgramadoEjecutado.vue'
import { opcionesPresupuesto } from '@/api/presupuestos'
import { verMontos, avanzarValorizacion, descargarValorizacion } from '@/api/valorizaciones'
import { nombreProyecto, numeroS10, claseNivel, simboloMoneda } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { ESTADOS_VALORIZACION } from '@/utils/valorizacion'
import { coincideTexto } from '@/utils/texto'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * «Valorización»: cuánto se cobra en cada una. Los metrados vienen del «Resumen
 * de metrados», donde también se ajustan y se cierra; aquí se escriben los otros
 * costos, los adelantos, los descuentos y la retención.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const proyectos = ref([])
const proyectoId = ref(null)
const valorizacionId = ref(null)
const datos = ref(null)
const cargando = ref(false)
const vista = ref('montos') // montos | pago | todas | avance
const bajando = ref('')
const mostrar = ref('avance') // avance | todas
const buscar = ref('')

const v = computed(() => datos.value?.valorizaciones.find((x) => x.id === datos.value.valorizacion_id))
const partidas = computed(() => (datos.value?.filas || []).filter((f) => !f.es_titulo))
const conAvance = computed(() => partidas.value.filter((f) => Number(f.metrado_acumulado) > 0))
/** Las partidas que se piden, con los títulos que las contienen. */
const filas = computed(() => {
  const suyas = (mostrar.value === 'avance' ? conAvance.value : partidas.value).filter((f) => !buscar.value.trim() || coincideTexto(`${f.item} ${f.descripcion}`, buscar.value))
  const van = new Set(suyas.flatMap((f) => f.item.split('.').map((_, i, p) => p.slice(0, i + 1).join('.'))))
  const ids = new Set(suyas.map((f) => f.id))
  return (datos.value?.filas || []).filter((f) => (f.es_titulo ? van.has(f.item) : ids.has(f.id)))
})
const COLUMNAS = [['anterior', 'Acumulado anterior'], ['actual', 'Valorización actual'], ['acumulado', 'Acumulado actual'], ['saldo', 'Saldo por valorizar']]
/** La primera no tiene anterior. */
const columnas = computed(() => COLUMNAS.filter(([c]) => c !== 'anterior' || v.value?.numero > 1))
const pct = (parte, total) => (Number(total) > 0 ? `${numeroS10((Number(parte) / Number(total)) * 100)} %` : '')
const clase = (f) => [claseNivel(f.es_titulo ? f.nivel : 9), f.es_titulo ? 'font-semibold' : '']
const actual = computed(() => ({ ...Object.fromEntries((datos.value?.pie || []).map((x) => [x.clave, x.actual])), cancelar: datos.value?.pagos.find((p) => p.id === datos.value.valorizacion_id)?.cancelar }))

onMounted(async () => {
  cargando.value = true
  try {
    proyectos.value = (await opcionesPresupuesto(props.quien)).proyectos
    const conPresupuesto = proyectos.value.filter((p) => p.conforme)
    if (proyectos.value.length === 1 || conPresupuesto.length === 1) {
      proyectoId.value = (conPresupuesto[0] || proyectos.value[0]).id
      await cargar()
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las obras.')
  } finally {
    cargando.value = false
  }
})
async function cargar(id = null) {
  const obra = proyectoId.value
  cargando.value = true
  try {
    const r = await verMontos(props.quien, obra, id)
    if (obra === proyectoId.value) poner(r)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la valorización.')
  } finally {
    cargando.value = false
  }
}
function poner(r) {
  datos.value = r
  valorizacionId.value = r.valorizacion_id
}
function otraObra() {
  datos.value = null
  buscar.value = ''
  cargar()
}
async function descargar(formato) {
  bajando.value = formato
  try {
    descargarArchivo(await descargarValorizacion(props.quien, proyectoId.value, v.value.id, formato), `valorizacion-${datos.value.proyecto.codigo}-${v.value.numero}.${formato === 'pdf' ? 'pdf' : 'xlsx'}`)
  } catch {
    ElMessage.error('No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = ''
  }
}
async function cambiarOtros() {
  const { monto, maximo } = datos.value.otros
  let escrito
  try {
    escrito = (await ElMessageBox.prompt(`¿Cuánto se cobra de otros costos en la valorización ${v.value.numero}? Máximo: ${simboloMoneda(datos.value.moneda)} ${numeroS10(maximo)}.`, 'Otros costos', {
      confirmButtonText: 'Guardar', cancelButtonText: 'Volver', inputValue: String(Number(monto)),
      inputValidator: (t) => (/^\d+([.,]\d{1,2})?$/.test(String(t ?? '').trim()) ? (Number(String(t).trim().replace(',', '.')) > Number(maximo) ? `Como máximo ${numeroS10(maximo)}.` : true) : 'Escribe el monto con 2 decimales como máximo.'),
    })).value
  } catch {
    return
  }
  cargando.value = true
  try {
    poner(await avanzarValorizacion(proyectoId.value, v.value, 'otros', { monto: String(escrito).trim().replace(',', '.') }))
    ElMessage.success('Otros costos guardados.')
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar. Inténtalo otra vez.')
  } finally {
    cargando.value = false
  }
}
</script>

<template>
  <div v-loading="cargando" class="min-h-60">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Valorización</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Cuánto se cobra en cada valorización. Los metrados se ajustan y se cierran en «Resumen de metrados».</p>
      </div>
      <el-select v-model="proyectoId" filterable placeholder="Elige la obra" class="!w-96 max-w-full" data-proyecto @change="otraObra">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="nombreProyecto(p)" />
      </el-select>
    </div>

    <template v-if="datos">
      <template v-if="v">
        <div class="mb-3 flex flex-wrap items-center gap-3">
          <el-select v-model="valorizacionId" class="!w-52" aria-label="Valorización" data-elegir-val @change="cargar"><el-option v-for="x in datos.valorizaciones" :key="x.id" :value="x.id" :label="`Valorización ${x.numero}`" /></el-select>
          <span class="text-sm">Del {{ fechaCorta(v.desde) }} al {{ fechaCorta(v.hasta) }}</span>
          <el-tag :type="ESTADOS_VALORIZACION[v.estado][1]" data-estado>{{ ESTADOS_VALORIZACION[v.estado][0] }}</el-tag>
          <span class="text-sm text-gray-500" data-nota>{{ ['abierta', 'observada'].includes(v.estado) ? 'Los montos pueden cambiar hasta que se cierre.' : 'Precios y montos fijos desde que se cerró.' }}</span>
          <div class="ml-auto flex gap-2">
            <el-button :icon="Download" :loading="bajando === 'excel'" :disabled="!!bajando" data-boton="excel-valorizacion" @click="descargar('excel')">Excel</el-button>
            <el-button class="!ml-0" :icon="Download" :loading="bajando === 'pdf'" :disabled="!!bajando" data-boton="pdf-valorizacion" @click="descargar('pdf')">PDF</el-button>
          </div>
        </div>
        <el-alert v-if="datos.sin_gastos" class="!mb-3" type="warning" show-icon :closable="false" title="Esta obra no tiene gastos generales registrados: solo se está cobrando lo que sale en el resumen de abajo. Se suben en «Presupuesto base»." data-sin-gastos />

        <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4" data-tarjetas>
          <div v-for="[c, t] in [['costo_directo', 'Costo directo'], ['subtotal', 'Valorización sin IGV'], ['total', 'Valorización con IGV'], ['cancelar', 'Total a cancelar']]" :key="c" class="rounded-lg border border-gray-200 px-4 py-3 dark:border-gray-700">
            <div class="text-xs text-gray-500">{{ t }}</div>
            <div class="text-base font-semibold" :data-tarjeta="c">{{ simboloMoneda(datos.moneda) }} {{ numeroS10(actual[c]) }}</div>
          </div>
        </div>

        <el-radio-group v-model="vista" class="mb-4" data-vista>
          <el-radio-button value="montos">Montos</el-radio-button>
          <el-radio-button value="pago">Pago</el-radio-button>
          <el-radio-button value="todas">Todas las valorizaciones</el-radio-button>
          <el-radio-button value="avance">Programado y ejecutado</el-radio-button>
        </el-radio-group>

        <PagoValorizacion v-if="vista === 'pago'" :key="v.id" :datos="datos" :valorizacion="v" @guardado="poner" />
        <CuadroValorizaciones v-else-if="vista === 'todas'" :datos="datos" />
        <ProgramadoEjecutado v-else-if="vista === 'avance'" :datos="datos" :valorizacion="v" />
        <template v-else>
        <h3 class="mb-2 text-sm font-semibold">Resumen de la valorización {{ v.numero }}</h3>
        <el-table :data="datos.pie" row-key="clave" border size="small" class="mb-5" :row-class-name="({ row }) => (['subtotal', 'total'].includes(row.clave) ? 'font-semibold' : '')" data-pie>
          <el-table-column label="Concepto" min-width="210">
            <template #default="{ row }">
              {{ row.concepto }}{{ row.porcentaje === null ? '' : ` (${numeroS10(row.porcentaje)} %)` }}
              <el-button v-if="row.clave === 'otros_costos' && datos.puede_editar && Number(datos.otros.maximo) > 0" link type="primary" :icon="EditPen" data-boton="otros-costos" @click="cambiarOtros">Escribir monto</el-button>
            </template>
          </el-table-column>
          <el-table-column label="Presupuesto" min-width="120" align="right"><template #default="{ row }">{{ numeroS10(row.presupuesto) }}</template></el-table-column>
          <el-table-column v-for="[c, t] in COLUMNAS" :key="c" :label="t" min-width="120" align="right"><template #default="{ row }"><span :data-pie-celda="`${row.clave}|${c}`" :class="c === 'actual' ? 'font-semibold' : ''">{{ numeroS10(row[c]) }}</span></template></el-table-column>
          <el-table-column label="% avance" width="90" align="right"><template #default="{ row }">{{ pct(row.acumulado, row.presupuesto) }}</template></el-table-column>
        </el-table>

        <div class="mb-2 flex flex-wrap items-center gap-3">
          <h3 class="text-sm font-semibold">Costo directo por partida</h3>
          <el-radio-group v-model="mostrar" data-mostrar>
            <el-radio-button value="avance">Con avance ({{ conAvance.length }})</el-radio-button>
            <el-radio-button value="todas">Todas ({{ partidas.length }})</el-radio-button>
          </el-radio-group>
          <el-input v-model="buscar" clearable :prefix-icon="Search" placeholder="Buscar ítem o partida" class="!w-72" data-buscar />
          <span class="text-sm text-gray-500">Desliza la tabla a la derecha para ver el acumulado y el saldo.</span>
        </div>
        <el-table :key="v.numero > 1" :data="filas" row-key="id" border size="small" max-height="68vh" :empty-text="buscar.trim() ? 'Ninguna partida coincide' : 'Todavía no hay metrados para valorizar'" data-partidas>
          <el-table-column label="Ítem" width="85" fixed><template #default="{ row }"><span :class="clase(row)">{{ row.item }}</span></template></el-table-column>
          <el-table-column label="Descripción" width="250" fixed show-overflow-tooltip><template #default="{ row }"><span :class="clase(row)">{{ row.descripcion }}</span></template></el-table-column>
          <el-table-column label="Und." prop="unidad" width="55" />
          <el-table-column label="Presupuesto" align="center">
            <el-table-column label="Metrado" width="85" align="right"><template #default="{ row }">{{ row.es_titulo ? '' : numeroS10(row.metrado, 4) }}</template></el-table-column>
            <el-table-column label="Precio" width="90" align="right"><template #default="{ row }">{{ row.es_titulo ? '' : numeroS10(row.precio, 4) }}</template></el-table-column>
            <el-table-column label="Total" width="105" align="right"><template #default="{ row }"><span :class="row.es_titulo ? 'font-semibold' : ''">{{ numeroS10(row.presupuesto) }}</span></template></el-table-column>
          </el-table-column>
          <el-table-column v-for="[c, t] in columnas" :key="c" :label="t" align="center">
            <el-table-column label="Metrado" width="85" align="right"><template #default="{ row }">{{ row.es_titulo || !Number(row[`metrado_${c}`]) ? '' : numeroS10(row[`metrado_${c}`], 4) }}</template></el-table-column>
            <el-table-column label="Total" width="105" align="right"><template #default="{ row }"><span :class="row.es_titulo || c === 'actual' ? 'font-semibold' : ''" :data-monto="`${row.item}|${c}`">{{ Number(row[c]) ? numeroS10(row[c]) : '' }}</span></template></el-table-column>
            <el-table-column label="%" width="75" align="right"><template #default="{ row }">{{ Number(row[c]) ? pct(row[c], row.presupuesto) : '' }}</template></el-table-column>
          </el-table-column>
        </el-table>
        </template>
      </template>
      <el-empty v-else description="Todavía no hay ninguna valorización: se abre en «Resumen de metrados»." data-sin-valorizacion>
        <el-button type="primary" @click="$router.push(`/${quien}/resumen-metrados`)">Ir al Resumen de metrados</el-button>
      </el-empty>
    </template>
    <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige una obra' : 'No tienes obras con presupuesto'" />
  </div>
</template>
