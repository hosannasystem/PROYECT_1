<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { EditPen, Setting } from '@element-plus/icons-vue'
import { avanzarValorizacion, guardarCondiciones } from '@/api/valorizaciones'
import { numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { NOMBRE_ADELANTO } from '@/utils/valorizacion'

/** «Pago»: de lo valorizado al total a cancelar, con los adelantos, deductivos y retención. */
const props = defineProps({
  datos: { type: Object, required: true }, // de verMontos
  valorizacion: { type: Object, required: true },
})
const emit = defineEmits(['guardado'])

const pago = computed(() => props.datos.pagos.find((p) => p.id === props.valorizacion.id))
const anteriores = computed(() => props.datos.pagos.filter((p) => p.numero < props.valorizacion.numero))
const antes = (c) => anteriores.value.reduce((t, p) => t + Number(p[c]), 0)
const conAdelantos = computed(() => props.datos.condiciones.adelantos.filter((a) => Number(a.recibido) > 0))
const filas = computed(() => {
  const p = pago.value
  const f = (clave, texto, signo = 1, fuerte = false, nota = '') => ({ clave, texto, signo, fuerte, nota, anterior: signo * antes(clave), actual: signo * Number(p[clave]) })
  const nota = (a) => (!Number(props.datos.condiciones.adelantos.find((x) => x.clave === a).recibido) ? '' : p[`escrito_${a}`] === null ? 'Propuesto según el avance' : `Escrito a mano. Propuesto: ${numeroS10(p[`propuesto_${a}`])}`)
  return [
    f('valorizacion', 'Valorización (subtotal sin IGV)'),
    f('reajustes', 'Reajustes y reintegros', 1, false, p.reajustes_motivo),
    f('bruta', 'Valorización bruta', 1, true),
    f('directo', 'Descuento del adelanto directo', -1, false, nota('directo')),
    f('materiales', 'Descuento del adelanto de materiales', -1, false, nota('materiales')),
    f('deductivos', 'Deductivos', -1, false, p.deductivos_motivo),
    f('neta', 'Valorización neta (base imponible)', 1, true),
    f('igv', 'IGV (18 %)'),
    f('total', 'Total con IGV', 1, true),
    f('retencion', `Retención (${Number(p.retencion_porcentaje)} % sin IGV)`, -1),
    f('cancelar', 'Total a cancelar', 1, true),
  ]
})
const con = (n) => (Number(n) === 0 ? '0.00' : numeroS10(n))

// ───── Ventanas ─────
const ventana = ref('') // descuentos | condiciones
const x = ref({})
const guardando = ref(false)
const error = ref('')
function abrirDescuentos() {
  const p = pago.value
  x.value = { manual_directo: p.escrito_directo !== null, directo: String(Number(p.directo)), manual_materiales: p.escrito_materiales !== null, materiales: String(Number(p.materiales)),
    deductivos: String(Number(p.deductivos)), deductivos_motivo: p.deductivos_motivo || '', reajustes: String(Number(p.reajustes)), reajustes_motivo: p.reajustes_motivo || '' }
  error.value = ''
  ventana.value = 'descuentos'
}
function abrirCondiciones() {
  const c = props.datos.condiciones
  x.value = { retencion: String(Number(c.retencion)), ...Object.fromEntries(c.adelantos.map((a) => [`adelanto_${a.clave}`, String(Number(a.recibido))])) }
  error.value = ''
  ventana.value = 'condiciones'
}
/** «1500,50» → «1500.50»; vacío es 0. */
const n = (t) => String(t ?? '').trim().replace(',', '.') || '0'
async function guardar() {
  const v = x.value
  guardando.value = true
  error.value = ''
  try {
    const r = ventana.value === 'descuentos'
      ? await avanzarValorizacion(props.datos.proyecto.id, props.valorizacion, 'pago', { directo: v.manual_directo ? n(v.directo) : null, materiales: v.manual_materiales ? n(v.materiales) : null,
          deductivos: n(v.deductivos), deductivos_motivo: v.deductivos_motivo, reajustes: n(v.reajustes), reajustes_motivo: v.reajustes_motivo })
      : await guardarCondiciones(props.datos.proyecto.id, { valorizacion: props.valorizacion.id, retencion: n(v.retencion), adelanto_directo: n(v.adelanto_directo), adelanto_materiales: n(v.adelanto_materiales) })
    emit('guardado', r)
    ElMessage.success('Guardado.')
    ventana.value = ''
  } catch (e) {
    error.value = Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar. Inténtalo otra vez.'
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap items-center gap-2">
      <el-button v-if="datos.puede_editar" type="primary" :icon="EditPen" data-boton="descuentos" @click="abrirDescuentos">Descuentos y reajustes</el-button>
      <el-button v-if="datos.puede_condiciones" class="!ml-0" :icon="Setting" data-boton="condiciones" @click="abrirCondiciones">Adelantos y retención de la obra</el-button>
      <span v-if="!conAdelantos.length" class="text-sm text-gray-500" data-sin-adelantos>Esta obra no tiene adelantos registrados.</span>
    </div>
    <el-alert v-if="Number(pago.neta) < 0" class="!mb-3" type="error" show-icon :closable="false" title="Los descuentos pasan de lo que se cobra en esta valorización. Baja alguno y descuenta el resto en la siguiente." data-no-alcanza />
    <el-table :data="filas" row-key="clave" border size="small" class="mb-5" :row-class-name="({ row }) => (row.fuerte ? 'font-semibold' : '')" data-pago>
      <el-table-column label="Concepto" min-width="260"><template #default="{ row }">{{ row.texto }}<div v-if="row.nota" class="text-xs font-normal text-gray-500">{{ row.nota }}</div></template></el-table-column>
      <el-table-column v-if="valorizacion.numero > 1" label="Acumulado anterior" width="160" align="right"><template #default="{ row }">{{ con(row.anterior) }}</template></el-table-column>
      <el-table-column :label="`Valorización ${valorizacion.numero} (${simboloMoneda(datos.moneda)})`" width="170" align="right"><template #default="{ row }"><span :data-pago-celda="row.clave" :class="row.clave === 'cancelar' ? 'text-base text-brand-primary dark:text-white' : ''">{{ con(row.actual) }}</span></template></el-table-column>
      <el-table-column v-if="valorizacion.numero > 1" label="Acumulado actual" width="160" align="right"><template #default="{ row }">{{ con(row.anterior + row.actual) }}</template></el-table-column>
    </el-table>

    <template v-if="conAdelantos.length">
      <h3 class="mb-2 text-sm font-semibold">Adelantos de la obra (sin IGV)</h3>
      <el-table :data="conAdelantos" row-key="clave" border size="small" class="max-w-3xl" data-adelantos>
        <el-table-column label="Adelanto" min-width="170"><template #default="{ row }">{{ NOMBRE_ADELANTO[row.clave] }}</template></el-table-column>
        <el-table-column label="Recibido" width="140" align="right"><template #default="{ row }">{{ numeroS10(row.recibido) }}</template></el-table-column>
        <el-table-column label="Descontado en todas" width="160" align="right"><template #default="{ row }">{{ numeroS10(row.descontado) }}</template></el-table-column>
        <el-table-column label="Falta descontar" width="140" align="right"><template #default="{ row }"><b>{{ numeroS10(row.saldo) }}</b></template></el-table-column>
      </el-table>
    </template>

    <el-dialog :model-value="!!ventana" :title="ventana === 'condiciones' ? 'Adelantos y retención de la obra' : `Descuentos y reajustes · Valorización ${valorizacion.numero}`" width="min(560px, 96vw)" data-ventana-pago @update:model-value="ventana = ''">
      <div v-if="ventana === 'condiciones'" class="space-y-4 text-sm">
        <p class="text-gray-600 dark:text-gray-300">Escribe lo que dice el contrato, en montos <b>sin IGV</b>. Vale para las valorizaciones que todavía no se cierran.</p>
        <label class="block"><span class="mb-1 block font-semibold">Retención (% de la base imponible)</span><el-input v-model="x.retencion" class="!w-32" data-retencion><template #suffix>%</template></el-input></label>
        <label v-for="(t, a) in NOMBRE_ADELANTO" :key="a" class="block"><span class="mb-1 block font-semibold">{{ t }} recibido</span><el-input v-model="x[`adelanto_${a}`]" class="!w-52" :data-adelanto="a"><template #prefix>{{ simboloMoneda(datos.moneda) }}</template></el-input></label>
      </div>
      <div v-else-if="ventana" class="space-y-4 text-sm">
        <div v-for="a in conAdelantos" :key="a.clave">
          <div class="mb-1 font-semibold">{{ NOMBRE_ADELANTO[a.clave] }}: cuánto se descuenta</div>
          <el-radio-group v-model="x[`manual_${a.clave}`]" :data-modo="a.clave">
            <el-radio :value="false">Lo propuesto: {{ numeroS10(pago[`propuesto_${a.clave}`]) }}</el-radio>
            <el-radio :value="true">Otro monto</el-radio>
          </el-radio-group>
          <el-input v-if="x[`manual_${a.clave}`]" v-model="x[a.clave]" class="ml-3 !w-44" :data-descuento="a.clave" />
        </div>
        <div v-for="[c, t, ayuda] in [['deductivos', 'Deductivos', 'Se restan de lo que se cobra.'], ['reajustes', 'Reajustes y reintegros', 'Se suman. Si es en contra, escríbelo con signo menos.']]" :key="c">
          <label class="block"><span class="mb-1 block font-semibold">{{ t }}</span><el-input v-model="x[c]" class="!w-44" :data-campo="c" /><span class="ml-2 text-xs text-gray-500">{{ ayuda }}</span></label>
          <el-input v-if="Number(n(x[c]))" v-model="x[`${c}_motivo`]" class="mt-2" maxlength="500" placeholder="Motivo" :data-campo="`${c}_motivo`" />
        </div>
      </div>
      <el-alert v-if="error" class="!mt-4" type="error" show-icon :closable="false" :title="error" data-error-pago />
      <template #footer>
        <el-button @click="ventana = ''">Volver</el-button>
        <el-button type="primary" :loading="guardando" data-boton="guardar-pago" @click="guardar">Guardar</el-button>
      </template>
    </el-dialog>
  </div>
</template>
