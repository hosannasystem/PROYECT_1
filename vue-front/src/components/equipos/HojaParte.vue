<script setup>
import { computed } from 'vue'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { medida, horas, porGrupo, GRUPO_TIEMPO } from '@/utils/partesEquipos'

/** «Parte de equipo diario» como en la hoja modelo, solo para leer. */
const props = defineProps({ parte: { type: Object, required: true }, logo: { type: String, default: null } })
const mide = computed(() => medida(props.parte.tipo))
const AZUL = 'bg-[#0070c0] text-white px-2 py-1 text-left font-medium'
const OSCURO = 'bg-[#002060] text-white px-2 py-1 font-medium'
const CELDA = 'border border-gray-200 dark:border-gray-700 px-2 py-1'
</script>

<template>
  <article class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 text-xs sm:text-sm space-y-4" data-hoja-parte>
    <header class="flex items-center gap-4">
      <img v-if="logo" :src="logo" alt="Logo de la empresa" class="h-14 w-20 object-contain shrink-0" />
      <div class="flex-1 text-center">
        <h2 class="bg-[#00b0f0] text-white font-semibold py-1.5">PARTE DE EQUIPO DIARIO</h2>
        <div class="bg-gray-200 dark:bg-gray-800 py-1">PROYECTO: {{ parte.proyecto.nombre }}</div>
        <div class="font-bold mt-1">NÚMERO {{ parte.numero }}</div>
      </div>
    </header>

    <div class="grid sm:grid-cols-2 gap-4 items-start">
      <table class="w-full border-collapse">
        <tbody>
          <tr v-for="[k, v] in [['FECHA', fechaCorta(parte.fecha)], ['EQUIPO', parte.equipo], ['CÓDIGO', parte.codigo], ['OPERADOR', parte.operador], ['TURNO', parte.turno], [mide.inicial, parte.lectura_inicial], [mide.final, parte.lectura_final], [mide.total, parte.total]]" :key="k">
            <th :class="AZUL" class="w-28">{{ k }}</th>
            <td :class="CELDA">{{ v ?? '' }}</td>
          </tr>
        </tbody>
      </table>
      <div class="space-y-4">
        <table class="w-full border-collapse text-center">
          <thead><tr><th :class="OSCURO">COMBUSTIBLE</th><th :class="OSCURO">GALÓN</th><th :class="OSCURO">TABLERO</th></tr></thead>
          <tbody>
            <tr><td :class="CELDA">INICIO</td><td :class="CELDA">{{ parte.combustible.inicio_galon }}</td><td :class="CELDA">{{ parte.combustible.inicio_tablero }}</td></tr>
            <tr><td :class="CELDA">FINAL</td><td :class="CELDA">{{ parte.combustible.final_galon }}</td><td :class="CELDA">{{ parte.combustible.final_tablero }}</td></tr>
          </tbody>
        </table>
        <div class="flex items-center justify-between"><span class="bg-[#833c0b] text-white px-3 py-1">ESTADO DE EQUIPO</span><b data-estado>{{ [parte.estado, parte.estado_nombre].filter(Boolean).join(' · ') }}</b></div>
      </div>
    </div>

    <div v-if="parte.tipo === 'pesado'" class="grid sm:grid-cols-2 gap-4 items-start">
      <table class="w-full border-collapse" data-tabla="actividades">
        <thead><tr class="[&>th]:bg-[#00602c] [&>th]:text-white [&>th]:px-2 [&>th]:py-1 text-left"><th class="w-16">ÍTEM</th><th>ACTIVIDADES DE CONTROL</th><th class="w-16">HORAS</th></tr></thead>
        <tbody>
          <template v-for="([g, filas], n) in porGrupo(parte.actividades)" :key="g">
            <tr class="bg-[#00803c] text-white font-medium"><td class="px-2 py-1">{{ n + 1 }}</td><td class="px-2 py-1" colspan="2">{{ g }}</td></tr>
            <tr v-for="a in filas" :key="a.id"><td :class="CELDA"><b>{{ a.codigo }}</b></td><td :class="CELDA">{{ a.nombre }}</td><td :class="CELDA">{{ horas(a.minutos) }}</td></tr>
          </template>
          <tr v-if="!parte.actividades.length"><td colspan="3" :class="CELDA" class="text-center text-gray-400">Ninguna</td></tr>
        </tbody>
      </table>
      <table class="w-full border-collapse" data-tabla="tiempos">
        <thead><tr class="[&>th]:bg-[#8a7a55] [&>th]:text-white [&>th]:px-2 [&>th]:py-1 text-left"><th class="w-16">CÓDIGO</th><th>TIEMPO NO PRODUCTIVO</th><th class="w-16">HORAS</th></tr></thead>
        <tbody>
          <template v-for="[g, filas] in porGrupo(parte.tiempos)" :key="g">
            <tr class="bg-[#2e75b6] text-white font-medium"><td class="px-2 py-1" colspan="3">{{ GRUPO_TIEMPO[g] }}</td></tr>
            <tr v-for="t in filas" :key="t.id"><td :class="CELDA"><b>{{ t.codigo }}</b></td><td :class="CELDA">{{ t.nombre }}</td><td :class="CELDA">{{ horas(t.minutos) }}</td></tr>
          </template>
          <tr v-if="!parte.tiempos.length"><td colspan="3" :class="CELDA" class="text-center text-gray-400">Ninguno</td></tr>
        </tbody>
      </table>
    </div>

    <div v-else class="overflow-x-auto">
      <table class="w-full min-w-[520px] border-collapse" data-tabla="viajes">
        <thead><tr class="[&>th]:bg-gray-500 [&>th]:text-white [&>th]:px-2 [&>th]:py-1 text-left"><th>ÍTEM</th><th>DESCRIPCIÓN</th><th>ORIGEN</th><th>DESTINO</th><th>KM</th><th>VIAJES</th></tr></thead>
        <tbody>
          <tr v-for="(v, i) in parte.viajes" :key="i"><td :class="CELDA">{{ i + 1 }}</td><td :class="CELDA">{{ v.descripcion }}</td><td :class="CELDA">{{ v.origen }}</td><td :class="CELDA">{{ v.destino }}</td><td :class="CELDA">{{ v.km }}</td><td :class="CELDA">{{ v.viajes }}</td></tr>
          <tr v-if="!parte.viajes.length"><td colspan="6" :class="CELDA" class="text-center text-gray-400">Sin viajes</td></tr>
        </tbody>
      </table>
    </div>

    <div v-if="parte.abastecimientos.length" class="overflow-x-auto">
      <div class="bg-[#00b0f0] text-white text-center py-1">ABASTECIMIENTO DE COMBUSTIBLE</div>
      <table class="w-full min-w-[520px] border-collapse" data-tabla="abastecimientos">
        <thead><tr class="text-left"><th v-for="c in ['FECHA', 'U.M.', 'CANTIDAD', 'INTERNO', 'EXTERNO', 'N.º VALE']" :key="c" :class="OSCURO">{{ c }}</th></tr></thead>
        <tbody>
          <tr v-for="(a, i) in parte.abastecimientos" :key="i"><td :class="CELDA">{{ fechaCorta(a.fecha) }}</td><td :class="CELDA">{{ a.unidad }}</td><td :class="CELDA">{{ a.cantidad }}</td><td :class="CELDA">{{ a.interno }}</td><td :class="CELDA">{{ a.externo }}</td><td :class="CELDA">{{ a.vale }}</td></tr>
        </tbody>
      </table>
    </div>

    <div><span class="bg-[#002060] text-white px-2 py-1">OBSERVACIONES</span><p class="mt-2 whitespace-pre-wrap break-words">{{ parte.observaciones || '—' }}</p></div>
    <section class="grid gap-3 sm:grid-cols-2" data-firmas>
      <div v-for="x in parte.firmas" :key="x.rol" class="rounded-lg border px-3 py-2" :class="x.nombre ? 'border-green-500' : 'border-dashed border-gray-300 dark:border-gray-600'">
        <div class="text-xs text-gray-500">{{ x.nombre ? 'APROBADO POR' : 'FALTA APROBAR' }}: {{ x.rol.toUpperCase() }}</div>
        <template v-if="x.nombre"><b>{{ x.nombre }}</b><div class="text-xs">{{ fechaHora(x.en).texto }}</div></template>
      </div>
    </section>
    <details v-if="parte.devoluciones.length && parte.situacion !== 'observado'" class="text-xs" data-devoluciones>
      <summary class="cursor-pointer text-amber-700 dark:text-amber-400">Fue devuelto para corregir {{ parte.devoluciones.length === 1 ? '1 vez' : `${parte.devoluciones.length} veces` }}</summary>
      <p v-for="(x, i) in parte.devoluciones" :key="i" class="mt-1 break-words">{{ fechaHora(x.en).texto }} · {{ x.nombre }} ({{ x.rol }}): {{ x.motivo }}</p>
    </details>
    <footer v-if="parte.realizado" class="text-right" data-realizado>
      <div class="text-gray-500">REALIZADO POR:</div>
      <div class="font-semibold">{{ parte.realizado.nombre }}</div>
      <div>{{ parte.realizado.cargo }} · {{ fechaHora(parte.realizado.en).texto }}</div>
      <div v-if="parte.digitado" class="text-xs text-gray-500">Lo llenó {{ parte.digitado.nombre }} y lo aceptó {{ parte.aceptado_nombre ? `${parte.aceptado_nombre} por el operador` : 'el operador' }}.</div>
    </footer>
  </article>
</template>
