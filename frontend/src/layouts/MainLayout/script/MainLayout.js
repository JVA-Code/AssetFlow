import { computed, defineComponent, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import menuConfig from '@/config/menu'

export default defineComponent({
  name: 'MainLayout',

  setup() {
    const auth = useAuthStore()
    const route = useRoute()
    const router = useRouter()
    const drawer = ref(false)

    const thumbStyle = {
      right: '2px',
      borderRadius: '4px',
      width: '5px',
      backgroundColor: '#1976d2',
      opacity: '0.35',
    }
    const barStyle = { right: '1px', width: '7px', opacity: '0' }

    // Only show items the user is allowed to see; drop empty groups
    const menu = computed(() =>
      menuConfig
        .map((group) => ({
          ...group,
          items: group.items.filter((item) => auth.can(item.permission)),
        }))
        .filter((group) => group.items.length),
    )

    const initials = computed(() =>
      (auth.user?.full_name || auth.user?.username || '?')
        .split(' ')
        .map((w) => w[0])
        .slice(0, 2)
        .join('')
        .toUpperCase(),
    )

    const onLogout = async () => {
      await auth.logout()
      router.replace({ name: 'login' })
    }

    return {
      auth,
      route,
      drawer,
      thumbStyle,
      barStyle,
      menu,
      initials,
      onLogout,
    }
  },
})
