<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Finished } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesIngreso, listarIngresos, recepcionarTraslados } from '@/api/trasladosAlmacen'
import { cantidad, hoyLima } from '@/utils/envioAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Otros ingresos de material» (hoja «Parte de almacenero de obra -
 * Pantalla de recepción»): solo cuando ingresa material del almacén
 * principal o de otro almacén. Lo celeste es lo que envió el almacén de
 * origen (bloqueado); lo de la derecha lo llena quien recibe: cuánto llegó,
 * UBICACIÓN (va al stock), CONFORME (OK / OBSERVADO), AGREGAR ALMACÉN,
 * UBICACIÓN DE MATERIAL INGRESANTE y COMENTARIO. «RECEPCIONAR» guarda todas
 * las filas en las que se marcó OK u OBSERVADO.
 */
const vista = ref('por_recibir')
const almacenes = ref([])
const almacenId = ref(null)
const buscar = ref('')
const filas = ref([])
const porRecibir = ref(0)
const cargando = ref(true)
const guardando = ref(false)
const form = ref({}) // id → lo que llena quien recibe
const errores = ref({}) // id → mensaje
const hoy = hoyLima()

async function cargar() {
  cargando.value = true
  try {
    const r = await listarIngresos({ vista: vista.value, almacen_id: almacenId.value || undefined, buscar: buscar.value.trim() || undefined })
    filas.value = r.data
    porRecibir.value = r.por_recibir
    const f = {}
    for (const x of r.data) f[x.id] = form.value[x.id] || { cantidad_recibida: x.cantidad, ubicacion: '', ubicacion_ingresante: '', conforme: '', agregar_almacen: true, comentario: '' }
    form.value = f
    errores.value = {}
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar.'))
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(cargar, 400)
watch(buscar, buscarLuego)
watch([vista, almacenId], cargar)

const codigos = (f) => f.salidas.map((s) => s.codigo_inventario).filter(Boolean).join(', ')
const unicos = (f, campo) => [...new Set(f.salidas.map((s) => s[campo]).filter(Boolean))].join(', ')
const marcadas = computed(() => filas.value.filter((f) => form.value[f.id]?.conforme))
const menos = (f) => Number(form.value[f.id]?.cantidad_recibida) < f.cantidad

async function recepcionar() {
  if (!marcadas.value.length) return ElMessage.warning('Marca OK u OBSERVADO en las filas que recibes.')
  const faltaComentario = marcadas.value.find((f) => (form.value[f.id].conforme === 'observado' || menos(f)) && !form.value[f.id].comentario.trim())
  if (faltaComentario) return ElMessage.warning(`Escribe el comentario de lo observado (ítem ${faltaComentario.item}: ${faltaComentario.descripcion}).`)
  const sinAgregar = marcadas.value.filter((f) => !form.value[f.id].agregar_almacen).length
  try {
    await ElMessageBox.confirm(
      `Se recepcionarán ${marcadas.value.length === 1 ? '1 material' : marcadas.value.length + ' materiales'}.` +
        (sinAgregar ? ` ${sinAgregar === 1 ? '1 no se agrega' : sinAgregar + ' no se agregan'} al almacén (no entra al stock).` : ' Lo que llegó entra al stock de tu almacén.'),
      'Recepcionar',
      { confirmButtonText: 'Recepcionar', cancelButtonText: 'Volver', type: 'info' }
    )
  } catch {
    return
  }
  guardando.value = true
  errores.value = {}
  const lista = marcadas.value
  try {
    const r = await recepcionarTraslados(lista.map((f) => ({ id: f.id, ...form.value[f.id] })))
    ElMessage.success(r.message)
    cargar()
  } catch (e) {
    const errs = e?.response?.data?.errors || {}
    for (const [k, v] of Object.entries(errs)) {
      const m = k.match(/^items\.(\d+)\./)
      if (m && lista[Number(m[1])]) errores.value[lista[Number(m[1])].id] = v[0]
    }
    ElMessage.error(errorDe(e, 'No se pudo recepcionar.'))
  } finally {
    guardando.value = false
  }
}

onMounted(async () => {
  try {
    almacenes.value = (await opcionesIngreso()).almacenes
  } catch {
    /* el aviso sale abajo */
  }
  cargar()
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <span class="titulo-hoja">OTROS INGRESOS DE MATERIAL</span>
      <span class="aviso-hoja">Esto es solamente cuando ingresa material del almacén principal o de otro almacén.</span>
      <div class="flex-1" />
      <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos mis almacenes" class="!w-56">
        <el-option v-for="a in almacenes" :key="a.id" :label="`${a.codigo} — ${a.nombre}`" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, N.º de solicitud o guía" class="!w-64" />
    </div>

    <el-alert v-if="!almacenes.length && !cargando" type="warning" :closable="false" show-icon class="mb-3" title="No estás a cargo de ningún almacén." />

    <el-radio-group v-model="vista" size="small" class="mb-3">
      <el-radio-button value="por_recibir" data-vista="por_recibir">Por recibir ({{ porRecibir }})</el-radio-button>
      <el-radio-button value="recibidos" data-vista="recibidos">Recibidos</el-radio-button>
    </el-radio-group>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargando">
      <el-table :data="filas" border size="small" class="tabla-excel" :empty-text="vista === 'por_recibir' ? 'No hay material en camino a tus almacenes.' : 'Todavía no recibiste material de otros almacenes.'">
        <!-- Lo que envió el almacén de origen -->
        <el-table-column label="ITEM" width="88" class-name="col-celeste">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span><div class="text-xs">ítem {{ row.item }} · {{ row.destino?.codigo }}</div></template>
        </el-table-column>
        <el-table-column label="DESCRIPCIÓN" prop="descripcion" min-width="140" class-name="col-celeste" />
        <el-table-column label="CANTIDAD" width="75" align="right" class-name="col-celeste"><template #default="{ row }">{{ cantidad(row.cantidad) }}</template></el-table-column>
        <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="80" class-name="col-celeste" />
        <el-table-column label="ESTADO DE MATERIAL" width="85" class-name="col-celeste"><template #default="{ row }">{{ unicos(row, 'estado_material_texto').toUpperCase() }}</template></el-table-column>
        <el-table-column label="CONDICIÓN DE MATERIAL" width="95" class-name="col-celeste"><template #default="{ row }">{{ unicos(row, 'condicion_texto').toUpperCase() }}</template></el-table-column>
        <el-table-column label="CÓDIGO DE INVENTARIO" width="90" class-name="col-celeste"><template #default="{ row }">{{ codigos(row) }}</template></el-table-column>
        <el-table-column label="REFERENCIA DE REQUERIMIENTO" width="115" class-name="col-amarilla"><template #default="{ row }"><span class="font-mono text-xs">{{ row.requerimiento }}</span></template></el-table-column>
        <el-table-column label="ITEM DE REQ." width="58" align="center" class-name="col-celeste"><template #default="{ row }">{{ row.requerimiento_item }}</template></el-table-column>
        <el-table-column label="ÁREA SOLICITADA" prop="area" width="105" class-name="col-celeste" />
        <el-table-column label="N.º DE GUÍA DE LA COMPRA" width="95" class-name="col-celeste"><template #default="{ row }">{{ unicos(row, 'guias') }}</template></el-table-column>
        <el-table-column label="N.º DE GUÍA DE MOVIMIENTO ENTRE ALMACENES" width="115" class-name="col-celeste"><template #default="{ row }">{{ row.guia }}</template></el-table-column>
        <el-table-column label="REFERENCIA" width="110" class-name="col-celeste"><template #default="{ row }">{{ row.origen?.nombre }}</template></el-table-column>

        <!-- Lo llena quien recibe -->
        <el-table-column label="LLEGÓ" width="105">
          <template #default="{ row }">
            <el-input-number v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].cantidad_recibida" :min="0" :max="row.cantidad" :precision="3" controls-position="right" size="small" class="!w-full" :data-llego="row.id" />
            <span v-else>{{ cantidad(row.cantidad_recibida) }}</span>
          </template>
        </el-table-column>
        <el-table-column label="UBICACIÓN QUE SE UBICARÁ EL MATERIAL EN ALMACÉN DE OBRA" width="120">
          <template #default="{ row }">
            <el-input v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].ubicacion" maxlength="50" size="small" placeholder="Ej. R090" :data-ubicacion="row.id" />
            <span v-else>{{ row.ubicacion }}</span>
          </template>
        </el-table-column>
        <el-table-column label="FECHA SALIDA DE ALMACÉN" width="88" class-name="col-amarilla-clara"><template #default="{ row }">{{ fechaCorta(row.fecha_salida) }}</template></el-table-column>
        <el-table-column label="FECHA DE RECEPCIÓN" width="88" class-name="col-amarilla-clara">
          <template #default="{ row }">{{ vista === 'por_recibir' ? (form[row.id]?.conforme ? fechaCorta(hoy) : '') : fechaCorta(row.fecha_recepcion) }}</template>
        </el-table-column>
        <el-table-column label="CONFORME" width="125" class-name="col-azul">
          <template #default="{ row }">
            <el-select v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].conforme" clearable size="small" placeholder="—" :data-conforme="row.id">
              <el-option label="OK" value="ok" />
              <el-option label="OBSERVADO" value="observado" />
            </el-select>
            <span v-else class="font-bold">{{ row.estado === 'conforme' ? 'OK' : 'OBSERVADO' }}</span>
            <div v-if="vista === 'por_recibir' && menos(row)" class="text-xs">Llegó menos: queda OBSERVADO</div>
          </template>
        </el-table-column>
        <el-table-column label="AGREGAR ALMACÉN" width="85" align="center" class-name="col-celeste-fuerte">
          <template #default="{ row }">
            <el-checkbox v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].agregar_almacen" :data-agregar-almacen="row.id">OK</el-checkbox>
            <span v-else class="font-bold">{{ row.agregar_almacen ? 'OK' : '' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="UBICACIÓN DE MATERIAL INGRESANTE" width="115" class-name="col-celeste-fuerte">
          <template #default="{ row }">
            <el-input v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].ubicacion_ingresante" maxlength="50" size="small" :data-ingresante="row.id" />
            <span v-else>{{ row.ubicacion_ingresante }}</span>
          </template>
        </el-table-column>
        <el-table-column label="COMENTARIO" min-width="150" class-name="col-azul-claro">
          <template #default="{ row }">
            <el-input v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].comentario" maxlength="300" size="small" placeholder="Ej. DESOLDADO" :data-comentario="row.id" />
            <span v-else>{{ row.comentario }}</span>
            <div v-if="errores[row.id]" class="text-xs text-red-600 mt-0.5" :data-error="row.id">{{ errores[row.id] }}</div>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <div v-if="vista === 'por_recibir' && filas.length" class="mt-3 flex items-center gap-3">
      <span class="text-xs text-gray-500">La UBICACIÓN es la que queda en el stock. Si no marcas «Agregar almacén», el material no entra al stock.</span>
      <div class="flex-1" />
      <el-button class="btn-recepcionar" :icon="Finished" :loading="guardando" data-recepcionar @click="recepcionar">RECEPCIONAR ({{ marcadas.length }})</el-button>
    </div>
  </EmpleadoLayout>
</template>

<style scoped>
.titulo-hoja {
  background-color: #002060;
  color: #fff;
  font-weight: 600;
  font-size: 0.85rem;
  padding: 0.35rem 0.8rem;
}
.aviso-hoja {
  background-color: #ff0000;
  color: #fff;
  font-size: 0.8rem;
  padding: 0.35rem 0.8rem;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #0070c0 !important;
  color: #fff;
  font-weight: 600;
}
.tabla-excel :deep(th.col-celeste.el-table__cell) {
  background-color: #5bc0eb !important;
  color: #000;
}
.tabla-excel :deep(th.col-amarilla.el-table__cell),
.tabla-excel :deep(td.col-amarilla) {
  background-color: #ffc000 !important;
  color: #000;
}
.tabla-excel :deep(th.col-amarilla-clara.el-table__cell),
.tabla-excel :deep(td.col-amarilla-clara) {
  background-color: #ffff00 !important;
  color: #000;
}
.tabla-excel :deep(th.col-azul.el-table__cell) {
  background-color: #0070c0 !important;
}
.tabla-excel :deep(th.col-celeste-fuerte.el-table__cell) {
  background-color: #00b0f0 !important;
}
.tabla-excel :deep(th.col-azul-claro.el-table__cell) {
  background-color: #2e75b6 !important;
}
.btn-recepcionar {
  background-color: #00b050;
  border-color: #00b050;
  color: #fff;
  font-weight: 700;
}
.btn-recepcionar:hover {
  background-color: #009944;
  border-color: #009944;
  color: #fff;
}
</style>
