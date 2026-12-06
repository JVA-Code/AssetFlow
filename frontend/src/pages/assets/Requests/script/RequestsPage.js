import { computed, defineComponent, onMounted, reactive, ref } from 'vue'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import {
  confirmAction,
  fetchOptions,
  saveRecord,
  useServerTable,
} from '@/composables/useServerTable'

const STATUS = {
  pending: { label: 'Pending', color: 'orange-8' },
  approved: { label: 'Approved', color: 'primary' },
  fulfilled: { label: 'Fulfilled', color: 'positive' },
  rejected: { label: 'Rejected', color: 'negative' },
  cancelled: { label: 'Cancelled', color: 'grey' },
}

const TYPES = [
  { value: 'asset', label: 'Asset' },
  { value: 'supply', label: 'Supply' },
]

const formatDate = (v) =>
  v ? new Date(v.replace(' ', 'T')).toLocaleDateString('en-PH', { dateStyle: 'medium' }) : '—'

const localToday = () => {
  const d = new Date()
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

export default defineComponent({
  name: 'RequestsPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const today = localToday()

    const canCreate = computed(() => auth.can('request.create'))
    const canApprove = computed(() => auth.can('request.approve'))
    const canFulfill = computed(() => auth.can('request.fulfill'))
    // Admins file on behalf of an employee; everyone else files for themselves
    const canFileForOthers = computed(
      () => auth.user?.data_scope === 'all' && auth.can('employee.view'),
    )
    const myEmployeeId = computed(() => auth.user?.employee_id || null)

    const isOwn = (row) => !!myEmployeeId.value && row.requester_employee_id === myEmployeeId.value
    const isLive = (row) => ['pending', 'approved'].includes(row.status)
    const filedByMe = (row) => isOwn(row) || Number(row.filed_by_id) === Number(auth.user?.id)
    const canApproveRow = (row) => canApprove.value && row.status === 'pending' && !filedByMe(row)
    const canFulfillRow = (row) => canFulfill.value && row.status === 'approved'
    const canCancelRow = (row) =>
      canCreate.value && isLive(row) && (isOwn(row) || auth.user?.data_scope === 'all')

    const typeLabel = (v) => TYPES.find((t) => t.value === v)?.label || v
    const statusOptions = Object.entries(STATUS).map(([value, m]) => ({ value, label: m.label }))
    const statusMeta = (row) => {
      if (Number(row.is_overdue))
        return { label: `${STATUS[row.status].label} · overdue`, color: 'negative' }
      return STATUS[row.status] || { label: row.status, color: 'grey' }
    }
    const whatText = (row) =>
      row.request_type === 'asset'
        ? `${row.category_name} (1 unit)`
        : `${row.item_name} × ${row.quantity} ${row.unit}`

    const columns = [
      { name: 'request_no', label: 'Request', field: 'request_no', align: 'left', sortable: true },
      {
        name: 'requester_name',
        label: 'Requester',
        field: 'requester_name',
        align: 'left',
        sortable: true,
      },
      { name: 'purpose', label: 'Purpose', field: 'purpose', align: 'left' },
      {
        name: 'needed_by',
        label: 'Needed by',
        field: (r) => formatDate(r.needed_by),
        align: 'left',
        sortable: true,
      },
      { name: 'status', label: 'Status', field: 'status', align: 'center', sortable: true },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    const summaryCards = [
      { label: 'Pending approval', key: 'pending', value: 'pending' },
      { label: 'Approved, to fulfil', key: 'approved', value: 'approved' },
      { label: 'Fulfilled', key: 'fulfilled', value: 'fulfilled' },
      { label: 'Rejected', key: 'rejected', value: 'rejected' },
    ]
    const summary = ref({})

    const loadSummary = async () => {
      try {
        const { data } = await api.get('requests', { params: { summary: 1 } })
        summary.value = data.data
      } catch {
        /* the cards are optional; the table reports real errors */
      }
    }

    const filters = reactive({ search: '', status: null, request_type: null })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'requests',
      filters,
      'created_at',
      true,
    )
    const reloadAll = () => {
      reload()
      loadSummary()
    }

    const saving = ref(false)
    const target = ref(null)

    // New request
    const blank = () => ({
      request_type: 'asset',
      employee_id: null,
      category_id: null,
      item_id: null,
      quantity: 1,
      purpose: '',
      needed_by: '',
    })
    const dialog = ref(false)
    const form = reactive(blank())
    const errors = reactive({})
    const categories = ref([])
    const items = ref([])
    const employees = ref([])
    const itemChoices = ref([])
    const employeeChoices = ref([])

    const narrow = (list, text) => {
      const needle = (text || '').toLowerCase()
      return needle ? list.filter((o) => o.label.toLowerCase().includes(needle)) : list
    }
    const filterItems = (text, update) =>
      update(() => (itemChoices.value = narrow(items.value, text)))
    const filterEmployees = (text, update) =>
      update(() => (employeeChoices.value = narrow(employees.value, text)))

    const openForm = async () => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank())

      try {
        const { data } = await api.get('requests', { params: { options: 1 } })
        categories.value = data.data.categories
        items.value = data.data.items.map((i) => ({
          id: i.id,
          label: `${i.item_code} · ${i.item_name} (${i.unit})`,
        }))
        itemChoices.value = items.value

        if (canFileForOthers.value) {
          const list = await fetchOptions('employees')
          employees.value = list.map((e) => ({
            id: e.id,
            label: `${e.full_name} (${e.employee_no})`,
          }))
          employeeChoices.value = employees.value
        }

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
        request_type: form.request_type,
        purpose: form.purpose,
        needed_by: form.needed_by,
      }

      if (form.request_type === 'asset') payload.category_id = form.category_id
      else Object.assign(payload, { item_id: form.item_id, quantity: form.quantity })

      if (canFileForOthers.value) payload.employee_id = form.employee_id

      const saved = await saveRecord('requests', null, payload, errors)
      saving.value = false

      if (saved) {
        dialog.value = false
        reloadAll()
      }
    }

    // Actions on an existing request
    const act = async (row, action, extra = {}, errs = reactive({})) => {
      const saved = await saveRecord('requests', row.id, { action, ...extra }, errs)

      if (saved) reloadAll()

      return saved
    }

    const onApprove = async (row) => {
      const ok = await confirmAction($q, {
        title: 'Approve request',
        message: `Approve ${row.request_no}: {bold} for ${row.requester_name}?`,
        bold: whatText(row),
        okLabel: 'Approve',
        color: 'positive',
      })
      if (ok) await act(row, 'approve')
    }

    const onCancel = async (row) => {
      const ok = await confirmAction($q, {
        title: 'Cancel request',
        message: `Cancel ${row.request_no}?`,
        okLabel: 'Cancel request',
        color: 'negative',
      })
      if (ok) await act(row, 'cancel')
    }

    const rejectDialog = ref(false)
    const rejectForm = reactive({ remarks: '' })
    const rejectErrors = reactive({})

    const openReject = (row) => {
      Object.keys(rejectErrors).forEach((k) => delete rejectErrors[k])
      rejectForm.remarks = ''
      target.value = row
      rejectDialog.value = true
    }

    const onReject = async () => {
      saving.value = true
      const saved = await act(target.value, 'reject', { remarks: rejectForm.remarks }, rejectErrors)
      saving.value = false
      if (saved) rejectDialog.value = false
    }

    const fulfillDialog = ref(false)
    const fulfillForm = reactive({ asset_id: null })
    const fulfillErrors = reactive({})
    const assetChoices = ref([])

    const openFulfill = async (row) => {
      Object.keys(fulfillErrors).forEach((k) => delete fulfillErrors[k])
      fulfillForm.asset_id = null
      assetChoices.value = []
      target.value = row

      if (row.request_type === 'asset') {
        try {
          const { data } = await api.get('requests', {
            params: { available_assets: 1, request_id: row.id },
          })
          assetChoices.value = data.data.map((a) => ({
            id: a.id,
            label: `${a.asset_code} · ${a.asset_name}`,
          }))
        } catch (e) {
          if (!e.sessionExpired) {
            $q.notify({ type: 'negative', message: e.response?.data?.message || e.message })
          }
          return
        }
      }

      fulfillDialog.value = true
    }

    const onFulfill = async () => {
      saving.value = true
      const extra = target.value.request_type === 'asset' ? { asset_id: fulfillForm.asset_id } : {}
      const saved = await act(target.value, 'fulfill', extra, fulfillErrors)
      saving.value = false
      if (saved) fulfillDialog.value = false
    }

    // Details
    const detailDialog = ref(false)
    const detail = ref(null)
    const detailFields = computed(() => {
      const r = detail.value
      if (!r) return []

      return [
        { label: 'Purpose', value: r.purpose },
        { label: 'Department', value: r.department_name || '—' },
        { label: 'Needed by', value: formatDate(r.needed_by) },
        { label: 'Filed on', value: formatDate(r.created_at) },
        { label: 'Decided by', value: r.decided_by || '—' },
        { label: 'Decided on', value: formatDate(r.decided_at) },
        { label: 'Decision remarks', value: r.decision_remarks || '—' },
        {
          label: 'Fulfilled',
          value: r.fulfilled_at
            ? `${formatDate(r.fulfilled_at)}${r.fulfilled_asset_code ? ` · ${r.fulfilled_asset_code}` : ''}`
            : '—',
        },
      ]
    })

    const openDetail = (row) => {
      detail.value = row
      detailDialog.value = true
    }

    onMounted(reloadAll)

    return {
      today,
      canCreate,
      canFileForOthers,
      canApproveRow,
      canFulfillRow,
      canCancelRow,
      typeOptions: TYPES,
      typeLabel,
      statusOptions,
      statusMeta,
      whatText,
      columns,
      summaryCards,
      summary,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      saving,
      target,
      dialog,
      form,
      errors,
      categories,
      itemChoices,
      employeeChoices,
      filterItems,
      filterEmployees,
      openForm,
      onSave,
      onApprove,
      onCancel,
      rejectDialog,
      rejectForm,
      rejectErrors,
      openReject,
      onReject,
      fulfillDialog,
      fulfillForm,
      fulfillErrors,
      assetChoices,
      openFulfill,
      onFulfill,
      detailDialog,
      detail,
      detailFields,
      openDetail,
    }
  },
})
