<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { opcionesContratos, verContratos, guardarContrato, quitarContrato } from '@/api/contratosAlquiler'
import PresupuestoContrato from '@/components/equipos/PresupuestoContrato.vue'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Contratos de alquiler» de equipos: horas máquina, tarifa y adelanto
 * acordados con el proveedor. Los digitan el administrador corporativo y el
 * gerente; de aquí saldrá la tarifa de la valorización a proveedores.
 */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'
const cargando = ref(true)
const guardando = ref(false)
const proyectos = ref([])
const proyectoId = ref(null)
const d = ref(null)
const form = ref(null) // el contrato que se digita
const errores = ref({})

const proveedor = computed(() => d.value?.proveedores.find((p) => p.clave === form.value?.proveedor))
// El contrato conserva su proveedor y sus equipos aunque el máster haya cambiado.
const proveedores = computed(() => (form.value?.propio && !d.value.proveedores.some((p) => p.clave === form.value.propio.clave) ? [...d.value.proveedores, form.value.propio] : d.value?.proveedores || []))
const equipos = computed(() => {
  const suyos = form.value?.propio?.clave === form.value?.proveedor ? form.value?.propio?.equipos || [] : []
  const delMaster = proveedor.value?.equipos || []
  return [...delMaster, ...suyos.filter((e) => !delMaster.some((x) => x.id === e.id))]
})
const simbolo = computed(() => d.value?.monedas.find((m) => m.id === form.value?.moneda_id)?.simbolo || 'S/')
const fecha = (f) => f.split('-').reverse().join('/')
const fechaHora = (iso) => new Date(iso).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })

async function cargar() {
  cargando.value = true
  form.value = null
  try {
    d.value = await verContratos(props.quien, proyectoId.value)
  } catch (e) {
    d.value = null
    ElMessage.error(errorDe(e, 'No se pudieron cargar los contratos.'))
  } finally {
    cargando.value = false
  }
}
onMounted(async () => {
  try {
    proyectos.value = (await opcionesContratos(props.quien)).proyectos
    proyectoId.value = proyectos.value[0]?.id ?? null
    if (proyectoId.value) return cargar()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar los proyectos.'))
  }
  cargando.value = false
})

const itemVacio = () => ({ equipo_id: null, concepto: '', cantidad: '', precio: '', horas_minimas: '' })
/** La moneda con la que Logística trabaja con ese proveedor; si no hay, soles. */
const deLogistica = (clave) => d.value.proveedores.find((p) => p.clave === clave)?.moneda
const monedaDe = (clave) => deLogistica(clave)?.id ?? d.value.monedas.find((m) => m.codigo === 'PEN')?.id
const notaMoneda = computed(() => {
  const f = form.value
  if (!f?.proveedor || f.id) return ''
  const m = deLogistica(f.proveedor)
  if (!m) return 'Logística no tiene órdenes ni cotizaciones enviadas a este proveedor: se puso soles.'
  return m.id === f.moneda_id ? `Automática: la de ${m.origen}.` : `Distinta de ${m.origen}.`
})
function cambiarProveedor() {
  form.value.items = [itemVacio()]
  if (!form.value.id) form.value.moneda_id = monedaDe(form.value.proveedor)
}
function nuevo() {
  errores.value = {}
  form.value = { id: null, numero: '', proveedor: d.value.proveedores.length === 1 ? d.value.proveedores[0].clave : null, descripcion: 'ALQUILER DE EQUIPOS', vigencia: null, moneda_id: monedaDe(d.value.proveedores.length === 1 ? d.value.proveedores[0].clave : null), igv: String(d.value.igv), adelanto: '', items: [itemVacio()] }
}
function modificar(c) {
  errores.value = {}
  const clave = c.proveedor_ruc || `n:${c.proveedor}`
  const texto = (v) => (v === null || Number(v) === 0 ? '' : String(Number(v)))
  form.value = {
    id: c.id, version: c.version, numero: c.numero, descripcion: c.descripcion, vigencia: [c.desde, c.hasta], moneda_id: c.moneda_id, igv: String(Number(c.igv)), adelanto: texto(c.adelanto), proveedor: clave,
    propio: { clave, ruc: c.proveedor_ruc, nombre: c.proveedor, equipos: c.items.map((i) => ({ id: i.equipo_id, codigo: i.codigo, nombre: i.equipo })) },
    items: c.items.map((i) => ({ equipo_id: i.equipo_id, concepto: i.concepto, cantidad: texto(i.cantidad), precio: texto(i.precio), horas_minimas: texto(i.horas_minimas) })),
  }
}
async function guardar() {
  const f = form.value
  guardando.value = true
  errores.value = {}
  try {
    d.value = await guardarContrato(props.quien, proyectoId.value, f.id, {
      version: f.version, numero: f.numero, proveedor: f.proveedor, descripcion: f.descripcion, desde: f.vigencia?.[0] ?? null, hasta: f.vigencia?.[1] ?? null,
      moneda_id: f.moneda_id, igv: f.igv, adelanto: f.adelanto, items: f.items,
    })
    form.value = null
    ElMessage.success('Contrato guardado.')
  } catch (e) {
    errores.value = Object.fromEntries(Object.entries(e?.response?.data?.errors || {}).map(([k, v]) => [k, v[0]]))
    ElMessage.error(Object.keys(errores.value).length ? 'Revisa los datos marcados en rojo.' : errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = false
  }
}
async function borrar(c) {
  try {
    await ElMessageBox.confirm(`Se borrará el contrato ${c.numero} de ${c.proveedor}.`, '¿Borrar el contrato?', { confirmButtonText: 'Sí, borrar', cancelButtonText: 'No', type: 'warning' })
  } catch {
    return
  }
  try {
    d.value = await quitarContrato(props.quien, proyectoId.value, c)
    ElMessage.success('Contrato borrado.')
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo borrar.'))
  }
}
const CAJA = 'rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 mb-4'
</script>

<template>
  <div data-contratos-alquiler>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Contratos de alquiler</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Lo acordado con cada proveedor de equipos: horas máquina, costo por hora y adelanto. Lo digitan el administrador corporativo y el gerente.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2 mb-4 [&_.el-button]:!ml-0">
      <el-select v-if="proyectos.length" v-model="proyectoId" class="!w-full sm:!w-96" :disabled="!!form" data-proyecto @change="cargar">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
      </el-select>
      <el-button v-if="d && !form" type="primary" :disabled="!d.proveedores.length" data-boton="nuevo" @click="nuevo">+ Nuevo contrato</el-button>
    </div>

    <div v-loading="cargando" class="min-h-40">
      <el-alert v-if="d && !d.proveedores.length" type="warning" show-icon :closable="false" class="mb-4" title="Este proyecto no tiene equipos pesados con proveedor en el máster de equipos. El jefe de equipos los registra primero." data-sin-equipos />

      <div v-if="form" :class="CAJA" data-formulario>
        <h3 class="font-semibold mb-3">{{ form.id ? `Modificar el contrato ${form.numero}` : 'Nuevo contrato' }}</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 mb-4 text-sm">
          <label>Proveedor
            <el-select v-model="form.proveedor" placeholder="Elige el proveedor" class="w-full" data-campo="proveedor" @change="cambiarProveedor">
              <el-option v-for="p in proveedores" :key="p.clave" :value="p.clave" :label="p.ruc ? `${p.nombre} — RUC ${p.ruc}` : p.nombre" />
            </el-select>
            <span v-if="errores.proveedor" class="text-xs text-red-600" data-error>{{ errores.proveedor }}</span>
          </label>
          <label>N.º de contrato
            <el-input v-model="form.numero" maxlength="60" data-campo="numero" />
            <span v-if="errores.numero" class="text-xs text-red-600" data-error>{{ errores.numero }}</span>
          </label>
          <label>Descripción del servicio
            <el-input v-model="form.descripcion" maxlength="200" data-campo="descripcion" />
            <span v-if="errores.descripcion" class="text-xs text-red-600" data-error>{{ errores.descripcion }}</span>
          </label>
          <div>Vigencia
            <el-date-picker v-model="form.vigencia" type="daterange" single-panel format="DD/MM/YYYY" value-format="YYYY-MM-DD" start-placeholder="Desde" end-placeholder="Hasta" unlink-panels class="!w-full" data-campo="vigencia" />
            <span v-if="errores.vigencia" class="text-xs text-red-600" data-error>{{ errores.vigencia }}</span>
          </div>
          <label>Moneda
            <el-select v-model="form.moneda_id" class="w-full" data-campo="moneda">
              <el-option v-for="m in d.monedas" :key="m.id" :value="m.id" :label="`${m.codigo} — ${m.nombre}`" />
            </el-select>
            <span v-if="errores.moneda_id" class="text-xs text-red-600" data-error>{{ errores.moneda_id }}</span>
            <span v-else-if="notaMoneda" class="text-xs text-gray-500" data-nota-moneda>{{ notaMoneda }}</span>
          </label>
        </div>
        <PresupuestoContrato v-if="form.proveedor" v-model="form" editar :equipos="equipos" :simbolo="simbolo" :errores="errores" />
        <div class="mt-4 flex gap-2">
          <el-button type="primary" :loading="guardando" data-boton="guardar" @click="guardar">Guardar contrato</el-button>
          <el-button :disabled="guardando" data-boton="cancelar" @click="form = null">Cancelar</el-button>
        </div>
      </div>

      <template v-else-if="d">
        <p v-if="!d.contratos.length && d.proveedores.length" class="text-sm text-gray-500" data-vacio>Todavía no hay contratos en este proyecto.</p>
        <div v-for="c in d.contratos" :key="c.id" :class="CAJA" :data-contrato="c.numero">
          <div class="flex flex-wrap items-start justify-between gap-2 mb-3">
            <div class="text-sm">
              <div class="font-semibold">{{ c.proveedor }}<span v-if="c.proveedor_ruc" class="font-normal text-gray-500"> · RUC {{ c.proveedor_ruc }}</span></div>
              <div>Contrato <b>{{ c.numero }}</b> · {{ c.descripcion }}</div>
              <div>Vigencia: del {{ fecha(c.desde) }} al {{ fecha(c.hasta) }} · Moneda: {{ c.moneda }}</div>
              <div class="text-[11px] text-gray-400">Último cambio: {{ c.actualizado_nombre }} · {{ fechaHora(c.actualizado_en) }}</div>
            </div>
            <div class="flex gap-2 [&_.el-button]:!ml-0">
              <el-button size="small" data-boton="modificar" @click="modificar(c)">Modificar</el-button>
              <el-button v-if="!c.valorizaciones" size="small" type="danger" plain data-boton="borrar" @click="borrar(c)">Borrar</el-button>
            </div>
          </div>
          <PresupuestoContrato :model-value="c" :simbolo="c.simbolo" />
        </div>
      </template>
    </div>
  </div>
</template>
