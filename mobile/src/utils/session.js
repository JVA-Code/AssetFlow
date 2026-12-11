import { LocalStorage } from 'quasar'

// Token storage. Kept simple for the portfolio build; swap for secure storage
// (e.g. a Capacitor secure-storage plugin) before a real release.
const ACCESS_KEY = 'access_token'
const REFRESH_KEY = 'refresh_token'

export const session = {
  getAccessToken: () => LocalStorage.getItem(ACCESS_KEY),
  getRefreshToken: () => LocalStorage.getItem(REFRESH_KEY),

  setTokens({ access_token, refresh_token }) {
    LocalStorage.set(ACCESS_KEY, access_token)
    LocalStorage.set(REFRESH_KEY, refresh_token)
  },

  clear() {
    LocalStorage.remove(ACCESS_KEY)
    LocalStorage.remove(REFRESH_KEY)
  },
}
