<script setup>
import { Delete } from '@element-plus/icons-vue'

/**
 * Tabla «Datos bancarios» del proveedor: Ítem, Banco, Nomenclatura, Número
 * de cuenta, CCI y Moneda. Lo usan el registro con el link y la pantalla
 * del proveedor. `cuentas` se cambia directamente (arreglo del padre).
 * Con `disabled` solo muestra. Al quitar una fila avisa con `quitada`.
 */
const props = defineProps({
  cuentas: { type: Array, required: true },
  listas: { type: Object, required: true }, // { monedas, nomenclaturas, bancos, largo_cci }
  errores: { type: Object, default: () => ({}) },
  disabled: { type: Boolean, default: false },
})
const emit = defineEmits(['quitada'])

const err = (k) => props.errores[k]?.[0] || ''
const moneda = (id) => props.listas.monedas?.find((m) => m.id === id)

function quitar(i) {
  props.cuentas.splice(i, 1)
  emit('quitada')
}
function sugerirBancos(texto, responder) {
  const t = (texto || '').toUpperCase()
  responder((props.listas.bancos || []).filter((b) => b.includes(t)).map((value) => ({ value })))
}
</script>

<template>
  <div class="overflow-x-auto">
    <table class="bancos">
      <thead>
        <tr>
          <th class="w-12 centro">Ítem</th>
          <th>Banco</th>
          <th class="w-40">Nomenclatura</th>
          <th>Número de cuenta</th>
          <th>CCI ({{ listas.largo_cci || 20 }} números)</th>
          <th class="w-28 centro">Moneda</th>
          <th v-if="!disabled" class="w-12"></th>
        </tr>
      </thead>
      <tbody>
        <tr v-if="!cuentas.length">
          <td :colspan="disabled ? 6 : 7" class="text-center text-gray-500 py-4">
            {{ disabled ? 'Todavía no hay cuentas bancarias.' : 'Agrega al menos una cuenta con «Agregar ítem».' }}
          </td>
        </tr>
        <tr v-for="(c, i) in cuentas" :key="c._k">
          <td class="centro">{{ i + 1 }}</td>
          <template v-if="disabled">
            <td>{{ c.banco }}</td>
            <td>{{ c.nomenclatura }}</td>
            <td>{{ c.numero_cuenta }}</td>
            <td>{{ c.cci || '—' }}</td>
            <td class="centro">{{ moneda(c.moneda_id)?.codigo }}</td>
          </template>
          <template v-else>
            <td>
              <el-autocomplete
                :model-value="c.banco"
                :fetch-suggestions="sugerirBancos"
                maxlength="100"
                placeholder="Ej.: BCP"
                :class="{ 'con-error': err(`cuentas.${i}.banco`) }"
                class="w-full"
                @update:model-value="(v) => (c.banco = (v || '').toUpperCase())"
                @select="(s) => (c.banco = s.value)"
              />
              <div v-if="err(`cuentas.${i}.banco`)" class="msg-error">{{ err(`cuentas.${i}.banco`) }}</div>
              <div v-if="err(`cuentas.${i}`)" class="msg-error">{{ err(`cuentas.${i}`) }}</div>
            </td>
            <td>
              <el-select v-model="c.nomenclatura" placeholder="Elige" :class="{ 'con-error': err(`cuentas.${i}.nomenclatura`) }">
                <el-option v-for="n in listas.nomenclaturas || []" :key="n" :label="n" :value="n" />
              </el-select>
              <div v-if="err(`cuentas.${i}.nomenclatura`)" class="msg-error">{{ err(`cuentas.${i}.nomenclatura`) }}</div>
            </td>
            <td>
              <el-input
                :model-value="c.numero_cuenta"
                maxlength="30"
                inputmode="numeric"
                placeholder="Ej.: 191-2345678-0-12"
                :class="{ 'con-error': err(`cuentas.${i}.numero_cuenta`) }"
                @update:model-value="(v) => (c.numero_cuenta = (v || '').replace(/[^\d-]/g, ''))"
              />
              <div v-if="err(`cuentas.${i}.numero_cuenta`)" class="msg-error">{{ err(`cuentas.${i}.numero_cuenta`) }}</div>
            </td>
            <td>
              <el-input
                :model-value="c.cci"
                :maxlength="listas.largo_cci || 20"
                inputmode="numeric"
                placeholder="Opcional"
                :class="{ 'con-error': err(`cuentas.${i}.cci`) }"
                @update:model-value="(v) => (c.cci = (v || '').replace(/\D/g, ''))"
              />
              <div v-if="err(`cuentas.${i}.cci`)" class="msg-error">{{ err(`cuentas.${i}.cci`) }}</div>
            </td>
            <td>
              <el-select v-model="c.moneda_id" placeholder="Elige" :class="{ 'con-error': err(`cuentas.${i}.moneda_id`) }">
                <el-option
                  v-for="m in listas.monedas || []"
                  :key="m.id"
                  :label="m.codigo"
                  :value="m.id"
                  :disabled="m.activo === false && m.id !== c.moneda_id"
                >
                  <span>{{ m.codigo }}</span>
                  <span class="text-xs text-gray-500 ml-2">{{ m.nombre }}{{ m.activo === false ? ' — inactiva' : '' }}</span>
                </el-option>
              </el-select>
              <div v-if="err(`cuentas.${i}.moneda_id`)" class="msg-error">{{ err(`cuentas.${i}.moneda_id`) }}</div>
            </td>
            <td class="centro">
              <el-button link type="danger" :icon="Delete" title="Quitar esta cuenta" @click="quitar(i)" />
            </td>
          </template>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.bancos {
  width: 100%;
  min-width: 860px;
  border-collapse: collapse;
  font-size: 13px;
}
.bancos th {
  background: #00b0f0;
  color: #002060;
  font-weight: 600;
  padding: 6px 8px;
  text-align: left;
  border: 1px solid #002060;
}
.bancos td {
  border: 1px solid var(--el-border-color);
  padding: 6px 8px;
  vertical-align: top;
}
.bancos .centro {
  text-align: center;
}
.bancos :deep(.el-select),
.bancos :deep(.el-autocomplete) {
  width: 100%;
}
.con-error :deep(.el-input__wrapper),
.con-error :deep(.el-select__wrapper),
.con-error:deep(.el-select__wrapper) {
  box-shadow: 0 0 0 1px var(--el-color-danger) inset;
}
.msg-error {
  color: var(--el-color-danger);
  font-size: 12px;
  line-height: 1.3;
  margin-top: 2px;
}
</style>
