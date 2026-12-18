<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { ArrowLeft } from '@element-plus/icons-vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { misAlmacenesRecepcion, verRecepcion, registrarIngreso } from '@/api/recepcionAlmacen'
import { fechaCorta, fechaHora } from '@/utils/requerimiento'
import { ITEM_TIPO, cantidad } from '@/utils/envioAlmacen'

/**
 * Ingreso a almacén de un envío (hoja «Parte de módulo de almacén»): por
 * cada producto en ruta, «Agregar almacén» habilita lo que digita el
 * almacenero (cantidad recibida, fecha de ingreso, estado del material,
 * ubicación, comentario para logístico y proveedor, OK / FALTANTE).
 * «Guardar» lo registra y lo suma al stock: después ya no se cambia.
 */
const router = useRouter()
const route = useRoute()
const cargando = ref(true)
const guardando = ref(false)
const envio = ref(null)
const filas = ref([])
const estadosMaterial = ref([])
const hoy = ref('')
const errores = ref({})

function deEnvio(d) {
  envio.value = d
  filas.value = d.items.map((i) => ({
    ...i,
    agregar: false,
    // Lo que se digita (solo para los que están en ruta)
    f_recibida: i.cantidad,
    f_fecha: hoy.value,
    f_estado: 'nuevo',
    f_ubicacion: '',
    f_comentario: '',
    f_resultado: 'ok',
  }))
}

async function cargar() {
  cargando.value = true
  try {
    const [op, r] = await Promise.all([misAlmacenesRecepcion(), verRecepcion(route.params.id)])
    estadosMaterial.value = op.estados_material
    hoy.value = op.hoy
    deEnvio(r.data)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
    router.push({ name: 'empleado-recepcion-almacen' })
  } finally {
    cargando.value = false
  }
}

const enRuta = (f) => f.estado === 'en_ruta'
const marcados = computed(() => filas.value.filter((f) => enRuta(f) && f.agregar))
const pendientes = computed(() => filas.value.filter(enRuta).length)
const err = (f, campo) => errores.value[`${f.id}.${campo}`]

/** Si llegó menos de lo enviado, es FALTANTE. */
function alCambiarCantidad(f) {
  if (Number(f.f_recibida) < Number(f.cantidad)) f.f_resultado = 'faltante'
}

function mostrarErrores(e) {
  const lista = e?.response?.data?.errors || {}
  const datos = {}
  for (const [k, v] of Object.entries(lista)) {
    const m = k.match(/^items\.(\d+)\.(\w+)$/)
    const fila = m && marcados.value[m[1]]
    if (fila) datos[`${fila.id}.${m[2] === 'id' ? 'cantidad_recibida' : m[2]}`] = v[0]
  }
  errores.value = datos
  ElMessage.error(Object.values(datos)[0] || Object.values(lista)[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
}

async function guardar() {
  errores.value = {}
  if (!marcados.value.length) {
    ElMessage.warning('Marca «Agregar almacén» en los productos que llegaron.')
    return
  }
  const faltan = marcados.value.filter((f) => f.f_resultado === 'faltante').length
  try {
    await ElMessageBox.confirm(
      `Se agregarán ${marcados.value.length} producto(s) al almacén${faltan ? ` (${faltan} con FALTANTE)` : ''}. Después ya no se podrá cambiar.`,
      'Guardar ingreso',
      { confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar', type: 'info' },
    )
  } catch {
    return
  }
  guardando.value = true
  try {
    const r = await registrarIngreso(envio.value.id, marcados.value.map((f) => ({
      id: f.id,
      cantidad_recibida: f.f_recibida,
      fecha_ingreso: f.f_fecha,
      estado_material: f.f_estado,
      ubicacion: f.f_ubicacion,
      comentario: f.f_comentario,
      resultado: f.f_resultado,
    })))
    deEnvio(r.data)
    ElMessage.success(r.message)
  } catch (e) {
    mostrarErrores(e)
  } finally {
    guardando.value = false
  }
}

const textoMaterial = (v) => estadosMaterial.value.find((x) => x.valor === v)?.texto?.toUpperCase() || ''
const ambito = (e) => (e.ambito === 'proyecto' ? `PROYECTO ${e.proyecto || ''}`.trim() : 'CORPORATIVO')

onMounted(cargar)
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-4 flex flex-wrap items-start gap-3">
      <el-button :icon="ArrowLeft" circle size="small" @click="router.push({ name: 'empleado-recepcion-almacen' })" />
      <div class="flex-1 min-w-0">
        <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Ingreso a almacén · Guía <span class="font-mono" data-guia>{{ envio?.guia }}</span></h2>
        <p v-if="envio" class="text-sm text-gray-500 dark:text-gray-400">
          Requerimiento <span class="font-mono">{{ envio.requerimiento_numero }}</span> ({{ envio.area }} · {{ ambito(envio) }}) ·
          {{ envio.orden_numero }} · {{ envio.proveedor }} · Almacén <b>{{ envio.almacen?.nombre }}</b> ·
          Guía del {{ fechaCorta(envio.guia_fecha) }}, enviada por {{ envio.logistico }} el {{ fechaHora(envio.enviado_en).texto }}
        </p>
      </div>
    </div>

    <div v-if="cargando" v-loading="true" class="h-40" />
    <section v-else class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-4">
      <p v-if="pendientes" class="text-sm text-gray-600 dark:text-gray-300 mb-3">
        Marca <b>Agregar almacén</b> en lo que llegó y completa sus datos. Si llegó menos, falta algo o llegó malogrado, marca <b>FALTANTE</b> y
        escribe un comentario: lo verán el logístico y el proveedor.
      </p>
      <el-alert v-else type="success" show-icon :closable="false" class="!mb-3" title="Todos los productos de esta guía ya tienen su ingreso registrado." data-todo-recibido />

      <el-table :data="filas" size="small" class="tabla-excel" data-tabla-ingreso>
        <el-table-column label="ÍTEM" prop="item" width="50" align="center" fixed="left" />
        <el-table-column label="DESCRIPCIÓN" min-width="190" prop="descripcion" fixed="left" />
        <el-table-column label="U.M." width="60" align="center" prop="unidad" />
        <el-table-column label="CANTIDAD" width="80" align="right">
          <template #default="{ row }">{{ cantidad(row.cantidad) }}</template>
        </el-table-column>
        <el-table-column label="C.C." width="65" align="center" prop="centro_costo" />
        <el-table-column label="OBSERVACIONES" width="120" prop="observaciones" />
        <el-table-column label="AGREGAR ALMACÉN" width="90" align="center" label-class-name="cab-verde-claro">
          <template #default="{ row }">
            <el-checkbox v-if="enRuta(row)" v-model="row.agregar" :data-agregar="row.item" />
            <span v-else class="font-semibold text-green-600">OK</span>
          </template>
        </el-table-column>
        <el-table-column label="CANTIDAD RECIBIDA" width="110" label-class-name="cab-verde">
          <template #default="{ row }">
            <template v-if="enRuta(row)">
              <el-input-number v-model="row.f_recibida" :min="0" :max="row.cantidad" :step="1" :controls="false" size="small" class="!w-full"
                :disabled="!row.agregar" :data-recibida="row.item" :class="{ 'con-error': err(row, 'cantidad_recibida') }" @change="alCambiarCantidad(row)" />
              <div v-if="err(row, 'cantidad_recibida')" class="msg-error">{{ err(row, 'cantidad_recibida') }}</div>
            </template>
            <span v-else>{{ cantidad(row.cantidad_recibida) }}</span>
          </template>
        </el-table-column>
        <el-table-column label="FECHA DE INGRESO" width="140" label-class-name="cab-verde">
          <template #default="{ row }">
            <template v-if="enRuta(row)">
              <el-date-picker v-model="row.f_fecha" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" size="small" class="!w-full" :clearable="false"
                :disabled="!row.agregar" :disabled-date="(d) => d.toLocaleDateString('en-CA') > hoy" :class="{ 'con-error': err(row, 'fecha_ingreso') }" />
              <div v-if="err(row, 'fecha_ingreso')" class="msg-error">{{ err(row, 'fecha_ingreso') }}</div>
            </template>
            <span v-else>{{ fechaCorta(row.fecha_ingreso) }}</span>
          </template>
        </el-table-column>
        <el-table-column label="ESTADO DE MATERIAL" width="125" label-class-name="cab-verde">
          <template #default="{ row }">
            <el-select v-if="enRuta(row)" v-model="row.f_estado" size="small" :disabled="!row.agregar" :data-estado-material="row.item">
              <el-option v-for="e in estadosMaterial" :key="e.valor" :label="e.texto.toUpperCase()" :value="e.valor" />
            </el-select>
            <span v-else>{{ textoMaterial(row.estado_material) }}</span>
          </template>
        </el-table-column>
        <el-table-column label="UBICACIÓN EN ALMACÉN" width="105" label-class-name="cab-verde">
          <template #default="{ row }">
            <el-input v-if="enRuta(row)" v-model="row.f_ubicacion" size="small" maxlength="50" placeholder="Ej.: R1" :disabled="!row.agregar" :data-ubicacion="row.item" />
            <span v-else>{{ row.ubicacion }}</span>
          </template>
        </el-table-column>
        <el-table-column label="COMENTARIO PARA LOGÍSTICO Y PROVEEDOR" width="190" label-class-name="cab-amarilla">
          <template #default="{ row }">
            <template v-if="enRuta(row)">
              <el-input v-model="row.f_comentario" size="small" maxlength="300" :placeholder="row.f_resultado === 'faltante' ? 'Obligatorio: qué falta o qué pasó' : 'Opcional'"
                :disabled="!row.agregar" :data-comentario="row.item" :class="{ 'con-error': err(row, 'comentario') }" />
              <div v-if="err(row, 'comentario')" class="msg-error">{{ err(row, 'comentario') }}</div>
            </template>
            <span v-else-if="row.comentario" class="bg-yellow-100 dark:bg-yellow-900/40 rounded px-1">{{ row.comentario }}</span>
          </template>
        </el-table-column>
        <el-table-column label="OK PARA ALMACÉN" width="125" label-class-name="cab-verde">
          <template #default="{ row }">
            <template v-if="enRuta(row)">
              <el-select v-model="row.f_resultado" size="small" :disabled="!row.agregar" :data-resultado="row.item" :class="{ 'con-error': err(row, 'resultado') }">
                <el-option label="OK" value="ok" />
                <el-option label="FALTANTE" value="faltante" />
              </el-select>
              <div v-if="err(row, 'resultado')" class="msg-error">{{ err(row, 'resultado') }}</div>
            </template>
            <template v-else>
              <el-tag size="small" :type="ITEM_TIPO[row.estado]" :data-estado-item="row.item">{{ row.resultado === 'ok' ? 'OK' : 'FALTANTE' }}</el-tag>
              <div class="text-xs text-gray-500 leading-tight mt-0.5">{{ row.estado_texto }}</div>
            </template>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="pendientes" class="mt-4 flex items-center gap-3">
        <el-button type="primary" :loading="guardando" :disabled="!marcados.length" data-guardar @click="guardar">Guardar</el-button>
        <span class="text-xs text-gray-500">{{ marcados.length }} de {{ pendientes }} por registrar marcados.</span>
      </div>
    </section>
  </EmpleadoLayout>
</template>

<style scoped>
.msg-error {
  font-size: 12px;
  line-height: 1.2;
  color: #ef4444;
  margin-top: 4px;
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px #ef4444 inset;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #002060 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th.cab-verde) {
  background-color: #2e7d32 !important;
}
.tabla-excel :deep(.el-table__header th.cab-verde-claro) {
  background-color: #43a047 !important;
}
.tabla-excel :deep(.el-table__header th.cab-amarilla) {
  background-color: #fde047 !important;
  color: #1f2937;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
</style>
