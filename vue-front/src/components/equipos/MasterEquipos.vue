<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { Delete, Download, Search, Suitcase } from '@element-plus/icons-vue'
import { guardarMasterEquipos, descargarMasterEquipos } from '@/api/equipos'
import { descargarArchivo } from '@/utils/descargarArchivo'
import { useListaEditable } from '@/composables/useListaEditable'
import { fechaCorta } from '@/utils/requerimiento'
import { coincideTexto } from '@/utils/texto'
import BotonesLista from '@/components/equipos/BotonesLista.vue'
import AccesoriosEquipo from '@/components/equipos/AccesoriosEquipo.vue'

/**
 * «2. Elaborar máster de equipos»: cada equipo que llegó al proyecto. La
 * descripción, el modelo y la condición vienen de «Crear datos de equipos».
 */
const props = defineProps({
  proyectoId: { type: Number, required: true },
  datos: { type: Array, default: () => [] },
  equipos: { type: Array, default: () => [] },
  proveedores: { type: Array, default: () => [] }, // los aprobados: { ruc, razon_social, correo, celular }
  tipos: { type: Array, default: () => [] },
  condiciones: { type: Array, default: () => [] },
  puedeEditar: { type: Boolean, default: false },
})
const emit = defineEmits(['guardado', 'editando'])

const CAMPOS = ['id', 'equipo_dato_id', 'tipo', 'codigo', 'proveedor', 'proveedor_ruc', 'proveedor_correo', 'proveedor_celular', 'propietario', 'propietario_ruc', 'fecha_llegada', 'activo']
const { filas, editando, guardando, restaurar, insertar, sacar, guardar, error } = useListaEditable({
  origen: () => props.equipos,
  nueva: () => ({ equipo_dato_id: null, tipo: null, codigo: '', proveedor: '', proveedor_ruc: '', proveedor_correo: '', proveedor_celular: '', propietario: '', propietario_ruc: '', fecha_llegada: null, activo: true, accesorios: [] }),
  nombre: (f) => f.codigo,
  enviar: (f, quitar) => guardarMasterEquipos(props.proyectoId, f.map((x) => Object.fromEntries(CAMPOS.map((c) => [c, x[c]]))), quitar),
  alGuardar: (r) => emit('guardado', r),
})
watch(editando, (v) => {
  if (v) buscar.value = '' // los avisos van por número de ítem: se edita la lista completa
  emit('editando', v)
})

const buscar = ref('')
const visibles = computed(() => (editando.value ? filas.value : filas.value.filter((f) => coincideTexto([f.codigo, f.descripcion, f.modelo, f.proveedor, f.propietario].filter(Boolean).join(' '), buscar.value))))

const dato = (id) => props.datos.find((d) => d.id === id)
const condicion = (id) => props.condiciones.find((c) => c.valor === dato(id)?.condicion)
const etiqueta = (d) => [d.descripcion, d.modelo, props.condiciones.find((c) => c.valor === d.condicion)?.codigo].filter(Boolean).join(' · ')
const elegibles = (fila) => props.datos.filter((d) => d.activo || d.id === fila.equipo_dato_id)
const tipoTexto = (v) => props.tipos.find((t) => t.valor === v)?.texto

const TEXTOS = [
  { campo: 'proveedor', titulo: 'PROVEEDOR', ancho: 180, max: 200 },
  { campo: 'proveedor_ruc', titulo: 'RUC', ancho: 135, max: 11 },
  { campo: 'proveedor_correo', titulo: 'CORREO', ancho: 180, max: 150 },
  { campo: 'proveedor_celular', titulo: 'CELULAR', ancho: 120, max: 20 },
  { campo: 'propietario', titulo: 'PROPIETARIO', ancho: 180, max: 200 },
  { campo: 'propietario_ruc', titulo: 'RUC PROPIETARIO', ancho: 140, max: 11 },
]

/** Con el RUC o el nombre de un proveedor aprobado se llenan solos sus datos; el que no está se escribe a mano. */
const DE_PROVEEDOR = {
  proveedor: { proveedor: 'razon_social', proveedor_ruc: 'ruc', proveedor_correo: 'correo', proveedor_celular: 'celular' },
  propietario: { propietario: 'razon_social', propietario_ruc: 'ruc' },
}
const grupoDe = (campo) => ({ proveedor: 'proveedor', proveedor_ruc: 'proveedor', propietario: 'propietario', propietario_ruc: 'propietario' })[campo]
const sugerir = (texto, listo) => listo(props.proveedores.filter((p) => coincideTexto(`${p.ruc} ${p.razon_social}`, texto || '')))
const llenar = (fila, campo, p) => Object.entries(DE_PROVEEDOR[grupoDe(campo)]).forEach(([c, de]) => (fila[c] = p[de]))
const porRuc = (ruc) => props.proveedores.find((p) => p.ruc === String(ruc || '').trim())
function alEscribir(fila, campo) {
  const p = campo.endsWith('_ruc') && porRuc(fila[campo])
  if (p) llenar(fila, campo, p)
}
const sinRegistrar = (fila, campo) => campo.endsWith('_ruc') && /^\d{11}$/.test(String(fila[campo] || '').trim()) && !porRuc(fila[campo])

const bajando = ref(false)
async function descargar() {
  bajando.value = true
  try {
    descargarArchivo(await descargarMasterEquipos(props.proyectoId), 'master-de-equipos.xlsx')
  } catch {
    ElMessage.error('No se pudo descargar el máster de equipos.')
  } finally {
    bajando.value = false
  }
}

const conAccesorios = ref(null) // id del equipo abierto
const equipoAbierto = computed(() => props.equipos.find((e) => e.id === conAccesorios.value) || null)
</script>

<template>
  <div data-lista="master">
    <el-alert v-if="!datos.length" type="info" show-icon :closable="false" class="!mb-3" title="Primero crea los equipos en «1. Crear datos de equipos»." data-alerta="sin-datos" />
    <div v-if="equipos.length" class="mb-3 flex flex-wrap items-center gap-3">
      <el-input v-if="!editando && filas.length > 5" v-model="buscar" :prefix-icon="Search" clearable placeholder="Buscar por código, equipo o proveedor" class="!w-full sm:!w-80" data-buscar />
      <el-button type="success" plain :icon="Download" :loading="bajando" :disabled="editando" data-boton="excel" @click="descargar">Descargar en Excel</el-button>
      <span v-if="editando" class="text-xs text-gray-500">Guarda o cancela los cambios para descargar.</span>
    </div>

    <el-table :data="visibles" row-key="clave" border size="small" empty-text="Todavía no hay equipos en el máster." header-cell-class-name="cab-verde">
      <el-table-column label="ITEM" type="index" width="55" align="center" />
      <el-table-column label="TIPO DE EQUIPO" :width="editando ? 130 : 110">
        <template #default="{ row, $index }">
          <el-select v-if="editando" v-model="row.tipo" placeholder="Elige" data-campo="tipo">
            <el-option v-for="t in tipos" :key="t.valor" :value="t.valor" :label="t.texto" />
          </el-select>
          <span v-else>{{ tipoTexto(row.tipo) }}</span>
          <div v-if="error($index, 'tipo')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'tipo') }}</div>
        </template>
      </el-table-column>
      <el-table-column label="DESCRIPCIÓN" :min-width="editando ? 220 : 150">
        <template #default="{ row, $index }">
          <el-select v-if="editando" v-model="row.equipo_dato_id" filterable placeholder="Elige el equipo" no-data-text="Créalo en el paso 1" data-campo="equipo_dato_id">
            <el-option v-for="d in elegibles(row)" :key="d.id" :value="d.id" :label="etiqueta(d)" />
          </el-select>
          <template v-else>
            {{ row.descripcion }}
            <el-tag v-if="!row.activo" size="small" type="info" class="ml-1">Inactivo</el-tag>
          </template>
          <div v-if="error($index, 'equipo_dato_id')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'equipo_dato_id') }}</div>
        </template>
      </el-table-column>
      <el-table-column label="MODELO" width="90">
        <template #default="{ row }">{{ dato(row.equipo_dato_id)?.modelo }}</template>
      </el-table-column>
      <el-table-column label="CONDICIÓN" width="100">
        <template #default="{ row }">{{ condicion(row.equipo_dato_id)?.texto }}</template>
      </el-table-column>
      <el-table-column label="CÓDIGO" :width="editando ? 140 : 115">
        <template #default="{ row, $index }">
          <el-input v-if="editando" v-model="row.codigo" maxlength="40" placeholder="Ej.: EX-E1020" data-campo="codigo" />
          <b v-else>{{ row.codigo }}</b>
          <div v-if="error($index, 'codigo')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'codigo') }}</div>
        </template>
      </el-table-column>
      <el-table-column v-for="t in TEXTOS" :key="t.campo" :label="t.titulo" :min-width="t.ancho">
        <template #default="{ row, $index }">
          <el-autocomplete v-if="editando && grupoDe(t.campo)" v-model="row[t.campo]" :fetch-suggestions="sugerir" :maxlength="t.max" :fit-input-width="false" :placeholder="t.campo.endsWith('_ruc') ? 'Escribe o elige' : ''" class="!w-full" :data-campo="t.campo" @update:model-value="alEscribir(row, t.campo)" @select="(p) => llenar(row, t.campo, p)">
            <template #default="{ item }"><span :data-proveedor="item.ruc"><b>{{ item.ruc }}</b> {{ item.razon_social }}</span></template>
          </el-autocomplete>
          <el-input v-else-if="editando" v-model="row[t.campo]" :maxlength="t.max" :data-campo="t.campo" />
          <span v-else class="break-words">{{ row[t.campo] }}</span>
          <div v-if="editando && sinRegistrar(row, t.campo)" class="text-xs text-gray-500 mt-1" data-sin-registrar>No está entre los proveedores aprobados: escribe sus datos.</div>
          <div v-if="error($index, t.campo)" class="text-xs text-red-500 mt-1" data-error>{{ error($index, t.campo) }}</div>
        </template>
      </el-table-column>
      <el-table-column label="FECHA DE LLEGADA" :width="editando ? 155 : 125">
        <template #default="{ row, $index }">
          <el-date-picker v-if="editando" v-model="row.fecha_llegada" type="date" format="DD/MM/YYYY" value-format="YYYY-MM-DD" placeholder="Fecha" class="!w-full" data-campo="fecha_llegada" />
          <span v-else>{{ fechaCorta(row.fecha_llegada) }}</span>
          <div v-if="error($index, 'fecha_llegada')" class="text-xs text-red-500 mt-1" data-error>{{ error($index, 'fecha_llegada') }}</div>
        </template>
      </el-table-column>
      <el-table-column v-if="!editando" label="ACCESORIOS" width="115" align="center" fixed="right">
        <template #default="{ row }">
          <el-button size="small" :icon="Suitcase" :data-accesorios="row.codigo" @click="conAccesorios = row.id">{{ row.accesorios.length }}</el-button>
        </template>
      </el-table-column>
      <el-table-column v-if="editando" label="ACTIVO" width="75" align="center">
        <template #default="{ row }"><el-switch v-model="row.activo" data-campo="activo" /></template>
      </el-table-column>
      <el-table-column v-if="editando" width="65" align="center">
        <template #default="{ row, $index }">
          <el-button size="small" type="danger" plain :icon="Delete" :disabled="row.en_uso" :title="row.en_uso ? 'Ya tuvo operadores: puedes desactivarlo' : 'Quitar'" data-boton="quitar" @click="sacar($index)" />
        </template>
      </el-table-column>
    </el-table>
    <p class="text-xs text-gray-400 mt-1">Equipo pesado: su parte diario pide horómetro. Equipo liviano: pide kilometraje. Si un equipo sale de la obra, desactívalo.<template v-if="editando"> Al escribir o elegir el RUC de un proveedor aprobado por Logística, sus datos se llenan solos.</template></p>
    <BotonesLista v-if="puedeEditar" :editando="editando" :guardando="guardando" :hay-filas="filas.length > 0" :sin-insertar="!datos.some((d) => d.activo)" @insertar="insertar" @modificar="editando = true" @guardar="guardar" @cancelar="restaurar" />

    <AccesoriosEquipo :proyecto-id="proyectoId" :equipo="equipoAbierto" :puede-editar="puedeEditar" @cerrar="conAccesorios = null" @guardado="(r) => $emit('guardado', r)" />
  </div>
</template>

<style scoped>
:deep(.cab-verde.el-table__cell) { background: #00b050 !important; color: #fff; }
</style>
