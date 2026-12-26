<script setup>
import { computed } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { Sunny, Moon, SwitchButton, House, ChatLineSquare, Lock, Document, Checked, Calendar, Timer, Suitcase, Van, SwitchFilled, Memo, VideoPause, Tools } from '@element-plus/icons-vue'
import { useAppStore } from '@/stores/AppStore'
import { useAuthStore } from '@/stores/AuthStore'

/**
 * Marco de las pantallas del trabajador (actor «trabajador»): arriba el logo
 * y el nombre de la empresa, su nombre y DNI; abajo un menú corto. Pensado
 * para el celular. Si aún debe cambiar la clave o aceptar los mensajes, el
 * menú no se muestra (`bloqueado`). `ancho`: más espacio (la ficha).
 */
const props = defineProps({ bloqueado: { type: Boolean, default: false }, ancho: { type: Boolean, default: false } })

const appStore = useAppStore()
const authStore = useAuthStore()
const router = useRouter()
const route = useRoute()

const t = computed(() => authStore.trabajador)
const empresa = computed(() => t.value?.empresa || null)
const iniciales = computed(() => (t.value?.nombre_completo || '').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase() || '··')

const NAV = computed(() => [
  { to: '/trabajador', label: 'Inicio', corto: 'Inicio', icon: House },
  // Solo operadores de maquinaria pesada y conductores de equipo liviano.
  ...(t.value?.usa_estado ? [{ to: '/trabajador/mi-estado', label: 'Mi estado', corto: 'Mi estado', icon: SwitchFilled }] : []),
  ...(t.value?.usa_equipos ? [{ to: '/trabajador/mis-equipos', label: 'Mis equipos', corto: 'Equipos', icon: Van }] : []),
  ...(t.value?.usa_partes ? [{ to: '/trabajador/partes-diarios', label: 'Partes diarios', corto: 'Partes', icon: Memo }] : []),
  ...(t.value?.usa_paradas ? [{ to: '/trabajador/paradas-equipo', label: 'Paradas de equipo', corto: 'Paradas', icon: VideoPause }] : []),
  ...(t.value?.usa_equipos ? [{ to: '/trabajador/mantenimiento', label: 'Mantenimiento', corto: 'Mantenim.', icon: Tools }] : []),
  { to: '/trabajador/mi-ficha', label: 'Mi ficha', corto: 'Mi ficha', icon: Document },
  { to: '/trabajador/mis-requisitos', label: 'Mis requisitos', corto: 'Requisitos', icon: Checked },
  { to: '/trabajador/mi-tareo', label: 'Mi tareo', corto: 'Tareo', icon: Calendar },
  { to: '/trabajador/mi-rooster', label: 'Mi rooster', corto: 'Rooster', icon: Timer },
  { to: '/trabajador/mis-herramientas', label: 'Mis herramientas', corto: 'Herramientas', icon: Suitcase },
  { to: '/trabajador/mensajes', label: 'Mensajes de RRHH', corto: 'Mensajes', icon: ChatLineSquare },
])

async function salir() {
  await authStore.logout()
  router.push({ name: 'login', query: { actor: 'trabajador' } })
}
</script>

<template>
  <div class="min-h-screen flex flex-col bg-gray-50 dark:bg-gray-950 text-gray-800 dark:text-gray-100">
    <header class="bg-brand-primary text-white">
      <div class="max-w-4xl mx-auto h-14 flex items-center gap-3 px-4">
        <div class="w-9 h-9 shrink-0 rounded-md bg-white flex items-center justify-center overflow-hidden">
          <img v-if="empresa?.logo_url" :src="empresa.logo_url" alt="" class="w-full h-full object-contain" />
          <span v-else class="text-brand-primary text-xs font-bold">{{ (empresa?.razon_social || '··').slice(0, 2).toUpperCase() }}</span>
        </div>
        <div class="flex-1 min-w-0 leading-tight">
          <div class="font-semibold truncate" :title="empresa?.razon_social">{{ empresa?.razon_social }}</div>
          <div class="text-xs text-white/70 truncate">{{ t?.nombre_completo }} · DNI {{ t?.numero_documento }}</div>
        </div>
        <el-button :icon="appStore.isDark ? Sunny : Moon" circle text class="!text-white" @click="appStore.toggleDarkMode" />
        <el-dropdown trigger="click">
          <div class="w-9 h-9 rounded-full bg-white/15 flex items-center justify-center text-xs font-semibold cursor-pointer" data-boton="menu-trabajador">
            {{ iniciales }}
          </div>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item disabled>{{ t?.nombre_completo }}</el-dropdown-item>
              <el-dropdown-item v-if="!props.bloqueado" :icon="Lock" @click="router.push({ name: 'trabajador-cambiar-clave' })">Cambiar clave</el-dropdown-item>
              <el-dropdown-item :icon="SwitchButton" data-boton="salir" @click="salir">Cerrar sesión</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </div>
      <!-- En el celular: 4 botones del mismo ancho, ícono arriba y nombre corto; en la PC, en fila. -->
      <nav v-if="!props.bloqueado" class="max-w-4xl mx-auto grid grid-cols-4 sm:flex sm:flex-wrap sm:gap-1 px-1 sm:px-2">
        <router-link
          v-for="item in NAV"
          :key="item.to"
          :to="item.to"
          class="flex flex-col sm:flex-row items-center justify-center gap-0.5 sm:gap-1.5 px-1 sm:px-2 py-1.5 sm:py-2 text-[11px] sm:text-sm whitespace-nowrap border-b-2"
          :class="route.path === item.to || (item.to !== '/trabajador' && route.path.startsWith(`${item.to}/`)) ? 'border-white text-white font-medium' : 'border-transparent text-white/70 hover:text-white'"
        >
          <el-icon class="text-lg sm:text-sm"><component :is="item.icon" /></el-icon><span class="sm:hidden">{{ item.corto }}</span><span class="hidden sm:inline">{{ item.label }}</span>
        </router-link>
      </nav>
    </header>

    <main class="flex-1 w-full mx-auto p-3 sm:p-6" :class="props.ancho ? 'max-w-7xl' : 'max-w-4xl'">
      <slot />
    </main>
  </div>
</template>
