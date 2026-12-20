<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Finished } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import { opcionesEntradaDevolucion, listarEntradasDevolucion, recepcionarDevoluciones } from '@/api/devolucionesAlmacen'
import { cantidad, hoyLima } from '@/utils/envioAlmacen'
import { fechaCorta } from '@/utils/requerimiento'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Entrada de material entre almacenes» (hoja «Parte de almacenero de sede
 * principal»): el responsable del almacén que prestó recibe lo que le
 * devuelven. Lo celeste es lo que envió el almacén de obra (bloqueado); lo
 * demás lo llena quien recibe: N.º DE GUÍA DE ENTRADA (la suya), cuánto llegó,
 * UBICACIÓN EN ALMACÉN DE SEDE (va al stock), CONFORME (OK / OBSERVADO),
 * AGREGAR ALMACÉN y COMENTARIO. «RECEPCIONAR» guarda todas las filas en las
 * que se marcó OK u OBSERVADO. Lo recibido entra sin área («INVENTARIO
 * INICIAL»).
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
const guiaTodos = ref('')
const hoy = hoyLima()

async function cargar() {
  cargando.value = true
  try {
    const r = await listarEntradasDevolucion({ vista: vista.value, almacen_id: almacenId.value || undefined, buscar: buscar.value.trim() || undefined })
    filas.value = r.data
    porRecibir.value = r.por_recibir
    const f = {}
    for (const x of r.data) f[x.id] = form.value[x.id] || { guia_entrada: guiaTodos.value, cantidad_recibida: x.cantidad, ubicacion_sede: '', conforme: '', agregar_almacen: true, comentario: '' }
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
// La guía para todos llena las que están vacías (o tenían la anterior).
watch(guiaTodos, (g, antes) => {
  for (const f of Object.values(form.value)) if (!f.guia_entrada || f.guia_entrada === antes) f.guia_entrada = g
})

const marcadas = computed(() => filas.value.filter((f) => form.value[f.id]?.conforme))
const menos = (f) => Number(form.value[f.id]?.cantidad_recibida) < f.cantidad

async function recepcionar() {
  if (!marcadas.value.length) return ElMessage.warning('Marca OK u OBSERVADO en las filas que recibes.')
  const sinGuia = marcadas.value.find((f) => !form.value[f.id].guia_entrada?.trim())
  if (sinGuia) return ElMessage.warning(`Escribe el N.º de guía de entrada (ítem ${sinGuia.item}: ${sinGuia.descripcion}).`)
  const faltaComentario = marcadas.value.find((f) => (form.value[f.id].conforme === 'observado' || menos(f)) && !form.value[f.id].comentario.trim())
  if (faltaComentario) return ElMessage.warning(`Escribe el comentario de lo observado (ítem ${faltaComentario.item}: ${faltaComentario.descripcion}).`)
  const sinAgregar = marcadas.value.filter((f) => !form.value[f.id].agregar_almacen).length
  try {
    await ElMessageBox.confirm(
      `Se recepcionarán ${marcadas.value.length === 1 ? '1 material' : marcadas.value.length + ' materiales'}.` +
        (sinAgregar ? ` ${sinAgregar === 1 ? '1 no se agrega' : sinAgregar + ' no se agregan'} al almacén (no entra al stock).` : ' Lo que llegó entra al stock de tu almacén como INVENTARIO INICIAL.'),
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
    const r = await recepcionarDevoluciones(lista.map((f) => ({ id: f.id, ...form.value[f.id] })))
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
    almacenes.value = (await opcionesEntradaDevolucion()).almacenes
  } catch {
    /* el aviso sale abajo */
  }
  cargar()
})
</script>

<template>
  <EmpleadoLayout>
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <span class="titulo-hoja">ENTRADA DE MATERIAL ENTRE ALMACENES</span>
      <span class="aviso-hoja">Material prestado que te devuelven.</span>
      <div class="flex-1" />
      <el-select v-if="almacenes.length > 1" v-model="almacenId" clearable placeholder="Todos mis almacenes" class="!w-56">
        <el-option v-for="a in almacenes" :key="a.id" :label="`${a.codigo} — ${a.nombre}`" :value="a.id" />
      </el-select>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar material, código, N.º o guía" class="!w-64" />
    </div>

    <el-alert v-if="!almacenes.length && !cargando" type="warning" :closable="false" show-icon class="mb-3" title="No estás a cargo de ningún almacén." />

    <div class="mb-3 flex flex-wrap items-center gap-3">
      <el-radio-group v-model="vista" size="small">
        <el-radio-button value="por_recibir" data-vista="por_recibir">Por recibir ({{ porRecibir }})</el-radio-button>
        <el-radio-button value="recibidos" data-vista="recibidos">Recibidos</el-radio-button>
      </el-radio-group>
      <template v-if="vista === 'por_recibir' && filas.length">
        <span class="ml-4 text-sm font-semibold">N.º de guía de entrada para todos:</span>
        <el-input v-model="guiaTodos" maxlength="30" placeholder="Ej. EI05-2026" class="!w-44" data-guia-todos />
      </template>
    </div>

    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden" v-loading="cargando">
      <el-table :data="filas" border size="small" class="tabla-excel" :empty-text="vista === 'por_recibir' ? 'No hay material devuelto en camino a tus almacenes.' : 'Todavía no recibiste devoluciones.'">
        <!-- Lo que envió el almacén de obra -->
        <el-table-column label="ITEM" width="88" fixed="left" class-name="col-celeste">
          <template #default="{ row }"><span class="font-mono">{{ row.numero }}</span><div class="text-xs">ítem {{ row.item }} · {{ row.destino?.codigo }}</div></template>
        </el-table-column>
        <el-table-column label="DESCRIPCIÓN" prop="descripcion" width="145" fixed="left" class-name="col-celeste" />
        <el-table-column label="CANTIDAD" width="85" align="right" class-name="col-celeste"><template #default="{ row }">{{ cantidad(row.cantidad) }}</template></el-table-column>
        <el-table-column label="UNIDAD DE MEDIDA" prop="unidad" width="80" class-name="col-celeste" />
        <el-table-column label="ESTADO DE MATERIAL" width="88" class-name="col-media"><template #default="{ row }">{{ row.estado_material_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CONDICIÓN DE MATERIAL" width="98" class-name="col-media"><template #default="{ row }">{{ row.condicion_texto?.toUpperCase() }}</template></el-table-column>
        <el-table-column label="CÓDIGO DE INVENTARIO" width="92" class-name="col-media"><template #default="{ row }">{{ row.codigo_inventario }}</template></el-table-column>
        <el-table-column label="N.º DE GUÍA DE LA COMPRA" width="95" class-name="col-media"><template #default="{ row }">{{ row.guias_compra }}</template></el-table-column>

        <!-- Lo llena quien recibe -->
        <el-table-column label="N.º DE LA GUÍA DE ENTRADA DE MOVIMIENTO ENTRE ALMACENES" width="140" class-name="col-media">
          <template #default="{ row }">
            <el-input v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].guia_entrada" maxlength="30" size="small" placeholder="Ej. EI05-2026" :data-guia-entrada="row.id" />
            <span v-else>{{ row.guia_entrada }}</span>
            <div class="text-xs text-gray-500">Salida: {{ row.guia_salida }}</div>
          </template>
        </el-table-column>
        <el-table-column label="REFERENCIA DE ALMACÉN DE SALIDA" width="125" class-name="col-media">
          <template #default="{ row }"><span :data-salio-de="row.id">{{ row.origen?.nombre }}</span><div class="text-xs">{{ row.origen?.codigo }}</div></template>
        </el-table-column>
        <el-table-column label="LLEGÓ" width="105">
          <template #default="{ row }">
            <el-input-number v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].cantidad_recibida" :min="0" :max="row.cantidad" :precision="3" controls-position="right" size="small" class="!w-full" :data-llego="row.id" />
            <span v-else>{{ cantidad(row.cantidad_recibida) }}</span>
          </template>
        </el-table-column>
        <el-table-column label="UBICACIÓN EN ALMACÉN DE SEDE" width="115" class-name="col-media">
          <template #default="{ row }">
            <el-input v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].ubicacion_sede" maxlength="50" size="small" placeholder="Ej. R090" :data-ubicacion="row.id" />
            <span v-else>{{ row.ubicacion_sede }}</span>
          </template>
        </el-table-column>
        <el-table-column label="FECHA SALIDA DE ALMACÉN DE PROYECTO" width="100" class-name="col-amarilla-clara"><template #default="{ row }">{{ fechaCorta(row.fecha_salida) }}</template></el-table-column>
        <el-table-column label="FECHA DE RECEPCIÓN" width="92" class-name="col-amarilla-clara">
          <template #default="{ row }">{{ vista === 'por_recibir' ? (form[row.id]?.conforme ? fechaCorta(hoy) : '') : fechaCorta(row.fecha_recepcion) }}</template>
        </el-table-column>
        <el-table-column label="AGREGAR ALMACÉN" width="85" align="center" class-name="col-celeste-fuerte">
          <template #default="{ row }">
            <el-checkbox v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].agregar_almacen" :data-agregar-almacen="row.id">OK</el-checkbox>
            <span v-else class="font-bold">{{ row.agregar_almacen ? 'OK' : '' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="COMENTARIO" min-width="150" class-name="col-azul-claro">
          <template #default="{ row }">
            <el-input v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].comentario" maxlength="300" size="small" placeholder="Ej. DESOLDADO" :data-comentario="row.id" />
            <span v-else>{{ row.comentario }}</span>
            <div v-if="row.faltante" class="text-xs">FALTANTE: {{ cantidad(row.faltante) }}</div>
            <div v-if="errores[row.id]" class="text-xs text-red-600 mt-0.5" :data-error="row.id">{{ errores[row.id] }}</div>
          </template>
        </el-table-column>
        <el-table-column label="CONFORME" width="125" fixed="right" class-name="col-azul">
          <template #default="{ row }">
            <el-select v-if="vista === 'por_recibir' && form[row.id]" v-model="form[row.id].conforme" clearable size="small" placeholder="—" :data-conforme="row.id">
              <el-option label="OK" value="ok" />
              <el-option label="OBSERVADO" value="observado" />
            </el-select>
            <span v-else class="font-bold" :data-conforme-txt="row.id">{{ row.estado === 'conforme' ? 'OK' : 'OBSERVADO' }}</span>
            <div v-if="vista === 'por_recibir' && menos(row)" class="text-xs">Llegó menos: queda OBSERVADO</div>
          </template>
        </el-table-column>
      </el-table>
    </div>

    <div v-if="vista === 'por_recibir' && filas.length" class="mt-3 flex items-center gap-3">
      <span class="text-xs text-gray-500">La UBICACIÓN EN ALMACÉN DE SEDE es la que queda en el stock (sin área: INVENTARIO INICIAL). Si no marcas «Agregar almacén», el material no entra al stock.</span>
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
.tabla-excel :deep(th.col-media.el-table__cell) {
  background-color: #49b0e0 !important;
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
