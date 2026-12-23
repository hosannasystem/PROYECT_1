<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Back, Medal, Printer } from '@element-plus/icons-vue'
import { verHistorial, pdfHistorial } from '@/api/historialTrabajador'
import { errorDe } from '@/utils/trasladoAlmacen'
import { abrirPdf } from '@/utils/abrirPdf'
import FormRecomendacion from '@/components/historial/FormRecomendacion.vue'

/**
 * Hoja de vida de una persona: el resumen y siete pestañas con lo registrado
 * en todas sus obras. Solo se ve; Recursos Humanos pone además la marca
 * «Recomendado / No recomendado».
 */
const props = defineProps({
  quien: { type: String, required: true },
  proyectoId: { type: Number, required: true },
  dni: { type: String, required: true },
})
defineEmits(['volver'])

const h = ref(null)
const cargando = ref(false)
const error = ref('')
const pestana = ref('linea')
const formAbierto = ref(false)

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    h.value = await verHistorial(props.quien, props.proyectoId, props.dni)
  } catch (e) {
    if (h.value) ElMessage.error(errorDe(e, 'No se pudo cargar el historial.'))
    else error.value = errorDe(e, 'No se pudo cargar el historial.')
  } finally {
    cargando.value = false
  }
}
watch(() => [props.proyectoId, props.dni], () => {
  h.value = null
  pestana.value = 'linea'
  cargar()
}, { immediate: true })

const imprimiendo = ref(false)
async function imprimir() {
  imprimiendo.value = true
  try {
    await abrirPdf(() => pdfHistorial(props.quien, props.proyectoId, props.dni), `hoja-de-vida-${props.dni}.pdf`)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo generar el PDF.'))
  } finally {
    imprimiendo.value = false
  }
}

const marca = computed(() => (h.value?.resumen.marca && h.value.resumen.marca.valor !== 'sin_marca' ? h.value.resumen.marca : null))

const fecha = (f) => (f ? f.split('-').reverse().join('/') : '—')
const dia = (iso) => (iso ? new Date(iso).toLocaleDateString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric' }) : '—')
const mes = (m) => {
  const [a, n] = m.split('-').map(Number)
  const t = new Date(a, n - 1, 1).toLocaleDateString('es-PE', { month: 'long', year: 'numeric' })
  return t[0].toUpperCase() + t.slice(1)
}
const num = (n) => Number(n).toLocaleString('es-PE', { maximumFractionDigits: 3 })
const plural = (n, uno, varios) => `${n} ${n === 1 ? uno : varios}`
const tono = (t) => (t === 'positivo' ? 'success' : 'danger')

const TEMAS = {
  conducta: { texto: 'Conducta', tipo: 'primary' },
  asistencia: { texto: 'Asistencia', tipo: 'warning' },
  obras: { texto: 'Obras', tipo: 'success' },
  epp: { texto: 'EPP', tipo: 'info' },
  herramientas: { texto: 'Herramientas', tipo: 'info' },
  ficha: { texto: 'Ficha', tipo: 'info' },
  marca: { texto: 'Recomendación', tipo: 'primary' },
}
</script>

<template>
  <div v-loading="cargando" class="min-h-40" data-hoja>
    <el-button :icon="Back" class="!mb-4" data-boton="volver" @click="$emit('volver')">Volver a la lista</el-button>
    <el-alert v-if="error" type="error" :closable="false" show-icon :title="error" />

    <template v-if="h">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div data-persona>
          <div class="text-lg font-semibold">
            {{ h.persona.nombre_completo }}
            <el-tag v-if="!h.persona.activo" size="small" type="info">Retirado</el-tag>
            <el-tag v-if="marca" size="small" effect="dark" :type="marca.valor === 'recomendado' ? 'success' : 'danger'" data-marca>{{ marca.texto }}</el-tag>
          </div>
          <div class="text-sm text-gray-500 dark:text-gray-400">DNI {{ h.persona.dni }} · {{ h.persona.cargo || 'Sin cargo' }}{{ h.persona.tipo === 'staff' ? ' · Staff' : '' }} · {{ h.obra.codigo }} — {{ h.obra.nombre }}</div>
          <div v-if="marca" class="text-xs text-gray-500 mt-1 whitespace-pre-line break-words">«{{ marca.motivo }}» — {{ marca.nombre }}, {{ dia(marca.en) }}</div>
        </div>
        <div class="flex flex-wrap gap-2">
          <el-button :icon="Printer" :loading="imprimiendo" data-boton="imprimir" @click="imprimir">Imprimir (PDF)</el-button>
          <el-button v-if="h.puede_marcar" type="primary" color="#002060" :icon="Medal" data-boton="marcar" @click="formAbierto = true">{{ marca ? 'Cambiar recomendación' : 'Poner recomendación' }}</el-button>
        </div>
      </div>

      <!-- Resumen -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4" data-resumen>
        <div class="cuadro">
          <div class="titulo">CONDUCTA</div>
          <template v-if="h.resumen.conducta.acciones">
            <div class="dato" :class="h.resumen.conducta.tipo === 'positivo' ? 'text-green-600' : 'text-red-600'">{{ h.resumen.conducta.promedio.toFixed(1) }} {{ h.resumen.conducta.texto }}</div>
            <div class="nota">{{ plural(h.resumen.conducta.acciones, 'acción', 'acciones') }}: {{ plural(h.resumen.conducta.positivas, 'positiva', 'positivas') }} y {{ plural(h.resumen.conducta.negativas, 'negativa', 'negativas') }}<template v-if="h.resumen.conducta.por_conciliar"> · {{ h.resumen.conducta.por_conciliar }} por conciliar</template></div>
          </template>
          <div v-else class="nota">Sin acciones registradas</div>
        </div>
        <div class="cuadro">
          <div class="titulo">ASISTENCIA</div>
          <template v-if="h.resumen.asistencia.porcentaje !== null">
            <div class="dato">{{ num(h.resumen.asistencia.porcentaje) }} %</div>
            <div class="nota">{{ plural(h.resumen.asistencia.asistio, 'día', 'días') }} · {{ plural(h.resumen.asistencia.faltas, 'falta', 'faltas') }}<template v-if="h.resumen.asistencia.justificadas"> · {{ plural(h.resumen.asistencia.justificadas, 'justificada', 'justificadas') }}</template></div>
          </template>
          <div v-else class="nota">Sin tareo</div>
        </div>
        <div class="cuadro">
          <div class="titulo">EPP</div>
          <template v-if="h.resumen.epp.entregas">
            <div class="dato">{{ plural(h.resumen.epp.entregas, 'entrega', 'entregas') }}</div>
            <div class="nota">Última: {{ fecha(h.resumen.epp.ultima) }}</div>
          </template>
          <div v-else class="nota">Sin entregas</div>
        </div>
        <div class="cuadro">
          <div class="titulo">HERRAMIENTAS</div>
          <template v-if="h.resumen.herramientas.pendientes">
            <div class="dato">{{ num(h.resumen.herramientas.por_devolver) }} por devolver</div>
            <div class="nota" :class="{ '!text-red-600': h.resumen.herramientas.vencidas }">{{ h.resumen.herramientas.vencidas ? plural(h.resumen.herramientas.vencidas, 'vencida', 'vencidas') : 'Dentro del plazo' }}</div>
          </template>
          <div v-else class="nota">No debe nada</div>
        </div>
      </div>

      <el-tabs v-model="pestana">
        <!-- ───────── Línea de tiempo ───────── -->
        <el-tab-pane label="Línea de tiempo" name="linea">
          <el-empty v-if="!h.linea.data.length" description="Todavía no hay nada registrado de esta persona." :image-size="70" />
          <el-timeline v-else class="!pl-1 max-w-3xl" data-linea>
            <el-timeline-item v-for="(x, i) in h.linea.data" :key="i" :timestamp="fecha(x.fecha)" placement="top" :type="x.tono === 'positivo' ? 'success' : x.tono === 'negativo' ? 'danger' : 'info'">
              <el-tag size="small" :type="TEMAS[x.tema].tipo" class="mr-2">{{ TEMAS[x.tema].texto }}</el-tag>
              <span class="font-medium">{{ x.texto }}</span>
              <div v-if="x.detalle" class="text-sm text-gray-500 mt-1 texto">{{ x.detalle }}</div>
            </el-timeline-item>
          </el-timeline>
          <p v-if="h.linea.total > h.linea.data.length" class="text-xs text-gray-500">Se muestran los últimos {{ h.linea.data.length }} de {{ h.linea.total }}: el resto está en las otras pestañas.</p>
        </el-tab-pane>

        <!-- ───────── Conducta ───────── -->
        <el-tab-pane label="Conducta" name="conducta">
          <el-table v-if="h.conducta.por_indicador.length" :data="h.conducta.por_indicador" border size="small" class="!mb-4 max-w-xl" header-cell-class-name="cab-azul" data-tabla="indicadores">
            <el-table-column label="INDICADOR" prop="indicador" />
            <el-table-column label="ACCIONES" prop="acciones" width="100" align="center" />
            <el-table-column label="PROMEDIO" width="140" align="center"><template #default="{ row }"><el-tag size="small" :type="tono(row.tipo)">{{ row.promedio.toFixed(1) }} {{ row.texto }}</el-tag></template></el-table-column>
          </el-table>
          <el-table :data="h.conducta.acciones" border size="small" header-cell-class-name="cab-azul" empty-text="No tiene acciones registradas." data-tabla="conducta">
            <el-table-column label="FECHA" width="95" align="center"><template #default="{ row }">{{ fecha(row.fecha) }}</template></el-table-column>
            <el-table-column label="OBRA" prop="obra" width="90" />
            <el-table-column label="INDICADOR" prop="indicador" width="140" />
            <el-table-column label="PUNTAJE" width="120" align="center"><template #default="{ row }"><el-tag size="small" :type="tono(row.tipo)">{{ row.puntaje }} {{ row.puntaje_texto }}</el-tag></template></el-table-column>
            <el-table-column label="OBSERVACIÓN" min-width="200">
              <template #default="{ row }"><div class="texto">{{ row.observacion }}</div><div class="text-xs text-gray-400">{{ row.registrado_nombre }} ({{ row.registrado_area }}){{ row.documento ? ` · ${row.documento}` : '' }}</div></template>
            </el-table-column>
            <el-table-column label="CONCILIACIÓN" min-width="220">
              <template #default="{ row }">
                <div v-if="row.conciliada" class="texto"><b>Acción:</b> {{ row.accion_tomada }}<br /><b>Respuesta:</b> {{ row.respuesta }}<template v-if="row.comentario"><br /><b>Comentario:</b> {{ row.comentario }}</template></div>
                <el-tag v-else type="warning" size="small">Por conciliar</el-tag>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <!-- ───────── Asistencia ───────── -->
        <el-tab-pane label="Asistencia" name="asistencia">
          <el-table :data="h.asistencia.meses" border size="small" class="!mb-4" header-cell-class-name="cab-azul" empty-text="No sale en ningún tareo." data-tabla="meses">
            <el-table-column label="MES" min-width="170"><template #default="{ row }">{{ mes(row.mes) }} <el-tag v-if="row.abierto" size="small" type="warning">Tareo abierto</el-tag></template></el-table-column>
            <el-table-column label="ASISTIÓ" width="90" align="center"><template #default="{ row }">{{ row.asistio }}</template></el-table-column>
            <el-table-column label="FALTAS" width="90" align="center"><template #default="{ row }"><span :class="{ 'text-red-600 font-semibold': row.faltas }">{{ row.faltas }}</span></template></el-table-column>
            <el-table-column label="JUSTIFICADAS" prop="justificadas" width="120" align="center" />
            <el-table-column label="ASISTENCIA" width="110" align="center"><template #default="{ row }">{{ row.porcentaje === null ? '—' : `${num(row.porcentaje)} %` }}</template></el-table-column>
            <el-table-column label="HORAS" width="90" align="center"><template #default="{ row }">{{ num(row.horas) }}</template></el-table-column>
            <el-table-column label="DÍAS POR LETRA" min-width="230">
              <template #default="{ row }"><el-tag v-for="l in row.letras" :key="l.abreviatura" size="small" type="info" class="mr-1 my-0.5" :title="l.descripcion">{{ l.abreviatura }}: {{ l.dias }}</el-tag></template>
            </el-table-column>
          </el-table>
          <template v-if="h.asistencia.faltas.length">
            <div class="font-semibold text-sm mb-2">Sus faltas</div>
            <el-table :data="h.asistencia.faltas" border size="small" class="max-w-4xl" header-cell-class-name="cab-azul" data-tabla="faltas">
              <el-table-column label="FECHA" width="95" align="center"><template #default="{ row }">{{ fecha(row.fecha) }}</template></el-table-column>
              <el-table-column label="OBRA" prop="obra" width="120" />
              <el-table-column label="EN EL TAREO" prop="letra" width="150" />
              <el-table-column label="MOTIVO" min-width="180"><template #default="{ row }"><div class="texto">{{ row.motivo || '—' }}</div></template></el-table-column>
              <el-table-column label="JUSTIFICACIÓN" width="140" align="center"><template #default="{ row }"><el-tag v-if="row.justificacion" size="small" :type="row.justificada ? 'success' : 'warning'">{{ row.justificacion }}</el-tag><span v-else class="text-gray-400">No justificó</span></template></el-table-column>
            </el-table>
          </template>
        </el-tab-pane>

        <!-- ───────── Obras ───────── -->
        <el-tab-pane label="Obras" name="obras">
          <el-table :data="h.obras" border size="small" header-cell-class-name="cab-azul" data-tabla="obras">
            <el-table-column label="OBRA" min-width="220"><template #default="{ row }">{{ row.codigo ? `${row.codigo} — ${row.nombre}` : row.nombre }} <el-tag v-if="row.activo" size="small" type="success">Activo</el-tag></template></el-table-column>
            <el-table-column label="CARGO" min-width="160"><template #default="{ row }">{{ row.cargos.join(', ') || '—' }}</template></el-table-column>
            <el-table-column label="DESDE" width="110" align="center"><template #default="{ row }">{{ fecha(row.desde) }}</template></el-table-column>
            <el-table-column label="ÚLTIMO DÍA" width="120" align="center"><template #default="{ row }">{{ fecha(row.hasta) }}</template></el-table-column>
            <el-table-column label="DÍAS QUE ASISTIÓ" prop="dias" width="140" align="center" />
          </el-table>
          <p class="text-xs text-gray-400 mt-2">Las fechas salen del tareo; en el staff, también de su fecha de ingreso y de salida.</p>
        </el-tab-pane>

        <!-- ───────── EPP ───────── -->
        <el-tab-pane label="EPP" name="epp">
          <el-table :data="h.epp" border size="small" class="max-w-4xl" header-cell-class-name="cab-azul" empty-text="No tiene entregas de EPP." data-tabla="epp">
            <el-table-column label="FECHA" width="95" align="center"><template #default="{ row }">{{ fecha(row.fecha) }}</template></el-table-column>
            <el-table-column label="EPP" prop="descripcion" min-width="180" />
            <el-table-column label="OBRA" prop="obra" width="100" />
            <el-table-column label="FOLIO" prop="folio" width="80" align="center" />
            <el-table-column label="ENTREGA" prop="entrega" width="90" align="center" />
            <el-table-column label="CONDICIÓN" prop="condicion" width="110" align="center" />
            <el-table-column label="N.º VALE" width="100" align="center"><template #default="{ row }">{{ row.vale || '—' }}</template></el-table-column>
          </el-table>
        </el-tab-pane>

        <!-- ───────── Herramientas ───────── -->
        <el-tab-pane label="Herramientas" name="herramientas">
          <el-table :data="h.herramientas" border size="small" header-cell-class-name="cab-azul" :empty-text="h.persona.tipo === 'staff' ? 'Los vales solo ponen a trabajadores como responsables: el staff no sale aquí.' : 'No recibió herramientas con vales retornables.'" data-tabla="herramientas">
            <el-table-column label="HERRAMIENTA" min-width="190"><template #default="{ row }">{{ row.descripcion }}<div v-if="row.codigo_inventario" class="text-xs text-gray-400">{{ row.codigo_inventario }}</div></template></el-table-column>
            <el-table-column label="VALE" prop="vale_numero" width="100" align="center" />
            <el-table-column label="OBRA" prop="proyecto" width="90" />
            <el-table-column label="RECIBIÓ" width="140" align="center"><template #default="{ row }">{{ num(row.entregado) }} {{ row.unidad }}<div class="text-xs text-gray-500">{{ fecha(row.fecha_entrega) }}</div></template></el-table-column>
            <el-table-column label="DEVOLVIÓ" width="100" align="center"><template #default="{ row }">{{ num(row.devuelto) }}</template></el-table-column>
            <el-table-column label="TODAVÍA TIENE" width="130" align="center"><template #default="{ row }"><b v-if="row.tiene">{{ num(row.tiene) }}</b><span v-else class="text-gray-400">0</span><div v-if="row.en_tramite" class="text-xs text-gray-500">{{ num(row.en_tramite) }} en trámite</div></template></el-table-column>
            <el-table-column label="PLAZO" width="150" align="center">
              <template #default="{ row }">
                <el-tag v-if="!row.tiene" size="small" type="success">Devuelto</el-tag>
                <template v-else>{{ fecha(row.fecha_devolucion) }}<div v-if="row.dias_atraso" class="text-xs text-red-600">{{ plural(row.dias_atraso, 'día', 'días') }} de atraso</div></template>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <!-- ───────── Ficha ───────── -->
        <el-tab-pane label="Ficha" name="ficha">
          <el-empty v-if="!h.ficha.tiene" description="Esta persona todavía no tiene ficha." :image-size="70" data-sin-ficha />
          <div v-else data-ficha>
            <div class="flex flex-wrap gap-2 mb-4">
              <el-tag :type="h.ficha.conforme ? 'success' : 'warning'">{{ h.ficha.conforme ? 'Ficha conforme' : 'Sin conformidad' }}</el-tag>
              <el-tag :type="h.ficha.requisitos.entregados >= h.ficha.requisitos.total ? 'success' : 'warning'">Requisitos: {{ h.ficha.requisitos.entregados }} de {{ h.ficha.requisitos.total }}</el-tag>
              <el-tag :type="h.ficha.induccion.hechas >= h.ficha.induccion.total ? 'success' : 'warning'">Inducción: {{ h.ficha.induccion.hechas }} de {{ h.ficha.induccion.total }}</el-tag>
            </div>
            <div v-if="h.ficha.lista_requisitos" class="grid lg:grid-cols-2 gap-4" data-ficha-detalle>
              <el-table :data="h.ficha.lista_requisitos" border size="small" header-cell-class-name="cab-azul" empty-text="No hay requisitos configurados.">
                <el-table-column label="REQUISITO" prop="nombre" />
                <el-table-column label="ENTREGADO" width="130" align="center"><template #default="{ row }"><span v-if="row.recibido">{{ dia(row.en) }}</span><el-tag v-else size="small" type="warning">Falta</el-tag></template></el-table-column>
              </el-table>
              <el-table :data="h.ficha.lista_induccion" border size="small" header-cell-class-name="cab-azul">
                <el-table-column label="INDUCCIÓN DE" prop="area" />
                <el-table-column label="FECHA" width="130" align="center"><template #default="{ row }"><span v-if="row.fecha">{{ fecha(row.fecha) }}</span><el-tag v-else size="small" type="warning">Falta</el-tag></template></el-table-column>
              </el-table>
            </div>
          </div>
        </el-tab-pane>
      </el-tabs>

      <FormRecomendacion v-if="h.puede_marcar" v-model="formAbierto" :quien="quien" :proyecto-id="proyectoId" :persona="h.persona" :marcas="h.marcas" @guardado="(r) => (h = r)" @cambio-ajeno="cargar" />
    </template>
  </div>
</template>

<style scoped>
:deep(.cab-azul.el-table__cell) { background: #002060 !important; color: #fff; }
.texto { white-space: pre-line; overflow-wrap: anywhere; word-break: normal; }
.cuadro { border: 1px solid var(--el-border-color); border-radius: 8px; padding: 10px 14px; background: var(--el-bg-color); }
.titulo { font-size: 11px; font-weight: 600; letter-spacing: 0.04em; color: var(--el-text-color-secondary); }
.dato { font-size: 18px; font-weight: 600; }
.nota { font-size: 12px; color: var(--el-text-color-secondary); }
</style>
