import { computed, defineComponent, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { recentScans } from '@/utils/recent'
import { server } from '@/utils/server'

export default defineComponent({
  name: 'AccountPage',

  setup() {
    const auth = useAuthStore()
    const router = useRouter()
    const loading = ref(false)

    const user = computed(() => auth.user)
    const serverUrl = server.get()
    const initials = computed(() =>
      (user.value?.full_name || user.value?.username || '?')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0].toUpperCase())
        .join(''),
    )

    const onLogout = async () => {
      loading.value = true
      await auth.logout()
      recentScans.clear()
      router.replace({ name: 'login' })
    }

    return { user, serverUrl, initials, loading, onLogout }
  },
})
