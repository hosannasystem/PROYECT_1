<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/AuthStore'
import ChatFlotante from '@/components/chat/ChatFlotante.vue'

/**
 * El chat va aquí, fuera de las pantallas: sigue abierto al pasar de una a
 * otra. Lo tienen los empleados y el gerente; los trabajadores de obra, no.
 */
const route = useRoute()
const auth = useAuthStore()
const chat = computed(() => {
  if (!['empleado', 'staff'].includes(auth.actor) || !route.path.startsWith(`/${auth.actor}`) || route.path.endsWith('cambiar-password')) return null
  if (auth.actor === 'staff') return auth.hasRole('gerente') ? { actor: 'staff', id: auth.user?.id } : null
  return { actor: 'empleado', id: auth.empleado?.id }
})
</script>

<template>
  <router-view />
  <ChatFlotante v-if="chat" :key="`${chat.actor} ${chat.id}`" :actor="chat.actor" />
</template>
