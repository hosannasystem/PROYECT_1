<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Check, Download, ArrowDown } from '@element-plus/icons-vue'
import { useMediaQuery } from '@vueuse/core'
import { verFichaTrabajador, guardarFichaTrabajador, pdfFichaTrabajador } from '@/api/trabajadores'
import { descargarArchivo } from '@/utils/descargarArchivo'
import SelectorLugar from '@/components/SelectorLugar.vue'
import EditorLista from '@/components/trabajadores/EditorLista.vue'
import RequisitosConformidad from '@/components/trabajadores/RequisitosConformidad.vue'
import InduccionTrabajador from '@/components/trabajadores/InduccionTrabajador.vue'

/**
 * Ficha del trabajador (formato «Registro de datos del colaborador») por
 * secciones. Recursos Humanos la llena y corrige; los administradores y el
 * gerente solo la ven. La remuneración solo la ven Recursos Humanos
 * corporativo (la edita) y el gerente.
 * quien: 'empleado' | 'staff' | 'trabajador'.
 * Con 'trabajador' es «Mi ficha»: el propio trabajador la llena (sin la
 * sección de RRHH), hasta que RRHH le dé la conformidad; descarga sus
 * formatos solo con la ficha completa.
 */
const props = defineProps({
  quien: { type: String, default: 'empleado' },
  trabajadorId: { type: Number, default: null },
})
const emit = defineEmits(['guardada', 'revision', 'induccion'])
const esTrabajador = props.quien === 'trabajador'
// En el celular las secciones van arriba (en la PC, a la izquierda).
const angosta = useMediaQuery('(max-width: 767px)')

const cargando = ref(true)
const guardando = ref(false)
const datos = ref(null) // respuesta del servidor
const f = ref({}) // la ficha que se edita
const errores = ref({})
const seccion = ref('generales')

const LISTAS = ['profesiones', 'cursos', 'idiomas', 'software', 'experiencias', 'referencias_laborales', 'referencias_personales', 'maquinas', 'familiares']

function vacia(t) {
  const v = {
    apellido_paterno: '', apellido_materno: '', nombres: '', sexo: null, fecha_nacimiento: null, nacimiento_distrito_id: null,
    nacionalidad: 'PERUANA', ubigeo_dni: '', correo: '', licencia_categoria: '', licencia_numero: '',
    domicilio_direccion: '', domicilio_distrito_id: null, telefono_domicilio: '', telefono_celular: '', telefono_emergencia: '', estado_civil: null,
    sistema_pension: null, afp_nombre: null, cuspp: '', fecha_afiliacion: null,
    cuenta_sueldo_numero: '', cuenta_sueldo_banco: '', cuenta_cts_numero: '', cuenta_cts_banco: '',
    nivel_educativo: null, educacion_centro: '', educacion_desde: '', educacion_hasta: '', educacion_certificado: '',
    comunidad_pertenece: null, comunidad_nombre: '', disponible_viajar: null, pension_elige: null, estado_cuenta_por_correo: null,
    quinta_ingresos: null, lugar_firma: '', codigo_trabajador: '', regimen: null, fecha_inicio_laboral: null, remuneracion: null,
    nacimiento_lugar: null, domicilio_lugar: null,
  }
  for (const l of LISTAS) v[l] = []
  // Los idiomas y programas que trae impreso el formato, para marcar rápido.
  v.idiomas = t.opciones.idiomas_formato.map((idioma) => ({ idioma, lee: null, escribe: null, comprende: null }))
  v.software = t.opciones.software_formato.map((nombre) => ({ nombre, nivel: null, centro: null, anio: null }))
  return v
}

function aplicar(r) {
  datos.value = r
  const base = vacia(r)
  const fi = r.ficha ? { ...base, ...r.ficha } : base
  // Si aún no hay ficha, se completan los idiomas y programas del formato que falten.
  if (r.ficha) {
    for (const idioma of r.opciones.idiomas_formato) if (!fi.idiomas.some((x) => x.idioma === idioma)) fi.idiomas.push({ idioma, lee: null, escribe: null, comprende: null })
    for (const nombre of r.opciones.software_formato) if (!fi.software.some((x) => x.nombre === nombre)) fi.software.push({ nombre, nivel: null, centro: null, anio: null })
  }
  f.value = JSON.parse(JSON.stringify(fi))
}

onMounted(async () => {
  try {
    aplicar(await verFichaTrabajador(props.quien, props.trabajadorId))
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || 'No se pudo cargar la ficha.')
  } finally {
    cargando.value = false
  }
})

const op = computed(() => datos.value?.opciones || {})
const puedeEditar = computed(() => !!datos.value?.puede_editar)
const t = computed(() => datos.value?.trabajador || {})
const sinFicha = computed(() => datos.value && !datos.value.ficha)

async function guardar() {
  guardando.value = true
  errores.value = {}
  try {
    const envio = { ...f.value }
    // Idiomas y programas del formato sin marcar no se guardan.
    envio.idiomas = envio.idiomas.filter((x) => x.lee || x.escribe || x.comprende || !op.value.idiomas_formato.includes(x.idioma))
    envio.software = envio.software.filter((x) => x.nivel || x.centro || x.anio || !op.value.software_formato.includes(x.nombre))
    const r = await guardarFichaTrabajador(props.trabajadorId, envio, props.quien)
    aplicar(r)
    ElMessage.success(r.message)
    emit('guardada', r.estado)
  } catch (e) {
    errores.value = e?.response?.data?.errors || {}
    const primero = Object.keys(errores.value)[0]
    if (primero) seccion.value = SECCION_DE(primero)
    ElMessage.error(e?.response?.data?.message || 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}

// En qué sección está cada campo (para saltar al error y marcar la pestaña).
const CAMPOS = {
  generales: ['apellido_paterno', 'apellido_materno', 'nombres', 'sexo', 'fecha_nacimiento', 'nacimiento_distrito_id', 'nacionalidad', 'ubigeo_dni', 'correo', 'licencia_categoria', 'licencia_numero'],
  domicilio: ['domicilio_direccion', 'domicilio_distrito_id', 'telefono_domicilio', 'telefono_celular', 'telefono_emergencia', 'estado_civil'],
  pensiones: ['sistema_pension', 'afp_nombre', 'cuspp', 'fecha_afiliacion', 'cuenta_sueldo_numero', 'cuenta_sueldo_banco', 'cuenta_cts_numero', 'cuenta_cts_banco'],
  estudios: ['nivel_educativo', 'educacion_centro', 'educacion_desde', 'educacion_hasta', 'educacion_certificado', 'profesiones', 'cursos', 'idiomas', 'software'],
  experiencia: ['experiencias', 'referencias_laborales', 'referencias_personales'],
  maquinas: ['maquinas'],
  familiares: ['familiares'],
  otros: ['comunidad_pertenece', 'comunidad_nombre', 'disponible_viajar', 'pension_elige', 'estado_cuenta_por_correo', 'quinta_ingresos', 'lugar_firma'],
  rrhh: ['codigo_trabajador', 'regimen', 'fecha_inicio_laboral', 'remuneracion'],
}
const SECCION_DE = (clave) => Object.keys(CAMPOS).find((s) => CAMPOS[s].includes(clave.split('.')[0])) || seccion.value
const erroresDe = (s) => Object.keys(errores.value).filter((k) => SECCION_DE(k) === s).length
const SECCIONES = [
  ['generales', '1. Datos generales'], ['domicilio', '2. Domicilio y contacto'], ['pensiones', '3. Pensiones y cuentas'], ['estudios', '4. Estudios'],
  ['experiencia', '5. Experiencia y referencias'], ['maquinas', '6. Máquinas que opera'], ['familiares', '7. Familiares'], ['otros', '8. Otros y declaraciones'], ['rrhh', '9. Datos de RRHH'],
  ['requisitos', '10. Requisitos y conformidad'], ['induccion', '11. Inducción'],
].filter(([k]) => !(esTrabajador && ['rrhh', 'requisitos', 'induccion'].includes(k)))
// «Requisitos y conformidad» e «Inducción» aparecen cuando ya hay ficha.
const secciones = computed(() => SECCIONES.filter(([k]) => !['requisitos', 'induccion'].includes(k) || !sinFicha.value))
// Revisión de RRHH (pendiente | observado | conforme); la sección de requisitos la actualiza.
const REVISION = { pendiente: ['warning', 'Revisión pendiente'], observado: ['danger', 'Observada'], conforme: ['success', 'Conforme'] }
function revisionCambio(rev) {
  if (datos.value) datos.value.revision = rev
  emit('revision', rev?.estado)
}
// Descargar: RRHH siempre que haya ficha; el trabajador solo con la ficha completa.
const puedeDescargar = computed(() => datos.value?.puede_descargar ?? true)
const err = (c) => errores.value[c]?.[0]

const SI_NO = [{ valor: true, texto: 'Sí' }, { valor: false, texto: 'No' }]
const BR = [{ valor: 'bien', texto: 'Bien' }, { valor: 'regular', texto: 'Regular' }]
const COL = computed(() => ({
  profesiones: [{ campo: 'profesion', titulo: 'Profesión' }, { campo: 'centro', titulo: 'Centro de estudios' }, { campo: 'ciudad', titulo: 'Ciudad', ancho: 120 }, { campo: 'anio', titulo: 'Año término', tipo: 'anio', ancho: 90 }, { campo: 'titulo', titulo: 'Título', ancho: 130 }],
  cursos: [{ campo: 'programa', titulo: 'Programa' }, { campo: 'centro', titulo: 'Centro de estudios' }, { campo: 'ciudad', titulo: 'Ciudad', ancho: 120 }, { campo: 'anio', titulo: 'Año', tipo: 'anio', ancho: 80 }, { campo: 'certificado', titulo: 'Certificado', ancho: 130 }],
  idiomas: [{ campo: 'idioma', titulo: 'Idioma', ancho: 150 }, { campo: 'lee', titulo: 'Lee', tipo: 'opcion', opciones: BR }, { campo: 'escribe', titulo: 'Escribe', tipo: 'opcion', opciones: BR }, { campo: 'comprende', titulo: 'Comprende', tipo: 'opcion', opciones: BR }],
  software: [{ campo: 'nombre', titulo: 'Software', ancho: 170 }, { campo: 'nivel', titulo: 'Nivel', tipo: 'opcion', opciones: [{ valor: 'basico', texto: 'Básico' }, { valor: 'intermedio', texto: 'Intermedio' }, { valor: 'avanzado', texto: 'Avanzado' }], ancho: 140 }, { campo: 'centro', titulo: 'Centro de estudios' }, { campo: 'anio', titulo: 'Año', tipo: 'anio', ancho: 80 }],
  experiencias: [{ campo: 'empresa', titulo: 'Razón social de la empresa' }, { campo: 'desde', titulo: 'Desde', tipo: 'fecha', ancho: 140 }, { campo: 'hasta', titulo: 'Hasta', tipo: 'fecha', ancho: 140 }, { campo: 'cargo', titulo: 'Cargo', ancho: 150 }, { campo: 'motivo_cese', titulo: 'Motivo de cese', ancho: 160 }],
  referencias_laborales: [{ campo: 'nombre', titulo: 'Nombre completo (jefe inmediato)' }, { campo: 'cargo', titulo: 'Cargo', ancho: 150 }, { campo: 'empresa', titulo: 'Empresa', ancho: 180 }, { campo: 'telefono', titulo: 'Teléfono', ancho: 120 }],
  referencias_personales: [{ campo: 'nombre', titulo: 'Nombre completo' }, { campo: 'parentesco', titulo: 'Parentesco', ancho: 130 }, { campo: 'direccion', titulo: 'Dirección', ancho: 200 }, { campo: 'telefono', titulo: 'Teléfono', ancho: 120 }],
  maquinas: [{ campo: 'tipo', titulo: 'Tipo' }, { campo: 'unidad', titulo: 'Unidad' }, { campo: 'perforacion', titulo: 'Perforación', tipo: 'opcion', opciones: [{ valor: 'superficie', texto: 'Superficie' }, { valor: 'mina', texto: 'Mina' }], ancho: 130 }, { campo: 'taladro', titulo: 'Taladro', tipo: 'opcion', opciones: [{ valor: 'positivo', texto: 'Positivo (+)' }, { valor: 'negativo', texto: 'Negativo (−)' }], ancho: 140 }, { campo: 'experiencia', titulo: 'Tiempo de experiencia', ancho: 160 }],
  familiares: [{ campo: 'parentesco', titulo: 'Parentesco', tipo: 'opcion', opciones: [{ valor: 'esposo', texto: 'Esposo(a)' }, { valor: 'conviviente', texto: 'Conviviente' }, { valor: 'hijo', texto: 'Hijo(a)' }], ancho: 130 }, { campo: 'nombres', titulo: 'Apellidos y nombres completos' }, { campo: 'fecha_nacimiento', titulo: 'Fecha de nacimiento', tipo: 'fecha', ancho: 140 }, { campo: 'sexo', titulo: 'Sexo', tipo: 'opcion', opciones: [{ valor: 'M', texto: 'M' }, { valor: 'F', texto: 'F' }], ancho: 80 }, { campo: 'tipo_documento', titulo: 'Tipo doc.', tipo: 'opcion', opciones: op.value.tipos_documento || [], ancho: 120 }, { campo: 'numero_documento', titulo: 'N.° documento', ancho: 120 }, { campo: 'ocupacion', titulo: 'Ocupación', ancho: 130 }],
}))
const maxDe = (l) => op.value.listas?.[l]?.max ?? 10
const ESTADO = { sin_dni: ['info', 'Sin DNI'], sin_ficha: ['danger', 'Sin ficha'], incompleta: ['warning', 'Incompleta'], completa: ['success', 'Completa'] }
// ── Formatos en PDF (se arman al momento con lo último guardado; no se guardan en el servidor) ──
const FORMATOS = [
  ['todos', 'Los 5 formatos (un solo PDF)', 'formatos-de-ingreso'],
  ['ficha', 'Registro de datos del colaborador', 'ficha-de-datos'],
  ['induccion', 'Registro de inducción de ingreso', 'registro-de-induccion'],
  ['pensionario', 'Elección del sistema pensionario', 'eleccion-sistema-pensionario'],
  ['domicilio', 'Declaración jurada de domicilio', 'dj-domicilio'],
  ['quinta', 'Declaración jurada de renta de quinta categoría', 'dj-renta-quinta'],
]
const descargando = ref(false)
async function descargar(tipo) {
  const [, , archivo] = FORMATOS.find((x) => x[0] === tipo)
  descargando.value = true
  try {
    descargarArchivo(await pdfFichaTrabajador(props.quien, props.trabajadorId, tipo), `${archivo}-${t.value.dni}.pdf`)
  } catch (e) {
    // El error llega como archivo (blob): se lee para mostrar el motivo.
    let msg = 'No se pudo armar el PDF.'
    try {
      msg = JSON.parse(await e?.response?.data?.text?.())?.message || msg
    } catch {
      /* sin detalle */
    }
    ElMessage.error(msg)
  } finally {
    descargando.value = false
  }
}

const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { timeZone: 'America/Lima', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '')
</script>

<template>
  <div v-loading="cargando" class="min-h-[300px]" data-ficha>
    <template v-if="datos">
      <!-- Encabezado -->
      <div class="flex flex-wrap items-center gap-3 mb-3">
        <div>
          <div class="font-semibold text-base" data-ficha-nombre>{{ datos.ficha?.nombre_completo || t.nombre_completo }}</div>
          <div v-if="esTrabajador" class="text-xs text-gray-500">DNI {{ t.dni }}<template v-if="t.proyecto"> · Proyecto {{ t.proyecto }}</template></div>
          <div v-else class="text-xs text-gray-500">{{ t.codigo }} · DNI {{ t.dni || '—' }} · {{ t.cargo || 'sin cargo' }} · Proyecto {{ t.proyecto }}</div>
        </div>
        <el-tag :type="ESTADO[datos.estado][0]" data-ficha-estado>{{ ESTADO[datos.estado][1] }}</el-tag>
        <el-tag v-if="datos.revision" :type="REVISION[datos.revision.estado][0]" effect="plain" data-ficha-revision>{{ REVISION[datos.revision.estado][1] }}</el-tag>
        <div class="flex-1" />
        <el-tooltip v-if="datos.ficha && !puedeDescargar" content="Completa tu ficha para descargar tus formatos." placement="bottom">
          <span><el-button :icon="Download" disabled data-boton="descargar-formatos">Descargar formatos</el-button></span>
        </el-tooltip>
        <el-dropdown v-else-if="datos.ficha" trigger="click" data-descargar @command="descargar">
          <el-button :icon="Download" :loading="descargando" data-boton="descargar-formatos">
            Descargar formatos<el-icon class="el-icon--right"><ArrowDown /></el-icon>
          </el-button>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item v-for="[k, txt] in FORMATOS" :key="k" :command="k" :divided="k === 'ficha'" :data-formato-pdf="k">{{ txt }}</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
        <span v-if="datos.ficha?.actualizado_nombre" class="text-xs text-gray-400">Último cambio: {{ datos.ficha.actualizado_nombre }} · {{ fechaHora(datos.ficha.actualizado_en) }}</span>
      </div>
      <div v-if="datos.ficha?.proyectos?.length > 1" class="text-xs text-gray-500 mb-2" data-ficha-proyectos>
        Es la misma ficha en: {{ datos.ficha.proyectos.map((p) => `${p.proyecto_nombre} (${p.proyecto}, ${p.codigo})`).join(', ') }}
      </div>

      <el-alert v-if="datos.estado === 'sin_dni'" type="warning" :closable="false" show-icon data-aviso="sin-dni"
        title="Este trabajador no tiene DNI en la lista." description="La ficha se une al trabajador por su DNI: pónselo primero con el botón de corregir." />

      <el-empty v-else-if="sinFicha && !puedeEditar" description="Todavía no tiene ficha." data-aviso="sin-ficha" />

      <template v-else>
        <el-alert v-if="datos.cerrada" type="success" :closable="false" show-icon class="!mb-3" data-aviso="cerrada"
          title="Recursos Humanos ya revisó tu ficha y te dio la conformidad." description="Ya no puedes cambiarla. Si hay que corregir algo, comunícate con Recursos Humanos." />
        <el-alert v-if="datos.revision?.estado === 'observado'" type="error" :closable="false" show-icon class="!mb-3" data-aviso="observada"
          :title="esTrabajador ? 'Recursos Humanos observó tu ficha. Corrige esto y guarda:' : 'Ficha observada por Recursos Humanos:'" :description="datos.revision.observacion" />
        <el-alert v-if="sinFicha" type="info" :closable="false" show-icon class="!mb-3"
          :title="esTrabajador ? 'Todavía no tienes ficha: llénala y pulsa «Crear ficha».' : 'Todavía no tiene ficha: llénala y pulsa «Crear ficha».'" />
        <el-alert v-else-if="datos.ficha?.faltantes?.length" type="warning" :closable="false" show-icon class="!mb-3" data-faltantes
          :title="`${esTrabajador ? 'Te falta llenar' : 'Le falta llenar'}: ${datos.ficha.faltantes.join(', ')}.`"
          :description="esTrabajador ? 'Puedes guardar y seguir otro día. Cuando esté completa podrás descargar tus formatos.' : ''" />
        <el-alert v-else-if="esTrabajador && !datos.cerrada" type="success" :closable="false" show-icon class="!mb-3" data-aviso="completa"
          title="¡Tu ficha está completa!" description="Descarga tus formatos con el botón «Descargar formatos», imprímelos, fírmalos, pon tu huella y envíalos al correo de Recursos Humanos." />

        <el-form label-position="top" :disabled="!puedeEditar" size="default" @submit.prevent>
          <el-tabs v-model="seccion" :tab-position="angosta ? 'top' : 'left'" class="ficha-tabs" style="min-height: 460px">
            <el-tab-pane v-for="[k, txt] in secciones" :key="k" :name="k">
              <template #label>
                <span :data-seccion="k">{{ txt }}</span>
                <el-badge v-if="erroresDe(k)" :value="erroresDe(k)" type="danger" class="ml-2" />
              </template>

              <!-- 1. Datos generales -->
              <div v-if="k === 'generales'" class="grid grid-cols-1 sm:grid-cols-3 gap-x-4">
                <el-form-item label="Apellido paterno" required :error="err('apellido_paterno')"><el-input v-model="f.apellido_paterno" maxlength="60" data-campo="apellido_paterno" /></el-form-item>
                <el-form-item label="Apellido materno" :error="err('apellido_materno')"><el-input v-model="f.apellido_materno" maxlength="60" data-campo="apellido_materno" /></el-form-item>
                <el-form-item label="Nombres" required :error="err('nombres')"><el-input v-model="f.nombres" maxlength="80" data-campo="nombres" /></el-form-item>
                <el-form-item label="Sexo" :error="err('sexo')">
                  <el-radio-group v-model="f.sexo" data-campo="sexo"><el-radio v-for="o in op.sexos" :key="o.valor" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                </el-form-item>
                <el-form-item label="Fecha de nacimiento" :error="err('fecha_nacimiento')">
                  <el-date-picker v-model="f.fecha_nacimiento" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Elige la fecha" class="!w-full" data-campo="fecha_nacimiento" />
                </el-form-item>
                <el-form-item label="Nacionalidad" :error="err('nacionalidad')"><el-input v-model="f.nacionalidad" maxlength="40" data-campo="nacionalidad" /></el-form-item>
                <el-form-item label="Lugar de nacimiento" class="sm:col-span-3" :error="err('nacimiento_distrito_id')">
                  <SelectorLugar v-model="f.nacimiento_distrito_id" :lugar="f.nacimiento_lugar" :quien="quien" :disabled="!puedeEditar" class="w-full" data-campo="nacimiento" />
                </el-form-item>
                <el-form-item label="Documento de identidad">
                  <el-input :model-value="`DNI ${t.dni || ''}`" disabled />
                  <div class="text-[11px] text-gray-400 leading-tight mt-1">{{ esTrabajador ? 'Es tu DNI.' : 'Es el DNI de la lista de trabajadores.' }}</div>
                </el-form-item>
                <el-form-item label="Ubigeo (del DNI)" :error="err('ubigeo_dni')"><el-input v-model="f.ubigeo_dni" maxlength="6" placeholder="6 dígitos" data-campo="ubigeo_dni" /></el-form-item>
                <el-form-item label="Correo electrónico" :error="err('correo')"><el-input v-model="f.correo" maxlength="150" data-campo="correo" /></el-form-item>
                <el-form-item label="Categoría de licencia de conducir" :error="err('licencia_categoria')"><el-input v-model="f.licencia_categoria" maxlength="15" placeholder="Ej.: A-IIb" data-campo="licencia_categoria" /></el-form-item>
                <el-form-item label="N.° de licencia" :error="err('licencia_numero')"><el-input v-model="f.licencia_numero" maxlength="20" data-campo="licencia_numero" /></el-form-item>
              </div>

              <!-- 2. Domicilio -->
              <div v-else-if="k === 'domicilio'" class="grid grid-cols-1 sm:grid-cols-3 gap-x-4">
                <el-form-item label="Dirección (Av., Jr., Pje., calle)" class="sm:col-span-3" :error="err('domicilio_direccion')"><el-input v-model="f.domicilio_direccion" maxlength="200" data-campo="domicilio_direccion" /></el-form-item>
                <el-form-item label="Departamento, provincia y distrito" class="sm:col-span-3" :error="err('domicilio_distrito_id')">
                  <SelectorLugar v-model="f.domicilio_distrito_id" :lugar="f.domicilio_lugar" :quien="quien" :disabled="!puedeEditar" class="w-full" data-campo="domicilio" />
                </el-form-item>
                <el-form-item label="Teléfono de domicilio" :error="err('telefono_domicilio')"><el-input v-model="f.telefono_domicilio" maxlength="20" data-campo="telefono_domicilio" /></el-form-item>
                <el-form-item label="Teléfono celular" :error="err('telefono_celular')"><el-input v-model="f.telefono_celular" maxlength="20" data-campo="telefono_celular" /></el-form-item>
                <el-form-item label="Teléfono de emergencia" :error="err('telefono_emergencia')"><el-input v-model="f.telefono_emergencia" maxlength="20" data-campo="telefono_emergencia" /></el-form-item>
                <el-form-item label="Estado civil" class="sm:col-span-3" :error="err('estado_civil')">
                  <el-radio-group v-model="f.estado_civil" data-campo="estado_civil"><el-radio v-for="o in op.estados_civiles" :key="o.valor" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                </el-form-item>
              </div>

              <!-- 3. Pensiones y cuentas -->
              <div v-else-if="k === 'pensiones'" class="grid grid-cols-1 sm:grid-cols-3 gap-x-4">
                <el-form-item label="Sistema de pensiones" class="sm:col-span-3" :error="err('sistema_pension')">
                  <el-radio-group v-model="f.sistema_pension" data-campo="sistema_pension"><el-radio v-for="o in op.sistemas_pension" :key="o.valor" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                </el-form-item>
                <template v-if="f.sistema_pension === 'afp'">
                  <el-form-item label="Nombre de la AFP" :error="err('afp_nombre')">
                    <el-select v-model="f.afp_nombre" clearable placeholder="Elige" data-campo="afp_nombre"><el-option v-for="o in op.afps" :key="o.valor" :value="o.valor" :label="o.texto" /></el-select>
                  </el-form-item>
                  <el-form-item label="CUSPP" :error="err('cuspp')"><el-input v-model="f.cuspp" maxlength="15" data-campo="cuspp" /></el-form-item>
                </template>
                <el-form-item v-if="f.sistema_pension" label="Fecha de afiliación" :error="err('fecha_afiliacion')">
                  <el-date-picker v-model="f.fecha_afiliacion" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Elige la fecha" class="!w-full" data-campo="fecha_afiliacion" />
                </el-form-item>
                <div class="sm:col-span-3 font-semibold text-sm mt-2 mb-1">Cuentas bancarias</div>
                <el-form-item label="N.° de cuenta sueldo" :error="err('cuenta_sueldo_numero')"><el-input v-model="f.cuenta_sueldo_numero" maxlength="30" data-campo="cuenta_sueldo_numero" /></el-form-item>
                <el-form-item label="Banco" class="sm:col-span-2" :error="err('cuenta_sueldo_banco')"><el-input v-model="f.cuenta_sueldo_banco" maxlength="60" placeholder="Ej.: BCP" data-campo="cuenta_sueldo_banco" /></el-form-item>
                <el-form-item label="N.° de cuenta CTS" :error="err('cuenta_cts_numero')"><el-input v-model="f.cuenta_cts_numero" maxlength="30" data-campo="cuenta_cts_numero" /></el-form-item>
                <el-form-item label="Banco" class="sm:col-span-2" :error="err('cuenta_cts_banco')"><el-input v-model="f.cuenta_cts_banco" maxlength="60" data-campo="cuenta_cts_banco" /></el-form-item>
              </div>

              <!-- 4. Estudios -->
              <div v-else-if="k === 'estudios'">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-x-4">
                  <el-form-item label="Último grado de instrucción" class="sm:col-span-4" :error="err('nivel_educativo')">
                    <el-radio-group v-model="f.nivel_educativo" data-campo="nivel_educativo"><el-radio v-for="o in op.niveles" :key="o.valor" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                  </el-form-item>
                  <el-form-item label="Centro de estudios" class="sm:col-span-2" :error="err('educacion_centro')"><el-input v-model="f.educacion_centro" maxlength="150" data-campo="educacion_centro" /></el-form-item>
                  <el-form-item label="Desde (año)" :error="err('educacion_desde')"><el-input v-model="f.educacion_desde" maxlength="4" data-campo="educacion_desde" /></el-form-item>
                  <el-form-item label="Hasta (año)" :error="err('educacion_hasta')"><el-input v-model="f.educacion_hasta" maxlength="4" data-campo="educacion_hasta" /></el-form-item>
                  <el-form-item label="Certificado" :error="err('educacion_certificado')"><el-input v-model="f.educacion_certificado" maxlength="40" data-campo="educacion_certificado" /></el-form-item>
                </div>
                <EditorLista v-model="f.profesiones" nombre="profesiones" titulo="Profesiones (título universitario, técnico, artes u oficio)" :columnas="COL.profesiones" :max="maxDe('profesiones')" :disabled="!puedeEditar" :errores="errores" />
                <EditorLista v-model="f.cursos" nombre="cursos" titulo="Maestrías, especializaciones, diplomados, cursos y seminarios" :columnas="COL.cursos" :max="maxDe('cursos')" :disabled="!puedeEditar" :errores="errores" />
                <EditorLista v-model="f.idiomas" nombre="idiomas" titulo="Idiomas que domina" ayuda="los que no marques no se guardan" :columnas="COL.idiomas" :max="maxDe('idiomas')" :disabled="!puedeEditar" :errores="errores" />
                <EditorLista v-model="f.software" nombre="software" titulo="Software que utiliza" ayuda="los que no marques no se guardan" :columnas="COL.software" :max="maxDe('software')" :disabled="!puedeEditar" :errores="errores" />
              </div>

              <!-- 5. Experiencia y referencias -->
              <div v-else-if="k === 'experiencia'">
                <EditorLista v-model="f.experiencias" nombre="experiencias" titulo="Experiencia laboral (empezar por el último empleo)" :columnas="COL.experiencias" :max="maxDe('experiencias')" :disabled="!puedeEditar" :errores="errores" />
                <EditorLista v-model="f.referencias_laborales" nombre="referencias_laborales" titulo="Referencias laborales (jefe inmediato)" :columnas="COL.referencias_laborales" :max="maxDe('referencias_laborales')" :disabled="!puedeEditar" :errores="errores" />
                <EditorLista v-model="f.referencias_personales" nombre="referencias_personales" titulo="Referencias personales (familiares cercanos, para emergencias)" :columnas="COL.referencias_personales" :max="maxDe('referencias_personales')" :disabled="!puedeEditar" :errores="errores" />
              </div>

              <!-- 6. Máquinas -->
              <div v-else-if="k === 'maquinas'">
                <EditorLista v-model="f.maquinas" nombre="maquinas" titulo="Máquinas que opera (solo si corresponde)" :columnas="COL.maquinas" :max="maxDe('maquinas')" :disabled="!puedeEditar" :errores="errores" />
              </div>

              <!-- 7. Familiares -->
              <div v-else-if="k === 'familiares'">
                <el-alert type="info" :closable="false" class="!mb-3" title="Las copias (partida de matrimonio o certificado de convivencia, DNI del cónyuge y de los hijos menores de 18 años) se entregan en físico." />
                <EditorLista v-model="f.familiares" nombre="familiares" titulo="Datos de los familiares" :columnas="COL.familiares" :max="maxDe('familiares')" :disabled="!puedeEditar" :errores="errores" />
              </div>

              <!-- 8. Otros y declaraciones -->
              <div v-else-if="k === 'otros'" class="grid grid-cols-1 sm:grid-cols-2 gap-x-6">
                <el-form-item label="¿Pertenece a alguna comunidad de la zona de influencia del proyecto?" :error="err('comunidad_pertenece')">
                  <el-radio-group v-model="f.comunidad_pertenece" data-campo="comunidad_pertenece"><el-radio v-for="o in SI_NO" :key="String(o.valor)" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                </el-form-item>
                <el-form-item v-if="f.comunidad_pertenece" label="Nombre de la comunidad" :error="err('comunidad_nombre')"><el-input v-model="f.comunidad_nombre" maxlength="120" data-campo="comunidad_nombre" /></el-form-item>
                <div v-else />
                <el-form-item label="Disponibilidad para viajar" :error="err('disponible_viajar')">
                  <el-radio-group v-model="f.disponible_viajar" data-campo="disponible_viajar"><el-radio v-for="o in SI_NO" :key="String(o.valor)" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                </el-form-item>
                <div />
                <div class="sm:col-span-2 font-semibold text-sm mt-2 mb-1">Formato de elección del sistema pensionario</div>
                <el-form-item label="Deseo afiliarme a" :error="err('pension_elige')">
                  <el-radio-group v-model="f.pension_elige" data-campo="pension_elige"><el-radio v-for="o in op.pension_elige" :key="o.valor" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                </el-form-item>
                <el-form-item label="Envío del estado de cuenta por correo electrónico" :error="err('estado_cuenta_por_correo')">
                  <el-radio-group v-model="f.estado_cuenta_por_correo" data-campo="estado_cuenta_por_correo"><el-radio v-for="o in SI_NO" :key="String(o.valor)" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                </el-form-item>
                <div class="sm:col-span-2 font-semibold text-sm mt-2 mb-1">Declaraciones juradas</div>
                <el-form-item label="¿Recibió ingresos y retenciones de renta de quinta categoría este año?" :error="err('quinta_ingresos')">
                  <el-radio-group v-model="f.quinta_ingresos" data-campo="quinta_ingresos"><el-radio v-for="o in SI_NO" :key="String(o.valor)" :value="o.valor">{{ o.texto }}</el-radio></el-radio-group>
                  <div v-if="f.quinta_ingresos" class="text-[11px] text-gray-500 leading-tight mt-1 w-full">Debe entregar el certificado de renta de quinta categoría al firmar el contrato.</div>
                </el-form-item>
                <el-form-item label="Lugar donde firma (ciudad)" :error="err('lugar_firma')"><el-input v-model="f.lugar_firma" maxlength="60" placeholder="Ej.: AREQUIPA" data-campo="lugar_firma" /></el-form-item>
              </div>

              <!-- 9. Datos de RRHH -->
              <div v-else-if="k === 'rrhh'" class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 max-w-2xl">
                <el-alert type="info" :closable="false" class="!mb-3 sm:col-span-2" title="Todos son opcionales: si quedan vacíos salen en blanco en los formatos impresos para llenarlos a mano." />
                <el-form-item label="Código del trabajador (en la ficha impresa)" :error="err('codigo_trabajador')"><el-input v-model="f.codigo_trabajador" maxlength="20" data-campo="codigo_trabajador" /></el-form-item>
                <!-- El régimen se pone en «Trabajadores de obra» (lo usa el tareo de cada proyecto). -->
                <div class="text-xs text-gray-500 sm:col-span-2 mb-3" data-aviso-regimen>El <b>régimen</b> (común o construcción civil) se pone en «Trabajadores de obra», junto al tipo, la categoría, el turno y el rooster.</div>
                <el-form-item label="Fecha de inicio de la relación laboral" :error="err('fecha_inicio_laboral')">
                  <el-date-picker v-model="f.fecha_inicio_laboral" type="date" value-format="YYYY-MM-DD" format="DD/MM/YYYY" placeholder="Elige la fecha" class="!w-full" data-campo="fecha_inicio_laboral" />
                </el-form-item>
                <el-form-item v-if="datos.ve_remuneracion" label="Remuneración (S/)" :error="err('remuneracion')">
                  <el-input-number v-model="f.remuneracion" :min="0" :precision="2" :step="50" :controls="false" :disabled="!datos.edita_remuneracion" class="!w-full" data-campo="remuneracion" />
                  <div v-if="!datos.edita_remuneracion" class="text-[11px] text-gray-400 leading-tight mt-1">Solo la cambia Recursos Humanos corporativo.</div>
                </el-form-item>
                <div v-else class="text-xs text-gray-400 self-center" data-sin-remuneracion>La remuneración solo la ve Recursos Humanos corporativo.</div>
              </div>

              <!-- 10. Requisitos y conformidad (no se guarda con «Guardar ficha»: cada acción se guarda sola) -->
              <div v-else-if="k === 'requisitos'">
                <RequisitosConformidad :key="datos.ficha?.actualizado_en" :quien="quien" :trabajador-id="trabajadorId" @cambio="revisionCambio" />
              </div>

              <!-- 11. Inducción: una fecha por área (cada guardado es aparte de «Guardar ficha») -->
              <div v-else-if="k === 'induccion'">
                <InduccionTrabajador :quien="quien" :trabajador-id="trabajadorId" @cambio="(n) => emit('induccion', n)" />
              </div>
            </el-tab-pane>
          </el-tabs>
        </el-form>

        <div v-if="puedeEditar && !['requisitos', 'induccion'].includes(seccion)" class="flex justify-end gap-2 mt-3 pt-3 border-t border-gray-200 dark:border-gray-700">
          <el-button type="primary" :icon="Check" :loading="guardando" data-boton="guardar-ficha" @click="guardar">{{ sinFicha ? 'Crear ficha' : 'Guardar ficha' }}</el-button>
        </div>
      </template>
    </template>
  </div>
</template>

<style scoped>
.ficha-tabs :deep(.el-tabs__item) {
  justify-content: flex-start;
}
.ficha-tabs.el-tabs--left :deep(.el-tabs__content) {
  padding-left: 16px;
}
</style>
