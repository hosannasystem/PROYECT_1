<script setup>
import { fechaCorta } from '@/utils/requerimiento'

/** El rol de alimentación día por día, con el formato de la empresa: se lee o, con `editar`, el proveedor lo escribe (cambia `platos`). */
const props = defineProps({
  platos: { type: Array, required: true }, // [{ fecha, desayuno, almuerzo, cena }]: null donde no se pidió esa comida
  dias: { type: Array, required: true }, // cuántos platos se pidieron cada día
  editar: { type: Boolean, default: false },
  pedido: { type: Object, required: true }, // para la cabecera: semana, mes, desde, hasta
})
const COMIDAS = { desayuno: 'DESAYUNO', almuerzo: 'ALMUERZO', cena: 'CENA' }
const NOMBRE_DIA = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
const nombreDia = (f) => NOMBRE_DIA[new Date(`${f}T00:00:00Z`).getUTCDay()]
const cuantos = (i, c) => props.dias[i]?.[c] || 0
</script>

<template>
  <div class="max-h-[52vh] overflow-auto">
    <table class="rol w-full min-w-[640px] text-sm" data-rol>
      <thead>
        <tr><td colspan="4" class="titulo">ROL DE ALIMENTACIÓN</td></tr>
        <tr><td class="rotulo">PERIODO</td><td>SEMANA {{ pedido.semana }}</td><td class="rotulo">MES</td><td>{{ pedido.mes }}</td></tr>
        <tr><td class="rotulo">DESDE</td><td>{{ fechaCorta(pedido.desde) }}</td><td class="rotulo">HASTA</td><td>{{ fechaCorta(pedido.hasta) }}</td></tr>
        <tr><td></td><td colspan="3" class="descripcion">DESCRIPCIÓN</td></tr>
        <tr class="columnas"><th class="w-28">FECHA</th><th v-for="(t, c) in COMIDAS" :key="c">{{ t }}</th></tr>
      </thead>
      <tbody>
        <tr v-for="(d, i) in platos" :key="d.fecha">
          <td class="leading-tight">{{ nombreDia(d.fecha) }}<div class="text-xs text-gray-500">{{ fechaCorta(d.fecha) }}</div></td>
          <td v-for="(t, c) in COMIDAS" :key="c" :data-celda="`${d.fecha}-${c}`">
            <span v-if="d[c] === null" class="text-gray-400">—</span>
            <template v-else>
              <el-input v-if="editar" v-model="d[c]" type="textarea" autosize maxlength="150" resize="none" placeholder="¿Qué darás?" :aria-label="`${t} ${fechaCorta(d.fecha)}`" :class="{ falta: !d[c]?.trim() }" />
              <span v-else-if="d[c]">{{ d[c] }}</span>
              <span v-else class="text-amber-600">Falta escribir</span>
              <div class="text-[11px] text-gray-500">{{ cuantos(i, c) }} {{ cuantos(i, c) === 1 ? 'plato' : 'platos' }}</div>
            </template>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.rol { border-collapse: collapse; table-layout: fixed; }
.rol th { background: #002060; color: #fff; font-size: 12px; padding: 5px 8px; position: sticky; top: 0; z-index: 1; }
.rol td { border: 1px solid #cbd5e1; padding: 4px 8px; vertical-align: top; overflow-wrap: anywhere; }
.rol thead td { text-align: center; font-weight: 600; vertical-align: middle; }
.rol thead .titulo { background: #92d050; color: #fff; font-weight: 700; }
.rol thead .rotulo { background: #bfbfbf; color: #fff; }
.rol thead .descripcion { background: #00b0f0; color: #fff; }
.falta :deep(.el-textarea__inner) { background: #fffbeb; }
</style>
