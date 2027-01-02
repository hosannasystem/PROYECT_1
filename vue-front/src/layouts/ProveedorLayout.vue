<script setup>
import { ref, computed } from 'vue'
import { useAppStore } from '@/stores/AppStore'
import { useAuthStore } from '@/stores/AuthStore'
import { useRouter, useRoute } from 'vue-router'
import { Sunny, Moon, SwitchButton, House, Fold, Expand, Menu, Lock, Postcard, CreditCard, PriceTag, Tickets, DocumentCopy, Ticket, Finished, Money, ForkSpoon, HomeFilled } from '@element-plus/icons-vue'
import { useStorage } from '@vueuse/core'

/**
 * Marco de las pantallas del proveedor (actor «proveedor»): arriba a la
 * izquierda la empresa a la que le provee; menú con Inicio, Datos
 * generales y Cuentas bancarias. Los demás pasos del proveedor (precios,
 * requerimientos, comprobantes...) se agregan en los bloques siguientes.
 */
const appStore = useAppStore()
const authStore = useAuthStore()
const router = useRouter()
const route = useRoute()

const colapsado = useStorage('proveedor-sidebar-colapsado', false)
const mobileAbierto = ref(false)
const empresa = computed(() => authStore.proveedor?.empresa || null)

const iniciales = computed(() => {
  const nombre = authStore.proveedor?.razon_social || ''
  return nombre.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase() || '··'
})

const NAV = [
  { to: '/proveedor', label: 'Inicio', icon: House },
  { to: '/proveedor/requerimientos', label: 'Requerimientos por atender', icon: Tickets },
  { to: '/proveedor/precios-cotizar', label: 'Precios a cotizar', icon: PriceTag },
  { to: '/proveedor/ordenes', label: 'Mis órdenes', icon: DocumentCopy },
  { to: '/proveedor/alimentacion', label: 'Pedidos de alimentación', icon: ForkSpoon },
  { to: '/proveedor/hospedaje', label: 'Pedidos de hospedaje', icon: HomeFilled },
  { to: '/proveedor/valorizaciones', label: 'Mis valorizaciones', icon: Money },
  { to: '/proveedor/comprobantes', label: 'Mis comprobantes', icon: Ticket },
  { to: '/proveedor/conformidad', label: 'Conformidad de almacén', icon: Finished },
  { to: '/proveedor/datos-generales', label: 'Datos generales', icon: Postcard },
  { to: '/proveedor/cuentas-bancarias', label: 'Cuentas bancarias', icon: CreditCard },
]

async function salir() {
  await authStore.logout()
  router.push({ name: 'login', query: { actor: 'proveedor' } })
}
</script>

<template>
  <div class="min-h-screen flex bg-gray-50 dark:bg-gray-950 text-gray-800 dark:text-gray-100">
    <div v-if="mobileAbierto" class="fixed inset-0 bg-black/50 z-30 md:hidden" @click="mobileAbierto = false" />

    <aside
      class="bg-brand-primary text-white flex flex-col fixed inset-y-0 left-0 z-40 w-60 transition-transform duration-200 md:relative md:translate-x-0 md:transition-all"
      :class="[mobileAbierto ? 'translate-x-0' : '-translate-x-full', colapsado ? 'md:w-16' : 'md:w-60']"
    >
      <div class="h-14 flex items-center gap-2 px-4 font-semibold border-b border-white/10">
        <div class="w-8 h-8 shrink-0 rounded-md bg-white flex items-center justify-center overflow-hidden">
          <img v-if="empresa?.logo_url" :src="empresa.logo_url" alt="" class="w-full h-full object-contain" />
          <span v-else class="text-brand-primary text-xs font-bold">{{ (empresa?.razon_social || '··').slice(0, 2).toUpperCase() }}</span>
        </div>
        <span v-if="!colapsado" class="truncate" :title="empresa?.razon_social">{{ empresa?.razon_social }}</span>
      </div>

      <div class="flex-1 overflow-y-auto overflow-x-hidden">
        <el-menu
          class="brand-menu border-none py-2"
          :default-active="route.meta.menu || route.path"
          :collapse="colapsado"
          :collapse-transition="false"
          router
          @select="mobileAbierto = false"
        >
          <el-menu-item v-for="item in NAV" :key="item.to" :index="item.to">
            <el-icon><component :is="item.icon" /></el-icon>
            <template #title>{{ item.label }}</template>
          </el-menu-item>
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
        @click="colapsado = !colapsado"
      >
        <el-icon><component :is="colapsado ? Expand : Fold" /></el-icon>
      </button>
    </aside>

    <div class="flex-1 flex flex-col min-w-0">
      <header class="h-14 flex items-center justify-between gap-3 px-5 border-b border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900">
        <el-button :icon="Menu" circle class="md:hidden" @click="mobileAbierto = true" />
        <div class="flex-1 text-sm text-gray-500 truncate">
          Proveedor: <b class="text-gray-700 dark:text-gray-200">{{ authStore.proveedor?.razon_social }}</b>
          <span class="hidden sm:inline"> · RUC {{ authStore.proveedor?.ruc }}</span>
        </div>
        <el-button :icon="appStore.isDark ? Sunny : Moon" circle @click="appStore.toggleDarkMode" />
        <el-dropdown>
          <div class="w-8 h-8 rounded-full bg-brand-primary text-white flex items-center justify-center text-xs font-semibold cursor-pointer">
            {{ iniciales }}
          </div>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item disabled>{{ authStore.proveedor?.razon_social }}</el-dropdown-item>
              <el-dropdown-item :icon="Lock" @click="router.push({ name: 'proveedor-cambiar-clave' })">Cambiar clave</el-dropdown-item>
              <el-dropdown-item :icon="SwitchButton" @click="salir">Cerrar sesión</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </header>

      <main class="flex-1 p-4 sm:p-6 overflow-auto">
        <slot />
      </main>
    </div>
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
.brand-menu :deep(.el-menu-item.is-active) {
  background-color: rgba(255, 255, 255, 0.12);
  font-weight: 500;
}
</style>
