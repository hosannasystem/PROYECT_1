<script setup>
import { ref, computed, watch } from 'vue'
import { Plus, Delete } from '@element-plus/icons-vue'
import CampoParte from '@/components/equipos/CampoParte.vue'
import MarcarConHoras from '@/components/equipos/MarcarConHoras.vue'
import ResumenHoras from '@/components/equipos/ResumenHoras.vue'
import { medida, horas, num, redondo, encendido } from '@/utils/partesEquipos'
import { fechaCorta } from '@/utils/requerimiento'

/**
 * Llenado del «Parte de equipo diario», para el celular. Liviano: kilometraje
 * y viajes. Pesado: horómetro. Los dos: combustible, actividades de control,
 * tiempos no productivos, abastecimiento y observaciones.
 * Emite guardar(datos) con terminar = true cuando pulsa «Terminar parte».
 */
const props = defineProps({
  parte: { type: Object, required: true },
  errores: { type: Object, default: () => ({}) },
  guardando: { type: Boolean, default: false },
  textoTerminar: { type: String, default: 'Terminar parte' },
})
const emit = defineEmits(['guardar', 'cambio'])

const viajeVacio = () => ({ descripcion: '', origen: '', destino: '', km: '', viajes: '1' })
const abastecimientoVacio = () => ({ fecha: props.parte.fecha, unidad: 'GALÓN', cantidad: '', interno: '', externo: '', vale: '' })
const t = (v) => (v === null || v === undefined ? '' : String(v))
const textos = (o) => Object.fromEntries(Object.entries(o).map(([k, v]) => [k, t(v)]))
const marcas = (filas) => Object.fromEntries(filas.map((x) => [x.id, x.minutos ? { horas: String(Math.floor(x.minutos / 60)), minutos: String(x.minutos % 60).padStart(2, '0') } : { horas: '', minutos: '' }]))
// Los tiempos: el horómetro de cada tramo, y en horas y minutos lo que fue con el motor apagado.
const marcasTiempos = (filas) => Object.fromEntries(filas.map((x) => [x.id, { ...marcas([{ id: x.id, minutos: x.apagado }])[x.id], tramos: x.tramos.map(([a, b]) => ({ inicial: String(a), final: String(b) })) }]))
const pesado = computed(() => props.parte.tipo === 'pesado')
const mide = computed(() => medida(props.parte.tipo))
const leer = (p) => ({
  lectura_inicial: t(p.lectura_inicial),
  lectura_final: t(p.lectura_final),
  combustible: textos(p.combustible),
  viajes: p.viajes.length ? p.viajes.map(textos) : [viajeVacio()],
  actividades: marcas(p.actividades),
  tiempos: marcasTiempos(p.tiempos),
  abastecimientos: p.abastecimientos.map(textos),
  observaciones: t(p.observaciones),
})
const f = ref(leer(props.parte))
let base = JSON.stringify(f.value)
watch(() => props.parte, (p) => { f.value = leer(p); base = JSON.stringify(f.value); emit('cambio', false) })
watch(f, () => emit('cambio', JSON.stringify(f.value) !== base), { deep: true })

const abierto = computed(() => ['sin_terminar', 'observado'].includes(props.parte.situacion))
const err = (c) => props.errores[c]?.[0] || ''
const total = computed(() => {
  const [i, n] = [num(f.value.lectura_inicial), num(f.value.lectura_final)]
  return i === null || n === null || n < i ? null : redondo(n - i)
})
const sumaKm = computed(() => redondo(f.value.viajes.reduce((s, v) => s + (num(v.km) || 0), 0)))
// Una fila recién agregada y sin llenar no cuenta («1» viaje ya viene puesto).
const llena = (v) => [v.descripcion, v.origen, v.destino, v.km].some((x) => String(x).trim())
const apagadoDe = (m) => (num(m.horas) || 0) * 60 + (num(m.minutos) || 0)
const minutosDe = (m) => apagadoDe(m) + Math.round(encendido(m.tramos) * 60)
const suma = (marcados) => Object.values(marcados).reduce((s, m) => s + minutosDe(m), 0)
// Igual que el servidor: T, o el tiempo no productivo que más duró.
const estado = computed(() => {
  const t = (props.parte.opciones?.tiempos || []).filter((x) => minutosDe(f.value.tiempos[x.id] || {}) > 0)
  return t.reduce((a, b) => (!a || minutosDe(f.value.tiempos[b.id]) > minutosDe(f.value.tiempos[a.id]) ? b : a), null) || { codigo: 'T', nombre: 'TRABAJANDO' }
})
// Mientras llena: el mismo cálculo que guarda el servidor (EquipoParte::resumenHoras).
const resumen = computed(() => {
  const marcados = Object.values(f.value.tiempos)
  const enc = redondo(marcados.reduce((s, m) => s + encendido(m.tramos), 0))
  const asignadas = props.parte.horas.asignadas
  const productivas = pesado.value && total.value !== null ? redondo(total.value - enc) : null
  return { asignadas, encendido: enc, apagado: redondo(marcados.reduce((s, m) => s + apagadoDe(m), 0) / 60), productivas, diferencia: asignadas === null || productivas === null ? null : redondo(productivas - asignadas) }
})
const lista = (marcados) => Object.entries(marcados).map(([id, m]) => ({ id: Number(id), ...m }))
function guardar(terminar) {
  emit('guardar', { ...f.value, actividades: lista(f.value.actividades), tiempos: lista(f.value.tiempos), viajes: f.value.viajes.map((v) => (llena(v) ? v : {})), terminar })
}
const TARJETA = 'bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4 sm:p-6 space-y-3'
const TITULO = 'font-semibold text-[#0070c0] dark:text-sky-400'
</script>

<template>
  <form class="space-y-4" :data-form="`parte-${parte.tipo}`" @submit.prevent="guardar(false)">
    <section :class="TARJETA" data-horas-asignadas>
      <div class="flex items-center justify-between gap-3">
        <h2 :class="TITULO">Horas asignadas</h2>
        <b class="text-lg">{{ parte.horas.asignadas === null ? '—' : `${parte.horas.asignadas} h` }}</b>
      </div>
      <div v-for="(x, i) in parte.horas.detalle" :key="i" class="flex justify-between gap-3 text-sm"><span><b>{{ x.codigo }}</b> {{ x.nombre }}</span><span class="whitespace-nowrap">{{ x.horas }} h</span></div>
      <p v-if="!parte.horas.detalle.length" class="text-xs text-gray-500">Producción todavía no asignó horas para este día.</p>
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">{{ mide.titulo }}</h2>
      <div class="grid grid-cols-2 gap-3">
        <CampoParte v-model="f.lectura_inicial" :etiqueta="mide.inicial" numerico :largo="12" campo="inicial" :error="err('lectura_inicial')" />
        <CampoParte v-model="f.lectura_final" :etiqueta="mide.final" numerico :largo="12" campo="final" :error="err('lectura_final')" />
      </div>
      <div class="flex justify-between rounded-lg bg-gray-100 dark:bg-gray-800 px-3 py-2 text-sm"><span>{{ mide.total }}</span><b data-total>{{ total ?? '—' }}</b></div>
      <p v-if="parte.anterior && num(f.lectura_inicial) !== null && num(f.lectura_inicial) !== parte.anterior.lectura" class="text-xs text-amber-600" data-aviso="km-anterior">
        El parte n.º {{ parte.anterior.numero }} terminó en {{ parte.anterior.lectura }} {{ mide.unidad }}. Revisa el tablero antes de seguir.
      </p>
      <p v-if="!pesado && total > 1000" class="text-xs text-amber-600" data-aviso="km-alto">Son más de 1000 km en un turno: revisa que los números estén bien.</p>
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Combustible</h2>
      <p class="text-xs text-gray-500">Con cuánto empiezas y con cuánto dejas el vehículo. Puedes poner los galones, lo que marca el tablero (1/2, 3/4) o los dos.</p>
      <div v-for="m in [['inicio', 'INICIO'], ['final', 'FINAL']]" :key="m[0]" class="grid grid-cols-2 gap-3">
        <CampoParte v-model="f.combustible[`${m[0]}_galon`]" :etiqueta="`${m[1]} · GALÓN`" :largo="30" :campo="`${m[0]}-galon`" />
        <CampoParte v-model="f.combustible[`${m[0]}_tablero`]" :etiqueta="`${m[1]} · TABLERO`" :largo="30" ejemplo="1/2" :campo="`${m[0]}-tablero`" />
        <div v-if="err(`combustible.${m[0]}`)" class="col-span-2 text-xs text-red-500 -mt-2" data-error>{{ err(`combustible.${m[0]}`) }}</div>
      </div>
    </section>

    <!-- El liviano las marca además de sus viajes; si ese día no hay, no se muestra. -->
    <section v-if="pesado || parte.opciones.actividades.length" :class="TARJETA">
      <h2 :class="TITULO">Actividades de control</h2>
      <p class="text-xs text-gray-500">Marca en qué trabajaste en este turno.<template v-if="!pesado"> Si solo hiciste viajes, puedes dejarlo vacío.</template></p>
      <div v-if="err('actividades')" class="text-xs text-red-500" data-error>{{ err('actividades') }}</div>
      <MarcarConHoras v-if="parte.opciones.actividades.length" v-model="f.actividades" nombre="actividades" :opciones="parte.opciones.actividades" :errores="errores" />
      <p v-else class="text-sm text-amber-600" data-sin-actividades>Control de proyecto no tiene actividades activas para esta fecha. Escribe en Observaciones en qué trabajaste.</p>
      <div v-if="suma(f.actividades)" class="text-xs text-gray-500 text-right" data-suma-actividades>Suman {{ horas(suma(f.actividades)) }} h</div>
    </section>

    <section v-if="!pesado" :class="TARJETA">
      <h2 :class="TITULO">Viajes</h2>
      <div v-if="err('viajes')" class="text-xs text-red-500" data-error>{{ err('viajes') }}</div>
      <div v-for="(v, i) in f.viajes" :key="i" class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2" :data-viaje="i + 1">
        <div class="flex items-center justify-between">
          <span class="text-sm font-semibold">Ítem {{ i + 1 }}</span>
          <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-viaje" @click="f.viajes.splice(i, 1)" />
        </div>
        <CampoParte v-model="v.descripcion" etiqueta="DESCRIPCIÓN" ejemplo="TRANSPORTE AL SUPERVISOR" campo="descripcion" :error="err(`viajes.${i}.descripcion`)" />
        <div class="grid grid-cols-2 gap-3">
          <CampoParte v-model="v.origen" etiqueta="ORIGEN" :largo="120" campo="origen" :error="err(`viajes.${i}.origen`)" />
          <CampoParte v-model="v.destino" etiqueta="DESTINO" :largo="120" campo="destino" :error="err(`viajes.${i}.destino`)" />
          <CampoParte v-model="v.km" etiqueta="KM" numerico :largo="9" campo="km" :error="err(`viajes.${i}.km`)" />
          <CampoParte v-model="v.viajes" etiqueta="VIAJES" numerico :largo="3" campo="viajes" :error="err(`viajes.${i}.viajes`)" />
        </div>
      </div>
      <div class="flex items-center justify-between gap-3">
        <el-button type="success" :icon="Plus" data-boton="agregar-viaje" :disabled="f.viajes.length >= 60" @click="f.viajes.push(viajeVacio())">Agregar ítem</el-button>
        <span v-if="sumaKm" class="text-xs text-gray-500" data-suma>Suma de la tabla: {{ sumaKm }} km</span>
      </div>
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Tiempo no productivo</h2>
      <p class="text-xs text-gray-500">Solo si el equipo estuvo parado. {{ pesado ? 'Escribe el horómetro inicial y final en el motivo que corresponde y se marca solo. Si el motor estaba apagado, marca el motivo y pon las horas y minutos.' : 'Marca por qué y pon cuánto tiempo.' }}</p>
      <div v-if="err('tiempos')" class="text-xs text-red-500" data-error>{{ err('tiempos') }}</div>
      <MarcarConHoras v-model="f.tiempos" nombre="tiempos" obligatorio :horometro="pesado" color="#2e75b6" :opciones="parte.opciones.tiempos" :errores="errores" />
      <div class="flex justify-between items-center gap-3 rounded-lg bg-gray-100 dark:bg-gray-800 px-3 py-2 text-sm">
        <span>ESTADO DE EQUIPO <span class="block text-xs text-gray-500">Se pone solo</span></span>
        <b class="text-right" :class="estado.codigo === 'T' ? 'text-green-700 dark:text-green-400' : 'text-red-600'" data-estado>{{ estado.codigo }} · {{ estado.nombre }}</b>
      </div>
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Abastecimiento de combustible</h2>
      <p v-if="!f.abastecimientos.length" class="text-xs text-gray-500">Solo si echaste combustible en este turno.</p>
      <div v-if="err('abastecimientos')" class="text-xs text-red-500" data-error>{{ err('abastecimientos') }}</div>
      <div v-for="(a, i) in f.abastecimientos" :key="i" class="rounded-xl border border-gray-200 dark:border-gray-700 p-3 space-y-2" :data-abastecimiento="i + 1">
        <div class="flex items-center justify-between">
          <span class="text-sm font-semibold">Abastecimiento {{ i + 1 }}</span>
          <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-abastecimiento" @click="f.abastecimientos.splice(i, 1)" />
        </div>
        <div class="grid grid-cols-2 gap-3">
          <CampoParte v-model="a.fecha" class="col-span-2" etiqueta="FECHA" tipo="date" campo="fecha" :error="err(`abastecimientos.${i}.fecha`)" />
          <CampoParte v-model="a.unidad" etiqueta="U.M." :largo="20" campo="unidad" :error="err(`abastecimientos.${i}.unidad`)" />
          <CampoParte v-model="a.cantidad" etiqueta="CANTIDAD" numerico :largo="9" campo="cantidad" :error="err(`abastecimientos.${i}.cantidad`)" />
          <CampoParte v-model="a.interno" etiqueta="REFERENCIA INTERNA" :largo="120" ejemplo="CISTERNA" campo="interno" :error="err(`abastecimientos.${i}.interno`)" />
          <CampoParte v-model="a.externo" etiqueta="REFERENCIA EXTERNA" :largo="120" ejemplo="GRIFO" campo="externo" :error="err(`abastecimientos.${i}.externo`)" />
          <CampoParte v-model="a.vale" class="col-span-2" etiqueta="N.º DE VALE" :largo="40" campo="vale" :error="err(`abastecimientos.${i}.vale`)" />
        </div>
      </div>
      <el-button type="success" plain :icon="Plus" data-boton="agregar-abastecimiento" @click="f.abastecimientos.push(abastecimientoVacio())">Agregar abastecimiento</el-button>
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Observaciones</h2>
      <el-input v-model="f.observaciones" type="textarea" :rows="3" maxlength="1000" placeholder="NO LLEGÓ LA CISTERNA" data-campo="observaciones" />
    </section>

    <section :class="TARJETA">
      <h2 :class="TITULO">Resumen de horas</h2>
      <ResumenHoras :horas="resumen" :total="total" :pesado="pesado" />
    </section>

    <div class="flex flex-col sm:flex-row gap-2 [&_.el-button]:!ml-0">
      <el-button v-if="abierto" native-type="submit" size="large" :loading="guardando" data-boton="guardar">Guardar y seguir después</el-button>
      <el-button type="primary" color="#002060" size="large" :loading="guardando" data-boton="terminar" @click="guardar(true)">{{ abierto ? textoTerminar : 'Guardar cambios' }}</el-button>
      <slot name="botones" />
    </div>
    <p class="text-xs text-gray-400">{{ fechaCorta(parte.fecha) }} · turno {{ parte.turno }}</p>
  </form>
</template>
