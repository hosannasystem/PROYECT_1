<script setup>
import { ref, computed, watch, nextTick, h } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Plus, Delete, Calendar } from '@element-plus/icons-vue'
import { modificarCronograma } from '@/api/cronogramas'
import { numeroS10, claseNivel, nombreProyecto, simboloMoneda } from '@/utils/presupuesto'
import { DIAS, fechaCorta, sumarDias, diasEntre, centimos, leerMonto } from '@/utils/cronograma'

/**
 * «Modificar cronograma»: el cuadro con sus montos para moverlos entre periodos,
 * cambiar las fechas y agregar o quitar periodos. Cada partida debe seguir
 * sumando su parcial. Si ya hay uno conforme, sale otra versión con su motivo.
 */
const props = defineProps({
  datos: { type: Object, required: true }, // la respuesta de verCronograma
  pideMotivo: { type: Boolean, default: false },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])
const PERIODOS_MAXIMO = 70

const motivo = ref('')
const dias = ref([])
const periodos = ref([]) // { k, desde, hasta }: k no cambia aunque se quite otro
const montos = ref({}) // id de la partida => { k: céntimos }
const correr = ref(true)
const verFechas = ref(false)
const soloPendientes = ref(false)
const buscar = ref('')
const celda = ref(null) // la que se escribe: { id, k }
const escrito = ref('')
const errores = ref([])
const guardando = ref(false)
let siguiente = 0
let inicial = ''

const partidas = computed(() => props.datos.filas.filter((f) => !f.es_titulo))
const foto = () => JSON.stringify([motivo.value.trim(), [...dias.value].sort(), periodos.value, montos.value])

watch(visible, (abierta) => {
  if (!abierta) return
  const c = props.datos.cronograma
  motivo.value = c.conforme_en ? '' : c.motivo || ''
  dias.value = [...c.dias_laborables]
  periodos.value = props.datos.periodos.map((p, i) => ({ k: i, desde: p.desde, hasta: p.hasta }))
  siguiente = periodos.value.length
  montos.value = Object.fromEntries(partidas.value.map((f) => [f.id, Object.fromEntries(Object.entries(f.programado || {}).map(([i, x]) => [i, centimos(x.monto)]).filter(([, m]) => m > 0))]))
  celda.value = null
  errores.value = []
  verFechas.value = soloPendientes.value = false
  buscar.value = ''
  inicial = foto()
}, { immediate: true })

// ───── Montos ─────
const soles = (c) => numeroS10(c / 100)
/** Lo que falta (o, en negativo, lo que sobra) para llegar al parcial. */
const faltas = computed(() => new Map(partidas.value.map((f) => {
  const suma = Object.values(montos.value[f.id] || {}).reduce((a, b) => a + b, 0)
  // Las que no están programadas y pueden no estarlo no tienen nada pendiente.
  return [f.id, suma === 0 && !Object.keys(f.programado || {}).length && f.valoriza === false ? 0 : centimos(f.parcial) - suma]
})))
const pendientes = computed(() => [...faltas.value.values()].filter((x) => x !== 0).length)
const filas = computed(() => {
  const t = buscar.value.trim().toUpperCase()
  if (!soloPendientes.value && !t) return props.datos.filas
  return partidas.value.filter((f) => (!soloPendientes.value || faltas.value.get(f.id) !== 0) && (!t || `${f.item} ${f.descripcion}`.toUpperCase().includes(t)))
})
const titulos = computed(() => {
  const sumas = new Map(props.datos.filas.filter((f) => f.es_titulo).map((f) => [f.item, {}]))
  for (const f of partidas.value) {
    const partes = f.item.split('.')
    for (let n = 1; n < partes.length; n++) {
      const s = sumas.get(partes.slice(0, n).join('.'))
      if (s) for (const [k, m] of Object.entries(montos.value[f.id] || {})) s[k] = (s[k] || 0) + m
    }
  }
  return sumas
})
const totales = computed(() => periodos.value.map((p) => partidas.value.reduce((s, f) => s + (montos.value[f.id]?.[p.k] || 0), 0)))

function poner(id, k, monto) {
  if (monto > 0) montos.value[id][k] = monto
  else delete montos.value[id][k]
  errores.value = []
}
const esCelda = (f, k) => celda.value?.id === f.id && celda.value?.k === k
async function abrirCelda(id, k) {
  escrito.value = montos.value[id][k] ? (montos.value[id][k] / 100).toFixed(2) : ''
  celda.value = { id, k }
  await nextTick()
  const e = document.querySelector('[data-celda-abierta]')
  e?.focus()
  e?.select()
}
/** Deja lo escrito. false si no era un monto: la celda queda como estaba. */
function cerrarCelda() {
  if (!celda.value) return true
  const { id, k } = celda.value
  const m = leerMonto(escrito.value)
  celda.value = null
  if (m === null) {
    ElMessage.warning(`«${escrito.value}» no es un monto válido. Escríbelo así: 1030.42`)
    return false
  }
  if (m !== (montos.value[id][k] || 0)) poner(id, k, m)
  return true
}
/** Enter y Tab pasan al periodo que sigue. */
function seguir(atras) {
  const { id, k } = celda.value
  const p = periodos.value[periodos.value.findIndex((x) => x.k === k) + (atras ? -1 : 1)]
  if (cerrarCelda() && p) abrirCelda(id, p.k)
}
/** Suma aquí lo que falta o quita de aquí lo que sobra. */
const ajustar = (f, k) => poner(f.id, k, (montos.value[f.id][k] || 0) + faltas.value.get(f.id))
const sePuedeAjustar = (f, k) => faltas.value.get(f.id) > 0 || (faltas.value.get(f.id) < 0 && (montos.value[f.id][k] || 0) >= -faltas.value.get(f.id))

// ───── Periodos ─────
function cambiarFecha(i, cual, f) {
  if (!f) return
  const p = periodos.value[i]
  const n = diasEntre(p[cual], f)
  p[cual] = f
  errores.value = []
  if (!correr.value) return
  if (cual === 'desde') p.hasta = sumarDias(p.hasta, n)
  for (const x of periodos.value.slice(i + 1)) {
    x.desde = sumarDias(x.desde, n)
    x.hasta = sumarDias(x.hasta, n)
  }
}
/** Al final, tan largo como el último. */
function agregarPeriodo() {
  const u = periodos.value.at(-1)
  const desde = sumarDias(u.hasta, 1)
  periodos.value.push({ k: siguiente++, desde, hasta: sumarDias(desde, Math.max(0, diasEntre(u.desde, u.hasta))) })
  errores.value = []
}
async function quitarPeriodo(i) {
  const { k } = periodos.value[i]
  if (totales.value[i] > 0) {
    try {
      await ElMessageBox.confirm(`El periodo ${i + 1} tiene ${simboloMoneda(props.datos.moneda)} ${soles(totales.value[i])} programados. Si lo quitas, tendrás que repartirlos en los otros periodos.`, 'Quitar periodo', { confirmButtonText: 'Quitar', cancelButtonText: 'Volver', type: 'warning' })
    } catch {
      return
    }
  }
  periodos.value.splice(i, 1)
  for (const m of Object.values(montos.value)) delete m[k]
  errores.value = []
}
/** Lo que está mal en las fechas de cada periodo. */
const malFecha = computed(() => periodos.value.map((p, i) => {
  if (p.desde > p.hasta) return 'Termina antes de empezar'
  return i && p.desde <= periodos.value[i - 1].hasta ? 'Se cruza con el periodo anterior' : ''
}))
const falta = computed(() => (props.pideMotivo && !motivo.value.trim() ? 'Escribe el motivo de la modificación.' : !dias.value.length ? 'Marca los días que se trabaja.' : malFecha.value.some(Boolean) ? 'Corrige las fechas de los periodos.' : pendientes.value ? `Hay ${pendientes.value} ${pendientes.value === 1 ? 'partida que no suma' : 'partidas que no suman'} su parcial.` : ''))

// ───── Guardar ─────
const cuerpo = (guardar) => ({
  cronograma_id: props.datos.cronograma.id, guardar, dias: dias.value, motivo: motivo.value.trim(),
  periodos: periodos.value.map(({ desde, hasta }) => ({ desde, hasta })),
  filas: partidas.value.map((f) => ({ id: f.id, montos: Object.fromEntries(periodos.value.flatMap((p, i) => (montos.value[f.id][p.k] ? [[i, (montos.value[f.id][p.k] / 100).toFixed(2)]] : []))) })),
})
async function guardar() {
  if (!cerrarCelda() || falta.value) return
  if (foto() === inicial) {
    ElMessage.info('Todavía no cambiaste nada.')
    return
  }
  guardando.value = true
  errores.value = []
  try {
    const r = await modificarCronograma(props.datos.proyecto.id, cuerpo(false))
    if (r.con_errores) {
      errores.value = [...r.errores, ...r.filas.flatMap((f) => f.errores.map((e) => `${f.item}: ${e}`))]
      return
    }
    if (r.avisos.length) {
      try {
        await ElMessageBox.confirm(h('ul', { class: 'list-disc pl-4' }, r.avisos.map((a) => h('li', a))), 'Revisa esto antes de guardar', { confirmButtonText: 'Está bien, guardar', cancelButtonText: 'Volver', type: 'warning' })
      } catch {
        return
      }
    }
    const listo = await modificarCronograma(props.datos.proyecto.id, cuerpo(true))
    inicial = foto()
    visible.value = false
    emit('guardado', listo)
    ElMessage.success('Modificatoria guardada. Falta la conformidad del residente.')
  } catch (e) {
    errores.value = [Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.']
  } finally {
    guardando.value = false
  }
}
async function alCerrar(cerrar) {
  if (guardando.value) return
  cerrarCelda()
  if (foto() !== inicial) {
    try {
      await ElMessageBox.confirm('Se pierden los cambios que no guardaste. ¿Salir?', 'Salir sin guardar', { confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Seguir modificando', type: 'warning' })
    } catch {
      return
    }
  }
  if (typeof cerrar === 'function') cerrar()
  else visible.value = false
}
function pie({ columns }) {
  const primera = columns.length - periodos.value.length
  const total = totales.value.reduce((a, b) => a + b, 0)
  let va = 0
  const acumulado = totales.value.map((t) => (va += t))
  const pct = (n) => (total ? `${numeroS10((n * 100) / total)} %` : '')
  return columns.map((_, c) => (c === 1 ? 'Costo directo\nAvance acumulado (%)' : c === primera - 2 ? soles(total) : c >= primera ? `${soles(totales.value[c - primera])}\n${pct(acumulado[c - primera])}` : ''))
}
</script>

<template>
  <el-dialog v-model="visible" fullscreen :close-on-press-escape="false" :before-close="alCerrar" destroy-on-close title="Modificar cronograma" data-modificar-cronograma>
    <div class="space-y-3">
      <div class="flex flex-wrap items-start gap-x-8 gap-y-3">
        <div class="min-w-80 flex-1">
          <p class="mb-2 text-sm">Obra: <b>{{ nombreProyecto(datos.proyecto) }}</b></p>
          <template v-if="pideMotivo">
            <div class="mb-1 text-sm font-semibold">¿Por qué se modifica?</div>
            <el-input v-model="motivo" maxlength="500" placeholder="Por ejemplo: paralización por lluvias del 10/12 al 14/12" data-motivo />
            <p class="mt-1 text-xs text-gray-500">El cronograma actual sigue valiendo hasta que el residente dé su conformidad a este.</p>
          </template>
        </div>
        <div>
          <div class="mb-1 text-sm font-semibold">Días que se trabaja</div>
          <el-checkbox-group v-model="dias" data-dias>
            <el-checkbox v-for="d in DIAS" :key="d.valor" :value="d.valor" class="!mr-4">{{ d.texto }}</el-checkbox>
          </el-checkbox-group>
        </div>
      </div>

      <el-alert v-if="errores.length" type="error" show-icon :closable="false" title="No se guardó nada:" data-errores>
        <ul class="max-h-32 list-disc overflow-auto pl-4"><li v-for="e in errores" :key="e">{{ e }}</li></ul>
      </el-alert>

      <div class="flex flex-wrap items-center gap-3">
        <el-button :icon="Calendar" :type="malFecha.some(Boolean) ? 'danger' : ''" data-boton="ver-fechas" @click="verFechas = !verFechas">{{ verFechas ? 'Ocultar fechas y periodos' : 'Cambiar fechas y periodos' }}</el-button>
        <el-input v-model="buscar" clearable placeholder="Buscar partida" class="!w-56" data-buscar />
        <el-switch v-model="soloPendientes" :active-text="`Ver solo las que no suman (${pendientes})`" data-solo-pendientes />
        <span class="text-sm text-gray-500">Haz clic en un monto para cambiarlo. Con <b>+</b> o <b>−</b> pones ahí lo que falta o quitas lo que sobra.</span>
      </div>

      <div v-if="verFechas" class="rounded border border-gray-200 p-3 dark:border-gray-700" data-panel-fechas>
        <el-checkbox v-model="correr" data-correr>Al cambiar una fecha, correr también los periodos que siguen</el-checkbox>
        <div class="mt-2 flex max-h-56 flex-wrap gap-x-6 gap-y-2 overflow-auto">
          <div v-for="(p, i) in periodos" :key="p.k" :data-periodo="i + 1">
            <div class="flex items-center gap-2 text-sm">
              <span class="w-20">Periodo {{ i + 1 }}</span>
              <el-date-picker :model-value="p.desde" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" class="!w-36" data-desde @update:model-value="(f) => cambiarFecha(i, 'desde', f)" />
              <span>al</span>
              <el-date-picker :model-value="p.hasta" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" class="!w-36" data-hasta @update:model-value="(f) => cambiarFecha(i, 'hasta', f)" />
              <el-button :icon="Delete" text type="danger" :disabled="periodos.length === 1" :aria-label="`Quitar el periodo ${i + 1}`" data-quitar-periodo @click="quitarPeriodo(i)" />
            </div>
            <div v-if="malFecha[i]" class="pl-20 text-xs text-red-600 dark:text-red-400" data-mal-fecha>{{ malFecha[i] }}</div>
          </div>
        </div>
        <el-button class="mt-3" size="small" :icon="Plus" :disabled="periodos.length >= PERIODOS_MAXIMO" data-boton="agregar-periodo" @click="agregarPeriodo">Agregar periodo al final</el-button>
      </div>

      <el-table :data="filas" row-key="id" border size="small" :height="verFechas ? '45vh' : '62vh'" show-summary :summary-method="pie" class="cuadro-modificar" empty-text="Ninguna partida" data-cuadro-modificar>
        <el-table-column label="Ítem" width="100" fixed><template #default="{ row }"><span :class="claseNivel(row.es_titulo ? row.nivel : 9)">{{ row.item }}</span></template></el-table-column>
        <el-table-column label="Descripción" min-width="260" fixed show-overflow-tooltip><template #default="{ row }"><span :class="[claseNivel(row.es_titulo ? row.nivel : 9), row.es_titulo ? 'font-semibold' : '']">{{ row.descripcion }}</span></template></el-table-column>
        <el-table-column :label="`Parcial ${simboloMoneda(datos.moneda)}`" width="110" align="right"><template #default="{ row }">{{ numeroS10(row.parcial) }}</template></el-table-column>
        <el-table-column label="Por repartir" width="125" align="right">
          <template #default="{ row }">
            <template v-if="!row.es_titulo">
              <span v-if="faltas.get(row.id)" class="font-semibold text-red-600 dark:text-red-400" :data-falta="row.item">{{ faltas.get(row.id) > 0 ? 'Falta' : 'Sobra' }} {{ soles(Math.abs(faltas.get(row.id))) }}</span>
              <el-icon v-else class="text-green-600"><Check /></el-icon>
            </template>
          </template>
        </el-table-column>
        <el-table-column v-for="(p, i) in periodos" :key="p.k" width="132" align="right">
          <template #header>
            <div class="text-center leading-tight" :class="{ 'text-red-600': malFecha[i] }">
              <div>Periodo {{ i + 1 }}</div>
              <div class="font-normal" :title="`${fechaCorta(p.desde)} al ${fechaCorta(p.hasta)}`">{{ fechaCorta(p.desde, false) }} - {{ fechaCorta(p.hasta, false) }}</div>
            </div>
          </template>
          <template #default="{ row }">
            <span v-if="row.es_titulo" class="font-semibold">{{ titulos.get(row.item)?.[p.k] ? soles(titulos.get(row.item)[p.k]) : '' }}</span>
            <input v-else-if="esCelda(row, p.k)" v-model="escrito" class="celda celda-abierta" inputmode="decimal" data-celda-abierta @blur="esCelda(row, p.k) && cerrarCelda()" @keydown.enter.prevent="seguir(false)" @keydown.tab.prevent="seguir($event.shiftKey)" @keydown.esc.stop="celda = null" />
            <div v-else class="flex items-center gap-1">
              <button v-if="sePuedeAjustar(row, p.k)" type="button" class="ajustar" :title="faltas.get(row.id) > 0 ? `Poner aquí los ${soles(faltas.get(row.id))} que faltan` : `Quitar de aquí los ${soles(-faltas.get(row.id))} que sobran`" :data-ajustar="`${row.item}|${i + 1}`" @click="ajustar(row, p.k)">{{ faltas.get(row.id) > 0 ? '+' : '−' }}</button>
              <button type="button" class="celda" :aria-label="`${row.item}, periodo ${i + 1}`" :data-celda="`${row.item}|${i + 1}`" @click="abrirCelda(row.id, p.k)">{{ montos[row.id]?.[p.k] ? soles(montos[row.id][p.k]) : '\u00a0' }}</button>
            </div>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <template #footer>
      <div class="flex flex-wrap items-center justify-end gap-3">
        <span v-if="falta" class="text-sm text-amber-600 dark:text-amber-400" data-falta-para-guardar>{{ falta }}</span>
        <el-button data-boton="cancelar-modificacion" @click="alCerrar()">Cancelar</el-button>
        <el-button type="success" :icon="Check" :disabled="!!falta" :loading="guardando" data-boton="guardar-modificacion" @click="guardar">Guardar</el-button>
      </div>
    </template>
  </el-dialog>
</template>

<style scoped>
.celda {
  flex: 1;
  width: 100%;
  min-width: 0;
  height: 22px;
  padding: 0 4px;
  text-align: right;
  border: 1px solid transparent;
  border-radius: 3px;
  background: transparent;
  cursor: text;
}
.celda:hover,
.celda:focus-visible {
  border-color: var(--el-color-primary-light-5);
}
.celda-abierta {
  border-color: var(--el-color-primary);
  background: var(--el-bg-color);
  outline: none;
}
.ajustar {
  flex: none;
  width: 18px;
  height: 18px;
  line-height: 16px;
  border-radius: 3px;
  color: #fff;
  background: var(--el-color-primary);
}
.cuadro-modificar :deep(.el-table__footer .cell) {
  white-space: pre-line;
  font-weight: 600;
}
.cuadro-modificar :deep(.el-table__footer td) {
  vertical-align: top;
}
</style>
