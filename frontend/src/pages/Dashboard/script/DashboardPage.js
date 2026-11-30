import { computed, defineComponent } from 'vue'
import { date } from 'quasar'
import { useAuthStore } from '@/stores/auth'

export default defineComponent({
  name: 'DashboardPage',

  setup() {
    const auth = useAuthStore()

    const firstName = computed(() => (auth.user?.full_name || '').split(' ')[0])
    const today = date.formatDate(Date.now(), 'dddd, MMMM D, YYYY')

    const scopeLabel = computed(
      () =>
        ({
          all: 'Organization-wide access',
          department: 'Department access',
          self: 'Personal access',
        })[auth.user?.data_scope] || '',
    )

    // Placeholder values until the asset modules are built
    const cards = [
      { label: 'Total Assets', value: '—', icon: 'inventory_2', color: 'primary' },
      { label: 'Assigned', value: '—', icon: 'assignment_ind', color: 'teal' },
      { label: 'Under Maintenance', value: '—', icon: 'build', color: 'orange' },
      { label: 'Pending Requests', value: '—', icon: 'pending_actions', color: 'purple' },
    ]

    return {
      auth,
      firstName,
      today,
      scopeLabel,
      cards,
    }
  },
})
