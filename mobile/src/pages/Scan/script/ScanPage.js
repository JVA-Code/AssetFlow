import { defineComponent, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { canScan, scanQr } from '@/utils/scanner'
import { recentScans } from '@/utils/recent'

export default defineComponent({
  name: 'ScanPage',

  setup() {
    const $q = useQuasar()
    const router = useRouter()

    const scannable = canScan()
    const scanning = ref(false)
    const code = ref('')
    const recent = ref(recentScans.list())

    const openCode = (value) => {
      const clean = String(value || '').trim()
      if (clean) router.push({ name: 'asset', params: { code: clean } })
    }

    const onScan = async () => {
      scanning.value = true

      try {
        const scanned = await scanQr()
        if (scanned) openCode(scanned)
      } catch (e) {
        $q.notify({ type: 'negative', message: e.message || 'Scanning failed.' })
      } finally {
        scanning.value = false
      }
    }

    const clearRecent = () => {
      recentScans.clear()
      recent.value = []
    }

    return { scannable, scanning, code, recent, openCode, onScan, clearRecent }
  },
})
