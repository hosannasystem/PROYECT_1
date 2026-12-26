<script setup>
import { computed } from 'vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import FormParada from '@/components/equipos/FormParada.vue'
import HojaParada from '@/components/equipos/HojaParada.vue'
import CabeceraParada from '@/components/equipos/CabeceraParada.vue'
import CabeceraParte from '@/components/equipos/CabeceraParte.vue'
import DecidirHoja from '@/components/equipos/DecidirHoja.vue'
import SolucionesParada from '@/components/equipos/SolucionesParada.vue'
import { verParadaObra, guardarParadaObra, borrarParadaObra, decidirParadaObra, guardarSoluciones } from '@/api/paradasEquipos'
import { useParteDiario } from '@/composables/useParteDiario'
import { COLOR_SITUACION } from '@/utils/partesEquipos'
import { useAuthStore } from '@/stores/AuthStore'

/** Una hoja de parada vista por la obra: llenarla por el operador, aprobarla o devolverla, y anotar las soluciones. */
const authStore = useAuthStore()
const logo = computed(() => authStore.empleado?.empresa?.logo_url || null)
const { parte: parada, cargando, guardando, editando, cambios, errores, preguntar, enviar, guardar, borrar, cancelar } = useParteDiario({
  api: { ver: verParadaObra, guardar: guardarParadaObra, borrar: borrarParadaObra },
  lista: 'empleado-paradas-equipos',
  hoja: { llave: 'parada', titulo: 'Hoja de parada', nombre: 'la hoja de parada' },
  // La que abrió el operador se mira primero; la que abrió el controlador se abre para llenar.
  alAbrir: (p) => p.puede.llenar && p.situacion === 'sin_terminar' && !!p.digitado,
})
const decidir = (accion, datos = {}) => enviar(() => decidirParadaObra(parada.value.id, accion, { version: parada.value.version, ...datos }))
const solucionar = (filas) => enviar(() => guardarSoluciones(parada.value.id, filas))
</script>

<template>
  <EmpleadoLayout>
    <div v-loading="cargando" class="max-w-4xl mx-auto space-y-4 min-h-40" data-parada-obra>
      <template v-if="parada">
        <div class="flex items-center justify-between gap-3">
          <router-link :to="{ name: 'empleado-paradas-equipos' }" class="text-sm text-brand-primary dark:text-sky-400" data-boton="volver">← Paradas de equipos</router-link>
          <el-tag :type="COLOR_SITUACION[parada.situacion]" data-situacion>{{ parada.situacion_texto }}{{ parada.espera_a ? `: ${parada.espera_a}` : '' }}</el-tag>
        </div>
        <CabeceraParte :parte="parada" solo-motivo />
        <template v-if="editando">
          <CabeceraParada :parada="parada" />
          <FormParada :parada="parada" :errores="errores" :guardando="guardando" texto-terminar="Terminar y enviar al operador" @guardar="guardar" @cambio="(v) => (cambios = v)">
            <template #botones>
              <el-button size="large" :disabled="guardando" data-boton="cancelar" @click="cancelar">Cancelar</el-button>
            </template>
          </FormParada>
        </template>
        <template v-else>
          <el-alert v-if="parada.situacion === 'por_aceptar'" type="warning" show-icon :closable="false" data-espera-operador>Falta que {{ parada.operador }} la acepte desde su celular.</el-alert>
          <el-alert v-if="parada.situacion === 'por_aprobar' && !parada.espera_a" type="warning" show-icon :closable="false" data-sin-opcion>El gerente todavía no eligió quién aprueba las paradas de este proyecto («Aprobación de equipos»).</el-alert>
          <HojaParada :parada="parada" :logo="logo" />
          <DecidirHoja :hoja="parada" nombre="la parada" :errores="errores" :guardando="guardando" :preguntar="preguntar" :decidir="decidir" @llenar="editando = true" @borrar="borrar" @limpiar="errores = {}" />
          <SolucionesParada v-if="parada.puede.solucionar" :parada="parada" :errores="errores" :guardando="guardando" @guardar="solucionar" @cambio="(v) => (cambios = v)" />
        </template>
      </template>
    </div>
  </EmpleadoLayout>
</template>
