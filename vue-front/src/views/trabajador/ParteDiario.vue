<script setup>
import { computed } from 'vue'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import FormParte from '@/components/equipos/FormParte.vue'
import HojaParte from '@/components/equipos/HojaParte.vue'
import CabeceraParte from '@/components/equipos/CabeceraParte.vue'
import BotonPartePdf from '@/components/equipos/BotonPartePdf.vue'
import { verParte, guardarParte, borrarParte, aceptarParte } from '@/api/partesEquipos'
import { useParteDiario } from '@/composables/useParteDiario'
import { COLOR_SITUACION } from '@/utils/partesEquipos'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * Un parte diario del operador: lo llena durante el turno, lo termina y lo
 * corrige mientras nadie lo apruebe. El que llenó el controlador, lo acepta.
 */
const authStore = useAuthStore()
const logo = computed(() => authStore.trabajador?.empresa?.logo_url || null)
const { parte, cargando, guardando, editando, cambios, errores, enviar, guardar, borrar, cancelar } = useParteDiario({
  api: { ver: verParte, guardar: guardarParte, borrar: borrarParte },
  lista: 'trabajador-partes',
  alAbrir: (p) => ['sin_terminar', 'observado'].includes(p.situacion),
})
const abierto = computed(() => ['sin_terminar', 'observado'].includes(parte.value?.situacion))
const aceptar = () => enviar(() => aceptarParte(parte.value.id, parte.value.version))
</script>

<template>
  <TrabajadorLayout>
    <div v-loading="cargando" class="space-y-4 min-h-40" data-parte-diario>
      <template v-if="parte">
        <div class="flex items-center justify-between gap-3">
          <router-link :to="{ name: 'trabajador-partes' }" class="text-sm text-brand-primary dark:text-sky-400" data-boton="volver">← Mis partes</router-link>
          <el-tag :type="COLOR_SITUACION[parte.situacion]" data-situacion>{{ parte.situacion_texto }}</el-tag>
        </div>
        <template v-if="editando">
          <CabeceraParte :parte="parte" />
          <FormParte :parte="parte" :errores="errores" :guardando="guardando" @guardar="guardar" @cambio="(v) => (cambios = v)">
            <template #botones>
              <el-button v-if="!abierto" size="large" :disabled="guardando" data-boton="cancelar" @click="cancelar">Cancelar</el-button>
              <el-button v-else-if="parte.situacion === 'sin_terminar'" size="large" type="danger" plain :disabled="guardando" data-boton="borrar" @click="borrar">Borrar parte</el-button>
            </template>
          </FormParte>
        </template>
        <template v-else>
          <div v-if="parte.situacion === 'por_aceptar'" class="rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/40 dark:border-amber-800 p-4 text-sm text-amber-800 dark:text-amber-300" data-por-aceptar>
            <b>{{ parte.digitado.nombre }} llenó este parte por ti.</b> Revísalo: si está bien, acéptalo; si hay un error, corrígelo.
          </div>
          <div class="flex justify-end"><BotonPartePdf :parte="parte" quien="trabajador" /></div>
          <HojaParte :parte="parte" :logo="logo" />
          <div class="flex flex-col sm:flex-row gap-2 [&_.el-button]:!ml-0">
            <el-button v-if="parte.situacion === 'por_aceptar'" type="success" size="large" :loading="guardando" data-boton="aceptar" @click="aceptar">Aceptar</el-button>
            <el-button v-if="parte.corregible" type="warning" size="large" :disabled="guardando" data-boton="editar" @click="editando = true">{{ parte.situacion === 'por_aceptar' ? 'Corregir' : 'Editar' }}</el-button>
          </div>
          <p v-if="!parte.corregible" class="text-xs text-gray-500" data-bloqueado>Ya fue aprobado: no se puede corregir.</p>
        </template>
      </template>
    </div>
  </TrabajadorLayout>
</template>
