<script setup>
/**
 * Formulario «Datos generales» del proveedor (como su hoja): RUC, razón
 * social, dirección, distrito, provincia, departamento, celular, correo,
 * fecha de inicio de actividad, 3 actividades SUNAT con su CIIU y
 * comentario. Lo usan el registro con el link y la pantalla del proveedor.
 * `datos` se cambia directamente (objeto reactivo del padre).
 */
const props = defineProps({
  datos: { type: Object, required: true },
  errores: { type: Object, default: () => ({}) },
  disabled: { type: Boolean, default: false },
  // El RUC solo se escribe al registrarse; después es con lo que entra.
  rucEditable: { type: Boolean, default: true },
})

const err = (k) => props.errores[k]?.[0] || ''
const hoy = new Date()
const fechaFutura = (d) => d > hoy

/** Al escribir: textos en mayúsculas; números sin letras. */
const mayus = (campo) => (v) => (props.datos[campo] = (v || '').toUpperCase())
const soloNumeros = (campo, largo) => (v) => (props.datos[campo] = (v || '').replace(/\D/g, '').slice(0, largo))
</script>

<template>
  <div>
    <el-form label-position="top" :disabled="disabled" class="grid grid-cols-1 md:grid-cols-6 gap-x-4" @submit.prevent>
      <el-form-item label="RUC" :required="rucEditable" :error="err('ruc')" class="md:col-span-2">
        <el-input
          :model-value="datos.ruc"
          :disabled="!rucEditable"
          inputmode="numeric"
          maxlength="11"
          placeholder="11 números"
          @update:model-value="soloNumeros('ruc', 11)($event)"
        />
      </el-form-item>
      <el-form-item label="Nombre o razón social" required :error="err('razon_social')" class="md:col-span-4">
        <el-input :model-value="datos.razon_social" maxlength="200" placeholder="Ej.: PEPITO SAC" @update:model-value="mayus('razon_social')($event)" />
      </el-form-item>
      <el-form-item label="Dirección" required :error="err('direccion')" class="md:col-span-6">
        <el-input :model-value="datos.direccion" maxlength="200" placeholder="Ej.: JR LOS LAURELES S/N" @update:model-value="mayus('direccion')($event)" />
      </el-form-item>
      <el-form-item label="Distrito" required :error="err('distrito')" class="md:col-span-2">
        <el-input :model-value="datos.distrito" maxlength="100" @update:model-value="mayus('distrito')($event)" />
      </el-form-item>
      <el-form-item label="Provincia" required :error="err('provincia')" class="md:col-span-2">
        <el-input :model-value="datos.provincia" maxlength="100" @update:model-value="mayus('provincia')($event)" />
      </el-form-item>
      <el-form-item label="Departamento" required :error="err('departamento')" class="md:col-span-2">
        <el-input :model-value="datos.departamento" maxlength="100" @update:model-value="mayus('departamento')($event)" />
      </el-form-item>
      <el-form-item label="Celular" required :error="err('celular')" class="md:col-span-2">
        <el-input :model-value="datos.celular" inputmode="tel" maxlength="15" placeholder="Ej.: 976286123" @update:model-value="soloNumeros('celular', 15)($event)" />
      </el-form-item>
      <el-form-item label="Correo" required :error="err('correo')" class="md:col-span-2">
        <el-input v-model.trim="datos.correo" type="email" maxlength="150" placeholder="Ej.: ventas@empresa.com" />
      </el-form-item>
      <el-form-item label="Fecha de inicio de actividad" :error="err('fecha_inicio_actividad')" class="md:col-span-2">
        <el-date-picker
          v-model="datos.fecha_inicio_actividad"
          type="date"
          format="DD/MM/YYYY"
          value-format="YYYY-MM-DD"
          placeholder="dd/mm/aaaa"
          :disabled-date="fechaFutura"
          class="!w-full"
        />
      </el-form-item>
    </el-form>

    <div class="subtitulo">Actividad económica según SUNAT</div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div v-for="n in 3" :key="n" class="actividad">
        <el-form label-position="top" :disabled="disabled" @submit.prevent>
          <el-form-item :label="`Actividad ${n}`" :required="n === 1" :error="err(`actividad_${n}`)">
            <el-input
              :model-value="datos[`actividad_${n}`]"
              maxlength="150"
              :placeholder="disabled ? '' : n === 1 ? 'Ej.: FERRETERÍA' : 'Opcional'"
              @update:model-value="mayus(`actividad_${n}`)($event)"
            />
          </el-form-item>
          <el-form-item label="CIIU" :error="err(`ciiu_${n}`)" class="!mb-0">
            <el-input
              :model-value="datos[`ciiu_${n}`]"
              inputmode="numeric"
              maxlength="10"
              :placeholder="disabled ? '' : 'Ej.: 4752'"
              @update:model-value="soloNumeros(`ciiu_${n}`, 10)($event)"
            />
          </el-form-item>
        </el-form>
      </div>
    </div>

    <el-form label-position="top" :disabled="disabled" class="mt-4" @submit.prevent>
      <el-form-item label="Comentario" :error="err('comentario')" class="!mb-0">
        <el-input
          :model-value="datos.comentario"
          type="textarea"
          :rows="2"
          maxlength="500"
          :show-word-limit="!disabled"
          :placeholder="disabled ? '' : 'Opcional. Ej.: POR CONTACTO DE GERENTE'"
          @update:model-value="mayus('comentario')($event)"
        />
      </el-form-item>
    </el-form>
  </div>
</template>

<style scoped>
/* Mensajes de error debajo del campo, sin encimarse con el siguiente. */
:deep(.el-form-item__error) {
  position: static;
  padding-top: 2px;
}
/* Al solo ver, el texto se lee bien (no gris claro). */
:deep(.is-disabled .el-input__inner),
:deep(.is-disabled .el-textarea__inner) {
  color: var(--el-text-color-primary);
  -webkit-text-fill-color: var(--el-text-color-primary);
}
.subtitulo {
  font-weight: 600;
  color: #0f6b94;
  margin: 4px 0 8px;
}
.actividad {
  border: 1px solid var(--el-border-color-lighter);
  border-radius: 10px;
  padding: 10px 12px;
}
</style>
