import { defineStore } from 'pinia'
import { api } from '@/boot/axios'
import { session } from '@/utils/session'
import { server } from '@/utils/server'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: null,
  }),

  getters: {
    isLoggedIn: () => !!session.getAccessToken(),
    mustChangePassword: (state) => !!state.user?.must_change_password,
  },

  actions: {
    async login(serverUrl, username, password) {
      server.set(serverUrl)

      const { data } = await api.post('authenticate', {
        username,
        password,
        client: 'mobile',
        device_name: 'AssetFlow Mobile',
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
