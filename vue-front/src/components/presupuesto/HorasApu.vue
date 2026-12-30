<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Edit } from '@element-plus/icons-vue'
import { verHorasApu, guardarHorasApu } from '@/api/controlGasto'
import { errorPresupuesto, numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { mesTexto, notasHoras } from '@/utils/horasObra'

/**
 * Horas reales contra las de los APUs, por toda la obra, y lo que cuestan: la
 * mano de obra (HH) por cargo del tareo (en las quincenas con planilla, lo
 * pagado) y los equipos (HM) por los partes
 * diarios. Cada cargo va solo al recurso de su mismo nombre y cuesta lo del
 * APU; el administrador corporativo cambia las dos cosas. `cambio`: hay que
 * volver a leer los totales del control del gasto.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' }, proyectoId: { type: Number, required: true }, puedeEditar: { type: Boolean, default: false } })
const emit = defineEmits(['cambio'])
const NO_CUENTA = '-'
const datos = ref(null)
const cargando = ref(false)
const tipo = ref('hh') // hh | hm
const hh = computed(() => tipo.value === 'hh')
const d = computed(() => datos.value[tipo.value])
const dinero = (v) => `${simboloMoneda(datos.value.moneda)} ${numeroS10(v)}`
const notas = computed(() => notasHoras(datos.value, tipo.value))
const tarjetas = computed(() => {
  const t = d.value.total
  return [
    { clave: 'presupuestadas', texto: 'Costo presupuestado', valor: dinero(t.monto), abajo: `${numeroS10(t.presupuestadas)} horas` },
    { clave: 'reales', texto: hh.value ? (Number(t.pagado) ? 'Gastado (planilla y tareo)' : 'Gastado (tareo)') : 'Gastado (equipos propios)', valor: dinero(t.gasto), abajo: `${numeroS10(t.reales)} horas${hh.value ? '' : ', con las de los alquilados'}` },
    { clave: 'saldo', texto: 'Saldo', valor: dinero(t.saldo_monto), abajo: `${numeroS10(t.saldo)} horas`, rojo: Number(t.saldo_monto) < 0 },
    { clave: 'avance', texto: 'Horas usadas', valor: Number(t.presupuestadas) ? `${numeroS10((Number(t.reales) * 100) / Number(t.presupuestadas))} %` : '—' },
  ]
})

async function cargar() {
  const id = props.proyectoId
  datos.value = null
  cargando.value = true
  try {
    const r = await verHorasApu(props.quien, id)
    if (id === props.proyectoId) datos.value = r
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudieron cargar las horas.')
  } finally {
    cargando.value = false
  }
}
watch(() => props.proyectoId, cargar, { immediate: true })

async function guardar(filas) {
  cargando.value = true
  try {
    datos.value = await guardarHorasApu(props.proyectoId, filas.map((f) => ({ tipo: tipo.value, ...f })))
    ElMessage.success('Guardado.')
    emit('cambio')
    return true
  } catch (e) {
    ElMessage.error({ message: errorPresupuesto(e, 'No se pudo guardar.'), duration: 7000 })
    return false
  } finally {
    cargando.value = false
  }
}
const destino = (v) => (v === NO_CUENTA ? { recurso_clave: null, no_cuenta: true } : { recurso_clave: v || null, no_cuenta: false })

// ───── Lo que no tiene un recurso con su nombre: se propone el más parecido y la persona confirma ─────
const elegidos = ref({}) // clave → recurso
watch(sinEnlazar, (lista) => {
  elegidos.value = Object.fromEntries(lista.map((x) => [x.clave, elegidos.value[x.clave] ?? x.sugerida]))
}, { immediate: true })
function sinEnlazar() {
  return datos.value?.[tipo.value].sin_enlazar || []
}
function guardarElegidos() {
  const filas = d.value.sin_enlazar.filter((x) => elegidos.value[x.clave]).map((x) => ({ clave: x.clave, ...destino(elegidos.value[x.clave]) }))
  if (!filas.length) return ElMessage.warning('Elige a dónde va al menos uno.')
  guardar(filas)
}

// ───── Cambiar un cargo o equipo ─────
const editando = ref(null) // { clave, alquilado, va, costo }
const precioDe = computed(() => d.value.filas.find((f) => f.clave === editando.value?.va)?.precio)
function editar(x) {
  editando.value = { clave: x.clave, alquilado: x.alquilado, va: x.no_cuenta ? NO_CUENTA : x.recurso_clave, costo: x.costo_cambiado ? String(Number(x.costo)) : '' }
}
async function guardarEditado() {
  const e = editando.value
  const costo = e.va === NO_CUENTA || e.alquilado ? null : e.costo.trim() || null
  if (await guardar([{ clave: e.clave, ...destino(e.va), costo }])) editando.value = null
}
</script>

<template>
  <div v-loading="cargando" class="min-h-40" data-horas-apu>
    <template v-if="datos">
      <el-radio-group v-model="tipo" class="mb-3" size="small" data-tipo-horas>
        <el-radio-button value="hh">Mano de obra (HH){{ datos.hh.sin_enlazar.length ? ` · ${datos.hh.sin_enlazar.length} sin enlazar` : '' }}</el-radio-button>
        <el-radio-button value="hm">Equipos (HM){{ datos.hm.sin_enlazar.length ? ` · ${datos.hm.sin_enlazar.length} sin enlazar` : '' }}</el-radio-button>
      </el-radio-group>
      <el-alert v-for="n in notas" :key="n" class="!mb-3" type="info" show-icon :closable="false" :title="n" data-nota-horas />

      <section v-if="d.sin_enlazar.length" class="mb-5 rounded-lg border border-amber-300 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-950/30" data-sin-enlazar>
        <h3 class="font-semibold">{{ hh ? 'Cargos del tareo o de la planilla' : 'Equipos de los partes diarios' }} sin enlazar</h3>
        <p class="mb-2 text-sm text-gray-600 dark:text-gray-300">
          Ningún recurso de los APUs se llama igual, y sus horas todavía no se suman.
          {{ puedeEditar ? 'Elige a cuál va cada uno (te proponemos el más parecido: revísalo) y guarda. Se hace una sola vez.' : 'Los enlaza el administrador corporativo.' }}
        </p>
        <el-table :data="d.sin_enlazar" border size="small" class="max-w-4xl">
          <el-table-column :label="hh ? 'Cargo en el tareo' : 'Equipo'" prop="clave" min-width="200" />
          <el-table-column :label="hh ? 'Trabajadores' : 'Unidades'" prop="cuantos" width="105" align="center" />
          <el-table-column label="Horas" width="100" align="right"><template #default="{ row }">{{ numeroS10(row.horas) }}</template></el-table-column>
          <el-table-column v-if="d.sin_enlazar.some((x) => Number(x.pagado))" label="Pagado" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.pagado) }}</template></el-table-column>
          <el-table-column v-if="puedeEditar" label="Va a" min-width="300">
            <template #default="{ row }">
              <el-select v-model="elegidos[row.clave]" filterable clearable size="small" placeholder="Elige" class="w-full" :data-enlazar="row.clave">
                <el-option v-for="f in d.filas" :key="f.clave" :value="f.clave" :label="f.recurso" />
                <el-option :value="NO_CUENTA" label="No cuenta aquí: es gasto general" />
              </el-select>
            </template>
          </el-table-column>
        </el-table>
        <el-button v-if="puedeEditar" type="primary" size="small" class="mt-2" data-boton="guardar-enlaces" @click="guardarElegidos">Guardar</el-button>
      </section>

      <el-empty v-if="!d.filas.length" :description="`Los APUs no tienen ${hh ? 'mano de obra' : 'equipos'} en horas`" />
      <template v-else>
        <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
          <div v-for="t in tarjetas" :key="t.clave" class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70">
            <div class="text-xs text-gray-500">{{ t.texto }}</div>
            <div class="text-lg font-semibold" :class="{ 'text-red-600': t.rojo }" :data-total-horas="t.clave">{{ t.valor }}</div>
            <div v-if="t.abajo" class="text-xs text-gray-500">{{ t.abajo }}</div>
          </div>
        </div>
        <p class="mb-2 text-xs text-gray-500">
          Es de toda la obra, no de cada partida. Abre la flecha para ver {{ hh ? 'cada cargo, su costo por hora' : 'cada equipo, su costo por hora' }} y sus horas mes a mes.
          {{ hh ? 'Solo cuentan las horas trabajadas; los días libres, permisos y descansos pagados se dicen aparte. En las quincenas con planilla, el gasto es lo pagado; en las demás, las horas por su costo (estimado).' : 'Un equipo alquilado no suma costo por sus horas: ya cuesta por su orden.' }}
        </p>
        <el-table :data="d.filas" border size="small" row-key="clave" data-tabla-horas>
          <el-table-column type="expand">
            <template #default="{ row }">
              <div class="space-y-3 px-4 py-2">
                <template v-if="row.quienes.length">
                  <el-table :data="row.quienes" border size="small" class="max-w-4xl" data-horas-quienes>
                    <el-table-column :label="hh ? 'Cargo en el tareo' : 'Equipo'" prop="clave" min-width="180" />
                    <el-table-column :label="hh ? 'Trabajadores' : 'Unidades'" prop="cuantos" width="105" align="center" />
                    <el-table-column label="Horas" width="95" align="right"><template #default="{ row: x }">{{ numeroS10(x.horas) }}</template></el-table-column>
                    <el-table-column label="Costo por hora" width="170" align="right">
                      <template #default="{ row: x }">
                        <span v-if="x.alquilado" class="text-gray-500">Por su orden</span>
                        <template v-else>
                          <div v-if="Number(x.pagado)" data-pagado-planilla>{{ numeroS10(x.pagado) }} de la planilla</div>
                          <template v-if="!Number(x.pagado) || Number(x.horas_estimadas)">{{ numeroS10(x.costo, 4) }}<div class="text-gray-500">{{ x.costo_cambiado ? `lo puso ${x.costo_cambiado}` : 'el del APU' }}{{ Number(x.pagado) ? `, para ${numeroS10(x.horas_estimadas)} h sin planilla` : '' }}</div></template>
                        </template>
                      </template>
                    </el-table-column>
                    <el-table-column label="Costo" width="110" align="right"><template #default="{ row: x }"><b>{{ x.alquilado ? '' : numeroS10(x.gasto) }}</b></template></el-table-column>
                    <el-table-column v-if="puedeEditar" width="95" align="center"><template #default="{ row: x }"><el-button link type="primary" size="small" :icon="Edit" :data-cambiar="x.clave" @click="editar(x)">Cambiar</el-button></template></el-table-column>
                  </el-table>
                  <el-table :data="row.meses" border size="small" class="max-w-2xl" data-horas-meses>
                    <el-table-column label="Mes" min-width="130"><template #default="{ row: m }">{{ mesTexto(m.mes) }}</template></el-table-column>
                    <el-table-column :label="hh ? 'Trabajadores' : 'Unidades'" prop="cuantos" width="110" align="center" />
                    <el-table-column label="Horas" width="110" align="right"><template #default="{ row: m }">{{ numeroS10(m.horas) }}</template></el-table-column>
                    <el-table-column v-if="hh" label="Pagadas sin trabajar" width="150" align="right"><template #default="{ row: m }">{{ Number(m.otras) ? numeroS10(m.otras) : '' }}</template></el-table-column>
                  </el-table>
                </template>
                <span v-else class="text-gray-500">Todavía no tiene horas reales.</span>
              </div>
            </template>
          </el-table-column>
          <el-table-column label="Recurso de los APUs" min-width="220">
            <template #default="{ row }"><span :data-fila-horas="row.recurso">{{ row.recurso }}</span> <el-tag v-if="row.pasa" size="small" type="danger" data-pasa-horas>Pasa las horas</el-tag></template>
          </el-table-column>
          <el-table-column label="Horas presupuestadas" width="115" align="right"><template #default="{ row }">{{ numeroS10(row.presupuestadas) }}</template></el-table-column>
          <el-table-column label="Horas reales" width="105" align="right"><template #default="{ row }"><b :data-reales="row.recurso">{{ numeroS10(row.reales) }}</b></template></el-table-column>
          <el-table-column label="Usado" width="80" align="right"><template #default="{ row }">{{ row.avance === null ? '' : `${row.avance} %` }}</template></el-table-column>
          <el-table-column label="Precio APU" width="95" align="right"><template #default="{ row }">{{ numeroS10(row.precio, 4) }}</template></el-table-column>
          <el-table-column label="Costo presupuestado" width="120" align="right"><template #default="{ row }">{{ numeroS10(row.monto) }}</template></el-table-column>
          <el-table-column label="Gastado" width="110" align="right"><template #default="{ row }"><span :data-gasto-horas="row.recurso">{{ numeroS10(row.gasto) }}</span></template></el-table-column>
          <el-table-column label="Saldo" width="110" align="right"><template #default="{ row }"><b :class="{ 'text-red-600': Number(row.saldo_monto) < 0 }">{{ numeroS10(row.saldo_monto) }}</b></template></el-table-column>
        </el-table>
      </template>
      <p v-if="d.no_cuentan.length" class="mt-3 text-sm text-gray-600 dark:text-gray-300" data-no-cuentan>
        No cuentan aquí porque son gasto general:
        <template v-for="(x, i) in d.no_cuentan" :key="x.clave">{{ i ? '; ' : ' ' }}{{ x.clave }} ({{ numeroS10(x.horas) }} horas)<el-button v-if="puedeEditar" link type="primary" size="small" class="ml-1" :data-cambiar="x.clave" @click="editar(x)">Cambiar</el-button></template>
      </p>
    </template>

    <el-dialog :model-value="!!editando" :title="editando?.clave" width="min(460px, 95vw)" append-to-body data-editar-horas @update:model-value="editando = null">
      <template v-if="editando">
        <div class="mb-1 text-sm font-semibold">Va a</div>
        <el-select v-model="editando.va" filterable class="w-full">
          <el-option v-for="f in d.filas" :key="f.clave" :value="f.clave" :label="f.recurso" />
          <el-option :value="NO_CUENTA" label="No cuenta aquí: es gasto general" />
        </el-select>
        <template v-if="editando.va !== NO_CUENTA && !editando.alquilado">
          <div class="mb-1 mt-4 text-sm font-semibold">Costo real por hora ({{ simboloMoneda(datos.moneda) }})</div>
          <el-input v-model="editando.costo" inputmode="decimal" :placeholder="`${numeroS10(precioDe, 4)} (el del APU)`" data-costo-hora @input="(v) => (editando.costo = v.replace(',', '.').replace(/[^0-9.]/g, ''))" @keyup.enter="guardarEditado" />
          <p class="mt-1 text-xs text-gray-500">Vacío, vale el del APU. Se aplica a todas sus horas, también a las de meses anteriores.{{ hh ? ' Donde hay planilla vale lo pagado, no este costo.' : '' }}</p>
        </template>
      </template>
      <template #footer>
        <el-button @click="editando = null">Cancelar</el-button>
        <el-button type="primary" :loading="cargando" data-boton="guardar-costo" @click="guardarEditado">Guardar</el-button>
      </template>
    </el-dialog>
  </div>
</template>
