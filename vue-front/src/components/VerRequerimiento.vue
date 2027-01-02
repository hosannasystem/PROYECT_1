<script setup>
import { computed } from 'vue'
import { fechaCorta, fechaHora, ESTADO_TIPO, ESTADO_TEXTO, ESTADO_CLASE, estadoVer, cantidad } from '@/utils/requerimiento'
import { numeroS10, grupoDeRecurso } from '@/utils/presupuesto'
import RepartoPartidas from '@/components/RepartoPartidas.vue'
import SeguimientoProveedores from '@/components/SeguimientoProveedores.vue'

/**
 * Muestra un requerimiento con el formato del modelo de la empresa:
 * datos de la empresa, número (correlativo - código de área - año),
 * requerimiento PROYECTO/CORPORATIVO, solicitante, detalle y firmas.
 */
const props = defineProps({
  req: { type: Object, required: true },
})

const partes = computed(() => (props.req.numero || '').split('-'))
const solicitado = computed(() => fechaHora(props.req.created_at))
const firmas = computed(() => (props.req.aprobaciones || []).map((a) => ({ ...a, cuando: fechaHora(a.decidido_en) })))
const formato = (n) => String(n ?? '').padStart(4, '0')
</script>

<template>
  <div class="text-sm text-gray-800 dark:text-gray-100">
    <!-- Cabecera -->
    <div class="flex flex-wrap justify-between gap-4 border-b border-gray-200 dark:border-gray-700 pb-3">
      <div class="leading-6">
        <div><span class="font-semibold w-28 inline-block">RAZÓN SOCIAL</span>{{ req.empresa?.razon_social }}</div>
        <div><span class="font-semibold w-28 inline-block">RUC</span>{{ req.empresa?.ruc }}</div>
        <div><span class="font-semibold w-28 inline-block">DIRECCIÓN</span>{{ req.empresa?.direccion }}</div>
        <div><span class="font-semibold w-28 inline-block">CORREO</span>{{ req.empresa?.correo }}</div>
        <div><span class="font-semibold w-28 inline-block">TELÉFONO</span>{{ req.empresa?.telefono }}</div>
      </div>
      <div class="text-right">
        <div class="text-2xl font-bold text-[#002060] dark:text-blue-300">REQUERIMIENTO</div>
        <div class="text-lg font-semibold text-[#002060] dark:text-blue-300 mt-1 font-mono">
          {{ partes[0] }} &nbsp; {{ partes[1] }} &nbsp; {{ partes[2] }}
        </div>
        <div class="mt-1"><span class="font-semibold">FECHA</span> {{ fechaCorta(req.fecha) }}</div>
        <el-tag :class="['mt-2', ESTADO_CLASE[estadoVer(req)]]" :type="ESTADO_TIPO[estadoVer(req)]" data-estado-formato>{{ ESTADO_TEXTO[estadoVer(req)] }}</el-tag>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 py-3">
      <div>
        <div class="titulo">SOLICITANTE</div>
        <div class="font-semibold">{{ req.solicitante_nombre }}</div>
        <div v-if="req.digitado_por_nombre" class="text-xs text-gray-500" data-digitado-por>Digitado por: {{ req.digitado_por_nombre }}</div>
        <div class="titulo">ÁREA</div>
        <div class="font-semibold">{{ req.area_nombre }}</div>
        <div class="titulo">CÓDIGO</div>
        <div>{{ formato(req.codigo_area) }}</div>
      </div>
      <div>
        <div class="titulo">REQUERIMIENTO</div>
        <div>{{ req.proyecto_id ? 'PROYECTO' : 'CORPORATIVO' }}</div>
        <template v-if="req.proyecto">
          <div class="titulo">PROYECTO</div>
          <div>{{ req.proyecto.codigo }} — {{ req.proyecto.nombre }}</div>
        </template>
        <div class="titulo">TIPO</div>
        <div>{{ req.tipo_requerimiento?.nombre }}</div>
      </div>
    </div>

    <!-- Detalle -->
    <el-table :data="req.items || []" border size="small" class="tabla-formato">
      <el-table-column label="ÍTEM" prop="item" width="60" align="center" />
      <el-table-column label="DESCRIPCIÓN" min-width="220">
        <template #default="{ row }">
          {{ row.descripcion }}
          <el-tag v-if="row.material_id" size="small" type="info" class="ml-1">catálogo</el-tag>
          <div v-if="row.excede" class="text-xs text-red-600" data-excede>Pasa lo presupuestado en {{ numeroS10(row.excede, 4) }} {{ row.insumo_unidad }}</div>
          <div v-if="row.corporativo_excede" class="text-xs text-red-600" data-excede-corporativo>Pasa la cantidad del presupuesto {{ row.partida_corporativa?.presupuesto?.codigo }} en {{ cantidad(row.corporativo_excede) }} {{ row.unidad_medida?.abreviatura }}</div>
          <div v-if="row.recurso_clave" class="text-xs text-gray-500" data-de-recurso>{{ grupoDeRecurso(row.recurso_clave) }}: {{ row.recurso }}</div>
          <el-tag v-if="row.fuera_presupuesto" size="small" type="warning" data-fuera>Fuera de presupuesto</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="UNIDAD DE MEDIDA" width="120">
        <template #default="{ row }">{{ row.unidad_medida?.nombre }}</template>
      </el-table-column>
      <el-table-column label="CANTIDAD" width="95" align="right">
        <template #default="{ row }">{{ cantidad(row.cantidad) }}</template>
      </el-table-column>
      <el-table-column label="CENTRO DE COSTO" min-width="190">
        <template #default="{ row }">
          <div v-if="row.centro_costo">{{ row.centro_costo }}</div>
          <div v-if="row.partida" data-de-partida>Partida {{ row.partida.item }} {{ row.partida.descripcion }}<template v-if="row.insumo && row.insumo.toUpperCase() !== row.descripcion"> · {{ row.insumo }}</template><template v-if="!req.proyecto_id && row.partida.presupuesto?.proyecto"> · {{ row.partida.presupuesto.proyecto.codigo }}</template></div>
          <RepartoPartidas v-if="row.repartos?.length" :repartos="row.repartos" :total="row.cantidad" :con-obra="!req.proyecto_id" />
          <div v-if="row.partida_corporativa" data-de-corporativo>Presupuesto {{ row.partida_corporativa.presupuesto?.codigo }} · {{ row.partida_corporativa.grupo?.orden }}.{{ row.partida_corporativa.orden }} {{ row.partida_corporativa.descripcion }}</div>
          <div v-if="row.centro_adicional" data-de-centro>Centro {{ row.centro_adicional.item }} {{ row.centro_adicional.descripcion }}<template v-if="!req.proyecto_id && row.centro_adicional.presupuesto?.proyecto"> · {{ row.centro_adicional.presupuesto.proyecto.codigo }}</template></div>
          <div v-if="row.gasto" data-de-gasto>Gasto general {{ row.gasto.item }} {{ row.gasto.descripcion }}<template v-if="row.gasto.presupuesto?.proyecto"> · {{ row.gasto.presupuesto.proyecto.codigo }}</template></div>
        </template>
      </el-table-column>
      <el-table-column label="OBSERVACIONES" prop="observaciones" min-width="150" />
      <el-table-column label="FASE" width="80" align="center">
        <template #default="{ row }">
          <el-tooltip v-if="row.fase" :content="row.fase.nombre" placement="top"><span>{{ row.fase.codigo }}</span></el-tooltip>
        </template>
      </el-table-column>
    </el-table>

    <!-- Firmas -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4">
      <div>
        <div class="font-bold">SOLICITADO POR</div>
        <div class="flex justify-between gap-2 text-gray-500">
          <span>{{ req.solicitante_nombre }}<br />{{ req.area_nombre }}</span>
          <span class="text-right">{{ solicitado.fecha }}<br />{{ solicitado.hora }}</span>
        </div>
      </div>
      <div class="space-y-2">
        <div v-for="f in firmas" :key="f.nivel">
          <div class="font-bold">
            {{ f.estado === 'rechazado' ? 'RECHAZADO POR' : 'APROBADO POR' }}
            <span v-if="firmas.length > 1" class="font-normal text-gray-500">(nivel {{ f.nivel }})</span>
          </div>
          <div v-if="f.estado === 'pendiente'" class="text-amber-600">
            Pendiente: {{ f.area?.nombre }}
          </div>
          <div v-else class="flex justify-between gap-2 text-gray-500">
            <span>
              {{ f.nombre }}<br />{{ (f.cargo || '').toUpperCase() }}
              <span v-if="f.en_reemplazo" class="block text-xs">en reemplazo de {{ f.area?.nombre }}</span>
              <span v-if="f.motivo" class="block text-xs text-red-500">Motivo: {{ f.motivo }}</span>
            </span>
            <span class="text-right">{{ f.cuando.fecha }}<br />{{ f.cuando.hora }}</span>
          </div>
        </div>
      </div>
    </div>

    <SeguimientoProveedores v-if="req.seguimiento_proveedores?.length" :filas="req.seguimiento_proveedores" />

    <div v-if="req.atendido_en" class="mt-3 text-sm text-gray-500 space-y-0.5">
      <div>Atendido el {{ fechaHora(req.atendido_en).texto }}<span v-if="req.gestor_atendido"> ({{ req.gestor_atendido.nombre_completo }})</span>.</div>
    </div>
    <div v-if="req.estado === 'anulado'" class="mt-3 text-sm text-gray-500">
      Anulado el {{ fechaHora(req.anulado_en).texto }}. Motivo: {{ req.motivo_anulacion }}
    </div>
  </div>
</template>

<style scoped>
.titulo {
  background: #a6a6a6;
  color: #fff;
  font-weight: 600;
  font-size: 12px;
  padding: 1px 6px;
  margin-top: 6px;
}
.tabla-formato :deep(.el-table__header th.el-table__cell) {
  background-color: #a6a6a6 !important;
  color: #fff;
  font-weight: 600;
}
</style>
