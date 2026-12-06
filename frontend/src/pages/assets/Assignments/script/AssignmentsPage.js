import { computed, defineComponent, onMounted, reactive, ref } from 'vue'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import { saveRecord, useServerTable } from '@/composables/useServerTable'

const CONDITIONS = [
  { value: 'new', label: 'New' },
  { value: 'good', label: 'Good' },
  { value: 'fair', label: 'Fair' },
  { value: 'poor', label: 'Poor' },
  { value: 'damaged', label: 'Damaged' },
]

const formatDate = (v) =>
  v ? new Date(v.replace(' ', 'T')).toLocaleDateString('en-PH', { dateStyle: 'medium' }) : '—'

const formatDateTime = (v) =>
  v
    ? new Date(v.replace(' ', 'T')).toLocaleString('en-PH', {
        dateStyle: 'medium',
        timeStyle: 'short',
      })
    : '—'

const localToday = () => {
  const d = new Date()
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

export default defineComponent({
  name: 'AssignmentsPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canProcess = computed(() => auth.can('assignment.process'))
    const today = localToday()

    const stateOptions = [
      { label: 'Currently assigned', value: 'active' },
      { label: 'Overdue', value: 'overdue' },
      { label: 'Returned', value: 'returned' },
    ]
    const stateMeta = (row) => {
      if (row.returned_at) return { label: 'Returned', color: 'grey' }
      if (Number(row.is_overdue)) return { label: 'Overdue', color: 'negative' }
      return { label: 'Assigned', color: 'primary' }
    }

    const columns = [
      { name: 'asset_code', label: 'Asset', field: 'asset_code', align: 'left', sortable: true },
      {
        name: 'employee_name',
        label: 'Employee',
        field: 'employee_name',
        align: 'left',
        sortable: true,
      },
      {
        name: 'assigned_at',
        label: 'Assigned',
        field: (r) => formatDate(r.assigned_at),
        align: 'left',
        sortable: true,
      },
      {
        name: 'expected_return',
        label: 'Due back',
        field: (r) => formatDate(r.expected_return),
        align: 'left',
        sortable: true,
      },
      { name: 'state', label: 'Status', field: 'returned_at', align: 'center' },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    const summaryCards = [
      { label: 'Currently assigned', key: 'active', value: 'active' },
      { label: 'Overdue', key: 'overdue', value: 'overdue', class: 'text-negative' },
      { label: 'Returned', key: 'returned', value: 'returned' },
    ]
    const summary = ref({})

    const loadSummary = async () => {
      try {
        const { data } = await api.get('assignments', { params: { summary: 1 } })
        summary.value = data.data
      } catch {
        /* the cards are optional; the table reports real errors */
      }
    }

    const filters = reactive({ search: '', state: 'active' })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'assignments',
      filters,
      'assigned_at',
      true,
    )
    const reloadAll = () => {
      reload()
      loadSummary()
    }

    // Assign
    const saving = ref(false)
    const assignDialog = ref(false)
    const blank = () => ({ asset_id: null, employee_id: null, expected_return: '', remarks: '' })
    const form = reactive(blank())
    const errors = reactive({})
    const assets = ref([])
    const employees = ref([])
    const assetChoices = ref([])
    const employeeChoices = ref([])

    const narrow = (list, text) => {
      const needle = (text || '').toLowerCase()
      return needle ? list.filter((o) => o.label.toLowerCase().includes(needle)) : list
    }
    const filterAssets = (text, update) =>
      update(() => (assetChoices.value = narrow(assets.value, text)))
    const filterEmployees = (text, update) =>
      update(() => (employeeChoices.value = narrow(employees.value, text)))

    const openAssign = async () => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank())

      try {
        const { data } = await api.get('assignments', { params: { assignable: 1 } })
        assets.value = data.data.assets.map((a) => ({
          id: a.id,
          label: `${a.asset_code} · ${a.asset_name}`,
        }))
        employees.value = data.data.employees.map((e) => ({
          id: e.id,
          label: `${e.employee_name} (${e.employee_no})`,
        }))
        assetChoices.value = assets.value
        employeeChoices.value = employees.value
        assignDialog.value = true
      } catch (e) {
        if (!e.sessionExpired) {
          $q.notify({ type: 'negative', message: e.response?.data?.message || e.message })
        }
      }
    }

    const onAssign = async () => {
      saving.value = true
      const saved = await saveRecord('assignments', null, { ...form }, errors)
      saving.value = false

      if (saved) {
        assignDialog.value = false
        reloadAll()
      }
    }

    // Return
    const returnDialog = ref(false)
    const target = ref(null)
    const returnForm = reactive({ return_condition: 'good', return_remarks: '' })
    const returnErrors = reactive({})

    const openReturn = (row) => {
      Object.keys(returnErrors).forEach((k) => delete returnErrors[k])
      Object.assign(returnForm, { return_condition: 'good', return_remarks: '' })
      target.value = row
      returnDialog.value = true
    }

    const onReturn = async () => {
      saving.value = true
      const saved = await saveRecord(
        'assignments',
        target.value.id,
        { ...returnForm },
        returnErrors,
      )
      saving.value = false

      if (saved) {
        returnDialog.value = false
        reloadAll()
      }
    }

    // Details
    const detailDialog = ref(false)
    const detail = ref(null)
    const conditionLabel = (v) => CONDITIONS.find((c) => c.value === v)?.label || '—'

    const detailFields = computed(() => {
      const a = detail.value
      if (!a) return []

      return [
        { label: 'Employee no.', value: a.employee_no },
        { label: 'Department', value: a.department_name || '—' },
        { label: 'Assigned', value: formatDateTime(a.assigned_at) },
        { label: 'Assigned by', value: a.assigned_by || '—' },
        { label: 'Due back', value: formatDate(a.expected_return) },
        { label: 'Remarks', value: a.remarks || '—' },
        { label: 'Returned', value: formatDateTime(a.returned_at) },
        { label: 'Received by', value: a.received_by || '—' },
        { label: 'Condition on return', value: conditionLabel(a.return_condition) },
        { label: 'Return remarks', value: a.return_remarks || '—' },
      ]
    })

    const openDetail = (row) => {
      detail.value = row
      detailDialog.value = true
    }

    onMounted(() => {
      reloadAll()
    })

    return {
      canProcess,
      today,
      stateOptions,
      stateMeta,
      conditionOptions: CONDITIONS,
      columns,
      summaryCards,
      summary,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      saving,
      assignDialog,
      form,
      errors,
      assetChoices,
      employeeChoices,
      filterAssets,
      filterEmployees,
      openAssign,
      onAssign,
      returnDialog,
      target,
      returnForm,
      returnErrors,
      openReturn,
      onReturn,
      detailDialog,
      detail,
      detailFields,
      openDetail,
      formatDate,
    }
  },
})
