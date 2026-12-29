<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Upload, Download, Delete, EditPen, CircleCheck, RefreshLeft } from '@element-plus/icons-vue'
import CuadroPeriodos from './CuadroPeriodos.vue'
import CurvaS from './CurvaS.vue'
import ImportarCronograma from './ImportarCronograma.vue'
import ModeloCronograma from './ModeloCronograma.vue'
import ModificarCronograma from './ModificarCronograma.vue'
import { opcionesPresupuesto } from '@/api/presupuestos'
import { verCronograma, eliminarCronograma, conformarCronograma } from '@/api/cronogramas'
import { nombreProyecto, numeroS10, simboloMoneda } from '@/utils/presupuesto'
import { fechaCorta, textoDias } from '@/utils/cronograma'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * «Cronograma»: qué se hace en cada semana o mes de la obra. Lo sube Control de
 * proyecto; el residente le da su conformidad y desde ahí ya no se cambia: si la
 * obra lo necesita, Control de proyecto lo modifica (en pantalla o con otro
 * Excel) y sale otra versión con su motivo.
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })
const authStore = useAuthStore()
const proyectos = ref([])
const proyectoId = ref(null)
const datos = ref(null)
const cargando = ref(false)
const ocupado = ref(false)
const subiendo = ref(false)
const bajando = ref(false)
const modificando = ref(false)
const vista = ref('cuadro') // cuadro | curva
const ver = ref('monto')
const c = computed(() => datos.value?.cronograma)
const versiones = computed(() => datos.value?.versiones || [])
/** Los botones son solo de la última; las otras se miran. */
const ultima = computed(() => !c.value || c.value.version === versiones.value[0].version)
const estado = computed(() => versiones.value.find((v) => v.version === c.value?.version)?.estado)
const vigente = computed(() => versiones.value.find((v) => v.estado === 'vigente')?.version)
const ESTADOS = { borrador: 'Borrador', vigente: 'Vigente', anterior: 'Anterior' }
const cambioPresupuesto = computed(() => c.value && Number(c.value.total) !== Number(c.value.total_presupuesto))
const fechaHora = (f) => new Date(f).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })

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
async function cargar(version) {
  const id = proyectoId.value
  cargando.value = true
  if (!version) datos.value = null
  try {
    const r = await verCronograma(props.quien, id, version)
    if (id === proyectoId.value) datos.value = r
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el cronograma.')
  } finally {
    cargando.value = false
  }
}
/** Pregunta, lo hace y muestra cómo quedó. */
async function hacer(pregunta, boton, tipo, accion, listo) {
  try {
    await ElMessageBox.confirm(pregunta, boton, { confirmButtonText: boton, cancelButtonText: 'Volver', type: tipo })
  } catch {
    return
  }
  ocupado.value = true
  try {
    datos.value = await accion()
    ElMessage.success(listo)
    if (props.quien === 'empleado') authStore.fetchUser().catch(() => {}) // el aviso del menú
  } catch (e) {
    ElMessage.error(Object.values(e?.response?.data?.errors || {})[0]?.[0] || e?.response?.data?.message || 'No se pudo hacer.')
  } finally {
    ocupado.value = false
  }
}
const dar = () => hacer(vigente.value ? `Con tu conformidad, la obra se guía por esta versión ${c.value.version} y la ${vigente.value} queda como historial. ¿Está correcto?` : 'Con tu conformidad, el cronograma queda fijo y servirá para el reporte diario de obra. ¿Está correcto?', 'Dar conformidad', 'success', () => conformarCronograma(proyectoId.value, c.value.id, true), 'Cronograma conforme.')
const quitar = () => hacer(`Vuelve a borrador y Control de proyecto podrá modificarlo o subir otro.${c.value.version > 1 ? ` Mientras tanto vale la versión ${c.value.version - 1}.` : ''} ¿Quitar tu conformidad?`, 'Quitar conformidad', 'warning', () => conformarCronograma(proyectoId.value, c.value.id, false), 'Volvió a borrador.')
const eliminar = () => hacer('Se borra este borrador. ¿Continuar?', 'Eliminar', 'warning', () => eliminarCronograma(proyectoId.value), 'Borrador eliminado.')
</script>

<template>
  <div v-loading="cargando" class="min-h-60">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Cronograma</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">Qué partidas tocan en cada semana o mes. Lo sube Control de proyecto y el residente le da su conformidad.</p>
      </div>
      <el-select v-model="proyectoId" filterable placeholder="Elige la obra" class="!w-96 max-w-full" data-proyecto @change="cargar()">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="nombreProyecto(p)" />
      </el-select>
    </div>

    <template v-if="datos">
      <el-alert v-if="!datos.presupuesto_conforme" type="warning" show-icon :closable="false" title="El presupuesto de esta obra todavía no está conforme: el cronograma se sube después." data-sin-presupuesto />
      <template v-else>
        <div v-if="c" class="mb-3 flex flex-wrap items-center gap-x-5 gap-y-1 text-sm" data-datos-cronograma>
          <el-tag :type="c.conforme_en ? 'success' : 'warning'" data-estado>{{ c.conforme_en ? 'Conforme' : 'Borrador: falta la conformidad del residente' }}</el-tag>
          <el-select v-if="versiones.length > 1" :model-value="c.version" class="!w-48" data-version @change="cargar">
            <el-option v-for="v in versiones" :key="v.version" :value="v.version" :label="`Versión ${v.version} · ${ESTADOS[v.estado]}`" />
          </el-select>
          <span>Del <b>{{ fechaCorta(datos.periodos[0].desde) }}</b> al <b>{{ fechaCorta(datos.periodos.at(-1).hasta) }}</b></span>
          <span>Se trabaja: {{ textoDias(c.dias_laborables) }}</span>
          <span>Costo directo: <b>{{ simboloMoneda(datos.moneda) }} {{ numeroS10(c.total) }}</b></span>
          <span class="text-gray-500">{{ c.archivo ? 'Lo subió' : 'Lo modificó' }} {{ c.subido_nombre }}, {{ fechaHora(c.subido_en) }}<template v-if="c.conforme_en"> · Conforme: {{ c.conforme_nombre }}, {{ fechaHora(c.conforme_en) }}</template></span>
        </div>
        <p v-if="c?.motivo" class="mb-3 text-sm" data-motivo-version>Motivo de la modificación: <b>{{ c.motivo }}</b></p>
        <el-alert v-if="estado === 'borrador' && vigente" class="!mb-3" type="info" show-icon :closable="false" :title="`Mientras el residente no dé su conformidad, sigue valiendo la versión ${vigente}.`" data-aviso-vigente />
        <el-alert v-else-if="estado === 'anterior'" class="!mb-3" type="info" show-icon :closable="false" :title="`Esta versión es historial: vale la ${vigente}.`" data-aviso-anterior />
        <el-alert v-if="cambioPresupuesto && estado !== 'anterior'" class="!mb-3" type="warning" show-icon :closable="false" :title="`El presupuesto cambió después de subir este cronograma: ahora suma ${numeroS10(c.total_presupuesto)}.`" data-cambio-presupuesto />
        <div class="mb-3 flex flex-wrap items-center gap-2">
          <el-button v-if="datos.puede_editar && ultima && c" type="primary" :icon="EditPen" data-boton="modificar-cronograma" @click="modificando = true">Modificar cronograma</el-button>
          <el-button v-if="datos.puede_editar && ultima" :type="c ? '' : 'primary'" :icon="Upload" data-boton="subir-cronograma" @click="subiendo = true">{{ c ? 'Subir otro Excel' : 'Subir cronograma' }}</el-button>
          <el-button v-if="datos.puede_editar && ultima" :icon="Download" data-boton="modelo-cronograma" @click="bajando = true">Descargar modelo de Excel</el-button>
          <el-button v-if="datos.puede_conformar && c && !c.conforme_en" type="success" :icon="CircleCheck" :loading="ocupado" data-boton="conformar" @click="dar">Dar conformidad</el-button>
          <el-button v-if="datos.puede_conformar && ultima && c?.conforme_en" :icon="RefreshLeft" :loading="ocupado" data-boton="quitar-conformidad" @click="quitar">Quitar conformidad</el-button>
          <span v-if="datos.puede_conformar && !datos.puede_editar && ultima && c?.conforme_en" class="text-sm text-gray-500" data-quien-modifica>Las modificatorias las hace Control de proyecto, con «Modificar cronograma».</span>
          <el-button v-if="datos.puede_editar && c && !c.conforme_en" type="danger" plain :icon="Delete" :loading="ocupado" data-boton="eliminar-cronograma" @click="eliminar">Eliminar borrador</el-button>
          <el-radio-group v-if="c" v-model="vista" class="ml-auto" data-vista>
            <el-radio-button value="cuadro">Cuadro</el-radio-button>
            <el-radio-button value="curva">Curva S</el-radio-button>
          </el-radio-group>
          <el-radio-group v-if="c && vista === 'cuadro'" v-model="ver" data-ver>
            <el-radio-button value="monto">{{ simboloMoneda(datos.moneda) }}</el-radio-button>
            <el-radio-button value="metrado">Metrado</el-radio-button>
            <el-radio-button value="porcentaje">%</el-radio-button>
          </el-radio-group>
        </div>
        <CurvaS v-if="c && vista === 'curva'" :filas="datos.filas" :periodos="datos.periodos" :resumen="datos.resumen" :avance="datos.avance" :moneda="datos.moneda" />
        <CuadroPeriodos v-else-if="c" :key="c.id" :filas="datos.filas" :periodos="datos.periodos" :resumen="datos.resumen" :ver="ver" :moneda="datos.moneda" />
        <el-empty v-else description="Esta obra todavía no tiene cronograma" />
      </template>
      <ModeloCronograma v-model="bajando" :proyecto="datos.proyecto" :inicio="datos.inicio" :fin="datos.fin" />
      <ModificarCronograma v-if="c" v-model="modificando" :datos="datos" :pide-motivo="!!vigente" @guardado="(r) => (datos = r)" />
      <ImportarCronograma v-model="subiendo" :proyecto="datos.proyecto" :moneda="datos.moneda" :dias="c?.dias_laborables" :reemplaza="!!c && !c.conforme_en" :reprograma="!!vigente" :motivo="c && !c.conforme_en ? c.motivo || '' : ''" @guardado="(r) => (datos = r)" />
    </template>
    <el-empty v-else-if="!cargando" :description="proyectos.length ? 'Elige una obra' : 'No tienes obras con presupuesto'" />
  </div>
</template>
