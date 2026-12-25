<script setup>
import { ref, computed, watch } from 'vue'
import CampoParte from '@/components/equipos/CampoParte.vue'
import MotivosParada from '@/components/equipos/MotivosParada.vue'
import { paraCasilla } from '@/utils/paradasEquipos'

/** Ventana «Realizar parada»: qué equipo, desde cuándo y por qué. Emite abrir(datos). */
const props = defineProps({
  equipos: { type: Array, required: true },
  ahora: { type: String, required: true },
  errores: { type: Object, default: () => ({}) },
  guardando: { type: Boolean, default: false },
  conOperador: { type: Boolean, default: false },
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['abrir'])
const f = ref({})
const equipo = computed(() => props.equipos.find((e) => e.asignacion_id === f.value.asignacion_id))
const err = (c) => props.errores[c]?.[0] || ''
watch(visible, (v) => {
  if (v) f.value = { asignacion_id: props.equipos.length === 1 ? props.equipos[0].asignacion_id : null, inicio: paraCasilla(props.ahora), fin: '', motivos: [], motivo_detalle: '' }
}, { immediate: true })
watch(() => props.equipos, () => { if (!equipo.value) f.value.asignacion_id = props.equipos.length === 1 ? props.equipos[0].asignacion_id : null })
</script>

<template>
  <el-dialog v-model="visible" title="Realizar parada" width="min(480px, 94vw)" append-to-body>
    <div class="space-y-4" data-form="abrir-parada">
      <slot />
      <div>
        <span class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">EQUIPO QUE SE PARÓ</span>
        <el-select v-model="f.asignacion_id" placeholder="Elige el equipo" no-data-text="Ningún equipo tiene operador ese día" class="w-full" data-campo="equipo">
          <el-option v-for="e in equipos" :key="e.asignacion_id" :value="e.asignacion_id" :label="`${e.codigo} — ${e.equipo} · ${conOperador ? `${e.operador} · ` : ''}turno ${e.turno}`" />
        </el-select>
      </div>
      <p v-if="equipo?.parado" class="text-xs text-amber-600" data-aviso="ya-parado">Este equipo ya figura parado: hoja n.º {{ equipo.parado.numero }}. Si es la misma parada, no abras otra.</p>
      <div>
        <span class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">MOTIVO DE PARADA</span>
        <MotivosParada v-model="f.motivos" v-model:detalle="f.motivo_detalle" :errores="errores" />
      </div>
      <CampoParte v-model="f.inicio" etiqueta="INICIO DE PARADA" tipo="datetime-local" campo="inicio" :error="err('inicio')" />
      <CampoParte v-model="f.fin" etiqueta="FIN DE PARADA (solo si el equipo ya volvió)" tipo="datetime-local" campo="fin" :error="err('fin')" />
    </div>
    <template #footer>
      <el-button :disabled="guardando" @click="visible = false">Cancelar</el-button>
      <el-button type="primary" color="#833c0b" :loading="guardando" :disabled="!f.asignacion_id" data-boton="abrir-parada" @click="emit('abrir', { ...f })">Registrar parada</el-button>
    </template>
  </el-dialog>
</template>
