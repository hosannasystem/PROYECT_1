<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Download, View, Document } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import VerPdf from '@/components/ordenes/VerPdf.vue'
import VerOrden from '@/components/ordenes/VerOrden.vue'
import { listarAprobarOrdenes, verAprobarOrden, aprobarOrden, rechazarOrden, pdfRequerimientoDeOrden, pdfOrden } from '@/api/ordenes'
import { abrirPdf } from '@/utils/abrirPdf'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { ESTADO_TIPO, ESTADO_TEXTO, dinero } from '@/utils/orden'
import { soles } from '@/utils/presupuestoCorporativo'

/**
 * Bandeja de órdenes por aprobar, según las hojas «PARTE DE GERENCIA» y
 * «PARTE DE MÓDULO DE ADMINISTRADOR»: requerimiento (descargar), tipo y
 * número de orden, fecha de elaboración, ver la orden, APROBAR (OK) y
 * fecha de aprobación. El gerente separa «Por proyecto» y «Corporativas».
 * El administrador tiene además «Ver órdenes (PDF)»: todas las de su alcance,
 * también las que aprueba el gerente, solo para mirar.
 *
 * actor: 'staff' (gerente) | 'empleado' (administrador).
 */
const props = defineProps({
  actor: { type: String, required: true },
})
const emit = defineEmits(['cambio'])

const esGerente = computed(() => props.actor === 'staff')
const vista = ref('pendientes')
const ambito = ref('')
const estado = ref('')
const consulta = computed(() => vista.value === 'consulta')
// Los borradores no se consultan: todavía no salieron de Logística.
const ESTADOS = Object.entries(ESTADO_TEXTO).filter(([e]) => e !== 'borrador')
const buscar = ref('')
const filas = ref([])
const total = ref(0)
const pendientes = ref(0)
const pagina = ref(1)
const porPagina = 20
const cargando = ref(true)

async function cargar() {
  cargando.value = true
  try {
    const r = await listarAprobarOrdenes(props.actor, {
      vista: vista.value,
      ambito: ambito.value || undefined,
      estado: (consulta.value && estado.value) || undefined,
      buscar: buscar.value.trim() || undefined,
      page: pagina.value,
      por_pagina: porPagina,
    })
    filas.value = r.data
    total.value = r.total
    pendientes.value = r.pendientes
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(() => {
  pagina.value = 1
  cargar()
}, 400)
watch([vista, ambito, estado], () => {
  pagina.value = 1
  cargar()
})

// Ver la orden y decidir.
const viendo = ref(false)
const abierta = ref(null)
const cargandoOrden = ref(false)
const decidiendo = ref(null)

async function abrir(fila) {
  viendo.value = true
  abierta.value = null
  cargandoOrden.value = true
  try {
    abierta.value = (await verAprobarOrden(props.actor, fila.id)).data
  } catch (e) {
    viendo.value = false
    ElMessage.error(e?.response?.data?.message || 'No se pudo abrir la orden.')
  } finally {
    cargandoOrden.value = false
  }
}

async function descargarRequerimiento(fila) {
  try {
    await abrirPdf(() => pdfRequerimientoDeOrden(props.actor, fila.id), `${fila.requerimiento_id ? 'requerimiento-' : ''}${fila.requerimiento_numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo descargar el requerimiento.')
  }
}

const visor = ref(null)
const verPdf = (fila) => visor.value.abrir(`Orden ${fila.tipo_orden_abreviatura || ''} ${fila.numero}`, () => pdfOrden(props.actor, fila.id), `orden-${fila.tipo_orden_abreviatura || ''}-${fila.numero}.pdf`)

async function descargarOrden(fila) {
  try {
    await abrirPdf(() => pdfOrden(props.actor, fila.id), `orden-${fila.tipo_orden_abreviatura || fila.tipo_orden?.abreviatura || ''}-${fila.numero}.pdf`)
  } catch {
    ElMessage.error('No se pudo descargar la orden.')
  }
}

async function despues(r) {
  ElMessage.success(r.message)
  abierta.value = r.data
  emit('cambio')
  await cargar()
}

async function aprobar(orden) {
  const pasa = !!orden.pasa_corporativo?.length
  const aviso = !pasa ? '' : esGerente.value ? ' Pasa lo presupuestado.' : ' Pasa lo presupuestado: después la decide el gerente.'
  try {
    await ElMessageBox.confirm(`¿Aprobar la orden ${orden.numero} de ${orden.proveedor?.razon_social}?${aviso}`, 'Aprobar orden', {
      confirmButtonText: pasa && esGerente.value ? 'Aprobar de todas formas' : 'Aprobar (OK)', cancelButtonText: 'Volver', type: pasa ? 'warning' : 'success',
    })
  } catch {
    return
  }
  decidiendo.value = 'aprobar'
  try {
    await despues(await aprobarOrden(props.actor, orden.id, { acepta_exceso: pasa }))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo aprobar.')
    if (e?.response?.status === 409) await abrir(orden)
    await cargar()
  } finally {
    decidiendo.value = null
  }
}

async function rechazar(orden) {
  let motivo
  try {
    ;({ value: motivo } = await ElMessageBox.prompt(`¿Rechazar la orden ${orden.numero}? Escribe el motivo: vuelve al logístico para que la corrija.`, 'Rechazar orden', {
      confirmButtonText: 'Rechazar',
      cancelButtonText: 'Volver',
      inputPattern: /\S/,
      inputErrorMessage: 'Escribe el motivo.',
      inputPlaceholder: 'Motivo del rechazo',
      type: 'warning',
    }))
  } catch {
    return
  }
  decidiendo.value = 'rechazar'
  try {
    await despues(await rechazarOrden(props.actor, orden.id, motivo))
  } catch (e) {
    ElMessage.error(e?.response?.data?.errors?.motivo?.[0] || e?.response?.data?.message || 'No se pudo rechazar.')
    await cargar()
  } finally {
    decidiendo.value = null
  }
}

const requerimientoDe = (f) => (f.ambito === 'proyecto' ? `PROYECTO ${f.proyecto || ''}`.trim() : 'CORPORATIVO')
const ESPERA = { administrador: 'Espera al administrador', gerente: 'Espera al gerente' }
const vacio = computed(() => !cargando.value && !filas.value.length)

onMounted(cargar)
defineExpose({ cargar })
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="vista" size="small" data-vista>
        <el-radio-button value="pendientes" data-tab="pendientes">Por aprobar ({{ pendientes }})</el-radio-button>
        <el-radio-button v-if="esGerente" value="todas" data-tab="todas">Todas</el-radio-button>
        <el-radio-button v-else value="consulta" data-tab="consulta">Ver órdenes (PDF)</el-radio-button>
      </el-radio-group>
      <el-radio-group v-if="esGerente" v-model="ambito" size="small" data-ambito>
        <el-radio-button value="" data-ambito-tab="todos">Todas</el-radio-button>
        <el-radio-button value="proyecto" data-ambito-tab="proyecto">Por proyecto</el-radio-button>
        <el-radio-button value="corporativo" data-ambito-tab="corporativo">Corporativas</el-radio-button>
      </el-radio-group>
      <el-select v-if="consulta" v-model="estado" clearable placeholder="Todos los estados" class="!w-44" data-filtro-estado>
        <el-option v-for="[e, texto] in ESTADOS" :key="e" :value="e" :label="texto" />
      </el-select>
      <el-input
        v-model="buscar"
        :prefix-icon="Search"
        clearable
        placeholder="N.º de orden o requerimiento, proveedor o proyecto"
        class="!w-80"
        data-buscar
        @input="buscarLuego"
        @clear="buscarLuego"
      />
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" class="tabla-excel" size="small" empty-text=" " data-tabla-aprobar>
        <el-table-column label="ÍTEM" type="index" width="50" align="center" :index="(i) => (pagina - 1) * porPagina + i + 1" />
        <el-table-column label="N.º DE REQUERIMIENTO" width="130">
          <template #default="{ row }">
            <div class="font-mono">{{ row.requerimiento_numero }}</div>
            <div class="text-xs text-gray-500">{{ fechaCorta(row.requerimiento_fecha) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="DESCARGAR REQUERIMIENTO" width="110" align="center">
          <template #default="{ row }">
            <el-button size="small" :icon="Download" :data-descargar-req="row.numero" @click="descargarRequerimiento(row)">PDF</el-button>
          </template>
        </el-table-column>
        <el-table-column label="REQUERIMIENTO DE" width="120">
          <template #default="{ row }">{{ requerimientoDe(row) }}</template>
        </el-table-column>
        <el-table-column label="TIPO DE ORDEN" width="95">
          <template #default="{ row }">{{ row.tipo_orden }}</template>
        </el-table-column>
        <el-table-column label="N.º DE ORDEN" width="130">
          <template #default="{ row }">
            <div class="font-mono whitespace-nowrap">{{ row.tipo_orden_abreviatura }} {{ row.numero }}</div>
            <div class="text-xs text-gray-500" title="Fecha de elaboración">{{ fechaCorta(row.fecha) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PROVEEDOR" min-width="125">
          <template #default="{ row }">{{ row.proveedor }}</template>
        </el-table-column>
        <el-table-column label="TOTAL" width="100" align="right">
          <template #default="{ row }">{{ row.moneda }} {{ dinero(row.total) }}</template>
        </el-table-column>
        <el-table-column label="VER / DESCARGAR ORDEN" width="125" align="center">
          <template #default="{ row }">
            <el-button v-if="consulta" size="small" type="primary" :icon="Document" class="mb-1 w-[88px]" :data-ver-pdf="row.numero" @click="verPdf(row)">Ver PDF</el-button>
            <el-button size="small" type="primary" plain :icon="View" :class="{ '!ml-0 w-[88px]': consulta }" :data-ver="row.numero" @click="abrir(row)">{{ consulta ? 'Detalle' : 'Ver' }}</el-button>
            <el-button v-if="!consulta" size="small" :icon="Download" title="Descargar la orden en PDF" :data-descargar-orden="row.numero" @click="descargarOrden(row)" />
          </template>
        </el-table-column>
        <el-table-column :label="consulta ? 'ESTADO' : 'APROBAR'" :width="consulta ? 105 : 135" align="center">
          <template #default="{ row }">
            <el-button v-if="row.puede_decidir" size="small" type="success" :data-ok="row.numero" @click="abrir(row)">OK</el-button>
            <el-tag v-else-if="row.mi_decision" size="small" :type="row.mi_decision === 'aprobado' ? 'success' : 'danger'" :data-mi-decision="row.numero">
              {{ row.mi_decision === 'aprobado' ? 'APROBADO' : 'RECHAZADO' }}
            </el-tag>
            <div v-else-if="row.espera_a" class="text-xs text-gray-500 leading-tight">{{ ESPERA[row.espera_a] }}</div>
            <!-- En «Todas» y «Ver órdenes»: el estado de la orden (y el motivo si se rechazó). -->
            <div v-if="vista !== 'pendientes' && !row.puede_decidir" class="mt-1">
              <el-tag size="small" effect="plain" :type="ESTADO_TIPO[row.estado]">{{ ESTADO_TEXTO[row.estado] }}</el-tag>
              <div v-if="row.motivo_rechazo" class="text-xs text-red-500 mt-0.5 leading-tight">{{ row.motivo_rechazo }}</div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="FECHA DE APROBACIÓN" width="105" align="center">
          <template #default="{ row }">
            <template v-if="consulta ? row.aprobada_en : row.mi_decision_en">
              <div>{{ fechaHora(consulta ? row.aprobada_en : row.mi_decision_en).fecha }}</div>
              <div class="text-xs text-gray-500">{{ fechaHora(consulta ? row.aprobada_en : row.mi_decision_en).hora }}</div>
            </template>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="vacio" class="p-8 text-center text-sm text-gray-500" data-vacio>
        <template v-if="vista === 'pendientes'">{{ buscar ? 'Nada con esa búsqueda.' : 'No tienes órdenes por aprobar.' }}</template>
        <template v-else>No hay órdenes{{ buscar || (consulta && estado) ? ' con esa búsqueda' : '' }}.</template>
      </div>
    </section>

    <div v-if="total > porPagina" class="mt-3 flex justify-end">
      <el-pagination v-model:current-page="pagina" :page-size="porPagina" :total="total" layout="prev, pager, next, total" @current-change="cargar" />
    </div>

    <VerPdf ref="visor" />
    <el-dialog v-model="viendo" width="1000px" top="4vh" :title="abierta ? `${abierta.titulo} ${abierta.numero}` : 'Orden'" data-dialogo-orden>
      <div v-loading="cargandoOrden" class="min-h-40">
        <template v-if="abierta">
          <el-alert v-if="abierta.puede_decidir && !abierta.por_decidir?.length" type="warning" :closable="false" show-icon class="mb-3"
            title="Revisa la orden. Si está bien, apruébala con OK; si no, recházala con el motivo y vuelve al logístico." />
          <el-alert v-else-if="abierta.estado === 'por_aprobar' && abierta.pendiente_de && !abierta.puede_decidir" type="info" :closable="false" show-icon class="mb-3"
            :title="ESPERA[abierta.pendiente_de] + '.'" />
          <el-alert v-if="abierta.estado === 'por_aprobar' && abierta.por_decidir?.length" type="error" :closable="false" show-icon class="mb-3" data-aviso-por-decidir
            :title="`Todavía no se puede aprobar: no está en el presupuesto ${abierta.por_decidir.join(', ')}.`">
            <template v-if="abierta.decido_yo">Decide de dónde sale en <router-link to="/empleado/fuera-presupuesto" class="underline">Fuera de presupuesto</router-link>.</template>
            <template v-else>El administrador corporativo debe decidir de dónde sale, en «Fuera de presupuesto».</template>
          </el-alert>
          <el-alert v-if="abierta.pasa_corporativo?.length" type="error" :closable="false" show-icon class="mb-3" data-aviso-pasa
            :title="esGerente ? 'Esta orden pasa lo presupuestado. Tú decides si se aprueba.' : 'Esta orden pasa lo presupuestado: si la apruebas, después la decide el gerente.'">
            <div v-for="x in abierta.pasa_corporativo" :key="`${x.codigo}-${x.item}`" class="leading-snug">
              <b>{{ x.codigo }} · {{ x.item }} {{ x.nombre }}:</b>
              <template v-if="x.pasa === null"> no se sabe cuánto es en soles, porque falta el tipo de cambio de la fecha de la orden.</template>
              <template v-else> presupuestado {{ soles(x.presupuestado) }}, ya gastado {{ soles(x.gastado) }}, esta orden {{ soles(x.orden) }}. <b>Pasa en {{ soles(x.pasa) }}.</b></template>
            </div>
          </el-alert>
          <VerOrden :orden="abierta" />
        </template>
      </div>
      <template #footer>
        <div class="flex flex-wrap justify-end gap-2">
          <el-button @click="viendo = false">Cerrar</el-button>
          <el-button v-if="abierta" :icon="Download" data-pdf-dialogo @click="descargarOrden(abierta)">PDF</el-button>
          <template v-if="abierta?.puede_decidir">
            <el-button type="danger" plain :loading="decidiendo === 'rechazar'" :disabled="!!decidiendo" data-rechazar @click="rechazar(abierta)">Rechazar</el-button>
            <el-button type="success" :loading="decidiendo === 'aprobar'" :disabled="!!decidiendo || !!abierta.por_decidir?.length" data-aprobar @click="aprobar(abierta)">Aprobar (OK)</el-button>
          </template>
        </div>
      </template>
    </el-dialog>
  </div>
</template>

<style scoped>
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
</style>
