import { defineBoot } from '#q-app'
import { LocalStorage, Notify } from 'quasar'
import axios from 'axios'
import { session } from '@/utils/session'

const protocol = LocalStorage.getItem('protocol') || 'http:'
const hostname = LocalStorage.getItem('hostname') || 'localhost'
const baseURL = `${protocol}//${hostname}:8081`

const api = axios.create({
  baseURL,
  withCredentials: true,
  headers: { 'Content-Type': 'application/json' },
})

// Login and refresh calls must never trigger a token refresh
const skipRefresh = (config) => {
  const url = (config.url || '').replace(/^\//, '')
  return url === 'refreshToken' || (url === 'authenticate' && config.method === 'post')
}

// Read the token on every request so it is never stale after login/logout
api.interceptors.request.use((config) => {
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
        ? axios.post(`${baseURL}/refreshToken`, { refresh_token })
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

export default defineBoot(({ app, router }) => {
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

          if (router.currentRoute.value.path !== '/login') {
            Notify.create({ type: 'warning', message: 'Session expired. Please log in again.' })
            router.replace({
              path: '/login',
              query: { redirect: router.currentRoute.value.fullPath },
            })
          }
        }
      }

      return Promise.reject(error)
    },
  )

  app.config.globalProperties.$axios = axios
  app.config.globalProperties.$api = api
})

const ChainCallback = (promise, callback = {}) => {
  promise
    .then((response) => {
      typeof callback.success === 'function' && callback.success(response)
    })
    .catch((error) => {
      if (!error.sessionExpired) {
        Notify.create({
          type: 'negative',
          message: error.response?.data?.message || error.message,
        })
      }
      typeof callback.catch === 'function' && callback.catch(error)
    })
}

const httpGet = (resource, callback, params = {}) =>
  ChainCallback(api.get(resource, { params }), callback)

const httpPost = (resource, payload, callback) =>
  ChainCallback(api.post(resource, payload), callback)

const httpPut = (resource, payload, callback) => ChainCallback(api.put(resource, payload), callback)

const httpDel = (resource, payload, callback) =>
  ChainCallback(api.delete(resource, { data: payload }), callback)

const httpFileUpload = (resource, payload, callback) =>
  ChainCallback(
    api.post(resource, payload, { headers: { 'Content-Type': 'multipart/form-data' } }),
    callback,
  )

const httpFileDownload = (resource, params, callback) =>
  ChainCallback(api.get(resource, { params, responseType: 'arraybuffer' }), callback)

export { api, httpGet, httpPost, httpPut, httpDel, httpFileUpload, httpFileDownload }
