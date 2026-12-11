import { defineComponent, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { api, errorMessage } from '@/boot/axios'
import { statusMeta } from '@/config/assetMeta'

const PAGE_SIZE = 20

export default defineComponent({
  name: 'AssetsPage',

  setup() {
    const $q = useQuasar()
    const router = useRouter()

    const search = ref('')
    const rows = ref([])
    const total = ref(0)
    const page = ref(1)
    const loading = ref(false)

    const load = async (reset) => {
      if (reset) {
        page.value = 1
        rows.value = []
      }

      loading.value = true

      try {
        const { data } = await api.get('assets', {
          params: {
            page: page.value,
            rows_per_page: PAGE_SIZE,
            sort_by: 'asset_code',
            descending: false,
            search: search.value || undefined,
          },
        })

        rows.value = [...rows.value, ...data.data.rows]
        total.value = data.data.total
      } catch (e) {
        if (!e.sessionExpired) $q.notify({ type: 'negative', message: errorMessage(e) })
      } finally {
        loading.value = false
      }
    }

    const loadMore = () => {
      page.value += 1
      load(false)
    }

    const open = (asset) => router.push({ name: 'asset', params: { code: asset.asset_code } })

    watch(search, () => load(true))
    onMounted(() => load(true))

    return { search, rows, total, loading, loadMore, open, statusMeta }
  },
})
