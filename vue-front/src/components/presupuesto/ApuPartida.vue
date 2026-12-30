<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Edit, Check, Download, Plus, Delete } from '@element-plus/icons-vue'
import { verApu, guardarApu, excelApus, guardarComplemento } from '@/api/presupuestos'
import MotivoCambio from '@/components/presupuesto/MotivoCambio.vue'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { numeroS10, simboloMoneda, errorPresupuesto, TIPOS_RECURSO, calcularApu, esPorcentaje, esDetalle, porCuadrilla, originales, originalParecido } from '@/utils/presupuesto'

/**
 * El APU de una partida, con la forma de la hoja APU: a la izquierda por
 * unidad, a la derecha por el metrado total. Se abre al hacer clic en el
 * precio. Con «Modificar APU» se cambian rendimiento y recursos: aquí se
 * calcula mientras se escribe y, al guardar, el servidor vuelve a calcular y
 * pone el precio en el presupuesto.
 * Emite `guardado` con los datos nuevos del presupuesto.
 */
const props = defineProps({
  quien: { type: String, default: 'empleado' },
  proyecto: { type: Object, default: null },
  partida: { type: Object, default: null },
  puedeEditar: { type: Boolean, default: false },
  conMotivo: { type: Boolean, default: false }, // la base está fijada: el cambio pide motivo
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const datos = ref(null) // { partida, jornada, moneda, apu }
const cargando = ref(false)
const editando = ref(false)
const guardando = ref(false)
const bajando = ref(false)
const errorGuardar = ref('')
const form = ref(vacio())
const motivo = ref('')
const documento = ref('')
let inicial = ''
let clave = 0

function vacio() {
  return { rendimiento_unidad: '', rendimiento_mo: '', rendimiento_eq: '', recursos: [] }
}
/** 0.16000000 → «0.16». */
const limpio = (v) => (v === null || v === undefined || v === '' ? '' : String(v).includes('.') ? String(v).replace(/0+$/, '').replace(/\.$/, '') : String(v))

const simbolo = computed(() => simboloMoneda(datos.value?.moneda))
const partida = computed(() => datos.value?.partida || props.partida)
const metrado = computed(() => Number(partida.value?.metrado || 0))
const jornada = computed(() => Number(datos.value?.jornada || 8))
/** En el formulario el porcentaje se escribe 3 (no 0.03). */
const cantidadReal = (r) => (r.cantidad === '' ? '' : esPorcentaje(r.unidad) ? Number((Number(r.cantidad) / 100).toFixed(8)) : r.cantidad)
const calculado = computed(() =>
  calcularApu(
    form.value.recursos.map((r) => ({ ...r, cantidad: cantidadReal(r) })),
    form.value.rendimiento_mo,
    form.value.rendimiento_eq,
    jornada.value
  )
)
const precio = computed(() => (editando.value ? calculado.value.precio : Number(datos.value?.apu?.precio ?? partida.value?.precio ?? 0)))
const parcial = computed(() => (editando.value ? Math.round((precio.value * metrado.value + Number.EPSILON) * 100) / 100 : Number(partida.value?.parcial || 0)))
const cambio = computed(() => editando.value && Math.abs(precio.value - Number(partida.value?.precio || 0)) >= 0.00005)

const TOTALES = { mano_obra: 'Cantidad de HH', material: 'Cantidad de insumos', herramienta: 'Cantidad de herram.', equipo: 'Cantidad de equipos', subcontrato: 'Cantidad de subcontr.' }
const secciones = computed(() => {
  const filas = form.value.recursos.map((r, i) => ({ r, c: calculado.value.recursos[i] }))
  return TIPOS_RECURSO.map((t) => ({ ...t, total: TOTALES[t.valor], cuadrilla: t.valor === 'mano_obra' || t.valor === 'equipo', filas: filas.filter((f) => f.r.tipo === t.valor) }))
})
const laCalcula = (r) => !esDetalle(r) && porCuadrilla(r, r.tipo === 'mano_obra' ? form.value.rendimiento_mo : form.value.rendimiento_eq)
const verCantidad = (c) => (esPorcentaje(c.unidad) ? `${numeroS10(c.cantidad * 100)} %` : numeroS10(c.cantidad, 4))

// ───── Complementar materiales (cómo se compra cada insumo) ─────
const complementos = computed(() => datos.value?.complementos || [])
const complementoDe = (r) => (r.tipo === 'material' && !esDetalle(r) ? complementos.value.find((x) => x.necesita !== null && x.insumo === r.descripcion && x.unidad === r.unidad) : null)
const sueltos = computed(() => complementos.value.filter((x) => x.necesita === null))
async function quitarSuelto(x) {
  try {
    datos.value = await guardarComplemento(props.proyecto.id, props.partida.id, { insumo: x.insumo, unidad: x.unidad, items: [] })
  } catch (e) {
    ElMessage.error(errorPresupuesto(e, 'No se pudo quitar.'))
  }
}

function llenar() {
  const a = datos.value?.apu
  form.value = a
    ? {
        rendimiento_unidad: a.rendimiento_unidad || '',
        rendimiento_mo: limpio(a.rendimiento_mo),
        rendimiento_eq: limpio(a.rendimiento_eq),
        recursos: a.recursos.map((r) => ({
          clave: ++clave,
          tipo: r.tipo,
          descripcion: r.descripcion,
          unidad: r.unidad,
          cuadrilla: limpio(r.cuadrilla),
          cantidad: esPorcentaje(r.unidad) ? limpio((Number(r.cantidad) * 100).toFixed(6)) : limpio(r.cantidad),
          precio: r.detalle ? '' : limpio(r.precio),
          sinPrecio: !!r.detalle,
        })),
      }
    : vacio()
  // De qué fila es cada detalle: '' = de ninguna; sin definir, la propone el sistema.
  a?.recursos.forEach((r, i) => r.detalle && (form.value.recursos[i].detalleDe = form.value.recursos[r.detalle_de]?.clave ?? ''))
  inicial = JSON.stringify(form.value)
  errorGuardar.value = ''
}

watch(visible, async (abierta) => {
  if (!abierta) return
  datos.value = null
  editando.value = false
  form.value = vacio()
  cargando.value = true
  try {
    datos.value = await verApu(props.quien, props.proyecto.id, props.partida.id)
    llenar()
  } catch (e) {
    ElMessage.error(errorPresupuesto(e, 'No se pudo cargar el APU.'))
    visible.value = false
  } finally {
    cargando.value = false
  }
})

function modificar() {
  if (!datos.value.apu) form.value.rendimiento_unidad = partida.value.unidad ? `${partida.value.unidad}/DIA` : ''
  inicial = JSON.stringify(form.value)
  motivo.value = ''
  documento.value = ''
  editando.value = true
}

/** En un APU que ya existe se agrega como detalle, con el precio bloqueado; con precio, solo si se pide o si la sección no tiene de quién ser detalle. */
function agregar(tipo, conPrecio = !datos.value?.apu || (tipo !== 'material' && !originales(form.value.recursos, tipo).length)) {
  const unidad = (conPrecio ? { mano_obra: 'HH', equipo: 'HM', herramienta: '%MO' } : { mano_obra: 'HH', equipo: 'UND', herramienta: 'UND' })[tipo] || ''
  form.value.recursos.push({
    clave: ++clave,
    tipo,
    descripcion: conPrecio && tipo === 'herramienta' ? 'HERRAMIENTAS MANUALES' : '',
    unidad,
    cuadrilla: '',
    cantidad: conPrecio && tipo === 'herramienta' ? '3' : '',
    precio: '',
    sinPrecio: !conPrecio,
  })
}
/** El recurso del que es detalle esa fila: el elegido o, si no se eligió, el parecido. */
const originalDe = (r) => (!esDetalle(r) ? undefined : r.detalleDe === undefined ? originalParecido(r, form.value.recursos) : originales(form.value.recursos, r.tipo).find((x) => x.clave === r.detalleDe))
const tieneDetalle = (r) => !esDetalle(r) && form.value.recursos.some((x) => originalDe(x)?.clave === r.clave)
const quitar = (r) => (form.value.recursos = form.value.recursos.filter((x) => x.clave !== r.clave))

/** ¿Puede perder lo escrito? Pregunta solo si cambió algo. */
async function descartar() {
  if (!editando.value || JSON.stringify(form.value) === inicial) return true
  try {
    await ElMessageBox.confirm('Hay cambios sin guardar en este APU.', 'Salir sin guardar', { confirmButtonText: 'Salir sin guardar', cancelButtonText: 'Seguir aquí', type: 'warning' })
    return true
  } catch {
    return false
  }
}
async function cancelar() {
  if (!(await descartar())) return
  editando.value = false
  llenar()
}
async function alCerrar(cerrar) {
  if (guardando.value) return
  if (await descartar()) cerrar()
}

async function guardar() {
  if (props.conMotivo && !motivo.value.trim()) return (errorGuardar.value = 'Escribe el motivo del cambio.')
  guardando.value = true
  errorGuardar.value = ''
  const antes = Number(partida.value.precio || 0)
  try {
    const r = await guardarApu(props.proyecto.id, props.partida.id, {
      motivo: motivo.value,
      documento: documento.value,
      rendimiento_unidad: form.value.rendimiento_unidad,
      rendimiento_mo: form.value.rendimiento_mo,
      rendimiento_eq: form.value.rendimiento_eq,
      recursos: form.value.recursos.map((x) => ({
        tipo: x.tipo,
        descripcion: x.descripcion,
        unidad: x.unidad,
        cuadrilla: x.cuadrilla,
        // Un porcentaje mal escrito se manda tal cual, para que el servidor lo diga.
        cantidad: Number.isNaN(cantidadReal(x)) ? x.cantidad : cantidadReal(x),
        precio: esPorcentaje(x.unidad) ? '' : x.precio,
        detalle: esDetalle(x),
        detalle_de: esDetalle(x) && originalDe(x) ? form.value.recursos.indexOf(originalDe(x)) : null,
      })),
    })
    datos.value = { partida: r.partida, jornada: r.jornada, moneda: r.moneda, apu: r.apu, complementos: r.complementos }
    llenar()
    editando.value = false
    emit('guardado', r.presupuesto)
    ElMessage.success(`APU guardado. Precio de la partida: ${simbolo.value} ${numeroS10(antes, 4)} → ${simbolo.value} ${numeroS10(r.partida.precio, 4)}.`)
  } catch (e) {
    errorGuardar.value = errorPresupuesto(e, 'No se pudo guardar el APU.')
  } finally {
    guardando.value = false
  }
}

async function bajar() {
  bajando.value = true
  try {
    descargarArchivo(await excelApus(props.quien, props.proyecto.id, props.partida.id), `apu-${props.proyecto.codigo}-${partida.value.item}.xlsx`)
  } catch {
    ElMessage.error('No se pudo descargar el Excel.')
  } finally {
    bajando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" :title="editando ? 'Modificar APU' : 'APU de la partida'" width="min(1300px, 97vw)" top="3vh" :close-on-click-modal="false" :before-close="alCerrar">
    <div v-loading="cargando" class="min-h-40" data-apu>
      <template v-if="datos">
        <!-- Datos de la partida -->
        <div class="flex flex-wrap items-stretch justify-between gap-3 mb-3 text-sm">
          <div class="flex-1 min-w-64 space-y-1">
            <div><span class="etiqueta">N.º de partida</span> <b data-apu-dato="item">{{ partida.item }}</b></div>
            <div><span class="etiqueta">Partida</span> <b>{{ partida.descripcion }}</b></div>
            <div><span class="etiqueta">Metrado final</span> <b data-apu-dato="metrado">{{ numeroS10(partida.metrado, 4) || '—' }} {{ partida.unidad }}</b></div>
            <div>
              <span class="etiqueta">Precio unitario</span> <b data-apu-dato="precio">{{ simbolo }} {{ numeroS10(precio, 4) }}</b>
              <span v-if="cambio" class="ml-2 text-xs text-amber-700 dark:text-amber-400" data-apu-antes>antes {{ simbolo }} {{ numeroS10(partida.precio, 4) }}</span>
            </div>
          </div>
          <div class="rounded-lg bg-[#002060] text-white px-5 py-3 text-center flex flex-col justify-center">
            <div class="text-xs">Subtotal de presupuesto por partida</div>
            <div class="text-xl font-bold" data-apu-dato="parcial">{{ simbolo }} {{ numeroS10(parcial) }}</div>
          </div>
        </div>

        <div v-if="!datos.apu && !editando" class="text-center py-6" data-sin-apu>
          <p class="text-gray-500 mb-3">Esta partida todavía no tiene APU{{ partida.precio ? ': su precio se escribió a mano o vino del Excel' : '' }}.</p>
          <el-button v-if="puedeEditar" type="primary" :icon="Plus" data-boton="crear-apu" @click="modificar">Crear APU</el-button>
        </div>

        <template v-else>
          <!-- Rendimiento -->
          <div class="flex flex-wrap items-end gap-3 mb-3 text-sm" data-rendimiento>
            <template v-if="editando">
              <label><span class="block text-xs text-gray-500">Rendimiento: unidad</span><el-input v-model="form.rendimiento_unidad" maxlength="30" placeholder="M2/DIA" class="!w-32" data-apu-campo="rendimiento_unidad" /></label>
              <label><span class="block text-xs text-gray-500">Mano de obra (MO)</span><el-input v-model="form.rendimiento_mo" inputmode="decimal" class="!w-32" data-apu-campo="rendimiento_mo" /></label>
              <label><span class="block text-xs text-gray-500">Equipos (EQ)</span><el-input v-model="form.rendimiento_eq" inputmode="decimal" class="!w-32" data-apu-campo="rendimiento_eq" /></label>
            </template>
            <span v-else>Rendimiento: <b>{{ form.rendimiento_unidad || '—' }}</b> · MO <b>{{ numeroS10(form.rendimiento_mo, 4) || '—' }}</b> · EQ <b>{{ numeroS10(form.rendimiento_eq, 4) || '—' }}</b></span>
            <span class="text-xs text-gray-500">Jornada: {{ jornada }} horas. Horas = cuadrilla × jornada ÷ rendimiento.</span>
          </div>

          <!-- Recursos, como la hoja -->
          <div class="overflow-x-auto">
            <table class="hoja w-full min-w-[1050px] text-xs" data-apu-tabla>
              <colgroup>
                <col /><col style="width: 90px" /><col style="width: 90px" /><col style="width: 105px" /><col style="width: 105px" /><col style="width: 95px" />
                <col style="width: 115px" /><col style="width: 90px" /><col style="width: 105px" /><col v-if="editando" style="width: 44px" />
              </colgroup>
              <tbody v-for="s in secciones" :key="s.valor" :data-seccion="s.valor">
                <tr class="seccion">
                  <td colspan="6">
                    <div class="flex items-center gap-2">
                      <span class="flex-1">{{ s.texto }}</span>
                      <el-button v-if="editando" size="small" :icon="Plus" :data-agregar="s.valor" @click="agregar(s.valor)">Agregar</el-button>
                      <el-button v-if="editando && datos.apu" size="small" :icon="Plus" title="Recurso nuevo que sí suma al precio de la partida" class="!ml-0" :data-agregar-con-precio="s.valor" @click="agregar(s.valor, true)">Con precio</el-button>
                    </div>
                  </td>
                  <td colspan="3" class="text-center">Por el metrado total</td>
                  <td v-if="editando" />
                </tr>
                <tr v-if="s.filas.length" class="titulos">
                  <th class="!text-left">Descripción</th><th>U.M.</th><th>{{ s.cuadrilla ? 'Cuadrilla' : '' }}</th><th>Cantidad</th><th>Precio {{ simbolo }}</th><th>Parcial {{ simbolo }}</th>
                  <th>{{ s.total }}</th><th>Precio {{ simbolo }}</th><th>Parcial {{ simbolo }}</th><th v-if="editando" />
                </tr>
                <template v-for="{ r, c } in s.filas" :key="r.clave">
                <tr data-recurso>
                  <template v-if="editando">
                    <td>
                      <el-input v-model="r.descripcion" size="small" maxlength="300" placeholder="Descripción" data-r="descripcion" />
                      <div v-if="esDetalle(r)" class="flex items-center gap-2 text-xs text-gray-500 mt-1" data-detalle>
                        <span class="whitespace-nowrap">Detalle de</span>
                        <el-select :model-value="originalDe(r)?.clave" size="small" clearable placeholder="Elige el recurso original" data-r="detalle-de" @update:model-value="(v) => (r.detalleDe = v ?? '')">
                          <el-option v-for="o in originales(form.recursos, r.tipo)" :key="o.clave" :value="o.clave" :label="`${o.descripcion} (${o.unidad})`" />
                        </el-select>
                      </div>
                      <div v-else-if="tieneDetalle(r)" class="text-xs text-amber-700 dark:text-amber-400 mt-1" data-con-detalle>{{ r.tipo === 'material' ? 'Se pide por su detalle' : 'Tiene detalle' }}</div>
                    </td>
                    <td><el-input v-model="r.unidad" size="small" maxlength="20" data-r="unidad" /></td>
                    <td><el-input v-if="s.cuadrilla && !esDetalle(r)" v-model="r.cuadrilla" size="small" inputmode="decimal" data-r="cuadrilla" /></td>
                    <td class="num">
                      <span v-if="laCalcula(r)" title="La calcula el sistema: cuadrilla × jornada ÷ rendimiento" data-r="cantidad-calculada">{{ verCantidad(c) }}</span>
                      <el-input v-else v-model="r.cantidad" size="small" inputmode="decimal" data-r="cantidad"><template v-if="esPorcentaje(r.unidad)" #suffix>%</template></el-input>
                    </td>
                    <td class="num">
                      <span v-if="esPorcentaje(r.unidad) && !esDetalle(r)" title="La mano de obra de la partida">{{ numeroS10(c.precio, 4) }}</span>
                      <el-input v-else v-model="r.precio" size="small" inputmode="decimal" :disabled="r.sinPrecio" :placeholder="r.sinPrecio ? '0.00' : ''" data-r="precio" />
                    </td>
                  </template>
                  <template v-else>
                    <td>
                      {{ r.descripcion }}
                      <el-tag v-if="esDetalle(r)" size="small" type="success" class="ml-2" data-detalle>{{ originalDe(r) ? `Detalle de ${originalDe(r).descripcion}` : 'Solo detalle' }}</el-tag>
                      <el-tag v-else-if="tieneDetalle(r)" size="small" type="info" class="ml-2" data-con-detalle>{{ r.tipo === 'material' ? 'Se pide por su detalle' : 'Tiene detalle' }}</el-tag>
                    </td>
                    <td class="text-center">{{ r.unidad }}</td><td class="num">{{ numeroS10(r.cuadrilla, 4) }}</td><td class="num">{{ verCantidad(c) }}</td><td class="num">{{ esDetalle(r) ? '' : numeroS10(c.precio, 4) }}</td>
                  </template>
                  <td class="num" data-r="parcial">{{ numeroS10(c.parcial, 4) }}</td>
                  <td class="num total" data-r="cantidad-total">{{ numeroS10(esDetalle(r) ? 0 : c.cantidad * metrado, 4) }}</td><td class="num total">{{ numeroS10(c.precio, 4) }}</td><td class="num total" data-r="total">{{ numeroS10(c.cantidad * metrado * c.precio) }}</td>
                  <td v-if="editando" class="text-center"><el-button size="small" type="danger" text :icon="Delete" aria-label="Quitar recurso" data-r="quitar" @click="quitar(r)" /></td>
                </tr>
                <tr v-if="complementoDe(r)?.items.length" class="compra" :data-compra="r.descripcion">
                  <td colspan="6">
                    <div v-for="(i, n) in complementoDe(r).items" :key="n" class="pl-4">↳ Se compra: <b>{{ numeroS10(i.cantidad) }} {{ i.unidad_compra }}</b> de {{ i.descripcion }} <span class="text-gray-500">(1 {{ i.unidad_compra }} = {{ numeroS10(i.equivale, 4) }} {{ r.unidad }})</span></div>
                  </td>
                  <td class="num">{{ numeroS10(complementoDe(r).cubre, 4) }}<div v-if="complementoDe(r).falta" class="text-red-600" data-falta>No alcanza</div></td>
                  <td />
                  <td class="num">{{ Number(complementoDe(r).costo) ? numeroS10(complementoDe(r).costo) : '' }}<div v-if="complementoDe(r).pasa_costo" class="text-amber-700 dark:text-amber-400" data-pasa>Pasa lo presupuestado</div></td>
                  <td v-if="editando" />
                </tr>
                </template>
                <tr v-if="!s.filas.length"><td colspan="9" class="text-gray-400">Sin recursos</td><td v-if="editando" /></tr>
              </tbody>
            </table>
          </div>
          <el-alert v-if="!editando && sueltos.length" type="warning" show-icon :closable="false" class="mt-2" title="Datos de compra de insumos que ya no están en este APU:" data-sueltos>
            <div v-for="x in sueltos" :key="x.insumo + x.unidad">{{ x.insumo }} ({{ x.unidad }}) <el-button v-if="puedeEditar" link type="danger" size="small" @click="quitarSuelto(x)">Quitar</el-button></div>
          </el-alert>
          <p v-if="editando" class="text-xs text-gray-500 mt-2">
            Los números van con punto decimal. En unidades <b>HH</b> y <b>HM</b> con cuadrilla, la cantidad la calcula el sistema. En <b>%MO</b> escribe el porcentaje (3) y el sistema lo aplica a la mano de obra. <template v-if="datos.apu"><b>Agregar</b> pone un detalle sin precio, que no se multiplica por el metrado: indica de qué recurso es. En materiales, en los requerimientos se pedirá el detalle en vez del original. Si es un recurso nuevo que sí suma, usa <b>Con precio</b>.</template>
          </p>
          <p v-else-if="datos.apu?.actualizado_nombre" class="text-xs text-gray-400 mt-2">Actualizado por {{ datos.apu.actualizado_nombre }}</p>
          <MotivoCambio v-if="editando && conMotivo" v-model:motivo="motivo" v-model:documento="documento" class="mt-3" />
          <el-alert v-if="errorGuardar" :title="errorGuardar" type="error" show-icon :closable="false" class="mt-2" data-error-apu />
        </template>
      </template>
    </div>

    <template #footer>
      <template v-if="editando">
        <el-button :disabled="guardando" data-boton="cancelar-apu" @click="cancelar">Cancelar</el-button>
        <el-button type="primary" :icon="Check" :loading="guardando" data-boton="guardar-apu" @click="guardar">Guardar APU</el-button>
      </template>
      <template v-else>
        <el-button v-if="datos?.apu" :icon="Download" :loading="bajando" data-boton="excel-apu" @click="bajar">Descargar este APU</el-button>
        <el-button v-if="datos?.apu && puedeEditar" type="warning" :icon="Edit" data-boton="modificar-apu" @click="modificar">Modificar APU</el-button>
        <el-button data-boton="cerrar-apu" @click="visible = false">Cerrar</el-button>
      </template>
    </template>
  </el-dialog>
</template>

<style scoped>
.etiqueta {
  display: inline-block;
  width: 7.5rem;
  color: rgb(107 114 128);
}
.hoja td,
.hoja th {
  border: 1px solid rgb(229 231 235);
  padding: 4px 6px;
}
:global(.dark) .hoja td,
:global(.dark) .hoja th {
  border-color: rgb(55 65 81);
}
.hoja .seccion td {
  background: #00b0f0;
  color: #00202e;
  font-weight: 600;
}
.hoja .titulos th {
  background: #ffc000;
  color: #3a2c00;
  font-weight: 600;
  text-align: center;
}
.hoja .num {
  text-align: right;
  font-variant-numeric: tabular-nums;
}
.hoja .compra td {
  background: rgb(22 163 74 / 0.08);
}
.hoja .total {
  background: rgb(0 176 240 / 0.08);
}
</style>
