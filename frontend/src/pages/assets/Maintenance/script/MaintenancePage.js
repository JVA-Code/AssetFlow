import { computed, defineComponent, onMounted, reactive, ref } from 'vue'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import { confirmAction, saveRecord, useServerTable } from '@/composables/useServerTable'

const STATUS = {
  open: { label: 'Open', color: 'blue-grey' },
  in_progress: { label: 'In progress', color: 'orange-8' },
  completed: { label: 'Completed', color: 'positive' },
  cancelled: { label: 'Cancelled', color: 'grey' },
}

const TYPES = [
  { value: 'corrective', label: 'Repair' },
  { value: 'preventive', label: 'Preventive' },
  { value: 'inspection', label: 'Inspection' },
]

const CONDITIONS = [
  { value: 'new', label: 'New' },
  { value: 'good', label: 'Good' },
  { value: 'fair', label: 'Fair' },
  { value: 'poor', label: 'Poor' },
  { value: 'damaged', label: 'Damaged' },
]

const formatMoney = (v) =>
  v === null || v === undefined
    ? '—'
    : new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(v)

const formatDate = (v) =>
  v ? new Date(v.replace(' ', 'T')).toLocaleDateString('en-PH', { dateStyle: 'medium' }) : '—'

export default defineComponent({
  name: 'MaintenancePage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canManage = computed(() => auth.can('maintenance.manage'))

    const statusOptions = Object.entries(STATUS).map(([value, m]) => ({ value, label: m.label }))
    const typeLabel = (v) => TYPES.find((t) => t.value === v)?.label || v
    const isLive = (row) => ['open', 'in_progress'].includes(row.status)
    const statusMeta = (row) => {
      if (Number(row.is_overdue)) return { label: 'Overdue', color: 'negative' }
      return STATUS[row.status] || { label: row.status, color: 'grey' }
    }

    const columns = [
      { name: 'title', label: 'Ticket', field: 'title', align: 'left', sortable: true },
      { name: 'asset_code', label: 'Asset', field: 'asset_code', align: 'left', sortable: true },
      {
        name: 'scheduled_date',
        label: 'Scheduled',
        field: (r) => formatDate(r.scheduled_date),
        align: 'left',
        sortable: true,
      },
      {
        name: 'technician',
        label: 'Technician',
        field: (r) => r.technician || '—',
        align: 'left',
      },
      {
        name: 'cost',
        label: 'Cost',
        field: (r) => formatMoney(r.cost),
        align: 'right',
        sortable: true,
      },
      { name: 'status', label: 'Status', field: 'status', align: 'center', sortable: true },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    // Cards double as quick filters. "Overdue" uses its own filter, the rest use status.
    const summaryCards = [
      { label: 'Open', key: 'open', status: 'open' },
      { label: 'In progress', key: 'in_progress', status: 'in_progress' },
      { label: 'Overdue', key: 'overdue', state: 'overdue', class: 'text-negative' },
      { label: 'Completed', key: 'completed', status: 'completed' },
    ]
    const summary = ref({})

    const loadSummary = async () => {
      try {
        const { data } = await api.get('maintenance', { params: { summary: 1 } })
        summary.value = data.data
      } catch {
        /* the cards are optional; the table reports real errors */
      }
    }

    const filters = reactive({ search: '', status: null, maintenance_type: null, state: null })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'maintenance',
      filters,
      'created_at',
      true,
    )
    const reloadAll = () => {
      reload()
      loadSummary()
    }

    const activeCard = computed(
      () =>
        summaryCards.find((c) =>
          c.state
            ? filters.state === c.state
            : filters.state === null && filters.status === c.status,
        )?.key,
    )
    const pickCard = (card) => {
      filters.state = card.state || null
      filters.status = card.status || null
    }

    // Create / edit
    const blank = () => ({
      id: null,
      ticket_no: '',
      asset_id: null,
      maintenance_type: 'corrective',
      title: '',
      description: '',
      scheduled_date: '',
      technician: '',
      cost: '',
    })
    const dialog = ref(false)
    const saving = ref(false)
    const form = reactive(blank())
    const errors = reactive({})
    const assets = ref([])
    const assetChoices = ref([])

    const filterAssets = (text, update) =>
      update(() => {
        const needle = (text || '').toLowerCase()
        assetChoices.value = needle
          ? assets.value.filter((a) => a.label.toLowerCase().includes(needle))
          : assets.value
      })

    const openForm = async (row = null) => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank(), row || {})
      ;['description', 'scheduled_date', 'technician'].forEach((k) => {
        if (form[k] === null) form[k] = ''
      })
      if (form.cost === null) form.cost = ''

      try {
        const { data } = await api.get('maintenance', { params: { assets: 1 } })
        assets.value = data.data.map((a) => ({
          id: a.id,
          label: `${a.asset_code} · ${a.asset_name}`,
        }))
        assetChoices.value = assets.value
        dialog.value = true
      } catch (e) {
        if (!e.sessionExpired) {
          $q.notify({ type: 'negative', message: e.response?.data?.message || e.message })
        }
      }
    }

    const onSave = async () => {
      saving.value = true
      const payload = {
        maintenance_type: form.maintenance_type,
        title: form.title,
        description: form.description,
        scheduled_date: form.scheduled_date,
        technician: form.technician,
      }

      if (form.id) payload.cost = form.cost
      else payload.asset_id = form.asset_id

      const saved = await saveRecord('maintenance', form.id, payload, errors)
      saving.value = false

      if (saved) {
        dialog.value = false
        reloadAll()
      }
    }

    // State changes
    const act = async (row, action, extra = {}, errs = {}) => {
      const saved = await saveRecord('maintenance', row.id, { action, ...extra }, errs)

      if (saved) reloadAll()
      else if (errs.status) $q.notify({ type: 'negative', message: errs.status })

      return saved
    }

    const onStart = async (row) => {
      const ok = await confirmAction($q, {
        title: 'Start work',
        message: `Start ${row.ticket_no}? ${row.asset_code} will be marked as {bold}.`,
        bold: 'Under Maintenance',
        okLabel: 'Start',
        color: 'positive',
      })
      if (ok) await act(row, 'start', {}, reactive({}))
    }

    const onCancel = async (row) => {
      const ok = await confirmAction($q, {
        title: 'Cancel ticket',
        message:
          row.status === 'in_progress'
            ? `Cancel ${row.ticket_no}? {bold}`
            : `Cancel ${row.ticket_no}?`,
        bold: 'The asset will go back to its earlier status.',
        okLabel: 'Cancel ticket',
        color: 'negative',
      })
      if (ok) await act(row, 'cancel')
    }

    const completeDialog = ref(false)
    const target = ref(null)
    const completeForm = reactive({ resolution: '', cost: '', asset_condition: 'good' })
    const completeErrors = reactive({})

    const openComplete = (row) => {
      Object.keys(completeErrors).forEach((k) => delete completeErrors[k])
      Object.assign(completeForm, {
        resolution: '',
        cost: row.cost ?? '',
        asset_condition: 'good',
      })
      target.value = row
      completeDialog.value = true
    }

    const onComplete = async () => {
      saving.value = true
      const saved = await act(target.value, 'complete', { ...completeForm }, completeErrors)
      saving.value = false
      if (saved) completeDialog.value = false
    }

    // Details
    const detailDialog = ref(false)
    const detail = ref(null)
    const detailFields = computed(() => {
      const t = detail.value
      if (!t) return []

      return [
        { label: 'Type', value: typeLabel(t.maintenance_type) },
        { label: 'Technician', value: t.technician || '—' },
        { label: 'Scheduled', value: formatDate(t.scheduled_date) },
        { label: 'Cost', value: formatMoney(t.cost) },
        { label: 'Started', value: formatDate(t.started_at) },
        { label: 'Completed', value: formatDate(t.completed_at) },
        { label: 'Opened by', value: t.created_by || '—' },
        { label: 'Opened on', value: formatDate(t.created_at) },
      ]
    })

    const openDetail = (row) => {
      detail.value = row
      detailDialog.value = true
    }

    onMounted(reloadAll)

    return {
      canManage,
      statusOptions,
      typeOptions: TYPES,
      conditionOptions: CONDITIONS,
      typeLabel,
      isLive,
      statusMeta,
      columns,
      summaryCards,
      summary,
      activeCard,
      pickCard,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      dialog,
      saving,
      form,
      errors,
      assetChoices,
      filterAssets,
      openForm,
      onSave,
      onStart,
      onCancel,
      completeDialog,
      target,
      completeForm,
      completeErrors,
      openComplete,
      onComplete,
      detailDialog,
      detail,
      detailFields,
      openDetail,
    }
  },
})
