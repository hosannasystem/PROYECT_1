import { defineStore } from 'pinia'
import { useDark } from '@vueuse/core'

export const useAppStore = defineStore('app', {
  state: () => ({
    sidebar: { opened: true },
    isDark: useDark(),
  }),
  actions: {
    toggleSidebar() {
      this.sidebar.opened = !this.sidebar.opened
    },
    toggleDarkMode() {
      this.isDark = !this.isDark
    },
  },
  persist: true,
})
