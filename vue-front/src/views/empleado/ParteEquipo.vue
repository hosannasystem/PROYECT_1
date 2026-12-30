<script setup>
import { computed } from 'vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import FormParte from '@/components/equipos/FormParte.vue'
import HojaParte from '@/components/equipos/HojaParte.vue'
import CabeceraParte from '@/components/equipos/CabeceraParte.vue'
import BotonPartePdf from '@/components/equipos/BotonPartePdf.vue'
import DecidirHoja from '@/components/equipos/DecidirHoja.vue'
import { verParteObra, guardarParteObra, borrarParteObra, decidirParteObra } from '@/api/partesEquipos'
import { useParteDiario } from '@/composables/useParteDiario'
import { COLOR_SITUACION } from '@/utils/partesEquipos'
import { useAuthStore } from '@/stores/AuthStore'

/** Un parte visto por la obra: el controlador lo llena por el operador; quien le toca, lo aprueba o lo devuelve. */
const authStore = useAuthStore()
const logo = computed(() => authStore.empleado?.empresa?.logo_url || null)
const { parte, cargando, guardando, editando, cambios, errores, preguntar, enviar, guardar, borrar, cancelar } = useParteDiario({
  api: { ver: verParteObra, guardar: guardarParteObra, borrar: borrarParteObra },
  lista: 'empleado-partes-equipos',
  // El que empezó el operador se mira primero; el que empezó el controlador se abre para llenar.
  alAbrir: (p) => p.puede.llenar && p.situacion === 'sin_terminar' && !!p.digitado,
})
const decidir = (accion, datos = {}) => enviar(() => decidirParteObra(parte.value.id, accion, { version: parte.value.version, ...datos }))
</script>

<template>
  <EmpleadoLayout>
    <div v-loading="cargando" class="max-w-4xl mx-auto space-y-4 min-h-40" data-parte-obra>
      <template v-if="parte">
        <div class="flex items-center justify-between gap-3">
          <router-link :to="{ name: 'empleado-partes-equipos' }" class="text-sm text-brand-primary dark:text-sky-400" data-boton="volver">← Partes de equipos</router-link>
          <el-tag :type="COLOR_SITUACION[parte.situacion]" data-situacion>{{ parte.situacion_texto }}{{ parte.espera_a ? `: ${parte.espera_a}` : '' }}</el-tag>
        </div>
        <template v-if="editando">
          <CabeceraParte :parte="parte" />
          <FormParte :parte="parte" :errores="errores" :guardando="guardando" texto-terminar="Terminar y enviar al operador" @guardar="guardar" @cambio="(v) => (cambios = v)">
            <template #botones>
              <el-button size="large" :disabled="guardando" data-boton="cancelar" @click="cancelar">Cancelar</el-button>
            </template>
          </FormParte>
        </template>
        <template v-else>
          <CabeceraParte :parte="parte" solo-motivo />
          <el-alert v-if="parte.situacion === 'por_aceptar'" type="warning" show-icon :closable="false" data-espera-operador>Falta que {{ parte.operador }} lo acepte desde su celular.</el-alert>
          <el-alert v-if="parte.situacion === 'por_aprobar' && !parte.espera_a" type="warning" show-icon :closable="false" data-sin-opcion>El gerente todavía no eligió quién aprueba los partes de este proyecto («Aprobación de equipos»).</el-alert>
          <div class="flex justify-end"><BotonPartePdf :parte="parte" quien="empleado" /></div>
          <HojaParte :parte="parte" :logo="logo" />
          <DecidirHoja :hoja="parte" nombre="el parte" :errores="errores" :guardando="guardando" :preguntar="preguntar" :decidir="decidir" @llenar="editando = true" @borrar="borrar" @limpiar="errores = {}" />
        </template>
      </template>
    </div>
  </EmpleadoLayout>
</template>
