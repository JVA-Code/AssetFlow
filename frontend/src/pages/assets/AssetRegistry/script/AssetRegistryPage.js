import { computed, defineComponent, onMounted, reactive, ref, watch } from 'vue'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import { printQrLabels } from '@/utils/qrLabels'
import {
  archiveRecord,
  fetchOptions,
  saveRecord,
  useServerTable,
} from '@/composables/useServerTable'

const STATUS = {
  available: { label: 'Available', color: 'positive' },
  assigned: { label: 'Assigned', color: 'primary' },
  under_maintenance: { label: 'Under Maintenance', color: 'orange-8' },
  lost: { label: 'Lost', color: 'negative' },
  disposed: { label: 'Disposed', color: 'grey' },
}

const CONDITION = {
  new: { label: 'New', color: 'teal' },
  good: { label: 'Good', color: 'positive' },
  fair: { label: 'Fair', color: 'amber-8' },
  poor: { label: 'Poor', color: 'deep-orange' },
  damaged: { label: 'Damaged', color: 'negative' },
}

const toOptions = (map) => Object.entries(map).map(([value, m]) => ({ value, label: m.label }))

const formatMoney = (v) =>
  v === null || v === undefined
    ? '—'
    : new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(v)

const formatDate = (v) =>
  v ? new Date(`${v}T00:00:00`).toLocaleDateString('en-PH', { dateStyle: 'medium' }) : '—'

const formatDateTime = (v) =>
  v
    ? new Date(v.replace(' ', 'T')).toLocaleString('en-PH', {
        dateStyle: 'medium',
        timeStyle: 'short',
      })
    : ''

export default defineComponent({
  name: 'AssetRegistryPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canCreate = computed(() => auth.can('asset.create'))
    const canUpdate = computed(() => auth.can('asset.update'))
    const canArchive = computed(() => auth.can('asset.archive'))
    const canViewDepartments = computed(() => auth.can('department.view'))
    const canViewLocations = computed(() => auth.can('location.view'))

    const statusMeta = (v) => STATUS[v] || { label: v, color: 'grey' }
    const conditionMeta = (v) => CONDITION[v] || { label: v, color: 'grey' }
    const statusOptions = toOptions(STATUS)
    const conditionOptions = toOptions(CONDITION)
    // Assigned / disposed are set by their own modules, not by hand
    const manualStatusOptions = statusOptions.filter((s) =>
      ['available', 'under_maintenance', 'lost'].includes(s.value),
    )

    const columns = [
      { name: 'asset_code', label: 'Code', field: 'asset_code', align: 'left', sortable: true },
      { name: 'asset_name', label: 'Asset', field: 'asset_name', align: 'left', sortable: true },
      {
        name: 'category_name',
        label: 'Category',
        field: 'category_name',
        align: 'left',
        sortable: true,
      },
      { name: 'place', label: 'Location', field: 'location_name', align: 'left' },
      {
        name: 'condition_status',
        label: 'Condition',
        field: 'condition_status',
        align: 'center',
        sortable: true,
      },
      { name: 'status', label: 'Status', field: 'status', align: 'center', sortable: true },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    // Status cards double as quick filters
    const summaryCards = [
      { label: 'All assets', key: 'total', value: '' },
      ...Object.entries(STATUS).map(([value, m]) => ({ label: m.label, key: value, value })),
    ]
    const summary = ref({})

    const loadSummary = async () => {
      try {
        const { data } = await api.get('assets', { params: { summary: 1 } })
        summary.value = data.data
      } catch {
        /* the cards are optional; the table reports real errors */
      }
    }

    const filters = reactive({
      search: '',
      category_id: null,
      department_id: null,
      status: null,
      condition_status: null,
    })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'assets',
      filters,
      'created_at',
      true,
    )
    const reloadAll = () => {
      reload()
      loadSummary()
    }

    const categories = ref([])
    const departments = ref([])
    const locations = ref([])

    // Form
    const FIELDS = [
      'category_id',
      'asset_name',
      'brand',
      'model',
      'serial_no',
      'description',
      'purchase_date',
      'purchase_cost',
      'supplier',
      'warranty_expiry',
      'condition_status',
      'department_id',
      'location_id',
    ]
    const blank = () => ({
      id: null,
      asset_code: '',
      category_id: null,
      asset_name: '',
      brand: '',
      model: '',
      serial_no: '',
      description: '',
      purchase_date: '',
      purchase_cost: '',
      supplier: '',
      warranty_expiry: '',
      condition_status: 'new',
      department_id: null,
      location_id: null,
      status: 'available',
      remarks: '',
    })
    const dialog = ref(false)
    const saving = ref(false)
    const form = reactive(blank())
    const errors = reactive({})
    const originalStatus = ref('available')

    const statusChanged = computed(() => !!form.id && form.status !== originalStatus.value)
    const statusLocked = computed(() => ['assigned', 'disposed'].includes(originalStatus.value))
    const statusLockedHint = computed(() =>
      originalStatus.value === 'assigned'
        ? 'Assigned. Return the asset to change its status'
        : 'Disposed assets cannot be changed',
    )

    // Shared locations plus those of the chosen department
    const formLocations = computed(() =>
      locations.value.filter(
        (l) => !l.department_id || !form.department_id || l.department_id === form.department_id,
      ),
    )

    // A location tied to another department can't stay selected
    watch(
      () => form.department_id,
      () => {
        const loc = locations.value.find((l) => l.id === form.location_id)
        if (loc?.department_id && form.department_id && loc.department_id !== form.department_id) {
          form.location_id = null
        }
      },
    )

    const openForm = (row = null) => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank(), row ? { ...row, remarks: '' } : {})

      // Nullable columns arrive as null; inputs want empty strings
      ;[
        'brand',
        'model',
        'serial_no',
        'description',
        'supplier',
        'purchase_date',
        'warranty_expiry',
      ]
        .filter((k) => form[k] === null)
        .forEach((k) => (form[k] = ''))
      if (form.purchase_cost === null) form.purchase_cost = ''

      originalStatus.value = form.status
      dialog.value = true
    }

    const onSave = async () => {
      saving.value = true
      const payload = Object.fromEntries(FIELDS.map((f) => [f, form[f]]))

      if (form.id) {
        payload.status = form.status
        payload.remarks = form.remarks
      }

      const saved = await saveRecord('assets', form.id, payload, errors)
      saving.value = false

      if (saved) {
        dialog.value = false
        reloadAll()
      }
    }

    const onArchive = async (row) => {
      if (await archiveRecord($q, 'assets', row.id, `${row.asset_code} ${row.asset_name}`)) {
        reloadAll()
      }
    }

    // Details
    const selected = ref([])

    const printLabels = async (list) => {
      try {
        await printQrLabels(list)
      } catch (e) {
        $q.notify({ type: 'negative', message: e.message })
      }
    }

    const detailDialog = ref(false)
    const detail = ref(null)

    const detailFields = computed(() => {
      const a = detail.value
      if (!a) return []

      return [
        { label: 'Brand / model', value: [a.brand, a.model].filter(Boolean).join(' ') || '—' },
        { label: 'Serial no.', value: a.serial_no || '—' },
        { label: 'Department', value: a.department_name || '—' },
        { label: 'Location', value: a.location_name || '—' },
        { label: 'Custodian', value: a.custodian_name || '—' },
        { label: 'Supplier', value: a.supplier || '—' },
        { label: 'Purchase date', value: formatDate(a.purchase_date) },
        { label: 'Purchase cost', value: formatMoney(a.purchase_cost) },
        { label: 'Warranty until', value: formatDate(a.warranty_expiry) },
      ]
    })

    const openDetail = async (row) => {
      try {
        const { data } = await api.get(`assets/${row.id}`)
        detail.value = data.data
        detailDialog.value = true
      } catch (e) {
        if (!e.sessionExpired) {
          $q.notify({ type: 'negative', message: e.response?.data?.message || e.message })
        }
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
      statusMeta,
      conditionMeta,
      statusOptions,
      conditionOptions,
      manualStatusOptions,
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
      dialog,
      saving,
      form,
      errors,
      statusChanged,
      statusLocked,
      statusLockedHint,
      formLocations,
      openForm,
      onSave,
      onArchive,
      selected,
      printLabels,
      detailDialog,
      detail,
      detailFields,
      openDetail,
      formatDateTime,
    }
  },
})
