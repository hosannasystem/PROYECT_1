<script setup>
import { computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import StaffLayout from '@/layouts/StaffLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'
import { useMenuStaff } from '@/composables/useMenuStaff'
import { usePorAprobar } from '@/composables/usePorAprobar'
import { OfficeBuilding, Checked, ArrowRight, ArrowLeft } from '@element-plus/icons-vue'

const authStore = useAuthStore()
const user = computed(() => authStore.user || {})

// Datos y permisos al día (el Super Admin pudo cambiarlos o hay módulos
// nuevos desde la última vez que entró): así el menú muestra lo correcto.
onMounted(() => authStore.fetchUser().catch(() => {}))
const empresa = computed(() => user.value.empresa || null)

const route = useRoute()
const { menu, puedeVer } = useMenuStaff()
// El número lo consulta el menú lateral (StaffLayout) al entrar. El aviso está
// siempre, con un texto neutro hasta que llega: así no empuja las tarjetas.
const { porAprobar } = usePorAprobar()
const verPendientes = computed(() => puedeVer({ permission: 'requerimientos.aprobar' }))

// La carpeta abierta va en la dirección (?carpeta=almacen): así el botón
// «atrás» del navegador vuelve a todas las carpetas.
const carpeta = computed(() => menu.value.find((n) => n.grupo && n.grupo === route.query.carpeta) || null)
const tarjetas = computed(() =>
  carpeta.value
    ? carpeta.value.items.map((i) => ({ ...i, ir: i.to }))
    : menu.value
        .filter((n) => !['/staff', '/staff/por-aprobar'].includes(n.to))
        .map((n) => ({ ...n, ir: n.items ? { path: '/staff', query: { carpeta: n.grupo } } : n.to })),
)
</script>

<template>
  <StaffLayout>
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-6">
      <div class="flex items-center gap-4">
        <div
          v-if="empresa"
          class="w-16 h-16 shrink-0 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center overflow-hidden"
        >
          <img v-if="empresa.logo_url" :src="empresa.logo_url" alt="" class="w-full h-full object-contain" />
          <el-icon v-else :size="28" class="text-gray-400"><OfficeBuilding /></el-icon>
        </div>
        <div>
          <h2 class="text-lg font-semibold">Bienvenido, {{ user.name }}</h2>
          <p v-if="empresa" class="text-sm text-gray-500 dark:text-gray-400">
            {{ empresa.razon_social }} · RUC {{ empresa.ruc }}
          </p>
          <p v-else class="text-sm text-gray-500 dark:text-gray-400">
            Administración general del sistema: desde «Empresas» creas y gestionas las empresas y sus gerentes.
          </p>
        </div>
      </div>
    </div>

    <router-link
      v-if="verPendientes"
      to="/staff/por-aprobar"
      data-inicio="por-aprobar"
      class="mt-4 flex items-center gap-4 rounded-2xl p-5 ring-1 transition-shadow hover:shadow-md"
      :class="porAprobar.pendientes
        ? 'bg-amber-50 ring-amber-300 dark:bg-amber-950/40 dark:ring-amber-700'
        : 'bg-white ring-gray-200/70 dark:bg-gray-900 dark:ring-gray-800/70'"
    >
      <div
        class="w-12 h-12 shrink-0 rounded-xl flex items-center justify-center text-xl font-bold"
        :class="porAprobar.pendientes ? 'bg-red-500 text-white' : porAprobar.cargado ? 'bg-green-100 text-green-700 dark:bg-green-950 dark:text-green-400' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-300'"
      >
        <template v-if="porAprobar.pendientes">{{ porAprobar.pendientes }}</template>
        <el-icon v-else :size="24"><Checked /></el-icon>
      </div>
      <div class="flex-1 min-w-0">
        <p class="font-semibold">
          <template v-if="porAprobar.pendientes">
            {{ porAprobar.pendientes === 1 ? 'Requerimiento por aprobar' : 'Requerimientos por aprobar' }}
          </template>
          <template v-else>{{ porAprobar.cargado ? 'No tienes requerimientos por aprobar' : 'Por aprobar' }}</template>
        </p>
        <p class="text-sm text-gray-600 dark:text-gray-300">
          <template v-if="porAprobar.pendientes">Esperan tu respuesta. Haz clic para revisarlos.</template>
          <template v-else>{{ porAprobar.cargado ? 'Haz clic para ver los que ya respondiste.' : 'Haz clic para revisar los requerimientos.' }}</template>
        </p>
      </div>
      <el-icon class="shrink-0 text-gray-400"><ArrowRight /></el-icon>
    </router-link>

    <div v-if="carpeta" class="mt-6 flex items-center gap-3">
      <router-link
        to="/staff"
        data-inicio="volver"
        class="flex items-center gap-1 rounded-lg px-3 py-2 text-sm bg-white dark:bg-gray-900 ring-1 ring-gray-200 dark:ring-gray-800 hover:ring-brand-primary"
      >
        <el-icon><ArrowLeft /></el-icon> Volver
      </router-link>
      <h3 class="text-lg font-semibold">{{ carpeta.label }}</h3>
    </div>

    <div class="mt-4 grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
      <router-link
        v-for="t in tarjetas"
        :key="t.grupo || t.to"
        :to="t.ir"
        data-inicio="tarjeta"
        class="flex items-center gap-4 rounded-2xl p-5 bg-white dark:bg-gray-900 ring-1 ring-gray-200/70 dark:ring-gray-800/70 shadow-sm transition-shadow hover:shadow-md hover:ring-brand-primary"
      >
        <div class="w-12 h-12 shrink-0 rounded-xl flex items-center justify-center bg-brand-primary-50 text-brand-primary dark:bg-gray-800 dark:text-white">
          <el-icon :size="24"><component :is="t.icon" /></el-icon>
        </div>
        <div class="flex-1 min-w-0">
          <p class="font-semibold">{{ t.label }}</p>
          <p v-if="t.descripcion" class="text-sm text-gray-500 dark:text-gray-400">{{ t.descripcion }}</p>
        </div>
      </router-link>
    </div>
  </StaffLayout>
</template>
