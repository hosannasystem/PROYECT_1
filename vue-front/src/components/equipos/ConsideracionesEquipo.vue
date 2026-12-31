<script setup>
/** Otras consideraciones de un equipo valorizado: horas o montos que se descuentan o se agregan, con su motivo. */
const lista = defineModel({ type: Array, required: true })
defineProps({
  editar: { type: Boolean, default: false },
  simbolo: { type: String, required: true },
  campo: { type: String, required: true }, // 'items.0.consideraciones', para sus errores
  errores: { type: Object, default: () => ({}) },
})
const TIPOS = { menos_horas: 'Descontar horas', mas_horas: 'Agregar horas', menos_monto: 'Descontar monto', mas_monto: 'Agregar monto' }
const MAXIMO = 10
const enMonto = (t) => t.endsWith('monto')
const num = (v) => Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
</script>

<template>
  <div class="space-y-2" data-consideraciones>
    <template v-if="editar">
      <div v-for="(c, n) in lista" :key="n" class="rounded-lg bg-gray-50 dark:bg-gray-800 p-2" :data-consideracion="n + 1">
        <div class="flex flex-wrap items-center gap-2">
          <el-select v-model="c.tipo" class="!w-40" data-consideracion-tipo><el-option v-for="(t, k) in TIPOS" :key="k" :value="k" :label="t" /></el-select>
          <el-input v-model="c.descripcion" maxlength="150" placeholder="Motivo" class="!w-auto flex-1 min-w-32" data-consideracion-descripcion />
          <el-input v-model="c.cantidad" inputmode="decimal" placeholder="0.00" class="cantidad !w-28" data-consideracion-cantidad><template #suffix><span class="ml-1">{{ enMonto(c.tipo) ? simbolo : 'h' }}</span></template></el-input>
          <el-button text type="danger" title="Quitar" aria-label="Quitar consideración" class="!px-2 !ml-0" data-boton="quitar-consideracion" @click="lista.splice(n, 1)">✕</el-button>
        </div>
        <p v-for="k in ['tipo', 'descripcion', 'cantidad'].filter((x) => errores[`${campo}.${n}.${x}`])" :key="k" class="text-xs text-red-600" data-error>{{ errores[`${campo}.${n}.${k}`] }}</p>
      </div>
      <el-button v-if="lista.length < MAXIMO" size="small" data-boton="agregar-consideracion" @click="lista.push({ tipo: 'menos_horas', descripcion: '', cantidad: '' })">+ Agregar consideración</el-button>
    </template>
    <div v-for="(c, n) in editar ? [] : lista" :key="n" class="flex items-center justify-between gap-3" :data-consideracion="n + 1">
      <span>{{ TIPOS[c.tipo] }}: {{ c.descripcion }}</span>
      <b class="font-medium whitespace-nowrap">{{ c.tipo.startsWith('menos') ? '-' : '+' }}{{ enMonto(c.tipo) ? `${simbolo} ${num(c.cantidad)}` : `${num(c.cantidad)} h` }}</b>
    </div>
    <p v-if="errores[campo]" class="text-xs text-red-600" data-error>{{ errores[campo] }}</p>
  </div>
</template>

<style scoped>
.cantidad {
  --el-input-text-color: #1d4ed8;
}
.cantidad :deep(input) {
  text-align: right;
}
:global(.dark) .cantidad {
  --el-input-text-color: #93c5fd;
}
</style>
