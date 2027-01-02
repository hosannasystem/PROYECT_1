<script setup>
import { ref, computed, nextTick, onMounted } from 'vue'
import { useAppStore } from '@/stores/AppStore'
import { useAuthStore } from '@/stores/AuthStore'
import { useRouter, useRoute } from 'vue-router'
import { Sunny, Moon, SwitchButton, Fold, Expand, Menu, Search, CircleClose } from '@element-plus/icons-vue'
import { useStorage } from '@vueuse/core'
import { useMenuStaff } from '@/composables/useMenuStaff'
import { usePorAprobar } from '@/composables/usePorAprobar'
import { useValorizacionesPendientes } from '@/composables/useValorizacionesPendientes'
import { useRolesPendientes } from '@/composables/useRolesPendientes'
import PerfilDialog from '@/components/PerfilDialog.vue'

const appStore = useAppStore()
const authStore = useAuthStore()
const router = useRouter()
const route = useRoute()

const colapsado = useStorage('staff-sidebar-colapsado', false)
const mobileAbierto = ref(false)
const perfilVisible = ref(false)
const empresa = computed(() => authStore.user?.empresa || null)

const iniciales = computed(() => {
  const nombre = authStore.user?.name || ''
  return nombre.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase() || '··'
})

async function salir() {
  await authStore.logout()
  router.push({ name: 'login' })
}

const { menu: menuCompleto, puedeVer } = useMenuStaff()

// Buscador del menú: sin distinguir tildes ni mayúsculas. Al escribir, las
// carpetas se cambian por la lista de opciones que coinciden (si coincide el
// nombre de una carpeta, salen todas las suyas).
const busqueda = ref('')
const campoBusqueda = ref(null)
const normalizar = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
const palabras = computed(() => normalizar(busqueda.value).split(/\s+/).filter(Boolean))

const menu = computed(() => {
  if (!palabras.value.length) return menuCompleto.value
  const coincide = (texto) => palabras.value.every((p) => normalizar(texto).includes(p))
  return menuCompleto.value.flatMap((n) =>
    n.items ? (coincide(n.label) ? n.items : n.items.filter((i) => coincide(i.label))) : coincide(n.label) ? [n] : [],
  )
})

function abrirPrimero() {
  if (!palabras.value.length || !menu.value.length) return
  const destino = menu.value[0].to
  alElegir()
  router.push(destino)
}
function alElegir() {
  busqueda.value = ''
  mobileAbierto.value = false
}
async function buscarDesdeColapsado() {
  colapsado.value = false
  await nextTick()
  campoBusqueda.value?.focus()
}
function alternarColapsado() {
  busqueda.value = ''
  colapsado.value = !colapsado.value
}

// Número de requerimientos por aprobar (solo para quien puede aprobar).
const { porAprobar, refrescar: refrescarPorAprobar } = usePorAprobar()
onMounted(() => {
  if (puedeVer({ permission: 'requerimientos.aprobar' })) refrescarPorAprobar('staff')
  if (puedeVer({ permission: 'requerimientos.aprobar' }) && empresa.value) refrescarPersonal()
  if (puedeVer({ permission: 'proyectos.administrar' }) && empresa.value) {
    refrescarValorizaciones()
    refrescarRoles()
    refrescarComida()
    refrescarHospedaje()
    refrescarCorporativos()
  }
})
// Valorizaciones de equipos por aprobar u observadas por el proveedor.
const { valorizaciones, refrescar: refrescarValorizaciones } = useValorizacionesPendientes()
const { roles, refrescar: refrescarRoles, refrescarValorizaciones: refrescarComida, refrescarHospedaje, refrescarPersonal, refrescarCorporativos } = useRolesPendientes()
const numeroDe = (item) => (item.badge ? porAprobar.pendientes : { valorizaciones: valorizaciones.total, roles: roles.total, valorizacionesComida: roles.valorizaciones, valorizacionesHospedaje: roles.hospedaje, personal: roles.personal, corporativos: roles.corporativos }[item.numero] || 0)
const numeroDeCarpeta = (carpeta) => carpeta.items.reduce((s, i) => s + numeroDe(i), 0)
</script>

<template>
  <div class="min-h-screen flex bg-gray-50 dark:bg-gray-950 text-gray-800 dark:text-gray-100">
    <div v-if="mobileAbierto" class="fixed inset-0 bg-black/50 z-30 md:hidden" @click="mobileAbierto = false" />

    <aside
      class="bg-brand-primary text-white flex flex-col fixed inset-y-0 left-0 z-40 w-60 transition-transform duration-200 md:relative md:translate-x-0 md:transition-all"
      :class="[mobileAbierto ? 'translate-x-0' : '-translate-x-full', colapsado ? 'md:w-16' : 'md:w-60']"
    >
      <div class="h-14 flex items-center gap-2 px-4 font-semibold border-b border-white/10">
        <!-- Usuario de una empresa: su logo y nombre. Super Admin: el sistema. -->
        <template v-if="empresa">
          <div class="w-8 h-8 shrink-0 rounded-md bg-white flex items-center justify-center overflow-hidden">
            <img v-if="empresa.logo_url" :src="empresa.logo_url" alt="" class="w-full h-full object-contain" />
            <span v-else class="text-brand-primary text-xs font-bold">{{ empresa.razon_social.slice(0, 2).toUpperCase() }}</span>
          </div>
          <span v-if="!colapsado" class="truncate" :title="empresa.razon_social">{{ empresa.razon_social }}</span>
        </template>
        <template v-else>
          <div class="w-7 h-7 shrink-0 rounded-md bg-brand-success flex items-center justify-center text-xs font-bold">P1</div>
          <span v-if="!colapsado" class="truncate">PROYECT_1</span>
        </template>
      </div>

      <div class="px-2 pt-2">
        <button
          v-if="colapsado"
          class="w-full h-10 flex items-center justify-center rounded-lg text-white/70 hover:text-white hover:bg-white/10"
          title="Buscar en el menú"
          aria-label="Buscar en el menú"
          @click="buscarDesdeColapsado"
        >
          <el-icon><Search /></el-icon>
        </button>
        <div v-else class="h-10 flex items-center gap-2 px-3 rounded-lg bg-white/10 focus-within:ring-1 focus-within:ring-white/50">
          <el-icon class="shrink-0 text-white/70"><Search /></el-icon>
          <input
            ref="campoBusqueda"
            v-model="busqueda"
            type="text"
            autocomplete="off"
            placeholder="Buscar en el menú"
            aria-label="Buscar en el menú"
            class="flex-1 min-w-0 bg-transparent outline-none text-sm text-white placeholder:text-white/60"
            @keydown.enter.prevent="abrirPrimero"
            @keydown.esc="busqueda = ''"
          />
          <button v-if="busqueda" class="shrink-0 flex text-white/70 hover:text-white" title="Borrar" aria-label="Borrar la búsqueda" @click="busqueda = ''; campoBusqueda?.focus()">
            <el-icon><CircleClose /></el-icon>
          </button>
        </div>
      </div>

      <div class="flex-1 overflow-y-auto overflow-x-hidden">
        <p v-if="!menu.length" class="px-4 py-4 text-sm text-white/70">No hay opciones con «{{ busqueda.trim() }}».</p>
        <el-menu
          :key="palabras.length ? 'busqueda' : 'carpetas'"
          class="brand-menu border-none py-2"
          :default-active="route.meta.menu || route.path"
          :collapse="colapsado"
          :collapse-transition="false"
          unique-opened
          router
          @select="alElegir"
        >
          <template v-for="item in menu" :key="item.grupo || item.to">
            <el-sub-menu v-if="item.items" :index="item.grupo">
              <template #title>
                <el-icon><component :is="item.icon" /></el-icon>
                <span>{{ item.label }}</span>
                <span v-if="numeroDeCarpeta(item)" class="ml-1.5 w-2 h-2 shrink-0 rounded-full bg-red-500" :title="`${numeroDeCarpeta(item)} por atender`" data-punto />
              </template>
              <el-menu-item v-for="sub in item.items" :key="sub.to" :index="sub.to">
                <el-icon><component :is="sub.icon" /></el-icon>
                <template #title><span class="flex-1 truncate" :title="sub.label">{{ sub.label }}</span><span v-if="numeroDe(sub)" class="ml-2 min-w-5 px-1.5 rounded-full bg-red-500 text-white text-xs leading-5 text-center" data-numero>{{ numeroDe(sub) }}</span></template>
              </el-menu-item>
            </el-sub-menu>
            <el-menu-item v-else :index="item.to">
              <el-icon><component :is="item.icon" /></el-icon>
              <template #title>
                <span class="flex-1">{{ item.label }}</span>
                <span v-if="numeroDe(item)" class="ml-2 min-w-5 px-1.5 rounded-full bg-red-500 text-white text-xs leading-5 text-center" data-numero>{{ numeroDe(item) }}</span>
              </template>
            </el-menu-item>
          </template>
        </el-menu>

        <button
          class="w-full h-11 flex items-center gap-3 px-4 border-t border-white/10 text-red-300 hover:text-white hover:bg-red-500/20"
          @click="salir"
        >
          <el-icon><SwitchButton /></el-icon>
          <span v-if="!colapsado">Salir</span>
        </button>
      </div>

      <button
        class="h-12 hidden md:flex items-center justify-center border-t border-white/10 text-white/70 hover:text-white"
        @click="alternarColapsado"
      >
        <el-icon><component :is="colapsado ? Expand : Fold" /></el-icon>
      </button>
    </aside>

    <div class="flex-1 flex flex-col min-w-0">
      <header class="h-14 flex items-center justify-between gap-3 px-5 border-b border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900">
        <el-button :icon="Menu" circle class="md:hidden" @click="mobileAbierto = true" />
        <div class="flex-1" />
        <el-button :icon="appStore.isDark ? Sunny : Moon" circle @click="appStore.toggleDarkMode" />
        <el-dropdown trigger="click">
          <div class="w-8 h-8 rounded-full bg-brand-primary text-white flex items-center justify-center text-xs font-semibold cursor-pointer">
            {{ iniciales }}
          </div>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item disabled>{{ authStore.user?.name }}</el-dropdown-item>
              <el-dropdown-item :icon="User" divided @click="perfilVisible = true">Mi perfil</el-dropdown-item>
              <el-dropdown-item :icon="SwitchButton" divided @click="salir">Cerrar sesión</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </header>

      <main class="flex-1 p-4 sm:p-6 overflow-auto">
        <slot />
      </main>
    </div>

    <PerfilDialog v-model="perfilVisible" />
  </div>
</template>

<style scoped>
.brand-menu {
  --el-menu-bg-color: transparent;
  --el-menu-text-color: rgba(255, 255, 255, 0.65);
  --el-menu-hover-bg-color: rgba(255, 255, 255, 0.08);
  --el-menu-hover-text-color: #fff;
  --el-menu-active-color: #fff;
  --el-menu-item-height: 44px;
}
.brand-menu :deep(.el-menu-item) {
  margin: 0 8px 2px;
  border-radius: 8px;
  width: auto;
}
.brand-menu :deep(.el-sub-menu__title) {
  margin: 0 8px 2px;
  border-radius: 8px;
}
.brand-menu :deep(.el-sub-menu.is-active > .el-sub-menu__title) {
  color: #fff;
  font-weight: 500;
}
.brand-menu :deep(.el-sub-menu .el-menu-item) {
  height: 40px;
  padding-left: 28px;
  padding-right: 8px;
}
.brand-menu :deep(.el-menu-item.is-active) {
  background-color: rgba(255, 255, 255, 0.12);
  font-weight: 500;
}
</style>
