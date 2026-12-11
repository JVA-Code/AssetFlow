import { defineRouter } from '#q-app'
import {
  createMemoryHistory,
  createRouter,
  createWebHashHistory,
  createWebHistory,
} from 'vue-router'

import routes from './routes.js'
import { useAuthStore } from '@/stores/auth'
import { session } from '@/utils/session'

export default defineRouter(({ store }) => {
  const createHistory = import.meta.env.QUASAR_SERVER
    ? createMemoryHistory
    : import.meta.env.QUASAR_VUE_ROUTER_MODE === 'history'
      ? createWebHistory
      : createWebHashHistory

  const Router = createRouter({
    scrollBehavior: () => ({ left: 0, top: 0 }),
    routes,

    // Leave this as is and make changes in quasar.conf.js instead!
    // quasar.conf.js -> build -> vueRouterMode
    // quasar.conf.js -> build -> publicPath
    history: createHistory(import.meta.env.QUASAR_VUE_ROUTER_BASE),
  })

  Router.beforeEach(async (to) => {
    const auth = useAuthStore(store)
    const hasToken = !!session.getAccessToken()
    const requiresAuth = to.matched.some((r) => r.meta.requiresAuth)

    // Signed-in users skip the login page
    if (to.meta.guest) return hasToken ? { name: 'scan' } : true

    if (!requiresAuth) return true
    if (!hasToken) return { name: 'login' }

    // Load the profile once per app start
    if (!auth.user) {
      try {
        await auth.fetchMe()
      } catch {
        auth.clear()
        return { name: 'login' }
      }
    }

    // A password that still has to be changed is done on the web app
    if (auth.mustChangePassword) {
      auth.clear()
      return { name: 'login' }
    }

    return true
  })

  return Router
})
