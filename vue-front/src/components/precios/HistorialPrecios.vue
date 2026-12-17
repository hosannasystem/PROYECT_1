<script setup>
import { ref, reactive, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { historialPrecios, proveedoresConListas, listasEnviadas } from '@/api/preciosProveedor'
import { fechaHora } from '@/utils/requerimiento'

/** Historial de precios modificados: cada actualización con el precio de antes, el nuevo y el motivo. */
const props = defineProps({ actor: { type: String, required: true } })

const filtros = reactive({ proveedor_id: null, cotizacion_id: null, estado: null, buscar: '' })
const filas = ref([])
const total = ref(0)
const pagina = ref(1)
const cargando = ref(false)
const proveedores = ref([])
const listas = ref([])

const ESTADO = { enviado: 'ENVIADO', aprobado: 'APROBADO', no_aceptado: 'NO ACEPTADO' }
const TIPO = { enviado: 'warning', aprobado: 'success', no_aceptado: 'danger' }
const dinero = (m, n) => (n == null ? '' : `${m?.simbolo || ''} ${Number(n).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 4 })}`)

async function cargar(p = 1) {
  pagina.value = p
  cargando.value = true
  try {
    const params = { page: p, por_pagina: 20 }
    for (const [k, v] of Object.entries(filtros)) if (v !== null && v !== '') params[k] = v
    const r = await historialPrecios(props.actor, params)
    filas.value = r.data
    total.value = r.total
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar el historial.')
  } finally {
    cargando.value = false
  }
}
onMounted(async () => {
  cargar()
  try {
    const [p, l] = await Promise.all([proveedoresConListas(props.actor), listasEnviadas(props.actor)])
    proveedores.value = p.data
    listas.value = l.data
  } catch {
    // los filtros quedan vacíos
  }
})
defineExpose({ recargar: () => cargar(pagina.value) })
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-2 mb-3">
      <el-select v-model="filtros.proveedor_id" clearable filterable placeholder="Todos los proveedores" style="width: 280px" @change="cargar()">
        <el-option v-for="p in proveedores" :key="p.id" :value="p.id" :label="`${p.codigo} · ${p.razon_social}`" />
      </el-select>
      <el-select v-model="filtros.cotizacion_id" clearable filterable placeholder="Todas las listas" style="width: 180px" @change="cargar()">
        <el-option v-for="l in listas" :key="l.id" :value="l.id" :label="`Lista ${l.numero}`" />
      </el-select>
      <el-select v-model="filtros.estado" clearable placeholder="Todos los estados" style="width: 170px" @change="cargar()">
        <el-option v-for="(t, k) in ESTADO" :key="k" :value="k" :label="t" />
      </el-select>
      <el-input v-model="filtros.buscar" clearable placeholder="Buscar material" :prefix-icon="Search" style="width: 220px" data-buscar-historial @keyup.enter="cargar()" @clear="cargar()" />
      <el-button @click="cargar()">Buscar</el-button>
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" border size="small" empty-text="No hay precios modificados." data-historial>
        <el-table-column label="Fecha" width="150">
          <template #default="{ row }">{{ fechaHora(row.fecha).texto }}</template>
        </el-table-column>
        <el-table-column label="Lista" width="90">
          <template #default="{ row }">{{ row.numero }}</template>
        </el-table-column>
        <el-table-column label="Proveedor" min-width="170">
          <template #default="{ row }">{{ row.proveedor.codigo }} · {{ row.proveedor.razon_social }}<div class="text-[10px] text-gray-500">RUC {{ row.proveedor.ruc }}</div></template>
        </el-table-column>
        <el-table-column label="Ítem" prop="item" width="52" align="center" />
        <el-table-column label="Descripción" prop="descripcion" min-width="170" />
        <el-table-column label="Precio anterior" width="130" align="right">
          <template #default="{ row }">
            <template v-if="row.anterior">{{ dinero(row.moneda, row.anterior.precio) }}<div class="text-[10px] text-gray-500">{{ row.anterior.incluye_igv ? 'incl. IGV' : '+ IGV' }} · {{ ESTADO[row.anterior.estado] }}</div></template>
          </template>
        </el-table-column>
        <el-table-column label="Precio nuevo" width="120" align="right">
          <template #default="{ row }">{{ dinero(row.moneda, row.precio) }}<div class="text-[10px] text-gray-500">{{ row.incluye_igv ? 'incl. IGV' : '+ IGV' }}</div></template>
        </el-table-column>
        <el-table-column label="Variación" width="90" align="right">
          <template #default="{ row }">
            <span v-if="row.variacion !== null" :class="row.variacion > 0 ? 'text-red-600' : row.variacion < 0 ? 'text-green-700' : ''">{{ row.variacion > 0 ? '+' : '' }}{{ row.variacion }} %</span>
          </template>
        </el-table-column>
        <el-table-column label="Motivo" prop="motivo" min-width="150" />
        <el-table-column label="Estado" width="110" align="center">
          <template #default="{ row }"><el-tag size="small" :type="TIPO[row.estado]">{{ ESTADO[row.estado] }}</el-tag></template>
        </el-table-column>
        <el-table-column label="Decidido por" min-width="150">
          <template #default="{ row }">
            {{ row.decidido_por.join(' y ') }}
            <div v-if="row.decidido_en" class="text-[10px] text-gray-500">{{ fechaHora(row.decidido_en).texto }}</div>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="total > 20" class="flex justify-end p-2">
        <el-pagination layout="prev, pager, next, total" :total="total" :page-size="20" :current-page="pagina" @current-change="cargar" />
      </div>
    </section>
    <p class="mt-2 text-xs text-gray-500">La variación compara los precios sin IGV. Solo aparecen las actualizaciones (segundo envío en adelante).</p>
  </div>
</template>
