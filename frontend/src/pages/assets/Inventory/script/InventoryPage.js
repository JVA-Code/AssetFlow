import { computed, defineComponent, onMounted, reactive, ref } from 'vue'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import {
  archiveRecord,
  fetchOptions,
  saveRecord,
  useServerTable,
} from '@/composables/useServerTable'

const MOVEMENT = {
  in: { label: 'Stock in', color: 'positive' },
  out: { label: 'Stock out', color: 'orange-8' },
  adjust: { label: 'Adjustment', color: 'blue-grey' },
}

const formatDateTime = (v) =>
  v
    ? new Date(v.replace(' ', 'T')).toLocaleString('en-PH', {
        dateStyle: 'medium',
        timeStyle: 'short',
      })
    : ''

export default defineComponent({
  name: 'InventoryPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canCreate = computed(() => auth.can('asset.create'))
    const canUpdate = computed(() => auth.can('asset.update'))
    const canArchive = computed(() => auth.can('asset.archive'))
    const canViewDepartments = computed(() => auth.can('department.view'))
    const canViewLocations = computed(() => auth.can('location.view'))

    const movementMeta = (v) => MOVEMENT[v] || { label: v, color: 'grey' }
    const movementOptions = Object.entries(MOVEMENT).map(([value, m]) => ({
      value,
      label: m.label,
    }))

    const stockMeta = (row) => {
      const qty = Number(row.on_hand)
      if (qty <= 0) return { label: 'Out of stock', color: 'negative' }
      if (qty <= Number(row.reorder_level)) return { label: 'Low stock', color: 'orange-8' }
      return { label: 'In stock', color: 'positive' }
    }

    const stockOptions = [
      { label: 'In stock', value: 'ok' },
      { label: 'Low stock', value: 'low' },
      { label: 'Out of stock', value: 'out' },
    ]

    const columns = [
      { name: 'item_code', label: 'Code', field: 'item_code', align: 'left', sortable: true },
      { name: 'item_name', label: 'Item', field: 'item_name', align: 'left', sortable: true },
      {
        name: 'category_name',
        label: 'Category',
        field: (r) => r.category_name || '—',
        align: 'left',
        sortable: true,
      },
      { name: 'on_hand', label: 'On hand', field: 'on_hand', align: 'right', sortable: true },
      {
        name: 'reorder_level',
        label: 'Reorder at',
        field: 'reorder_level',
        align: 'right',
        sortable: true,
      },
      { name: 'level', label: 'Status', field: 'on_hand', align: 'center' },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    const summaryCards = [
      { label: 'Items', key: 'total', value: '' },
      { label: 'Low stock', key: 'low', value: 'low' },
      { label: 'Out of stock', key: 'out', value: 'out' },
    ]
    const summary = ref({})

    const loadSummary = async () => {
      try {
        const { data } = await api.get('inventoryItems', { params: { summary: 1 } })
        summary.value = data.data
      } catch {
        /* the cards are optional; the table reports real errors */
      }
    }

    const filters = reactive({ search: '', category_id: null, stock: null })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'inventoryItems',
      filters,
      'item_name',
    )
    const reloadAll = () => {
      reload()
      loadSummary()
    }

    const categories = ref([])
    const departments = ref([])
    const locations = ref([])

    // Item form
    const blank = () => ({
      id: null,
      item_code: '',
      item_name: '',
      category_id: null,
      unit: 'pcs',
      reorder_level: 0,
      location_id: null,
      description: '',
    })
    const dialog = ref(false)
    const saving = ref(false)
    const form = reactive(blank())
    const errors = reactive({})

    const openForm = (row = null) => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank(), row || {})
      if (form.description === null) form.description = ''
      dialog.value = true
    }

    const onSave = async () => {
      saving.value = true
      const payload = {
        item_name: form.item_name,
        category_id: form.category_id,
        unit: form.unit,
        reorder_level: form.reorder_level,
        location_id: form.location_id,
        description: form.description,
      }
      const saved = await saveRecord('inventoryItems', form.id, payload, errors)
      saving.value = false

      if (saved) {
        dialog.value = false
        reloadAll()
      }
    }

    const onArchive = async (row) => {
      if (await archiveRecord($q, 'inventoryItems', row.id, `${row.item_code} ${row.item_name}`)) {
        reloadAll()
      }
    }

    // Stock movement
    const blankStock = () => ({
      movement_type: 'in',
      quantity: '',
      unit_cost: '',
      department_id: null,
      reference_no: '',
      remarks: '',
    })
    const stockDialog = ref(false)
    const stockSaving = ref(false)
    const stockItem = ref(null)
    const stock = reactive(blankStock())
    const stockErrors = reactive({})

    const openStock = (row) => {
      Object.keys(stockErrors).forEach((k) => delete stockErrors[k])
      Object.assign(stock, blankStock())
      stockItem.value = row
      stockDialog.value = true
    }

    const onStockSave = async () => {
      stockSaving.value = true
      const payload = { ...stock, item_id: stockItem.value.id }
      const saved = await saveRecord('stockMovements', null, payload, stockErrors)
      stockSaving.value = false

      if (saved) {
        stockDialog.value = false
        reloadAll()
      }
    }

    // History
    const historyDialog = ref(false)
    const historyItem = ref(null)
    const history = ref([])
    const historyLoading = ref(false)
    const historyColumns = [
      {
        name: 'created_at',
        label: 'Date',
        field: (r) => formatDateTime(r.created_at),
        align: 'left',
      },
      { name: 'movement_type', label: 'Type', field: 'movement_type', align: 'center' },
      { name: 'quantity', label: 'Qty', field: 'quantity', align: 'right' },
      { name: 'details', label: 'Details', field: 'remarks', align: 'left' },
      { name: 'created_by', label: 'By', field: (r) => r.created_by || '—', align: 'left' },
    ]

    const openHistory = async (row) => {
      historyItem.value = row
      history.value = []
      historyDialog.value = true
      historyLoading.value = true
      try {
        const { data } = await api.get('stockMovements', {
          params: { item_id: row.id, rows_per_page: 100 },
        })
        history.value = data.data.rows
      } catch (e) {
        if (!e.sessionExpired) {
          $q.notify({ type: 'negative', message: e.response?.data?.message || e.message })
        }
      } finally {
        historyLoading.value = false
      }
    }

    onMounted(async () => {
      reloadAll()

      const [cats, depts, locs] = await Promise.all([
        fetchOptions('assetCategories'),
        canViewDepartments.value ? fetchOptions('departments') : [],
        canViewLocations.value ? fetchOptions('locations') : [],
      ])
      categories.value = cats
      departments.value = depts
      locations.value = locs
    })

    return {
      canCreate,
      canUpdate,
      canArchive,
      canViewDepartments,
      canViewLocations,
      movementMeta,
      movementOptions,
      stockMeta,
      stockOptions,
      columns,
      summaryCards,
      summary,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      categories,
      departments,
      locations,
      dialog,
      saving,
      form,
      errors,
      openForm,
      onSave,
      onArchive,
      stockDialog,
      stockSaving,
      stockItem,
      stock,
      stockErrors,
      openStock,
      onStockSave,
      historyDialog,
      historyItem,
      history,
      historyLoading,
      historyColumns,
      openHistory,
    }
  },
})
