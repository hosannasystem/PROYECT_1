<script setup>
import { ref, computed } from 'vue'
import EmpleadoLayout from '@/layouts/EmpleadoLayout.vue'
import FormParte from '@/components/equipos/FormParte.vue'
import HojaParte from '@/components/equipos/HojaParte.vue'
import CabeceraParte from '@/components/equipos/CabeceraParte.vue'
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
const aprobar = async () => (await preguntar(`¿Aprobar el parte n.º ${parte.value.numero}? El operador ya no podrá corregirlo.`, 'Aprobar')) && decidir('aprobar')
const aceptarPor = async () => (await preguntar(`¿Aceptar este parte por ${parte.value.operador}? Quedará tu nombre.`, 'Aceptar')) && decidir('aceptar')

const devolviendo = ref(false)
const motivo = ref('')
function abrirDevolver() {
  motivo.value = ''
  errores.value = {}
  devolviendo.value = true
}
const devolver = async () => (await decidir('devolver', { motivo: motivo.value })) && (devolviendo.value = false)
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
          <HojaParte :parte="parte" :logo="logo" />
          <div class="flex flex-wrap gap-2 [&_.el-button]:!ml-0">
            <template v-if="parte.puede.aprobar">
              <el-button type="success" size="large" :loading="guardando" data-boton="aprobar" @click="aprobar">Aprobar</el-button>
              <el-button type="danger" plain size="large" :disabled="guardando" data-boton="devolver" @click="abrirDevolver">Devolver al operador</el-button>
            </template>
            <el-button v-if="parte.puede.aceptar_por" type="success" size="large" :loading="guardando" data-boton="aceptar-por" @click="aceptarPor">Aceptar por el operador</el-button>
            <el-button v-if="parte.puede.llenar" type="warning" size="large" :disabled="guardando" data-boton="llenar" @click="editando = true">{{ parte.situacion === 'por_aceptar' ? 'Corregir' : 'Llenar por el operador' }}</el-button>
            <el-button v-if="parte.puede.borrar" type="danger" plain size="large" :disabled="guardando" data-boton="borrar" @click="borrar">Borrar parte</el-button>
          </div>
        </template>
      </template>
    </div>

    <el-dialog v-model="devolviendo" title="Devolver al operador" width="min(480px, 94vw)" append-to-body>
      <p class="text-sm mb-2">{{ parte?.operador }} verá lo que escribas y podrá corregir el parte. Después se aprueba de nuevo desde el principio.</p>
      <el-input v-model="motivo" type="textarea" :rows="3" maxlength="500" show-word-limit placeholder="¿Qué debe corregir?" data-campo="motivo" />
      <div v-if="errores.motivo" class="text-xs text-red-500 mt-1" data-error>{{ errores.motivo[0] }}</div>
      <template #footer>
        <el-button :disabled="guardando" @click="devolviendo = false">Cancelar</el-button>
        <el-button type="danger" :loading="guardando" data-boton="guardar-devolver" @click="devolver">Devolver</el-button>
      </template>
    </el-dialog>
  </EmpleadoLayout>
</template>
