<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { View, Close, Download } from '@element-plus/icons-vue'
import { opcionesFuerzaLaboral, verFuerzaLaboral, excelFuerzaLaboral } from '@/api/fuerzaLaboral'
import { colorDe, MESES } from '@/utils/tareo'
import { fechaCorta } from '@/utils/rooster'
import { errorDe } from '@/utils/trasladoAlmacen'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * «Ver fuerza laboral» (solo ver): cuántas personas hubo en cada letra del
 * tareo entre DESDE y HASTA (una persona cuenta en cada letra que tuvo) y,
 * al pulsar una cantidad, quiénes son. Para el gerente, el administrador
 * corporativo, Recursos Humanos, el residente de obra, Producción y Control
 * de proyecto. quien: 'empleado' | 'staff'.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })

const cargando = ref(true)
const opciones = ref(null)
const proyectoId = ref(null)
const regimen = ref('construccion_civil')
const desde = ref('')
const hasta = ref('')
const buscando = ref(false)
const datos = ref(null)
const elegida = ref(null) // id de la letra elegida, 'todos' o null

onMounted(async () => {
  try {
    opciones.value = await opcionesFuerzaLaboral(props.quien)
    proyectoId.value = opciones.value.proyectos[0]?.id ?? null
    desde.value = opciones.value.desde
    hasta.value = opciones.value.hasta
  } catch (e) {
    if (e?.response?.status !== 403) ElMessage.error(errorDe(e, 'No se pudo cargar la fuerza laboral.'))
    opciones.value = null
  } finally {
    cargando.value = false
  }
})

// Los regímenes que ve en el proyecto elegido (Producción: solo construcción civil).
const regimenes = computed(() => {
  const ve = opciones.value?.proyectos.find((p) => p.id === proyectoId.value)?.regimenes
  return (opciones.value?.regimenes || []).filter((r) => !ve || ve.includes(r.valor))
})
watch(regimenes, (lista) => {
  if (lista.length && !lista.some((r) => r.valor === regimen.value)) regimen.value = lista[0].valor
})

async function buscar() {
  if (!proyectoId.value) return ElMessage.warning('Elige el proyecto.')
  if (!desde.value || !hasta.value) return ElMessage.warning('Elige las fechas DESDE y HASTA.')
  if (hasta.value < desde.value) return ElMessage.warning('HASTA no puede ser antes que DESDE.')
  buscando.value = true
  try {
    datos.value = await verFuerzaLaboral(props.quien, proyectoId.value, regimen.value, desde.value, hasta.value)
    elegida.value = null
    letraExcel.value = null
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo calcular la fuerza laboral.'))
  } finally {
    buscando.value = false
  }
}

const letra = computed(() => (datos.value && elegida.value && elegida.value !== 'todos' ? datos.value.cantidades.find((c) => c.id === elegida.value) : null))
const lista = computed(() => {
  if (!datos.value || !elegida.value) return []
  return elegida.value === 'todos' ? datos.value.personas : datos.value.personas.filter((p) => p.letras.includes(elegida.value))
})
const tituloLista = computed(() => (letra.value ? `Personal con ${letra.value.abreviatura} — ${letra.value.descripcion} (${lista.value.length})` : `Todo el personal del rango (${lista.value.length})`))
const sinTareo = computed(() => (datos.value?.meses || []).filter((m) => !m.estado).map((m) => `${MESES[m.mes - 1].toLowerCase()} ${m.anio}`))

function elegir(id, cantidad) {
  if (!cantidad) return
  elegida.value = elegida.value === id ? null : id
  if (id !== 'todos' && elegida.value) letraExcel.value = id
}

// ── Descargar en Excel: por leyenda (una letra) o en general ──
const letraExcel = ref(null)
const bajando = ref('')
const conPersonas = computed(() => (datos.value?.cantidades || []).filter((c) => c.cantidad > 0))
async function bajar(porLeyenda) {
  if (porLeyenda && !letraExcel.value) return ElMessage.warning('Elige la letra de la leyenda.')
  const d = datos.value
  const l = porLeyenda ? d.cantidades.find((c) => c.id === letraExcel.value) : null
  bajando.value = porLeyenda ? 'leyenda' : 'general'
  try {
    const nombre = `fuerza-laboral-${d.proyecto.codigo}-${d.regimen === 'construccion_civil' ? 'rcc' : 'comun'}-${d.desde}-al-${d.hasta}-${l ? l.abreviatura : 'general'}`.toLowerCase()
    descargarArchivo(await excelFuerzaLaboral(props.quien, d.proyecto.id, d.regimen, d.desde, d.hasta, l?.id), `${nombre}.xlsx`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo descargar el Excel.'))
  } finally {
    bajando.value = ''
  }
}
</script>

<template>
  <div class="space-y-4" data-fuerza-laboral>
    <div>
      <h1 class="text-xl font-semibold text-gray-800 dark:text-gray-100">Ver fuerza laboral</h1>
      <p class="text-sm text-gray-500">Solo para ver. Cuenta las personas de cada letra del tareo entre DESDE y HASTA: una persona cuenta en cada letra que tuvo al menos un día. Pulsa una cantidad para ver quiénes son.</p>
    </div>

    <div v-if="cargando" class="text-gray-500">Cargando…</div>
    <el-empty v-else-if="!opciones" description="No tienes acceso a la fuerza laboral de ningún proyecto." data-sin-acceso />

    <template v-else>
      <div class="flex flex-wrap items-end gap-3 bg-white dark:bg-gray-900 p-3 rounded border border-gray-200 dark:border-gray-700">
        <div>
          <div class="text-xs text-gray-500 mb-1">Proyecto</div>
          <el-select v-model="proyectoId" filterable style="width: 300px" data-campo="proyecto">
            <el-option v-for="p in opciones.proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}`" />
          </el-select>
        </div>
        <div>
          <div class="text-xs text-gray-500 mb-1">Desde</div>
          <div data-campo="desde"><el-date-picker v-model="desde" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" style="width: 150px" /></div>
        </div>
        <div>
          <div class="text-xs text-gray-500 mb-1">Hasta</div>
          <div data-campo="hasta"><el-date-picker v-model="hasta" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" :clearable="false" style="width: 150px" /></div>
        </div>
        <div>
          <div class="text-xs text-gray-500 mb-1">Seleccionar régimen</div>
          <el-radio-group v-model="regimen" data-campo="regimen">
            <el-radio-button v-for="r in regimenes" :key="r.valor" :value="r.valor" :data-regimen="r.valor">{{ r.valor === 'construccion_civil' ? 'CIVIL' : 'COMÚN' }}</el-radio-button>
          </el-radio-group>
        </div>
        <el-button type="primary" :icon="View" :loading="buscando" data-boton="ver-fuerza" @click="buscar">Ver fuerza laboral</el-button>
      </div>

      <template v-if="datos">
        <div class="font-semibold text-gray-800 dark:text-gray-100" data-titulo-fuerza>
          {{ datos.proyecto.codigo }} — {{ datos.proyecto.nombre }} · {{ datos.regimen_texto }} · del {{ fechaCorta(datos.desde) }} al {{ fechaCorta(datos.hasta) }}
        </div>
        <el-alert v-if="datos.sin_cerrar" type="warning" :closable="false" show-icon data-aviso-sin-cerrar
          :title="`${datos.sin_cerrar} mes(es) del rango tienen el tareo sin cerrar: los números pueden cambiar.`" />
        <el-alert v-if="sinTareo.length" type="info" :closable="false" show-icon data-aviso-sin-tareo
          :title="`Sin tareo en: ${sinTareo.join(', ')}.`" />

        <!-- Cantidad de personal por letra -->
        <table class="tabla-fuerza" data-tabla="cantidades">
          <thead>
            <tr><th>ÍTEM</th><th class="text-left">DESCRIPCIÓN</th><th>ABREVIATURA</th><th>CANTIDAD DE PERSONAL</th></tr>
          </thead>
          <tbody>
            <tr v-for="c in datos.cantidades" :key="c.id" :class="{ elegida: elegida === c.id }" :data-cantidad="c.abreviatura">
              <td class="text-center">{{ c.item }}</td>
              <td>{{ c.descripcion }}</td>
              <td class="text-center"><span class="letra" :style="colorDe(c.abreviatura)">{{ c.abreviatura }}</span></td>
              <td class="text-center">
                <button v-if="c.cantidad" type="button" class="numero" :data-abrir-letra="c.abreviatura" @click="elegir(c.id, c.cantidad)">{{ c.cantidad }}</button>
                <span v-else class="text-gray-400">0</span>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr :class="{ elegida: elegida === 'todos' }">
              <td colspan="3" class="text-right font-semibold">TOTAL DE PERSONAS DISTINTAS</td>
              <td class="text-center">
                <button v-if="datos.total_personas" type="button" class="numero" data-abrir-todos @click="elegir('todos', datos.total_personas)">{{ datos.total_personas }}</button>
                <span v-else class="text-gray-400">0</span>
              </td>
            </tr>
          </tfoot>
        </table>
        <!-- Descargar en Excel -->
        <div class="flex flex-wrap items-center gap-2 bg-white dark:bg-gray-900 p-3 rounded border border-gray-200 dark:border-gray-700" data-descargar-excel>
          <span class="text-sm font-semibold text-gray-700 dark:text-gray-200 flex items-center gap-1"><el-icon><Download /></el-icon> Descargar fuerza laboral en Excel:</span>
          <el-select v-model="letraExcel" placeholder="Letra" style="width: 200px" :disabled="!conPersonas.length" data-campo="letra-excel">
            <el-option v-for="c in conPersonas" :key="c.id" :value="c.id" :label="`${c.abreviatura} — ${c.descripcion} (${c.cantidad})`" />
          </el-select>
          <el-button :loading="bajando === 'leyenda'" :disabled="!conPersonas.length" data-boton="excel-leyenda" @click="bajar(true)">Por leyenda</el-button>
          <el-button type="success" plain :loading="bajando === 'general'" data-boton="excel-general" @click="bajar(false)">En general</el-button>
        </div>
        <p v-if="!datos.total_personas" class="text-sm text-gray-500" data-sin-personas>No hay casillas marcadas en el tareo de ese proyecto y régimen dentro del rango.</p>

        <!-- Las personas -->
        <div v-if="elegida" class="space-y-2" data-lista-personas>
          <div class="flex items-center gap-2">
            <span class="font-semibold text-gray-800 dark:text-gray-100" data-titulo-lista>{{ tituloLista }}</span>
            <el-button size="small" text :icon="Close" data-boton="cerrar-lista" @click="elegida = null">Cerrar</el-button>
          </div>
          <div class="overflow-x-auto">
            <table class="tabla-personas" data-tabla="personas">
              <thead>
                <tr>
                  <th>N°</th><th>CÓDIGO DE PERSONAL</th><th>APELLIDOS Y NOMBRES</th><th>DNI Nº</th><th>FECHA NACIMIENTO</th><th>GÉNERO</th>
                  <th>CARGO / OCUPACIÓN</th><th>EDAD</th><th>TIPO DE TRABAJADOR</th><th>FECHA DE INGRESO</th><th>CONDICIÓN DEL TRABAJADOR</th>
                  <th>FECHA DE SUBIDA A OBRA</th><th>FECHA DE BAJADA DE DÍAS LIBRES</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(p, i) in lista" :key="p.clave" :data-persona="p.codigo">
                  <td class="text-center">{{ i + 1 }}</td>
                  <td>{{ p.codigo }}</td>
                  <td class="whitespace-nowrap">{{ p.nombre_completo }}</td>
                  <td>{{ p.dni }}</td>
                  <td class="text-center">{{ fechaCorta(p.fecha_nacimiento) }}</td>
                  <td>{{ p.genero }}</td>
                  <td>{{ p.cargo }}</td>
                  <td class="text-center">{{ p.edad ?? '' }}</td>
                  <td>{{ p.tipo_texto ? p.tipo_texto.toUpperCase() : '' }}</td>
                  <td class="text-center">{{ fechaCorta(p.fecha_ingreso) }}</td>
                  <td :data-condicion="p.codigo">{{ p.condicion ? p.condicion.descripcion : '' }}</td>
                  <td class="text-center" :data-subida="p.codigo">{{ fechaCorta(p.fecha_subida) }}</td>
                  <td class="text-center" :data-bajada="p.codigo">{{ fechaCorta(p.fecha_bajada) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="text-xs text-gray-500">Fecha de ingreso: su primer día en el tareo del proyecto. Condición: su última letra del rango. Subida y bajada: del rooster enviado o cerrado, tomando como referencia el día HASTA.</p>
        </div>
      </template>
    </template>
  </div>
</template>

<style scoped>
.tabla-fuerza, .tabla-personas { border-collapse: collapse; font-size: 13px; background: #fff; }
.tabla-fuerza { min-width: 520px; }
.tabla-personas { min-width: 100%; }
.tabla-fuerza th, .tabla-personas th { background: #0b1f5c; color: #fff; font-weight: 600; padding: 6px 8px; border: 1px solid #1e3a8a; font-size: 12px; }
.tabla-fuerza td, .tabla-personas td { border: 1px solid #d1d5db; padding: 4px 8px; color: #111827; }
.tabla-fuerza tfoot td { background: #f3f4f6; }
.tabla-fuerza tr.elegida td { background: #eef2ff; }
.letra { display: inline-block; min-width: 28px; padding: 0 6px; border-radius: 4px; font-weight: 700; border: 1px solid #d1d5db; }
.numero { min-width: 36px; padding: 1px 8px; border-radius: 9999px; font-weight: 700; color: #4338ca; background: #e0e7ff; cursor: pointer; }
.numero:hover { background: #c7d2fe; }
:global(.dark) .tabla-fuerza, :global(.dark) .tabla-personas { background: #111827; }
:global(.dark) .tabla-fuerza td, :global(.dark) .tabla-personas td { color: #e5e7eb; border-color: #374151; }
:global(.dark) .tabla-fuerza tfoot td { background: #1f2937; }
</style>
