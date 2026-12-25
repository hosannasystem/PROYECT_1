<script setup>
import { computed } from 'vue'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import FormParada from '@/components/equipos/FormParada.vue'
import HojaParada from '@/components/equipos/HojaParada.vue'
import CabeceraParada from '@/components/equipos/CabeceraParada.vue'
import CabeceraParte from '@/components/equipos/CabeceraParte.vue'
import { verParada, guardarParada, borrarParada, aceptarParada } from '@/api/paradasEquipos'
import { useParteDiario } from '@/composables/useParteDiario'
import { COLOR_SITUACION } from '@/utils/partesEquipos'
import { useAuthStore } from '@/stores/AuthStore'

/** Una hoja de parada del operador: la llena, la realiza cuando el equipo vuelve y la corrige mientras nadie la apruebe. */
const authStore = useAuthStore()
const logo = computed(() => authStore.trabajador?.empresa?.logo_url || null)
const abierta = (p) => ['sin_terminar', 'observado'].includes(p?.situacion)
const { parte: parada, cargando, guardando, editando, cambios, errores, enviar, guardar, borrar, cancelar } = useParteDiario({
  api: { ver: verParada, guardar: guardarParada, borrar: borrarParada },
  lista: 'trabajador-paradas',
  hoja: { llave: 'parada', titulo: 'Hoja de parada', nombre: 'la hoja de parada' },
  alAbrir: abierta,
})
const aceptar = () => enviar(() => aceptarParada(parada.value.id, parada.value.version))
</script>

<template>
  <TrabajadorLayout>
    <div v-loading="cargando" class="space-y-4 min-h-40" data-parada-equipo>
      <template v-if="parada">
        <div class="flex items-center justify-between gap-3">
          <router-link :to="{ name: 'trabajador-paradas' }" class="text-sm text-brand-primary dark:text-sky-400" data-boton="volver">← Paradas de equipo</router-link>
          <el-tag :type="COLOR_SITUACION[parada.situacion]" data-situacion>{{ parada.situacion_texto }}</el-tag>
        </div>
        <template v-if="editando">
          <CabeceraParte :parte="parada" solo-motivo />
          <CabeceraParada :parada="parada" />
          <FormParada :parada="parada" :errores="errores" :guardando="guardando" @guardar="guardar" @cambio="(v) => (cambios = v)">
            <template #botones>
              <el-button v-if="!abierta(parada)" size="large" :disabled="guardando" data-boton="cancelar" @click="cancelar">Cancelar</el-button>
              <el-button v-else-if="parada.situacion === 'sin_terminar'" size="large" type="danger" plain :disabled="guardando" data-boton="borrar" @click="borrar">Borrar hoja</el-button>
            </template>
          </FormParada>
        </template>
        <template v-else>
          <div v-if="parada.situacion === 'por_aceptar'" class="rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-4 text-sm text-amber-800 dark:text-amber-300" data-por-aceptar>
            <b>{{ parada.digitado.nombre }} llenó esta hoja por ti.</b> Revísala: si está bien, acéptala; si hay un error, corrígela.
          </div>
          <HojaParada :parada="parada" :logo="logo" />
          <div class="flex flex-col sm:flex-row gap-2 [&_.el-button]:!ml-0">
            <el-button v-if="parada.situacion === 'por_aceptar'" type="success" size="large" :loading="guardando" data-boton="aceptar" @click="aceptar">Aceptar</el-button>
            <el-button v-if="parada.corregible" type="warning" size="large" :disabled="guardando" data-boton="editar" @click="editando = true">{{ parada.situacion === 'por_aceptar' ? 'Corregir' : 'Editar' }}</el-button>
          </div>
          <p v-if="!parada.corregible" class="text-xs text-gray-500" data-bloqueado>Ya fue aprobada: no se puede corregir.</p>
        </template>
      </template>
    </div>
  </TrabajadorLayout>
</template>
