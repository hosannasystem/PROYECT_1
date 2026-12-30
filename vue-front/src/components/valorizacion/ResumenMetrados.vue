<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Calendar, Delete, Search, Lock, Unlock, CircleCheck, ChatLineSquare, EditPen, Download } from '@element-plus/icons-vue'
import FechasValorizacion from './FechasValorizacion.vue'
import AjustarMetrado from './AjustarMetrado.vue'
import { opcionesPresupuesto } from '@/api/presupuestos'
import { verMetrados, quitarValorizacion, avanzarValorizacion, descargarMetrados } from '@/api/valorizaciones'
import { nombreProyecto, numeroS10, simboloMoneda, claseNivel } from '@/utils/presupuesto'
import { fechaCorta } from '@/utils/cronograma'
import { textoCorte, ESTADOS_VALORIZACION as ESTADOS } from '@/utils/valorizacion'
import { coincideTexto } from '@/utils/texto'
import { useAuthStore } from '@/stores/AuthStore'
import { descargarArchivo } from '@/utils/descargarArchivo'

/**
 * «Resumen de metrados»: una columna por valorización con lo ejecutado de cada
 * partida, su acumulado y su saldo. Se llena solo con los reportes diarios
 * aprobados; Control de proyecto abre cada valorización con sus fechas, ajusta
 * lo que haga falta y la cierra, y el residente da su conformidad.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const authStore = useAuthStore()
const proyectos = ref([])
const proyectoId = ref(null)
const datos = ref(null)
const cargando = ref(false)
const ocupado = ref(false)
const fechas = ref(false)
const editando = ref(null)
const mostrar = ref('avance') // avance | todas
const buscar = ref('')
const ajustando = ref(false)
const celda = ref({ fila: null, valorizacion: null })

const vals = computed(() => datos.value?.valorizaciones || [])
const ultima = computed(() => vals.value.at(-1))
/** La que toca cerrar o conformar. */
const sigue = computed(() => vals.value.find((v) => v.numero === datos.value.sigue))
/** El encabezado y las celdas de el-table se quedan con la «v» con que se crearon: aquí la buscan al día. */
const alDia = (v) => vals.value.filter((x) => x.id === v.id)
const abierta = (v) => ['abierta', 'observada'].includes(v.estado)
const fechaHora = (f) => new Date(f).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })
const firmas = computed(() => vals.value.filter((v) => v.cerrado_en).map((v) => `Valorización ${v.numero}: la cerró ${v.cerrado_nombre}, ${fechaHora(v.cerrado_en)}${v.conforme_en ? ` · Conforme: ${v.conforme_nombre}, ${fechaHora(v.conforme_en)}` : ''}`))
const retiros = computed(() => vals.value.flatMap((v) => v.retiros.map((x) => `Valorización ${v.numero}: ${x.nombre} retiró su conformidad, ${fechaHora(x.en)}. Motivo: ${x.motivo}`)))
/** Las conformes que tienen días en regularización. */
const porRetirar = computed(() => (datos.value?.regularizacion ? vals.value.filter((v) => v.conforme_en && v.desde <= datos.value.regularizacion.hasta && v.hasta >= datos.value.regularizacion.desde) : []))
const partidas = computed(() => (datos.value?.filas || []).filter((f) => !f.es_titulo))
const conAvance = computed(() => partidas.value.filter((f) => Number(f.acumulado) > 0 || Object.keys(f.ajustes).length))
const ajustes = computed(() => vals.value.flatMap((v) => partidas.value.filter((f) => f.ajustes[v.numero]).map((f) => ({ id: `${v.id}-${f.id}`, numero: v.numero, item: f.item, descripcion: f.descripcion, unidad: f.unidad, propuesto: f.propuesto[v.numero] || 0, metrado: f.ejecutado[v.numero] || 0, ...f.ajustes[v.numero] }))))
const conExceso = computed(() => partidas.value.filter((f) => Number(f.exceso) > 0))
/** Las partidas que se piden, con los títulos que las contienen. */
const filas = computed(() => {
  const suyas = (mostrar.value === 'avance' ? conAvance.value : partidas.value).filter((f) => !buscar.value.trim() || coincideTexto(`${f.item} ${f.descripcion}`, buscar.value))
  const van = new Set()
  for (const f of suyas) {
    const partes = f.item.split('.')
    partes.forEach((_, i) => van.add(partes.slice(0, i + 1).join('.')))
  }
  const ids = new Set(suyas.map((f) => f.id))
  return (datos.value?.filas || []).filter((f) => (f.es_titulo ? van.has(f.item) : ids.has(f.id)))
})
const rango = (dias) => (dias.length === 1 ? `del ${fechaCorta(dias[0])}` : `entre el ${fechaCorta(dias[0])} y el ${fechaCorta(dias.at(-1))}`)
const reportes = (dias) => `${dias.length} ${dias.length === 1 ? 'reporte diario aprobado' : 'reportes diarios aprobados'}`
const avisos = computed(() => [
  datos.value.antes.length && `Hay ${reportes(datos.value.antes)} ${rango(datos.value.antes)}, antes de la valorización 1: no ${datos.value.antes.length === 1 ? 'entra' : 'entran'} en ninguna.`,
  vals.value.length && datos.value.despues.length && `Hay ${reportes(datos.value.despues)} ${rango(datos.value.despues)}, después del último cierre: ${datos.value.despues.length === 1 ? 'entrará' : 'entrarán'} al abrir la valorización ${vals.value.length + 1}.`,
  ...vals.value.filter((v) => v.pendientes).map((v) => `Valorización ${v.numero}: ${v.pendientes === 1 ? 'falta aprobar 1 reporte diario' : `faltan aprobar ${v.pendientes} reportes diarios`} de esas fechas. Mientras tanto no se ${v.pendientes === 1 ? 'suma' : 'suman'}.`),
].filter(Boolean))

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
async function cargar() {
  const id = proyectoId.value
  cargando.value = true
  datos.value = null
  buscar.value = ''
  try {
    const r = await verMetrados(props.quien, id)
    if (id === proyectoId.value) datos.value = r
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el resumen de metrados.')
  } finally {
    cargando.value = false
  }
}
function abrir(v = null) {
  editando.value = v
  fechas.value = true
}
const elegida = ref(null)
/** Hasta qué valorización se descarga: la elegida o, si no, la última cerrada (o la primera). */
const hastaId = computed({ get: () => (vals.value.find((v) => v.id === elegida.value) || vals.value.findLast((v) => !abierta(v)) || vals.value[0])?.id, set: (id) => (elegida.value = id) })
const bajando = ref('')
async function descargar(formato) {
  const v = vals.value.find((x) => x.id === hastaId.value)
  bajando.value = formato
  try {
    descargarArchivo(await descargarMetrados(props.quien, proyectoId.value, v.id, formato), `resumen-de-metrados-${datos.value.proyecto.codigo}-val-${v.numero}.${formato === 'pdf' ? 'pdf' : 'xlsx'}`)
  } catch {
    ElMessage.error('No se pudo descargar. Inténtalo otra vez.')
  } finally {
    bajando.value = ''
  }
}
function ajustar(fila, valorizacion) {
  celda.value = { fila, valorizacion }
  ajustando.value = true
}
/** Pregunta, lo hace y vuelve a poner el cuadro. */
async function hacer(preguntar, accion, aviso, conTexto = false, v = sigue.value) {
  let texto
  try {
    texto = (await preguntar(v))?.value
  } catch {
    return
  }
  ocupado.value = true
  try {
    datos.value = await avanzarValorizacion(proyectoId.value, v, accion, accion === 'revisar' ? { conforme: !conTexto, observacion: texto } : accion === 'retirar' ? { motivo: texto } : {})
    authStore.fetchUser().catch(() => {}) // el número del menú
    ElMessage.success(aviso)
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar. Inténtalo otra vez.')
  } finally {
    ocupado.value = false
  }
}
const preguntar = (texto, titulo, boton, type) => ElMessageBox.confirm(texto, titulo, { confirmButtonText: boton, cancelButtonText: 'Volver', type })
const cerrar = () => hacer((v) => preguntar(`Sus metrados, sus montos y los reportes diarios del ${fechaCorta(v.desde)} al ${fechaCorta(v.hasta)} quedan fijos, y pasa al residente para su conformidad. ¿Continuar?`, `Cerrar valorización ${v.numero}`, 'Cerrar valorización', 'warning'), 'cerrar', 'Valorización cerrada. Falta la conformidad del residente.')
const reabrir = () => hacer((v) => preguntar('Podrás volver a ajustar metrados y cambiar sus fechas. Tus ajustes se conservan. ¿Continuar?', `Reabrir valorización ${v.numero}`, 'Reabrir', 'warning'), 'reabrir', 'Valorización abierta otra vez.')
const conformar = () => hacer((v) => preguntar(`Con tu conformidad, los metrados y montos de la valorización ${v.numero} ya no se pueden cambiar. ¿Están correctos?`, `Conformidad de la valorización ${v.numero}`, 'Dar conformidad', 'success'), 'revisar', 'Valorización conforme.')
const observar = () => hacer((v) => ElMessageBox.prompt('Escribe qué debe corregir Control de proyecto:', `Observar valorización ${v.numero}`, { confirmButtonText: 'Observar', cancelButtonText: 'Volver', inputType: 'textarea', inputValidator: (t) => (t?.trim() ? (t.trim().length > 500 ? 'Máximo 500 letras.' : true) : 'Escribe la observación.') }), 'revisar', 'Observada: vuelve a Control de proyecto.', true)
const retirar = (v) => hacer(() => ElMessageBox.prompt(`La valorización ${v.numero} vuelve a abrirse para regularizar sus reportes diarios. Después Control de proyecto la cierra y tú das tu conformidad otra vez. Escribe el motivo:`, `Retirar conformidad de la valorización ${v.numero}`, { confirmButtonText: 'Retirar conformidad', cancelButtonText: 'Volver', inputType: 'textarea', inputValidator: (t) => (t?.trim() ? (t.trim().length > 500 ? 'Máximo 500 letras.' : true) : 'Escribe el motivo.') }), 'retirar', `Valorización ${v.numero} abierta otra vez.`, false, v)
async function quitar() {
  const v = ultima.value
  try {
    await ElMessageBox.confirm(`Se quita la columna de la valorización ${v.numero}${ajustes.value.some((a) => a.numero === v.numero) ? ' y se pierden sus ajustes' : ''}. Los reportes diarios no se borran. ¿Continuar?`, `Quitar valorización ${v.numero}`, { confirmButtonText: 'Quitar', cancelButtonText: 'Volver', type: 'warning' })
  } catch {
    return
  }
  ocupado.value = true
  try {
    datos.value = await quitarValorizacion(proyectoId.value, v.id)
    ElMessage.success(`Valorización ${v.numero} quitada.`)
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo quitar.')
  } finally {
    ocupado.value = false
  }
}
</script>

<template>
  <div v-loading="cargando" class="min-h-60">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Resumen de metrados</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Lo ejecutado de cada partida en cada valorización, según los reportes diarios aprobados.</p>
      </div>
      <el-select v-model="proyectoId" filterable placeholder="Elige la obra" class="!w-96 max-w-full" data-proyecto @change="cargar">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="nombreProyecto(p)" />
      </el-select>
    </div>

    <template v-if="datos">
      <el-alert v-if="!datos.presupuesto_conforme" class="!mb-3" type="warning" show-icon :closable="false" title="El presupuesto de esta obra no está conforme: las valorizaciones se abren después." data-sin-presupuesto />
      <div v-if="datos.puede_editar" class="mb-3 flex flex-wrap items-center gap-2">
        <el-button type="primary" :icon="Plus" data-boton="abrir-valorizacion" @click="abrir()">Abrir valorización {{ vals.length + 1 }}</el-button>
        <el-button v-if="ultima && abierta(ultima)" :icon="Calendar" data-boton="cambiar-fechas" @click="abrir(ultima)">Cambiar fechas de la {{ ultima.numero }}</el-button>
        <el-button v-if="ultima && abierta(ultima)" type="danger" plain :icon="Delete" :loading="ocupado" data-boton="quitar-valorizacion" @click="quitar">Quitar la {{ ultima.numero }}</el-button>
      </div>
      <template v-if="vals.length">
        <div v-if="sigue && (datos.puede_editar || datos.puede_conformar)" class="mb-3 flex flex-wrap items-center gap-2" data-cierre>
          <template v-if="datos.puede_editar && abierta(sigue)">
            <el-button type="success" :icon="Lock" :disabled="!!datos.impide_cerrar" :loading="ocupado" data-boton="cerrar-valorizacion" @click="cerrar">Cerrar valorización {{ sigue.numero }}</el-button>
            <span v-if="datos.impide_cerrar" class="text-sm text-gray-500" data-impide>{{ datos.impide_cerrar }}</span>
          </template>
          <template v-if="sigue.estado === 'cerrada'">
            <template v-if="datos.puede_conformar">
              <el-button type="success" :icon="CircleCheck" :loading="ocupado" data-boton="conformar-valorizacion" @click="conformar">Dar conformidad a la {{ sigue.numero }}</el-button>
              <el-button type="warning" plain :icon="ChatLineSquare" :loading="ocupado" data-boton="observar-valorizacion" @click="observar">Observar la {{ sigue.numero }}</el-button>
            </template>
            <el-button v-if="datos.puede_editar" :icon="Unlock" :loading="ocupado" data-boton="reabrir-valorizacion" @click="reabrir">Reabrir la {{ sigue.numero }}</el-button>
          </template>
        </div>
        <el-alert v-if="porRetirar.length" class="!mb-3" type="warning" show-icon :closable="false" data-por-retirar>
          <template #title>Control de proyecto está regularizando los reportes diarios del {{ fechaCorta(datos.regularizacion.desde) }} al {{ fechaCorta(datos.regularizacion.hasta) }}.</template>
          <div v-for="v in porRetirar" :key="v.id" class="mt-1 flex flex-wrap items-center gap-2 text-sm">
            <span>La valorización {{ v.numero }} ya tiene conformidad: para llenar sus días, {{ datos.puede_conformar ? 'retira tu conformidad' : 'el residente debe retirarla' }}.</span>
            <el-button v-if="datos.puede_conformar" size="small" type="warning" :icon="Unlock" :disabled="!!v.impide_retirar" :loading="ocupado" :data-retirar="v.numero" @click="retirar(v)">Retirar conformidad de la {{ v.numero }}</el-button>
            <span v-if="v.impide_retirar" class="text-xs">{{ v.impide_retirar }}</span>
          </div>
        </el-alert>
        <el-alert v-if="sigue?.estado === 'observada'" class="!mb-3" type="error" show-icon :closable="false" :title="`${sigue.observado_nombre} observó la valorización ${sigue.numero}: ${sigue.observacion}`" data-observada />
        <el-alert v-if="avisos.length" class="!mb-3" type="warning" show-icon :closable="false" data-avisos-metrados>
          <template #title><div v-for="a in avisos" :key="a">{{ a }}</div></template>
        </el-alert>
        <p v-if="conExceso.length" class="mb-3 text-sm text-amber-600 dark:text-amber-400" data-aviso-exceso>Se valoriza hasta el metrado base. Pasaron: {{ conExceso.map((f) => f.item).join(', ') }}. Lo que pasa está en la columna «Exceso», para cobrarlo como adicional.</p>
        <div class="mb-2 flex flex-wrap items-center gap-3">
          <el-radio-group v-model="mostrar" data-mostrar>
            <el-radio-button value="avance">Con avance ({{ conAvance.length }})</el-radio-button>
            <el-radio-button value="todas">Todas ({{ partidas.length }})</el-radio-button>
          </el-radio-group>
          <el-input v-model="buscar" clearable :prefix-icon="Search" placeholder="Buscar ítem o partida" class="!w-72" data-buscar-metrado />
          <div class="flex items-center gap-2" data-descargas>
            <el-select v-model="hastaId" class="!w-52" aria-label="Hasta qué valorización descargar" data-hasta-val><el-option v-for="v in vals" :key="v.id" :value="v.id" :label="`Hasta la valorización ${v.numero}`" /></el-select>
            <el-button class="!ml-0" :icon="Download" :loading="bajando === 'excel'" :disabled="!!bajando" data-boton="excel-metrados" @click="descargar('excel')">Excel</el-button>
            <el-button class="!ml-0" :icon="Download" :loading="bajando === 'pdf'" :disabled="!!bajando" data-boton="pdf-metrados" @click="descargar('pdf')">PDF</el-button>
          </div>
          <span v-if="datos.puede_editar && vals.some(abierta)" class="text-sm text-gray-500">Para ajustar un metrado, haz clic en él. Si la partida no tiene avance, búscala en «Todas».</span>
        </div>
        <el-table :data="filas" row-key="id" border size="small" max-height="68vh" :empty-text="buscar.trim() ? 'Ninguna partida coincide' : 'Todavía no hay metrados aprobados en estas fechas'" data-cuadro-metrados>
          <el-table-column label="Ítem" width="100" fixed><template #default="{ row }"><span :class="claseNivel(row.es_titulo ? row.nivel : 9)">{{ row.item }}</span></template></el-table-column>
          <el-table-column label="Descripción" min-width="260" fixed show-overflow-tooltip><template #default="{ row }"><span :class="[claseNivel(row.es_titulo ? row.nivel : 9), row.es_titulo ? 'font-semibold' : '']">{{ row.descripcion }}</span></template></el-table-column>
          <el-table-column label="Und." prop="unidad" width="60" />
          <el-table-column label="Metrado base" width="100" align="right"><template #default="{ row }">{{ row.es_titulo ? '' : numeroS10(row.metrado, 4) }}</template></el-table-column>
          <el-table-column v-for="col in vals" :key="col.id" width="185" align="right">
            <template #header>
              <div v-for="v in alDia(col)" :key="v.id" class="text-center leading-tight" :data-columna-val="v.numero">
                <div>Valorización {{ v.numero }}</div>
                <div class="font-normal">{{ fechaCorta(v.desde) }} al {{ fechaCorta(v.hasta) }}</div>
                <div class="font-normal text-gray-400">{{ textoCorte(v) }} · {{ v.aprobados }} {{ v.aprobados === 1 ? 'reporte' : 'reportes' }}</div>
                <div v-if="v.total !== null" class="font-normal" title="Lo que se cobra, con IGV y antes de la retención. El detalle está en «Valorización»." :data-total-val="v.numero">Con IGV: <b>{{ simboloMoneda(datos.moneda) }} {{ numeroS10(v.total) }}</b></div>
                <el-tag size="small" :type="ESTADOS[v.estado][1]" :data-estado-val="v.numero">{{ ESTADOS[v.estado][0] }}</el-tag>
              </div>
            </template>
            <template #default="{ row }">
              <template v-for="v in row.es_titulo ? [] : alDia(col)" :key="v.id">
                <el-tooltip :disabled="!row.ajustes[v.numero]" :content="row.ajustes[v.numero] ? `Ajustado. Según reportes: ${numeroS10(row.propuesto[v.numero] || 0, 4)}. ${row.ajustes[v.numero].motivo}` : ''" placement="top">
                  <component :is="datos.puede_editar && abierta(v) ? 'button' : 'span'" :class="[row.ajustes[v.numero] ? 'font-semibold text-amber-600 dark:text-amber-400' : '', datos.puede_editar && abierta(v) ? 'group min-h-5 w-full cursor-pointer text-right hover:underline' : '']" :aria-label="datos.puede_editar && abierta(v) ? `Ajustar ${row.item} en la valorización ${v.numero}` : undefined" :data-celda="`${v.numero}|${row.item}`" @click="datos.puede_editar && abierta(v) && ajustar(row, v)">
                    <el-icon v-if="datos.puede_editar && abierta(v)" class="mr-1 align-middle text-gray-400 opacity-0 group-hover:opacity-100 group-focus:opacity-100"><EditPen /></el-icon>{{ row.ejecutado[v.numero] || row.ajustes[v.numero] ? numeroS10(row.ejecutado[v.numero] || 0, 4) : '' }}{{ row.ajustes[v.numero] ? ' *' : '' }}
                  </component>
                </el-tooltip>
              </template>
            </template>
          </el-table-column>
          <el-table-column label="Acumulado" width="105" align="right"><template #default="{ row }"><b v-if="!row.es_titulo">{{ numeroS10(row.acumulado, 4) }}</b></template></el-table-column>
          <el-table-column label="Saldo" width="105" align="right"><template #default="{ row }">{{ row.es_titulo ? '' : numeroS10(row.saldo, 4) }}</template></el-table-column>
          <el-table-column v-if="conExceso.length" label="Exceso" width="100" align="right"><template #default="{ row }"><b v-if="Number(row.exceso) > 0" class="text-amber-600 dark:text-amber-400" :data-exceso="row.item">{{ numeroS10(row.exceso, 4) }}</b></template></el-table-column>
        </el-table>
        <p v-for="f in firmas" :key="f" class="mt-2 text-sm text-gray-500" data-firma>{{ f }}</p>
        <p v-for="x in retiros" :key="x" class="mt-2 text-sm text-gray-500" data-retiro>{{ x }}</p>
        <div v-if="ajustes.length" class="mt-4">
          <h3 class="mb-2 text-sm font-semibold">Metrados ajustados (*)</h3>
          <el-table :data="ajustes" row-key="id" border size="small" data-tabla-ajustes>
            <el-table-column label="Val." prop="numero" width="55" align="center" />
            <el-table-column label="Partida" min-width="220"><template #default="{ row }">{{ row.item }} {{ row.descripcion }}</template></el-table-column>
            <el-table-column label="Según reportes" width="115" align="right"><template #default="{ row }">{{ numeroS10(row.propuesto, 4) }} {{ row.unidad }}</template></el-table-column>
            <el-table-column label="Se valoriza" width="115" align="right"><template #default="{ row }"><b>{{ numeroS10(row.metrado, 4) }} {{ row.unidad }}</b></template></el-table-column>
            <el-table-column label="Motivo" prop="motivo" min-width="260" />
            <el-table-column label="Ajustó" prop="nombre" min-width="150" />
          </el-table>
        </div>
      </template>
      <el-empty v-else-if="datos.presupuesto_conforme" :description="datos.puede_editar ? 'Abre la valorización 1 y elige sus fechas: el cuadro se llena solo.' : 'Control de proyecto todavía no abre ninguna valorización.'">
        <p v-if="datos.despues.length" class="text-sm text-gray-500" data-reportes-listos>Ya hay {{ reportes(datos.despues) }} {{ rango(datos.despues) }}.</p>
      </el-empty>
      <AjustarMetrado v-model="ajustando" :proyecto-id="datos.proyecto.id" :fila="celda.fila" :valorizacion="celda.valorizacion" @guardado="(r) => (datos = r)" />
      <FechasValorizacion v-model="fechas" :datos="datos" :editar="editando" @guardado="(r) => (datos = r)" />
    </template>
    <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige una obra' : 'No tienes obras con presupuesto'" />
  </div>
</template>
