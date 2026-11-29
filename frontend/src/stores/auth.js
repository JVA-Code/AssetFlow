import { defineStore } from 'pinia'
import { Platform } from 'quasar'
import { api } from '@/boot/axios'
import { session } from '@/utils/session'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: null,
  }),

  getters: {
    isLoggedIn: () => !!session.getAccessToken(),
    permissions: (state) => state.user?.permissions || [],
    role: (state) => state.user?.role_code || null,
    mustChangePassword: (state) => !!state.user?.must_change_password,
  },

  actions: {
    can(permission) {
      if (!permission) return true
      if (this.role === 'super_admin') return true
      return this.permissions.includes(permission)
    },

    canAny(permissions = []) {
      return permissions.length === 0 || permissions.some((p) => this.can(p))
    },

    async login(username, password) {
      const { data } = await api.post('authenticate', {
        username,
        password,
        client: Platform.is.capacitor ? 'mobile' : 'web',
        device_name: Platform.is.capacitor ? `${Platform.is.platform || 'mobile'}` : null,
      })

      session.setTokens(data.data)
      this.user = data.data.user
      return this.user
    },

    async fetchMe() {
      const { data } = await api.get('authenticate')
      this.user = data.data
      return this.user
    },

    async changePassword(payload) {
      const { data } = await api.post('changePassword', payload)
      session.setTokens(data.data)
      if (this.user) this.user.must_change_password = false
      return data
    },

    async logout() {
      try {
        await api.delete('authenticate', { data: { refresh_token: session.getRefreshToken() } })
      } catch {
        // Token may already be invalid; clear locally anyway
      }

      this.clear()
    },

    clear() {
      session.clear()
      this.user = null
    },
  },
})
