import { computed, defineComponent } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const TABS = [
  { name: 'scan', icon: 'qr_code_scanner', label: 'Scan' },
  { name: 'assets', icon: 'inventory_2', label: 'Assets' },
  { name: 'account', icon: 'person', label: 'Account' },
]

export default defineComponent({
  name: 'MobileLayout',

  setup() {
    const route = useRoute()
    const router = useRouter()

    const title = computed(() => route.meta.title || 'AssetFlow')
    const showBack = computed(() => !!route.meta.back)

    // Back goes to where the user came from; a deep link falls back to the scan tab
    const goBack = () =>
      window.history.length > 1 ? router.back() : router.replace({ name: 'scan' })

    return { tabs: TABS, title, showBack, goBack }
  },
})
