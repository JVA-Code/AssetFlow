import { computed, defineComponent, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '@/boot/axios'
import { recentScans } from '@/utils/recent'
import { conditionMeta, formatDate, formatDateTime, statusMeta } from '@/config/assetMeta'

export default defineComponent({
  name: 'AssetDetailPage',

  setup() {
    const route = useRoute()

    const code = computed(() =>
      String(route.params.code || '')
        .trim()
        .toUpperCase(),
    )
    const asset = ref(null)
    const loading = ref(false)
    const notFound = ref(false)
    const error = ref('')

    const load = async () => {
      loading.value = true
      notFound.value = false
      error.value = ''

      try {
        const { data } = await api.get('assets', { params: { code: code.value } })
        asset.value = data.data
        recentScans.add(data.data)
      } catch (e) {
        asset.value = null

        if (e.sessionExpired) return
        if (e.response?.status === 404) notFound.value = true
        else error.value = errorMessage(e)
      } finally {
        loading.value = false
      }
    }

    // Pull-to-refresh hands us a done() to call when finished
    const onRefresh = async (done) => {
      await load()
      done()
    }

    const fields = computed(() => {
      const a = asset.value
      if (!a) return []

      return [
        { label: 'Brand / model', value: [a.brand, a.model].filter(Boolean).join(' ') || '—' },
        { label: 'Serial no.', value: a.serial_no || '—' },
        { label: 'Location', value: a.location_name || '—' },
        { label: 'Department', value: a.department_name || '—' },
        { label: 'Custodian', value: a.custodian_name || '—' },
        { label: 'Purchased', value: formatDate(a.purchase_date) },
        { label: 'Warranty until', value: formatDate(a.warranty_expiry) },
      ]
    })

    watch(code, load)
    onMounted(load)

    return {
      code,
      asset,
      loading,
      notFound,
      error,
      fields,
      load,
      onRefresh,
      statusMeta,
      conditionMeta,
      formatDateTime,
    }
  },
})
