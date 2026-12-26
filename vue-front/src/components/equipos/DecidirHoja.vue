<script setup>
import { ref } from 'vue'

/**
 * Lo que la obra puede hacer con un parte diario o una hoja de parada:
 * aprobar, devolver con un motivo, aceptar por el operador, llenar o borrar.
 * nombre: «el parte» o «la parada». decidir(accion, datos) devuelve true si salió bien.
 */
const props = defineProps({
  hoja: { type: Object, required: true },
  nombre: { type: String, required: true },
  errores: { type: Object, default: () => ({}) },
  guardando: { type: Boolean, default: false },
  preguntar: { type: Function, required: true },
  decidir: { type: Function, required: true },
})
const emit = defineEmits(['llenar', 'borrar', 'limpiar'])
const cual = () => `${props.nombre} n.º ${props.hoja.numero}`
const aprobar = async () => (await props.preguntar(`¿Aprobar ${cual()}? El operador ya no podrá corregir.`, 'Aprobar')) && props.decidir('aprobar')
const aceptarPor = async () => (await props.preguntar(`¿Aceptar ${cual()} por ${props.hoja.operador}? Quedará tu nombre.`, 'Aceptar')) && props.decidir('aceptar')

const devolviendo = ref(false)
const motivo = ref('')
function abrirDevolver() {
  motivo.value = ''
  emit('limpiar')
  devolviendo.value = true
}
const devolver = async () => (await props.decidir('devolver', { motivo: motivo.value })) && (devolviendo.value = false)
</script>

<template>
  <div class="flex flex-wrap gap-2 [&_.el-button]:!ml-0">
    <template v-if="hoja.puede.aprobar">
      <el-button type="success" size="large" :loading="guardando" data-boton="aprobar" @click="aprobar">Aprobar</el-button>
      <el-button type="danger" plain size="large" :disabled="guardando" data-boton="devolver" @click="abrirDevolver">Devolver al operador</el-button>
    </template>
    <el-button v-if="hoja.puede.aceptar_por" type="success" size="large" :loading="guardando" data-boton="aceptar-por" @click="aceptarPor">Aceptar por el operador</el-button>
    <el-button v-if="hoja.puede.llenar" type="warning" size="large" :disabled="guardando" data-boton="llenar" @click="emit('llenar')">{{ hoja.situacion === 'por_aceptar' ? 'Corregir' : 'Llenar por el operador' }}</el-button>
    <el-button v-if="hoja.puede.borrar" type="danger" plain size="large" :disabled="guardando" data-boton="borrar" @click="emit('borrar')">Borrar</el-button>

    <el-dialog v-model="devolviendo" title="Devolver al operador" width="min(480px, 94vw)" append-to-body>
      <p class="text-sm mb-2">{{ hoja.operador }} verá lo que escribas y podrá corregir. Después se aprueba de nuevo desde el principio.</p>
      <el-input v-model="motivo" type="textarea" :rows="3" maxlength="500" show-word-limit placeholder="¿Qué debe corregir?" data-campo="motivo" />
      <div v-if="errores.motivo" class="text-xs text-red-500 mt-1" data-error>{{ errores.motivo[0] }}</div>
      <template #footer>
        <el-button :disabled="guardando" @click="devolviendo = false">Cancelar</el-button>
        <el-button type="danger" :loading="guardando" data-boton="guardar-devolver" @click="devolver">Devolver</el-button>
      </template>
    </el-dialog>
  </div>
</template>
