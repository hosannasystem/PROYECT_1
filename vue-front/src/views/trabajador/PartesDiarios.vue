<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import { verPartes, empezarParte } from '@/api/partesEquipos'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/** «Partes diarios» del operador o conductor: empieza el de hoy (o el de ayer) y ve los que hizo. */
const router = useRouter()
const d = ref(null)
const cargando = ref(true)
const empezando = ref(null)

async function cargar() {
  try {
    d.value = await verPartes()
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudieron cargar tus partes.'))
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)
const abrir = (id) => router.push({ name: 'trabajador-parte', params: { id } })
async function empezar(p) {
  empezando.value = `${p.asignacion_id}-${p.fecha}`
  try {
    abrir((await empezarParte(p.asignacion_id, p.fecha)).parte.id)
  } catch (e) {
    ElMessage.error(e?.response ? errorDe(e, 'No se pudo empezar el parte.') : 'No hay internet: vuelve a intentarlo cuando tengas señal. Puedes hacer el parte de hoy hasta mañana.')
    cargar()
  } finally {
    empezando.value = null
  }
}
const TARJETA = 'bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4'
</script>

<template>
  <TrabajadorLayout>
    <div v-loading="cargando" class="space-y-4 min-h-40" data-partes>
      <h1 class="text-lg font-semibold text-brand-primary dark:text-white">Partes diarios</h1>
      <template v-if="d">
        <section v-if="d.por_hacer.length" class="space-y-3" data-por-hacer>
          <h2 class="text-sm font-semibold text-gray-500">Por hacer</h2>
          <div v-for="p in d.por_hacer" :key="`${p.asignacion_id}-${p.fecha}`" :class="TARJETA" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3" :data-hacer="`${p.codigo} ${p.fecha === d.hoy ? 'hoy' : 'ayer'}`">
            <div>
              <div class="font-medium">{{ p.fecha === d.hoy ? 'Hoy' : 'Ayer' }}, {{ fechaCorta(p.fecha) }} · turno {{ p.turno }}</div>
              <div class="text-sm">{{ p.equipo }} ({{ p.codigo }})</div>
              <div class="text-xs text-gray-400">{{ p.proyecto }}</div>
            </div>
            <el-button v-if="p.tipo === 'liviano'" type="success" size="large" :loading="empezando === `${p.asignacion_id}-${p.fecha}`" :disabled="!!empezando" data-boton="empezar" @click="empezar(p)">Empezar parte</el-button>
            <span v-else class="text-xs text-gray-500">El parte de los equipos pesados estará pronto.</span>
          </div>
        </section>
        <el-alert v-else-if="!d.partes.length" type="info" :closable="false" show-icon data-sin-partes>Todavía no tienes un equipo asignado. Lo asigna el jefe de equipos o Producción.</el-alert>

        <section v-if="d.partes.length" class="space-y-2">
          <h2 class="text-sm font-semibold text-gray-500">Mis partes</h2>
          <button v-for="p in d.partes" :key="p.id" type="button" :class="TARJETA" class="w-full text-left flex items-center justify-between gap-3 hover:ring-brand-primary/40" :data-parte="p.numero" @click="abrir(p.id)">
            <span>
              <span class="block font-medium">N.º {{ p.numero }} · {{ fechaCorta(p.fecha) }} · {{ p.turno }}</span>
              <span class="block text-sm text-gray-500">{{ p.equipo }} ({{ p.codigo }})<template v-if="p.total !== null"> · {{ p.total }} km</template></span>
            </span>
            <el-tag :type="p.terminado ? 'success' : 'warning'">{{ p.terminado ? 'Terminado' : 'Sin terminar' }}</el-tag>
          </button>
          <p class="text-xs text-gray-400">Se muestran los de los últimos 60 días y los que no terminaste.</p>
        </section>
      </template>
    </div>
  </TrabajadorLayout>
</template>
