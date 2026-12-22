<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Check, Plus, Delete, Top, Bottom } from '@element-plus/icons-vue'
import { verConfiguracionRrhh, guardarMensajesRrhh, guardarRequisitosRrhh, guardarFormatosRrhh } from '@/api/rrhhConfiguracion'
import { errorDe } from '@/utils/trasladoAlmacen'
import LeyendaTareo from '@/components/rrhh/LeyendaTareo.vue'

/**
 * «Configuración de RRHH»: cuatro pestañas.
 * - Mensajes al trabajador: lista numerada que el trabajador lee y acepta
 *   antes de seguir (si cambian, vuelve a aceptar).
 * - Requisitos de ingreso: lista que RRHH revisa por trabajador.
 * - Formatos impresos: código, versión y fecha de aprobación.
 * - Leyenda de tareo: ítems con que se marca cada día y sus horas por régimen.
 * quien: 'empleado' (Recursos Humanos: edita) | 'staff' (gerente: solo ve).
 */
const props = defineProps({ quien: { type: String, default: 'empleado' } })

const pestana = ref('mensajes')
const cargando = ref(true)
const guardando = ref('')
const errores = ref({})
const puedeEditar = ref(false)
const mensajes = ref([])
const requisitos = ref([])
const formatos = ref([])
const leyenda = ref({ leyenda: [], horas_mes: { comun: 240, rcc: 300 } })
const info = ref({})

function aplicar(d) {
  puedeEditar.value = !!d.puede_editar
  mensajes.value = d.mensajes.map((m) => ({ texto: m.texto }))
  requisitos.value = d.requisitos.map((r) => ({ id: r.id, nombre: r.nombre, activo: r.activo }))
  formatos.value = d.formatos.map((f) => ({ ...f }))
  leyenda.value = { leyenda: d.leyenda || [], horas_mes: d.horas_mes }
  info.value = { version: d.mensajes_version, cambiados: d.mensajes_cambiados_en, nombre: d.actualizado_nombre, en: d.actualizado_en }
}

onMounted(async () => {
  try {
    aplicar(await verConfiguracionRrhh(props.quien))
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar la configuración.'))
  } finally {
    cargando.value = false
  }
})

async function guardar(que) {
  guardando.value = que
  errores.value = {}
  try {
    let r
    if (que === 'mensajes') r = await guardarMensajesRrhh(mensajes.value)
    else if (que === 'requisitos') r = await guardarRequisitosRrhh(requisitos.value)
    else r = await guardarFormatosRrhh(formatos.value.map((f) => ({ tipo: f.tipo, codigo: f.codigo, version: f.version, fecha_aprobacion: f.fecha_aprobacion || null })))
    aplicar(r)
    ElMessage.success(r.message)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    ElMessage.error(errorDe(e, 'No se pudo guardar.'))
  } finally {
    guardando.value = ''
  }
}

function mover(lista, i, paso) {
  const j = i + paso
  if (j < 0 || j >= lista.length) return
  const [x] = lista.splice(i, 1)
  lista.splice(j, 0, x)
}

async function quitarMensaje(i) {
  if (mensajes.value[i].texto.trim()) {
    try {
      await ElMessageBox.confirm(`¿Quitar el mensaje ${i + 1}? Se borra al pulsar «Guardar mensajes».`, 'Quitar mensaje', { confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar', type: 'warning' })
    } catch {
      return
    }
  }
  mensajes.value.splice(i, 1)
}

const err = (clave) => errores.value[clave]?.[0]
const fechaTexto = (f) => (f ? f.split('-').reverse().join('/') : '—')
const fechaHora = (f) => (f ? new Date(f).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')
const activos = computed(() => requisitos.value.filter((r) => r.activo).length)
</script>

<template>
  <div>
    <div class="mb-4">
      <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Configuración de RRHH</h2>
      <p class="text-sm text-gray-500 dark:text-gray-400">
        Mensajes que el trabajador lee y acepta al entrar, requisitos de ingreso, datos de los formatos impresos y leyenda de tareo.
        <span v-if="!puedeEditar && !cargando" class="text-amber-600" data-solo-ver>Solo puedes verla: la edita Recursos Humanos.</span>
      </p>
      <p v-if="info.nombre" class="text-xs text-gray-400 mt-1" data-actualizado>Último cambio: {{ info.nombre }} · {{ fechaHora(info.en) }}</p>
    </div>

    <el-tabs v-model="pestana" v-loading="cargando">
      <!-- ───────── Mensajes ───────── -->
      <el-tab-pane label="Mensajes al trabajador" name="mensajes">
        <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-4xl">
          El trabajador ve estos mensajes al entrar y debe pulsar <b>«Acepto haber leído los mensajes»</b> para seguir.
          Si los cambias, todos tendrán que volver a leerlos y aceptarlos.
          <span v-if="info.version" class="block mt-1 text-xs">Versión actual: {{ info.version }} · cambiados el {{ fechaHora(info.cambiados) }}</span>
        </el-alert>

        <div v-if="!mensajes.length" class="text-sm text-gray-500 mb-3" data-sin-mensajes>Todavía no hay mensajes.</div>
        <div class="max-w-4xl space-y-3">
          <div v-for="(m, i) in mensajes" :key="i" class="flex gap-3 items-start rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-3" :data-mensaje="i + 1">
            <div class="w-10 shrink-0 text-center">
              <div class="text-xs text-gray-400">Ítem</div>
              <div class="text-xl font-bold text-brand-primary dark:text-white">{{ i + 1 }}</div>
            </div>
            <div class="flex-1">
              <el-input v-if="puedeEditar" v-model="m.texto" type="textarea" :autosize="{ minRows: 3, maxRows: 10 }" maxlength="2000" show-word-limit placeholder="Escribe el mensaje para el trabajador" data-campo="texto" />
              <div v-else class="whitespace-pre-line text-sm py-1">{{ m.texto }}</div>
              <div v-if="err(`mensajes.${i}.texto`)" class="text-xs text-red-500 mt-1">{{ err(`mensajes.${i}.texto`) }}</div>
            </div>
            <div v-if="puedeEditar" class="flex flex-col gap-1">
              <el-button size="small" :icon="Top" :disabled="i === 0" title="Subir" @click="mover(mensajes, i, -1)" />
              <el-button size="small" :icon="Bottom" :disabled="i === mensajes.length - 1" title="Bajar" @click="mover(mensajes, i, 1)" />
              <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-mensaje" @click="quitarMensaje(i)" />
            </div>
          </div>
        </div>
        <div v-if="err('mensajes')" class="text-sm text-red-500 mt-2">{{ err('mensajes') }}</div>
        <div v-if="puedeEditar" class="flex gap-2 mt-4">
          <el-button :icon="Plus" data-boton="agregar-mensaje" @click="mensajes.push({ texto: '' })">Agregar mensaje</el-button>
          <el-button type="primary" :icon="Check" :loading="guardando === 'mensajes'" data-boton="guardar-mensajes" @click="guardar('mensajes')">Guardar mensajes</el-button>
        </div>

        <!-- Vista previa: lo que ve el trabajador -->
        <div v-if="mensajes.some((m) => m.texto.trim())" class="max-w-4xl mt-6">
          <div class="text-xs text-gray-500 mb-2">Así lo verá el trabajador:</div>
          <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-4 bg-gray-50 dark:bg-gray-800 space-y-3" data-vista-previa>
            <div v-for="(m, i) in mensajes.filter((x) => x.texto.trim())" :key="i" class="rounded bg-brand-primary text-white p-4 text-center whitespace-pre-line">{{ m.texto }}</div>
            <div class="text-center">
              <el-button type="warning" disabled>Acepto haber leído los mensajes</el-button>
            </div>
          </div>
        </div>
      </el-tab-pane>

      <!-- ───────── Requisitos ───────── -->
      <el-tab-pane label="Requisitos de ingreso" name="requisitos">
        <el-alert type="info" :closable="false" show-icon class="!mb-4 max-w-3xl">
          Lo que el trabajador debe entregar (las copias se entregan en físico). Después, por cada trabajador, marcarás si cumplió.
          Un requisito inactivo ya no se pide.
        </el-alert>
        <div class="max-w-3xl">
          <el-table :data="requisitos" border size="small" empty-text="Todavía no hay requisitos." data-tabla="requisitos">
            <el-table-column label="N.°" width="60" align="center">
              <template #default="{ $index }">{{ $index + 1 }}</template>
            </el-table-column>
            <el-table-column label="Requisito">
              <template #default="{ row, $index }">
                <el-input v-if="puedeEditar" v-model="row.nombre" maxlength="150" placeholder="Ejemplo: COPIA DE DNI" data-campo="nombre" />
                <span v-else :class="{ 'text-gray-400 line-through': !row.activo }">{{ row.nombre }}</span>
                <div v-if="err(`requisitos.${$index}.nombre`)" class="text-xs text-red-500 mt-1">{{ err(`requisitos.${$index}.nombre`) }}</div>
              </template>
            </el-table-column>
            <el-table-column label="Activo" width="90" align="center">
              <template #default="{ row }">
                <el-switch v-if="puedeEditar" v-model="row.activo" data-campo="activo" />
                <el-tag v-else :type="row.activo ? 'success' : 'info'" size="small">{{ row.activo ? 'Sí' : 'No' }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column v-if="puedeEditar" label="" width="130" align="center">
              <template #default="{ $index }">
                <el-button size="small" :icon="Top" :disabled="$index === 0" title="Subir" @click="mover(requisitos, $index, -1)" />
                <el-button size="small" :icon="Bottom" :disabled="$index === requisitos.length - 1" title="Bajar" @click="mover(requisitos, $index, 1)" />
                <el-button size="small" type="danger" plain :icon="Delete" title="Quitar" data-boton="quitar-requisito" @click="requisitos.splice($index, 1)" />
              </template>
            </el-table-column>
          </el-table>
          <div class="text-xs text-gray-400 mt-1">{{ activos }} activo(s) de {{ requisitos.length }}</div>
          <div v-if="err('requisitos')" class="text-sm text-red-500 mt-2">{{ err('requisitos') }}</div>
          <div v-if="puedeEditar" class="flex gap-2 mt-4">
            <el-button :icon="Plus" data-boton="agregar-requisito" @click="requisitos.push({ id: null, nombre: '', activo: true })">Agregar requisito</el-button>
            <el-button type="primary" :icon="Check" :loading="guardando === 'requisitos'" data-boton="guardar-requisitos" @click="guardar('requisitos')">Guardar requisitos</el-button>
          </div>
        </div>
      </el-tab-pane>

      <!-- ───────── Formatos ───────── -->
      <el-tab-pane label="Formatos impresos" name="formatos">
        <p class="text-sm text-gray-500 mb-4">Código, versión y fecha de aprobación que salen en el encabezado de cada formato impreso (con el logo de la empresa).</p>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 max-w-5xl">
          <div v-for="(f, i) in formatos" :key="f.tipo" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4" :data-formato="f.tipo">
            <h3 class="font-semibold mb-3">{{ f.texto }}</h3>
            <el-form label-position="top" :disabled="!puedeEditar">
              <div class="grid grid-cols-3 gap-x-3">
                <el-form-item label="Código" :error="err(`formatos.${i}.codigo`)">
                  <el-input v-model="f.codigo" maxlength="20" placeholder="Ej.: F-P-02-02" data-campo="codigo" />
                </el-form-item>
                <el-form-item label="Versión" :error="err(`formatos.${i}.version`)">
                  <el-input v-model="f.version" maxlength="10" placeholder="1" data-campo="version" />
                </el-form-item>
                <el-form-item label="Fecha de aprobación" :error="err(`formatos.${i}.fecha_aprobacion`)">
                  <el-date-picker v-model="f.fecha_aprobacion" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Fecha" class="!w-full" data-campo="fecha" />
                </el-form-item>
              </div>
            </el-form>
            <div class="text-xs text-gray-500 mb-1">Así se verá el encabezado:</div>
            <div class="flex border border-gray-400 dark:border-gray-600 text-sm" data-vista-previa>
              <div class="w-14 shrink-0 flex items-center justify-center border-r border-gray-400 dark:border-gray-600 text-gray-400">LOGO</div>
              <div class="flex-1 flex items-center justify-center text-center font-bold py-3 px-1">{{ f.texto.toUpperCase() }}</div>
              <div class="w-36 shrink-0 text-xs border-l border-gray-400 dark:border-gray-600 flex flex-col justify-center px-2 py-1 text-center">
                <div v-if="f.codigo">CÓDIGO: {{ (f.codigo || '').toUpperCase() }}</div>
                <div>Versión: {{ (f.version || '').toUpperCase() }}</div>
                <div>Fecha aprobación: {{ fechaTexto(f.fecha_aprobacion) }}</div>
              </div>
            </div>
          </div>
        </div>
        <el-button v-if="puedeEditar" class="mt-4" type="primary" :icon="Check" :loading="guardando === 'formatos'" data-boton="guardar-formatos" @click="guardar('formatos')">Guardar formatos</el-button>
      </el-tab-pane>

      <!-- ───────── Leyenda de tareo ───────── -->
      <el-tab-pane label="Leyenda de tareo" name="leyenda">
        <LeyendaTareo :datos="leyenda" :puede-editar="puedeEditar" @guardado="aplicar" />
      </el-tab-pane>
    </el-tabs>
  </div>
</template>
