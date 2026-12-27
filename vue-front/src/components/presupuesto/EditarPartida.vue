<script setup>
import { ref, computed, watch } from 'vue'
import { ElMessage } from 'element-plus'
import { guardarPartida } from '@/api/presupuestos'
import { numeroS10, itemSugerido, errorPresupuesto, parcialDe, COLUMNAS_FACTOR } from '@/utils/presupuesto'
import MotivoCambio from '@/components/presupuesto/MotivoCambio.vue'

/**
 * Con la base fijada: modificar una partida, o agregar una nueva (partida =
 * null). A la vista queda cómo estaba en el presupuesto base. Pide motivo.
 * Emite `guardado` con los datos nuevos y `apu` para ir a cambiar el precio.
 */
const props = defineProps({
  proyecto: { type: Object, default: null },
  partida: { type: Object, default: null },
  cerca: { type: Object, default: null }, // fila elegida: sugiere el ítem de la nueva
  partidas: { type: Array, default: () => [] },
  simbolo: { type: String, default: 'S/' },
  tym: { type: Boolean, default: false }, // con cantidad, horas y meses en vez de metrado
})
const factores = computed(() => (props.tym ? COLUMNAS_FACTOR.horas : [['metrado', 'Metrado']]))
const baseTexto = computed(() => factores.value.map(([c]) => numeroS10(props.partida?.base?.[c], 4)).filter(Boolean).join(' × '))
const visible = defineModel({ type: Boolean, default: false })
const emit = defineEmits(['guardado', 'apu'])

const form = ref({})
const motivo = ref('')
const documento = ref('')
const guardando = ref(false)
const error = ref('')
const parcial = computed(() => (props.tym ? parcialDe(form.value, factores.value.map(([c]) => c)) : (Number(form.value.metrado) || 0) * (Number(form.value.precio) || 0)))

watch(visible, (abierta) => {
  if (!abierta) return
  const p = props.partida
  form.value = {
    item: p?.item ?? itemSugerido(props.cerca, props.partidas.map((x) => x.item)),
    descripcion: p?.descripcion ?? '',
    centro_costo: p?.centro_costo ?? '',
    unidad: p?.unidad ?? '',
    ...Object.fromEntries(factores.value.map(([c]) => [c, p?.[c] ? String(Number(p[c])) : ''])),
    precio: p?.precio ? String(Number(p.precio)) : '',
    valoriza: p?.valoriza ?? true,
  }
  motivo.value = ''
  documento.value = ''
  error.value = ''
})

async function guardar() {
  error.value = ''
  if (!motivo.value.trim()) return (error.value = 'Escribe el motivo del cambio.')
  guardando.value = true
  try {
    emit('guardado', await guardarPartida(props.proyecto.id, props.partida?.id ?? null, { ...form.value, motivo: motivo.value, documento: documento.value }))
    ElMessage.success(props.partida ? 'Partida modificada.' : 'Partida agregada.')
    visible.value = false
  } catch (e) {
    error.value = errorPresupuesto(e, 'No se pudo guardar.')
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <el-dialog v-model="visible" :title="partida ? `Modificar partida ${partida.item}` : 'Agregar partida nueva'" width="min(760px, 96vw)" top="6vh" :close-on-click-modal="false">
    <div v-if="partida?.base" class="rounded bg-gray-100 dark:bg-gray-800 p-3 mb-4 text-sm" data-asi-estaba>
      <div class="text-xs text-gray-500">En el presupuesto base (no cambia)</div>
      <b>{{ partida.base.descripcion }}</b>
      <div v-if="!partida.es_titulo">{{ baseTexto }} {{ partida.base.unidad }} × {{ simbolo }} {{ numeroS10(partida.base.precio, 4) }} = <b>{{ simbolo }} {{ numeroS10(partida.base.parcial) }}</b></div>
    </div>
    <el-form label-position="top" @submit.prevent>
      <div class="grid grid-cols-2 gap-x-4">
        <el-form-item label="Item"><el-input v-model="form.item" :disabled="!!partida" maxlength="40" data-campo="item" /></el-form-item>
        <el-form-item label="Centro de costo"><el-input v-model="form.centro_costo" maxlength="20" data-campo="centro_costo" @input="form.centro_costo = form.centro_costo.toUpperCase()" /></el-form-item>
      </div>
      <el-form-item label="Descripción"><el-input v-model="form.descripcion" type="textarea" :rows="2" maxlength="500" data-campo="descripcion" /></el-form-item>
      <template v-if="!partida?.es_titulo">
        <div class="grid grid-cols-2 gap-x-4" :class="tym ? 'sm:grid-cols-3' : 'sm:grid-cols-4'">
          <el-form-item label="Unidad"><el-input v-model="form.unidad" maxlength="20" data-campo="unidad" /></el-form-item>
          <el-form-item v-for="[campo, texto] in factores" :key="campo" :label="texto"><el-input v-model="form[campo]" inputmode="decimal" :data-campo="campo" /></el-form-item>
          <el-form-item :label="`Precio ${simbolo}`">
            <el-input v-model="form.precio" inputmode="decimal" :disabled="!!partida?.tiene_apu" data-campo="precio" />
            <el-button v-if="partida?.tiene_apu" link type="primary" size="small" @click="((visible = false), emit('apu', partida))">Cambiarlo en su APU</el-button>
          </el-form-item>
          <el-form-item :label="`Parcial ${simbolo}`"><b data-parcial-nuevo>{{ numeroS10(parcial) }}</b></el-form-item>
        </div>
        <p v-if="tym" class="text-xs text-gray-500 mb-2">Parcial = cantidad × horas × meses × precio. Si las horas o los meses no se usan, déjalos vacíos.</p>
        <el-form-item label="¿Se valoriza?">
          <el-radio-group v-model="form.valoriza" data-campo="valoriza">
            <el-radio :value="true">Sí</el-radio>
            <el-radio :value="false">No (no suma en el presupuesto)</el-radio>
          </el-radio-group>
        </el-form-item>
      </template>
    </el-form>
    <MotivoCambio v-model:motivo="motivo" v-model:documento="documento" />
    <el-alert v-if="error" :title="error" type="error" show-icon :closable="false" class="mt-3" data-error-partida />
    <template #footer>
      <el-button @click="visible = false">Cancelar</el-button>
      <el-button type="primary" :loading="guardando" data-boton="guardar-partida" @click="guardar">Guardar cambio</el-button>
    </template>
  </el-dialog>
</template>
