<script setup>
import { computed } from 'vue'
import { fechaCorta, fechaHora, ESTADO_TIPO } from '@/utils/requerimiento'

/** Un requerimiento de personal con el formato del modelo de la empresa. */
const props = defineProps({ req: { type: Object, required: true } })
const solicitado = computed(() => fechaHora(props.req.created_at))
const decidido = computed(() => fechaHora(props.req.decidido_en))
const total = computed(() => props.req.items.reduce((s, i) => s + i.cantidad, 0))
</script>

<template>
  <div class="text-sm text-gray-800 dark:text-gray-100">
    <div class="flex flex-wrap justify-between gap-4 border-b border-gray-200 pb-3 dark:border-gray-700">
      <div class="leading-6">
        <div class="font-semibold">{{ req.empresa?.razon_social }}</div>
        <div>RUC {{ req.empresa?.ruc }}</div>
      </div>
      <div class="text-right">
        <div class="text-xl font-bold text-[#002060] dark:text-blue-300">REQUERIMIENTO DE PERSONAL</div>
        <div class="font-mono text-lg font-semibold text-[#002060] dark:text-blue-300" data-numero-rp>{{ req.numero }}</div>
        <div><span class="font-semibold">FECHA</span> {{ fechaCorta(req.fecha) }}</div>
        <el-tag class="mt-1" :type="ESTADO_TIPO[req.estado]" data-estado>{{ req.estado_texto }}</el-tag>
      </div>
    </div>
    <div class="grid grid-cols-1 gap-4 py-3 md:grid-cols-2">
      <div><div class="titulo">SOLICITANTE</div><div class="font-semibold">{{ req.solicitante_nombre }}</div><div>{{ req.area_nombre }}</div></div>
      <div><div class="titulo">PROYECTO</div><div class="font-semibold">{{ req.proyecto ? `${req.proyecto.codigo} — ${req.proyecto.nombre}` : 'CORPORATIVO (oficina central)' }}</div><div>{{ total }} {{ total === 1 ? 'persona' : 'personas' }} en total</div></div>
    </div>
    <el-table :data="req.items" border size="small" class="tabla-formato">
      <el-table-column label="ÍTEM" prop="item" width="52" align="center" />
      <el-table-column label="DESCRIPCIÓN" prop="cargo" min-width="130" />
      <el-table-column label="CANTIDAD" prop="cantidad" width="84" align="right" />
      <el-table-column label="TIEMPO PROYECTADO" prop="tiempo_texto" width="108" />
      <el-table-column label="EXPERIENCIA" prop="experiencia_texto" width="112" />
      <el-table-column label="RÉGIMEN" prop="regimen_texto" width="118" />
      <el-table-column label="OBSERVACIÓN" prop="observacion" min-width="140" />
      <el-table-column label="FASE" width="110"><template #default="{ row }">{{ row.fase ? `${row.fase.codigo} ${row.fase.nombre}` : '' }}</template></el-table-column>
      <el-table-column label="INICIO DE ACTIVIDADES" width="108" align="center"><template #default="{ row }">{{ fechaCorta(row.fecha_inicio) }}</template></el-table-column>
    </el-table>
    <div class="grid grid-cols-1 gap-4 pt-4 md:grid-cols-2">
      <div>
        <div class="font-bold">SOLICITADO POR</div>
        <div class="text-gray-500">{{ req.solicitante_nombre }}<br />{{ req.area_nombre }} · {{ solicitado.texto }}</div>
      </div>
      <div>
        <div class="font-bold">{{ req.estado === 'rechazado' ? 'RECHAZADO POR' : 'APROBADO POR' }}</div>
        <div v-if="req.decidido_en" class="text-gray-500" data-decidido>{{ req.decidido_nombre }}<br />{{ req.decidido_cargo }}<template v-if="req.en_reemplazo"> (en reemplazo del gerente general)</template> · {{ decidido.texto }}</div>
        <div v-else class="text-gray-500">{{ req.estado === 'anulado' ? '—' : 'Pendiente: gerente general' }}</div>
      </div>
    </div>
    <div v-if="req.motivo" class="mt-3 rounded bg-red-50 px-3 py-2 text-red-700 dark:bg-red-950 dark:text-red-200" data-motivo>
      {{ req.estado === 'anulado' ? `Anulado el ${fechaHora(req.anulado_en).texto}` : 'Rechazado' }}. Motivo: {{ req.motivo }}
    </div>
  </div>
</template>

<style scoped>
.titulo { background: #a6a6a6; color: #fff; font-weight: 600; font-size: 12px; padding: 1px 6px; margin-bottom: 2px; }
.tabla-formato :deep(.el-table__header th.el-table__cell) { background-color: #a6a6a6 !important; color: #fff; font-weight: 600; font-size: 11px; line-height: 1.2; }
</style>
