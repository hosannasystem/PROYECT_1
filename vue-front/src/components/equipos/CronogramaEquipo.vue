<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import TablaMantenimiento from '@/components/equipos/TablaMantenimiento.vue'
import { guardarCronograma, enviarCronograma } from '@/api/mantenimientoEquipos'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/** Cronograma de un equipo: preventivo y correctivo. Quien digita lo modifica, lo guarda y lo envía al operador. */
const props = defineProps({ equipo: { type: Object, required: true }, puedeEditar: { type: Boolean, default: false } })
const emit = defineEmits(['cambio', 'guardado'])
const f = ref(null) // la copia que se edita; null = solo ver
const errores = ref({})
const guardando = ref(false)
let base = ''
const t = (v) => (v === null || v === undefined ? '' : String(v))
const punto = (x) => ({ fecha: x?.fecha || '', lectura: t(x?.lectura) })
const conIndice = (lista) => lista.map((a, i) => ({ ...a, i }))
const filas = (clase) => (f.value ?? conIndice(props.equipo.actividades)).filter((a) => a.clase === clase)
const cambios = computed(() => f.value !== null && JSON.stringify(f.value) !== base)
watch(cambios, (v) => emit('cambio', v))

function modificar() {
  // Todas las filas de una tabla con las mismas columnas de mantenimientos.
  const lista = conIndice(props.equipo.actividades).map((a) => ({ i: a.i, clase: a.clase, descripcion: a.descripcion, cada: t(a.cada), ingreso: punto(a.ingreso), hechos: a.hechos.map(punto) }))
  for (const clase of ['preventivo', 'correctivo']) {
    const suyas = lista.filter((a) => a.clase === clase)
    const n = Math.max(1, ...suyas.map((a) => a.hechos.length))
    suyas.forEach((a) => { while (a.hechos.length < n) a.hechos.push(punto()) })
  }
  errores.value = {}
  f.value = lista
  base = JSON.stringify(lista)
  if (!lista.length) crear('preventivo')
}
const numerar = () => f.value.forEach((a, i) => (a.i = i))
function crear(clase) {
  const n = Math.max(1, ...filas(clase).map((a) => a.hechos.length))
  f.value.push({ i: f.value.length, clase, descripcion: '', cada: '', ingreso: punto(), hechos: Array.from({ length: n }, () => punto()) })
}
async function eliminar(fila) {
  const llena = fila.ingreso.fecha || fila.hechos.some((x) => x.fecha)
  if (llena && !(await ElMessageBox.confirm(`¿Eliminar «${fila.descripcion}» con sus mantenimientos?`, 'Eliminar actividad', { confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar', type: 'warning' }).then(() => true, () => false))) return
  f.value.splice(fila.i, 1)
  errores.value = {}
  numerar()
}
async function hacer(peticion, texto) {
  guardando.value = true
  errores.value = {}
  try {
    const r = await peticion()
    f.value = null
    ElMessage.success(r.message)
    emit('guardado', r)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    const n = Object.keys(errores.value).length
    ElMessage.error(n > 1 ? `Faltan o están mal ${n} datos: mira lo marcado en rojo.` : errorDe(e, texto))
  } finally {
    guardando.value = false
  }
}
const guardar = () => hacer(() => guardarCronograma(props.equipo.id, f.value.map(({ clase, descripcion, cada, ingreso, hechos }) => ({ clase, descripcion, cada, ingreso, hechos })), props.equipo.version), 'No se pudo guardar.')
const enviar = () => hacer(() => enviarCronograma(props.equipo.id, props.equipo.version), 'No se pudo enviar.')
</script>

<template>
  <div class="space-y-4" data-cronograma>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <div class="font-semibold">{{ equipo.codigo }} — {{ equipo.nombre }}</div>
        <div class="text-xs text-gray-500">{{ equipo.operadores?.length ? equipo.operadores.join(', ') : 'Sin operador' }}<template v-if="equipo.proveedor"> · Proveedor: {{ equipo.proveedor }}</template></div>
      </div>
      <div class="bg-[#00b0f0] text-white px-4 py-1.5 text-sm font-semibold" data-actual>{{ equipo.tipo === 'pesado' ? 'HORÓMETRO' : 'KM' }} ACTUAL: {{ equipo.actual ?? '—' }}<div v-if="equipo.actual_fecha" class="text-[11px] font-normal">parte diario del {{ fechaCorta(equipo.actual_fecha) }}</div></div>
    </div>
    <TablaMantenimiento v-for="c in ['preventivo', 'correctivo']" :key="c" :clase="c" :tipo="equipo.tipo" :filas="filas(c)" :editando="!!f" :errores="errores" @crear="crear" @eliminar="eliminar" />
    <p v-if="f" class="text-xs text-gray-500">«Cada» es opcional: cada cuántas {{ equipo.tipo === 'pesado' ? 'horas' : 'km' }} toca. Si lo pones, el sistema avisa al operador y al área cuando falte poco.</p>
    <div v-if="puedeEditar" class="flex flex-wrap items-center gap-2 [&_.el-button]:!ml-0">
      <template v-if="f">
        <el-button type="primary" color="#002060" :loading="guardando" data-boton="guardar" @click="guardar">Guardar</el-button>
        <el-button :disabled="guardando" data-boton="cancelar" @click="f = null">Cancelar</el-button>
      </template>
      <template v-else>
        <el-button type="warning" :disabled="guardando" data-boton="modificar" @click="modificar">{{ equipo.actividades.length ? 'Modificar' : 'Crear' }}</el-button>
        <el-button v-if="equipo.por_enviar && equipo.actividades.length" type="success" :loading="guardando" data-boton="enviar" @click="enviar">Enviar al operador</el-button>
      </template>
    </div>
    <p class="text-xs" :class="equipo.por_enviar ? 'text-amber-600' : 'text-gray-500'" data-envio>
      <template v-if="equipo.por_enviar">{{ equipo.enviado ? 'Hay cambios que el operador todavía no ve: falta enviarlos.' : 'Borrador: el operador todavía no lo ve.' }}</template>
      <template v-if="equipo.enviado"> Último envío: {{ equipo.enviado.nombre }}, {{ fechaHora(equipo.enviado.en).texto }}</template>
    </p>
  </div>
</template>
