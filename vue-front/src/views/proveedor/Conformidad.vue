<script setup>
import { ref, onMounted, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search, Upload } from '@element-plus/icons-vue'
import { useDebounceFn } from '@vueuse/core'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import { opcionesConformidad, listarConformidad, guardarReingreso, borrarReingreso, enviarReingreso } from '@/api/conformidadProveedor'
import { fechaCorta } from '@/utils/requerimiento'
import { cantidad } from '@/utils/envioAlmacen'

/**
 * «Conformidad de material recepcionado en almacén» (proveedor), según la
 * hoja «Parte de proveedor»: por producto, si el almacén lo dio CONFORME u
 * OBSERVADO y su comentario. De lo observado, REINGRESAR MATERIAL: fecha
 * de compromiso, guía, cantidad y PDF de la guía. EDITAR lo guarda; ENVIAR
 * lo manda por correo a la empresa (el PDF no se guarda).
 */
const ver = ref('observados')
const buscar = ref('')
const filas = ref([])
const observados = ref(0)
const cargando = ref(true)
const opciones = ref({ puede_enviar: true, motivo_no_envia: null, max_mb: 10, hoy: '' })
const ocupado = ref(null) // id de la fila que se guarda o envía
const errores = ref({}) // { [id]: { campo: mensaje } }

function conForm(f) {
  const r = f.reingreso
  return {
    ...f,
    form: {
      fecha_compromiso: r?.fecha_compromiso || '',
      guia: r?.guia || '',
      cantidad: r?.cantidad ?? (f.faltante > 0 ? f.faltante : f.cantidad),
      comentario_proveedor: r?.comentario_proveedor || '',
      pdf: null,
    },
  }
}

async function cargar() {
  cargando.value = true
  try {
    const r = await listarConformidad({ ver: ver.value, buscar: buscar.value.trim() || undefined })
    filas.value = r.data.map(conForm)
    observados.value = r.observados
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar.')
  } finally {
    cargando.value = false
  }
}
const buscarLuego = useDebounceFn(cargar, 400)
watch(ver, cargar)

const editable = (f) => f.puede_reingresar || f.reingreso?.estado === 'borrador'
const err = (f, campo) => errores.value[f.id]?.[campo]

function reemplazar(f, data) {
  const i = filas.value.findIndex((x) => x.id === f.id)
  if (i >= 0) filas.value[i] = conForm(data)
}

function mostrarErrores(f, e) {
  const lista = e?.response?.data?.errors || {}
  errores.value = { ...errores.value, [f.id]: Object.fromEntries(Object.entries(lista).map(([k, v]) => [k, v[0]])) }
  ElMessage.error(Object.values(lista)[0]?.[0] || e?.response?.data?.message || 'No se pudo guardar.')
}

async function guardar(f, { silencio = false } = {}) {
  errores.value = { ...errores.value, [f.id]: {} }
  ocupado.value = f.id
  try {
    const pdf = f.form.pdf
    const r = await guardarReingreso(f.id, {
      fecha_compromiso: f.form.fecha_compromiso || null,
      guia: f.form.guia.trim() || null,
      cantidad: f.form.cantidad || null,
      comentario_proveedor: f.form.comentario_proveedor.trim() || null,
    })
    reemplazar(f, r.data)
    const nueva = filas.value.find((x) => x.id === f.id)
    if (nueva) nueva.form.pdf = pdf
    if (!silencio) ElMessage.success(r.message)
    return nueva
  } catch (e) {
    mostrarErrores(f, e)
    return null
  } finally {
    ocupado.value = null
  }
}

function elegirPdf(f, ev) {
  const archivo = ev.target.files?.[0] || null
  ev.target.value = ''
  if (archivo && archivo.size > opciones.value.max_mb * 1024 * 1024) {
    ElMessage.error(`El PDF puede pesar hasta ${opciones.value.max_mb} MB.`)
    return
  }
  if (archivo && !/\.pdf$/i.test(archivo.name)) {
    ElMessage.error('La guía debe ser un archivo PDF.')
    return
  }
  f.form.pdf = archivo
}

async function enviar(f) {
  if (!f.form.pdf) {
    errores.value = { ...errores.value, [f.id]: { guia_pdf: 'Sube el PDF de la guía.' } }
    ElMessage.error('Sube el PDF de la guía.')
    return
  }
  const fila = await guardar(f, { silencio: true })
  if (!fila) return
  try {
    await ElMessageBox.confirm(`Se enviará la guía ${fila.reingreso?.guia || ''} a la empresa para el reingreso de ${fila.descripcion}.`, 'Enviar reingreso', {
      confirmButtonText: 'Enviar', cancelButtonText: 'Cancelar', type: 'info',
    })
  } catch {
    return
  }
  ocupado.value = f.id
  try {
    const r = await enviarReingreso(fila.id, fila.form.pdf)
    reemplazar(fila, r.data)
    ElMessage.success({ message: r.message, duration: 6000 })
    if (r.aviso) ElMessage({ type: 'warning', message: r.aviso, duration: 8000 })
    observados.value = filas.value.filter((x) => x.puede_reingresar).length
  } catch (e) {
    mostrarErrores(fila, e)
  } finally {
    ocupado.value = null
  }
}

async function borrar(f) {
  try {
    const r = await borrarReingreso(f.id)
    reemplazar(f, r.data)
    ElMessage.success(r.message)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo borrar.')
  }
}

onMounted(async () => {
  try {
    opciones.value = await opcionesConformidad()
  } catch {
    /* sin opciones: se muestran igual los datos */
  }
  cargar()
})
</script>

<template>
  <ProveedorLayout>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Conformidad de material recepcionado en almacén</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Lo que el almacén revisó de tus envíos. Si un producto está <b>OBSERVADO</b>, lee el comentario y reingresa el material: indica la fecha de
        compromiso, la guía, la cantidad y sube el PDF de la guía. <b>Editar</b> lo guarda; <b>Enviar</b> lo manda a la empresa.
      </p>
    </div>

    <el-alert v-if="!opciones.puede_enviar" type="warning" show-icon :closable="false" class="!mb-3" :title="opciones.motivo_no_envia" data-no-envia />

    <div class="flex flex-wrap items-center gap-3 mb-3">
      <el-radio-group v-model="ver" size="small" data-pestanas>
        <el-radio-button value="observados" data-tab="observados">Observados ({{ observados }})</el-radio-button>
        <el-radio-button value="todos" data-tab="todos">Todos</el-radio-button>
      </el-radio-group>
      <el-input v-model="buscar" :prefix-icon="Search" clearable placeholder="Producto, requerimiento u orden" class="!w-72" data-buscar @input="buscarLuego" @clear="cargar" />
    </div>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 overflow-hidden">
      <el-table v-loading="cargando" :data="filas" class="tabla-excel" size="small" empty-text=" " data-tabla-conformidad>
        <el-table-column label="ÍTEM" type="index" width="50" align="center" />
        <el-table-column label="N.º DE REQUERIMIENTO" width="130">
          <template #default="{ row }">
            <div class="font-mono">{{ row.requerimiento_numero }}</div>
            <div class="text-xs text-gray-500">{{ row.almacen }}</div>
          </template>
        </el-table-column>
        <el-table-column label="PRODUCTO" min-width="170">
          <template #default="{ row }">
            <div>{{ row.descripcion }}</div>
            <div class="text-xs text-gray-500">Enviado {{ cantidad(row.cantidad) }} {{ row.unidad }} · recibido {{ cantidad(row.recibido) }}</div>
          </template>
        </el-table-column>
        <el-table-column label="VER LA CONFORMIDAD DE ALMACÉN" width="120" align="center">
          <template #default="{ row }">
            <el-tag size="small" :type="{ CONFORME: 'success', 'FALTANTE CERRADO': 'info' }[row.conformidad] || 'danger'" :data-conformidad="row.descripcion">{{ row.conformidad }}</el-tag>
            <div v-if="row.cierre_cantidad !== null" class="text-xs text-gray-500 mt-0.5">Se aceptó {{ cantidad(row.cierre_cantidad) }}. Ya no envíes el resto.</div>
          </template>
        </el-table-column>
        <el-table-column label="COMENTARIO DE ALMACÉN" width="150" label-class-name="cab-amarilla">
          <template #default="{ row }"><span v-if="row.comentario" class="bg-yellow-100 dark:bg-yellow-900/40 rounded px-1">{{ row.comentario }}</span></template>
        </el-table-column>
        <el-table-column label="REINGRESAR MATERIAL" align="center" label-class-name="cab-morada">
          <el-table-column label="FECHA DE COMPROMISO DE LLEGADA" width="140" label-class-name="cab-morada">
            <template #default="{ row }">
              <div v-if="editable(row)" :data-fecha="row.descripcion">
                <el-date-picker v-model="row.form.fecha_compromiso" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" size="small" class="!w-full"
                  :disabled-date="(d) => d.toLocaleDateString('en-CA') < opciones.hoy" />
                <div v-if="err(row, 'fecha_compromiso')" class="msg-error">{{ err(row, 'fecha_compromiso') }}</div>
              </div>
              <span v-else-if="row.reingreso">{{ fechaCorta(row.reingreso.fecha_compromiso) }}</span>
            </template>
          </el-table-column>
          <el-table-column label="DIGITAR GUÍA" width="125" label-class-name="cab-morada">
            <template #default="{ row }">
              <template v-if="editable(row)">
                <el-input v-model="row.form.guia" size="small" maxlength="30" placeholder="Ej.: E001-0056" :data-guia="row.descripcion" />
                <div v-if="err(row, 'guia')" class="msg-error">{{ err(row, 'guia') }}</div>
              </template>
              <span v-else-if="row.reingreso" class="font-mono">{{ row.reingreso.guia }}</span>
            </template>
          </el-table-column>
          <el-table-column label="CANTIDAD" width="90" label-class-name="cab-morada">
            <template #default="{ row }">
              <template v-if="editable(row)">
                <el-input-number v-model="row.form.cantidad" :min="0.001" :max="row.cantidad" :controls="false" size="small" class="!w-full" :data-cantidad="row.descripcion" />
                <div v-if="err(row, 'cantidad')" class="msg-error">{{ err(row, 'cantidad') }}</div>
              </template>
              <span v-else-if="row.reingreso">{{ cantidad(row.reingreso.cantidad) }}</span>
            </template>
          </el-table-column>
          <el-table-column label="SUBIR GUÍA" width="130" label-class-name="cab-morada">
            <template #default="{ row }">
              <template v-if="editable(row)">
                <label class="el-button el-button--small cursor-pointer !w-full">
                  <el-icon class="mr-1"><Upload /></el-icon>{{ row.form.pdf ? 'Cambiar' : 'PDF' }}
                  <input type="file" class="hidden" accept=".pdf,application/pdf" :data-pdf="row.descripcion" @change="elegirPdf(row, $event)" />
                </label>
                <div v-if="row.form.pdf" class="text-xs text-gray-500 truncate" :title="row.form.pdf.name">{{ row.form.pdf.name }}</div>
                <div v-if="err(row, 'guia_pdf')" class="msg-error">{{ err(row, 'guia_pdf') }}</div>
              </template>
              <span v-else-if="row.reingreso?.archivo" class="text-xs font-semibold text-green-600">OK</span>
            </template>
          </el-table-column>
          <el-table-column label="N.º DE ORDEN" width="115" label-class-name="cab-morada">
            <template #default="{ row }"><span class="font-mono whitespace-nowrap">{{ row.orden_numero || 'Por generar' }}</span></template>
          </el-table-column>
          <el-table-column label="REINGRESO DE ATENCIÓN" width="130" label-class-name="cab-morada">
            <template #default="{ row }">
              <template v-if="row.reingreso?.estado === 'en_ruta'">
                <span class="font-semibold text-green-600" :data-reingreso-ok="row.descripcion">OK</span>
                <div class="text-xs text-gray-500">Enviado · en ruta</div>
              </template>
              <el-tag v-else-if="row.reingreso?.estado === 'borrador'" size="small" type="info">Por enviar</el-tag>
              <div v-for="r in row.reingresos" :key="r.id" class="text-xs text-gray-500 leading-tight mt-0.5">
                Reingreso {{ r.numero }}: {{ cantidad(r.cantidad_recibida) }} recibido{{ r.resultado === 'ok' ? ' (OK)' : ' (faltante)' }}
              </div>
            </template>
          </el-table-column>
        </el-table-column>
        <el-table-column label="" width="150" fixed="right">
          <template #default="{ row }">
            <template v-if="editable(row)">
              <div class="flex flex-col gap-1">
                <el-button size="small" type="success" plain :loading="ocupado === row.id" :data-editar="row.descripcion" @click="guardar(row)">Editar</el-button>
                <el-button size="small" type="warning" :loading="ocupado === row.id" :disabled="!opciones.puede_enviar" :data-enviar="row.descripcion" @click="enviar(row)">Enviar</el-button>
                <el-link v-if="row.reingreso?.estado === 'borrador'" type="danger" class="!text-xs" @click="borrar(row)">Borrar borrador</el-link>
              </div>
              <div v-if="err(row, 'correo')" class="msg-error">{{ err(row, 'correo') }}</div>
            </template>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="!cargando && !filas.length" class="p-8 text-center text-sm text-gray-500" data-vacio>
        {{ buscar ? 'Nada con esa búsqueda.' : ver === 'observados' ? 'No tienes productos observados por el almacén.' : 'El almacén todavía no revisa material tuyo.' }}
      </div>
    </section>
  </ProveedorLayout>
</template>

<style scoped>
.msg-error {
  font-size: 12px;
  line-height: 1.2;
  color: #ef4444;
  margin-top: 4px;
}
.tabla-excel :deep(.el-table__header th.el-table__cell) {
  background-color: #0ea5e9 !important;
  color: #fff;
  font-weight: 600;
  font-size: 11px;
  line-height: 1.2;
}
.tabla-excel :deep(.el-table__header th.cab-morada) {
  background-color: #9c27b0 !important;
}
.tabla-excel :deep(.el-table__header th.cab-amarilla) {
  background-color: #fde047 !important;
  color: #1f2937;
}
.tabla-excel :deep(.el-table__header th .cell) {
  word-break: normal;
}
</style>
