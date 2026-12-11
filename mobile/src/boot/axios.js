import { defineBoot } from '#q-app'
import { Notify } from 'quasar'
import axios from 'axios'
import { session } from '@/utils/session'
import { server } from '@/utils/server'

// The server address is chosen by the user at login, so it is read on every request
const api = axios.create({
  headers: { 'Content-Type': 'application/json' },
  timeout: 20000,
})

// Login and refresh calls must never trigger a token refresh
const skipRefresh = (config) => {
  const url = (config.url || '').replace(/^\//, '')
  return url === 'refreshToken' || (url === 'authenticate' && config.method === 'post')
}

api.interceptors.request.use((config) => {
  config.baseURL = server.get()
  const token = session.getAccessToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

// One refresh at a time; parallel 401s wait for the same promise
let refreshPromise = null

const refreshTokens = () => {
  if (!refreshPromise) {
    const refresh_token = session.getRefreshToken()

    refreshPromise = (
      refresh_token
        ? axios.post(`${server.get()}/refreshToken`, { refresh_token })
        : Promise.reject(new Error('No refresh token'))
    )
      .then(({ data }) => {
        session.setTokens(data.data)
        return data.data.access_token
      })
      .finally(() => {
        refreshPromise = null
      })
  }

  return refreshPromise
}

export default defineBoot(({ router }) => {
  api.interceptors.response.use(
    (response) => response,
    async (error) => {
      const { config, response } = error

      if (response?.status === 401 && config && !config._retry && !skipRefresh(config)) {
        config._retry = true

        try {
          const token = await refreshTokens()
          config.headers.Authorization = `Bearer ${token}`
          return api(config)
        } catch {
          session.clear()
          error.sessionExpired = true

          if (router.currentRoute.value.name !== 'login') {
            Notify.create({ type: 'warning', message: 'Session expired. Please sign in again.' })
            router.replace({ name: 'login' })
          }
        }
      }

      return Promise.reject(error)
    },
  )
})

/** A message a person can act on, for any failed request */
export const errorMessage = (e) => {
  if (e.response?.data?.message) return e.response.data.message
  if (e.code === 'ECONNABORTED') return 'The server took too long to answer.'
  if (!e.response) return 'Cannot reach the server. Check the address and your connection.'
  return e.message
}

export { api }
