<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import RevisionEquipo from '@/components/equipos/RevisionEquipo.vue'
import DetalleRecepcion from '@/components/equipos/DetalleRecepcion.vue'
import { verMisEquipos, recibirEquipo, entregarEquipo } from '@/api/operadoresEquipos'
import { useAuthStore } from '@/stores/AuthStore'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'
import { fechaHora as horaParada } from '@/utils/estadoPersonal'

/** «Mis equipos» del operador o conductor: recibe el equipo que le asignaron y lo entrega al cambiar de guardia o al irse. */
const authStore = useAuthStore()
const d = ref(null)
const cargando = ref(true)
const guardando = ref(false)
const errores = ref({})
const abierto = ref(null) // asignacion_id con el formulario abierto

onMounted(async () => {
  try {
    d.value = await verMisEquipos()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar tus equipos.'))
  } finally {
    cargando.value = false
  }
})
function abrir(e) {
  errores.value = {}
  abierto.value = e.asignacion_id
}
async function guardar(e, datos) {
  guardando.value = true
  errores.value = {}
  try {
    const r = await (e.recepcion ? entregarEquipo(e.recepcion.id, datos) : recibirEquipo(e.asignacion_id, datos))
    d.value = r
    abierto.value = null
    ElMessage.success(r.message)
    authStore.fetchUser().catch(() => {}) // el aviso del Inicio
  } catch (er) {
    errores.value = er?.response?.data?.errors || {}
    ElMessage.error(er?.response ? errorDe(er, 'No se pudo guardar.') : 'No hay internet: no se guardó. Vuelve a intentarlo cuando tengas señal.')
  } finally {
    guardando.value = false
  }
}
const texto = (ok, condicion, comentario) => [ok ? 'OK' : 'FALTA', condicion, comentario].filter(Boolean).join(' · ')
const paraEntregar = (r) => r.items.map((i) => ({ id: i.id, descripcion: i.descripcion, cantidad: i.cantidad, condicion: i.recibe_condicion, recibido: texto(i.recibe, i.recibe_condicion, i.recibe_comentario) }))
</script>

<template>
  <TrabajadorLayout>
    <div v-loading="cargando" class="space-y-4 min-h-40" data-mis-equipos>
      <h1 class="text-lg font-semibold text-brand-primary dark:text-white">Mis equipos</h1>
      <el-alert v-if="d && !d.equipos.length" type="info" :closable="false" show-icon data-sin-equipos>
        Todavía no tienes un equipo asignado. Lo asigna el jefe de equipos o Producción.
      </el-alert>

      <section v-for="e in d?.equipos || []" :key="e.asignacion_id" class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 space-y-3" :data-equipo="e.codigo">
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="font-semibold text-lg">{{ e.descripcion }} {{ e.modelo }}</div>
            <div class="text-sm text-gray-500">{{ e.codigo }} · Turno {{ e.turno }} · {{ e.hasta ? `hasta el ${fechaCorta(e.hasta)}` : `desde el ${fechaCorta(e.desde)}` }}</div>
            <div class="text-xs text-gray-400">{{ e.proyecto }}</div>
          </div>
          <el-tag :type="e.recepcion ? 'success' : e.lo_tiene ? 'info' : 'warning'" data-situacion>{{ e.recepcion ? 'A tu cargo' : e.lo_tiene ? 'Lo tiene otro' : 'Por recibir' }}</el-tag>
        </div>

        <div v-if="!e.hasta" class="rounded-xl px-3 py-2 text-sm" :class="e.frentes.length ? 'bg-sky-50 dark:bg-sky-950/40' : 'bg-gray-50 dark:bg-gray-800/50 text-gray-500'" data-mi-frente>
          <template v-if="e.frentes.length">
            <div class="font-semibold">Tu frente de trabajo</div>
            <div v-for="f in e.frentes" :key="f.actividad_id"><b>{{ f.codigo }}</b> {{ f.nombre }}<b v-if="f.horas"> · {{ f.horas }} h por día</b> <span class="text-xs text-gray-500">desde el {{ fechaCorta(f.desde) }}</span></div>
          </template>
          <template v-else>Todavía no te designaron un frente de trabajo: pregunta en Producción.</template>
        </div>
        <p v-if="e.parado" class="text-sm font-medium text-red-600" data-parado>PARADO desde el {{ horaParada(e.parado.inicio) }} · {{ e.parado.motivos }} (hoja n.º {{ e.parado.numero }})</p>
        <p v-if="e.lo_tiene" class="text-sm text-gray-500">Ahora lo tiene <b>{{ e.lo_tiene }}</b>. Podrás recibirlo cuando lo entregue.</p>

        <template v-if="abierto === e.asignacion_id">
          <RevisionEquipo
            :modo="e.recepcion ? 'entregar' : 'recibir'"
            :accesorios="e.recepcion ? paraEntregar(e.recepcion) : e.accesorios"
            :motivos="d.motivos"
            :hoy="d.hoy"
            :desde="e.recepcion ? e.recepcion.recibido_el : e.desde"
            :errores="errores"
            :guardando="guardando"
            @guardar="(datos) => guardar(e, datos)"
            @cancelar="abierto = null"
          />
        </template>
        <template v-else>
          <DetalleRecepcion v-if="e.recepcion" :recepcion="e.recepcion" />
          <el-button v-if="e.recepcion" type="warning" size="large" class="!w-full sm:!w-auto" data-boton="entregar" @click="abrir(e)">Entregar equipo</el-button>
          <el-button v-else-if="e.puede_recibir" type="success" size="large" class="!w-full sm:!w-auto" data-boton="recibir" @click="abrir(e)">Recibir equipo</el-button>
          <details v-if="e.ultima_entrega" class="text-sm">
            <summary class="cursor-pointer text-gray-500">Mi última entrega: {{ e.ultima_entrega.confirmado_nombre ? `confirmada por ${e.ultima_entrega.confirmado_nombre}` : 'falta que la confirmen' }}</summary>
            <DetalleRecepcion class="mt-2" :recepcion="e.ultima_entrega" />
          </details>
        </template>
      </section>
    </div>
  </TrabajadorLayout>
</template>
