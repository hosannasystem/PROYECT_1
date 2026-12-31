<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { opcionesValorizacionEquipos, listaValorizacionEquipos, nuevaValorizacionEquipos, verValorizacionEquipos } from '@/api/valorizacionProveedor'
import FichaValorizacionEquipos from '@/components/equipos/FichaValorizacionEquipos.vue'
import DescargarValorizacionEquipos from '@/components/equipos/DescargarValorizacionEquipos.vue'
import { useValorizacionesPendientes } from '@/composables/useValorizacionesPendientes'
import { useAuthStore } from '@/stores/AuthStore'
import { errorDe } from '@/utils/trasladoAlmacen'

/** «Valorización de equipos» (a proveedores): las de cada contrato de alquiler. Quién la elabora y aprueba lo dice la opción A a E del proyecto. */
const props = defineProps({ quien: { type: String, required: true } }) // 'empleado' | 'staff'
const authStore = useAuthStore()
const { poner: ponerNumero } = useValorizacionesPendientes() // el del menú del gerente
const cargando = ref(true)
const abriendo = ref('')
const proyectos = ref([])
const proyectoId = ref(null)
const d = ref(null)
const abierta = ref(null)

async function cargar() {
  cargando.value = true
  try {
    d.value = await listaValorizacionEquipos(props.quien, proyectoId.value)
  } catch (e) {
    d.value = null
    ElMessage.error(errorDe(e, 'No se pudieron cargar las valorizaciones.'))
  } finally {
    cargando.value = false
  }
}
async function cambio() {
  if (props.quien === 'empleado') authStore.fetchUser().catch(() => {}) // el número del menú
  proyectos.value = (await opcionesValorizacionEquipos(props.quien)).proyectos
  if (props.quien === 'staff') ponerNumero(proyectos.value)
  cargar()
}
onMounted(async () => {
  try {
    proyectos.value = (await opcionesValorizacionEquipos(props.quien)).proyectos
    if (props.quien === 'staff') ponerNumero(proyectos.value)
    // Se abre donde algo espera por esa persona.
    proyectoId.value = (proyectos.value.find((p) => p.pendientes) || proyectos.value[0]).id
    await cargar()
  } catch (e) {
    cargando.value = false
    ElMessage.error(errorDe(e, 'No se pudieron cargar los proyectos.'))
  }
})
async function abrir(clave, f) {
  abriendo.value = clave
  try {
    abierta.value = await f()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo abrir.'))
  } finally {
    abriendo.value = ''
  }
}
const nueva = (c) => abrir(`c${c.id}`, () => nuevaValorizacionEquipos(props.quien, proyectoId.value, c.id))
const ver = (x) => abrir(`v${x.id}`, () => verValorizacionEquipos(props.quien, proyectoId.value, x.id))
const num = (x) => Number(x).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const fecha = (f) => f.split('-').reverse().join('/')
const TIPO = { borrador: 'info', enviada: 'warning', devuelta: 'danger', aprobada: 'success', anulada: 'info' }
const TD = 'border border-gray-200 dark:border-gray-700 px-2 py-1.5'
</script>

<template>
  <div data-valorizacion-equipos>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Valorización de equipos</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">Lo que se paga a cada proveedor por sus equipos: horas de los partes diarios aprobados por la tarifa de su contrato.</p>
    </div>
    <FichaValorizacionEquipos v-if="abierta" :quien="quien" :proyecto="proyectoId" :inicial="abierta" @cambio="cambio" @cerrar="abierta = null" />
    <template v-else>
      <el-select v-if="proyectos.length" v-model="proyectoId" class="!w-full sm:!w-96 mb-3" data-proyecto @change="cargar">
        <el-option v-for="p in proyectos" :key="p.id" :value="p.id" :label="`${p.codigo} — ${p.nombre}${p.pendientes ? ` (${p.pendientes} por atender)` : ''}`" />
      </el-select>
      <div v-loading="cargando" class="min-h-40">
        <template v-if="d">
          <el-alert v-if="!d.opcion" type="warning" show-icon :closable="false" class="mb-3" title="El gerente todavía no elige quién elabora y aprueba en este proyecto. Lo hace en «Quién aprueba» › «Valorización a proveedores»." data-sin-opcion />
          <p v-else class="text-sm mb-3" data-flujo>Opción <b>{{ d.opcion }}</b>: elabora {{ d.flujo[0] }} → aprueba {{ d.flujo.slice(1).join(' → ') }}</p>
          <p v-if="!d.contratos.length" class="text-sm text-gray-500" data-sin-contratos>Este proyecto no tiene contratos de alquiler. Los registran el administrador corporativo o el gerente en «Contratos de alquiler».</p>
          <div v-for="c in d.contratos" :key="c.id" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4 mb-4 text-sm" :data-contrato="c.numero">
            <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
              <div><b>{{ c.proveedor }}</b><span v-if="c.proveedor_ruc" class="text-gray-500"> · RUC {{ c.proveedor_ruc }}</span><br />Contrato {{ c.numero }} · del {{ fecha(c.desde) }} al {{ fecha(c.hasta) }}</div>
              <el-button v-if="c.puede_crear" type="primary" :loading="abriendo === `c${c.id}`" data-boton="nueva" @click="nueva(c)">+ Nueva valorización</el-button>
            </div>
            <p v-if="!c.valorizaciones.length" class="text-gray-500" data-vacio>Todavía no tiene valorizaciones.</p>
            <div v-else class="overflow-x-auto">
              <table class="w-full border-collapse text-xs sm:text-sm">
                <thead><tr><th v-for="t in ['N.º', 'Periodo', 'Horas a pagar', 'Total a pagar (inc. IGV)', 'Estado', '']" :key="t" class="bg-[#002060] text-white px-2 py-1.5 text-left font-medium">{{ t }}</th></tr></thead>
                <tbody>
                  <tr v-for="x in c.valorizaciones" :key="x.id" :data-valorizacion="x.numero" :class="x.estado === 'anulada' && 'text-gray-400'">
                    <td :class="TD">{{ x.numero }}</td><td :class="TD" class="whitespace-nowrap">{{ fecha(x.desde) }} al {{ fecha(x.hasta) }}</td><td :class="TD" class="text-right">{{ num(x.horas) }}</td><td :class="[TD, x.estado === 'anulada' && 'line-through']" class="text-right whitespace-nowrap">{{ c.simbolo }} {{ num(x.pagar) }}</td>
                    <td :class="TD"><el-tag size="small" :type="TIPO[x.estado]">{{ x.estado_texto }}<template v-if="x.le_toca">: {{ x.le_toca }}</template></el-tag><div v-if="x.enviada_proveedor_en" class="text-xs text-gray-500" data-lista-enviada>Enviada al proveedor</div><el-tag v-if="x.respuesta" size="small" class="mt-1" :type="x.estado === 'anulada' ? 'info' : x.respuesta.es === 'aprobada' ? 'success' : 'danger'" :title="x.respuesta.comentario || ''" data-lista-respuesta>{{ x.respuesta.es === 'aprobada' ? 'Aprobada por el proveedor' : 'Observada por el proveedor' }}</el-tag><div v-if="x.orden" class="text-xs text-gray-500" data-lista-orden>{{ x.orden.numero }} · {{ x.orden.estado_texto }}</div></td>
                    <td :class="TD" class="whitespace-nowrap"><el-button size="small" :type="x.me_toca || x.por_enviar || x.por_resolver || (d.puede_elaborar && x.estado === 'devuelta') ? 'primary' : ''" :loading="abriendo === `v${x.id}`" data-boton="ver" @click="ver(x)">{{ x.por_enviar ? 'Enviar al proveedor' : x.me_toca || x.por_resolver ? 'Revisar' : d.puede_elaborar && x.estado === 'devuelta' ? 'Corregir' : d.puede_elaborar && x.estado === 'borrador' ? 'Continuar' : 'Ver' }}</el-button>
                      <DescargarValorizacionEquipos v-if="x.estado === 'aprobada'" class="ml-2" size="small" :quien="quien" :proyecto="proyectoId" :id="x.id" :nombre="`Valorizacion ${String(x.numero).padStart(2, '0')} ${c.proveedor}`" /></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </template>
      </div>
    </template>
  </div>
</template>
