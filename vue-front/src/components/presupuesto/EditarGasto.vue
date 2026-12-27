<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { guardarGasto } from '@/api/presupuestos'
import { numeroS10, itemSugerido, errorPresupuesto, parcialDe, COLUMNAS_FACTOR } from '@/utils/presupuesto'
import MotivoCambio from '@/components/presupuesto/MotivoCambio.vue'

/** Modificar un gasto general, o agregar uno nuevo (gasto = null). Con los gastos fijados pide motivo. Emite `guardado` con los datos nuevos. */
const props = defineProps({
  proyecto: { type: Object, required: true },
  gasto: { type: Object, default: null },
  cerca: { type: Object, default: null }, // fila elegida: sugiere el ítem del nuevo
  gastos: { type: Array, default: () => [] },
  simbolo: { type: String, default: 'S/' },
  conMotivo: { type: Boolean, default: false },
  tym: { type: Boolean, default: false }, // con días y meses, que pueden ir vacíos, y centro de costo
})
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado'])

const form = ref({})
const motivo = ref('')
const documento = ref('')
const guardando = ref(false)
const error = ref('')
const NUMEROS = computed(() => COLUMNAS_FACTOR[props.tym ? 'dias' : 'gg'])
const parcial = computed(() => {
  const campos = NUMEROS.value.map(([c]) => c)
  return props.tym ? parcialDe(form.value, campos) : [...campos, 'precio'].reduce((t, c) => t * (Number(form.value[c]) || 0), 1)
})
const baseTexto = computed(() => NUMEROS.value.map(([c]) => numeroS10(props.gasto?.base?.[c], 4)).filter(Boolean).join(' × '))
const sinCeros = (v) => (v === null || v === undefined || v === '' ? '' : String(Number(v)))

watch(visible, (abierta) => {
  if (!abierta) return
  const g = props.gasto
  // Un grupo de primer nivel todavía vacío (G9) también recibe gastos debajo.
  const cerca = props.cerca && { ...props.cerca, es_titulo: props.cerca.es_titulo || (props.cerca.nivel === 1 && !props.cerca.precio) }
  form.value = {
    item: g?.item ?? itemSugerido(cerca, props.gastos.map((x) => x.item)),
    descripcion: g?.descripcion ?? '',
    unidad: g?.unidad ?? '',
    centro_costo: g?.centro_costo ?? '',
    incidencia: g ? sinCeros(g.incidencia) : props.tym ? '' : '1',
    cantidad: g ? sinCeros(g.cantidad) : '1',
    duracion: g ? sinCeros(g.duracion) : props.tym ? '' : '1',
    precio: sinCeros(g?.precio),
  }
  motivo.value = ''
  documento.value = ''
  error.value = ''
})

async function guardar() {
  error.value = ''
  if (props.conMotivo && !motivo.value.trim()) return (error.value = 'Escribe el motivo del cambio.')
  guardando.value = true
  try {
    const f = form.value
    // Sin precio puede ser un grupo: no se mandan los «1» que se proponen al agregar.
    const datos = !props.gasto && !String(f.precio).trim() ? { item: f.item, descripcion: f.descripcion } : f
    emit('guardado', await guardarGasto(props.proyecto.id, props.gasto?.id ?? null, { ...datos, ...(props.conMotivo ? { motivo: motivo.value, documento: documento.value } : {}) }))
    ElMessage.success(props.gasto ? 'Gasto modificado.' : 'Gasto agregado.')
    visible.value = false
  } catch (e) {
    error.value = errorPresupuesto(e, 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" :title="gasto ? `Modificar gasto ${gasto.item}` : 'Agregar gasto general'" width="min(720px, 96vw)" top="6vh" :close-on-click-modal="false">
    <div v-if="gasto?.base && !gasto.es_titulo" class="rounded bg-gray-100 dark:bg-gray-800 p-3 mb-4 text-sm" data-gasto-base>
      <div class="text-xs text-gray-500">Como quedó al fijarlo (no cambia)</div>
      <b>{{ gasto.base.descripcion }}</b>
      <div v-if="tym">{{ baseTexto }} {{ gasto.base.unidad }} × {{ simbolo }} {{ numeroS10(gasto.base.precio, 4) || 0 }} = <b>{{ simbolo }} {{ numeroS10(gasto.base.parcial) }}</b></div>
      <div v-else>
        {{ numeroS10(gasto.base.incidencia, 4) || 0 }} × {{ numeroS10(gasto.base.cantidad, 4) || 0 }} {{ gasto.base.unidad }} × {{ numeroS10(gasto.base.duracion, 4) || 0 }} × {{ simbolo }} {{ numeroS10(gasto.base.precio, 4) || 0 }} =
        <b>{{ simbolo }} {{ numeroS10(gasto.base.parcial) }}</b>
      </div>
    </div>
    <el-form label-position="top" @submit.prevent>
      <div class="grid grid-cols-2 gap-x-4">
        <el-form-item label="Item"><el-input v-model="form.item" :disabled="!!gasto" maxlength="40" data-gasto-campo="item" @input="form.item = form.item.toUpperCase()" /></el-form-item>
        <el-form-item v-if="!gasto?.es_titulo" label="Unidad"><el-input v-model="form.unidad" maxlength="20" placeholder="Mes, Día, Und…" data-gasto-campo="unidad" /></el-form-item>
      </div>
      <el-form-item v-if="tym && !gasto?.es_titulo" label="Centro de costo"><el-input v-model="form.centro_costo" maxlength="20" data-gasto-campo="centro_costo" @input="form.centro_costo = form.centro_costo.toUpperCase()" /></el-form-item>
      <el-form-item label="Descripción"><el-input v-model="form.descripcion" type="textarea" :rows="2" maxlength="500" data-gasto-campo="descripcion" /></el-form-item>
      <el-alert v-if="gasto?.es_titulo" type="info" :closable="false" class="mb-3" title="Este gasto es un grupo: solo se cambia su descripción; su monto es la suma de los de abajo." />
      <div v-else class="grid grid-cols-2 sm:grid-cols-5 gap-x-4">
        <el-form-item v-for="[campo, texto] in NUMEROS" :key="campo" :label="texto"><el-input v-model="form[campo]" inputmode="decimal" :data-gasto-campo="campo" /></el-form-item>
        <el-form-item :label="`Precio ${simbolo}`"><el-input v-model="form.precio" inputmode="decimal" data-gasto-campo="precio" /></el-form-item>
        <el-form-item :label="`Parcial ${simbolo}`"><b data-gasto-parcial>{{ numeroS10(parcial) }}</b></el-form-item>
      </div>
      <p v-if="tym && !gasto?.es_titulo" class="text-xs text-gray-500 mb-2">Parcial = cantidad × días × meses × precio. Si los días o los meses no se usan, déjalos vacíos.</p>
      <p v-if="!gasto" class="text-xs text-gray-500 mb-3">Para agregar un <b>grupo</b>, deja el precio vacío y luego agrega sus gastos debajo.</p>
    </el-form>
    <MotivoCambio v-if="conMotivo" v-model:motivo="motivo" v-model:documento="documento" />
    <el-alert v-if="error" :title="error" type="error" show-icon :closable="false" class="mt-3" data-error-gasto />
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" data-boton="guardar-gasto" @click="guardar">Guardar</el-button>
    </template>
  </el-dialog>
</template>
