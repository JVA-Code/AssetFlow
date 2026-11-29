import { boot } from 'quasar/wrappers'
import { LocalStorage, Notify } from 'quasar'
import axios from 'axios'

const protocol = LocalStorage.getItem('protocol') || 'http:'
const hostname = LocalStorage.getItem('hostname') || 'localhost'

const api = axios.create({
  baseURL: `${protocol}//${hostname}:8081`,
  withCredentials: true,
  headers: { 'Content-Type': 'application/json' },
})

// Read the token on every request so it is never stale after login/logout
api.interceptors.request.use((config) => {
  config.headers.Authorization = `Bearer ${LocalStorage.getItem('Bearer') || ''}`
  return config
})

export default boot(({ app, router }) => {
  api.interceptors.response.use(
    (response) => response,
    (error) => {
      if (error.response?.status === 401) {
        LocalStorage.remove('Bearer')
        // Redirect only once a /login route exists
        const login = router.resolve('/login')
        if (login.matched.some((r) => r.path === '/login')) router.push('/login')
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
      Notify.create({
        type: 'negative',
        message: error.response?.data?.message || error.message,
      })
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
