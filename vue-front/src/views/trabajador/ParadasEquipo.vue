<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import AbrirParada from '@/components/equipos/AbrirParada.vue'
import { verParadas, empezarParada } from '@/api/paradasEquipos'
import { COLOR_SITUACION } from '@/utils/partesEquipos'
import { duracion } from '@/utils/paradasEquipos'
import { fechaHora } from '@/utils/estadoPersonal'
import { errorDe } from '@/utils/trasladoAlmacen'

/** «Paradas de equipo» del operador o conductor: abre la hoja cuando su equipo se para y ve las que hizo. */
const router = useRouter()
const d = ref(null)
const cargando = ref(true)
const abriendo = ref(false)
const guardando = ref(false)
const errores = ref({})

async function cargar() {
  try {
    d.value = await verParadas()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar tus hojas de parada.'))
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)
const ver = (id) => router.push({ name: 'trabajador-parada', params: { id } })
async function realizar() {
  errores.value = {}
  await cargar() // la hora de ahora y si alguno ya figura parado
  abriendo.value = true
}
async function abrir(datos) {
  guardando.value = true
  errores.value = {}
  try {
    const r = await empezarParada(datos)
    ElMessage.success(r.message)
    ver(r.parada.id)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(e?.response ? errorDe(e, 'No se pudo registrar la parada.') : 'No hay internet: vuelve a intentarlo cuando tengas señal, o pide al controlador de equipos que la llene por ti.')
  } finally {
    guardando.value = false
  }
}
const TARJETA = 'bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4'
</script>

<template>
  <TrabajadorLayout>
    <div v-loading="cargando" class="space-y-4 min-h-40" data-paradas>
      <div class="flex items-center justify-between gap-3">
        <h1 class="text-lg font-semibold text-brand-primary dark:text-white">Paradas de equipo</h1>
        <el-button v-if="d?.equipos.length" type="primary" color="#833c0b" size="large" data-boton="realizar-parada" @click="realizar">Realizar parada</el-button>
      </div>
      <template v-if="d">
        <el-alert v-if="!d.equipos.length" type="info" :closable="false" show-icon data-sin-equipos>No tienes un equipo asignado. Lo asigna el jefe de equipos o Producción.</el-alert>
        <p v-else-if="!d.paradas.length" class="text-sm text-gray-500">Si tu equipo se para, pulsa «Realizar parada».</p>
        <section v-if="d.paradas.length" class="space-y-2">
          <button v-for="p in d.paradas" :key="p.id" type="button" :class="TARJETA" class="w-full text-left flex items-center justify-between gap-3 hover:ring-brand-primary/40" :data-parada="p.numero" @click="ver(p.id)">
            <span>
              <span class="block font-medium">N.º {{ p.numero }} · {{ p.equipo }} ({{ p.codigo }})</span>
              <span class="block text-sm text-gray-500">{{ fechaHora(p.inicio) }} · <span :class="{ 'text-red-600 font-medium': !p.fin }">{{ duracion(p.minutos) }}</span></span>
              <span class="block text-xs text-gray-400">{{ p.motivos }}</span>
            </span>
            <el-tag :type="COLOR_SITUACION[p.situacion]">{{ p.situacion_texto }}</el-tag>
          </button>
          <p class="text-xs text-gray-400">Se muestran las de los últimos 60 días y las que no terminaste.</p>
        </section>
        <AbrirParada v-model="abriendo" :equipos="d.equipos" :ahora="d.ahora" :errores="errores" :guardando="guardando" @abrir="abrir" />
      </template>
    </div>
  </TrabajadorLayout>
</template>
