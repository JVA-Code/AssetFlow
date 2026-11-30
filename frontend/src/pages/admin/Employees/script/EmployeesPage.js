import { computed, defineComponent, onMounted, reactive, ref } from 'vue'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import {
  archiveRecord,
  fetchOptions,
  saveRecord,
  useServerTable,
} from '@/composables/useServerTable'

export default defineComponent({
  name: 'EmployeesPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canManage = computed(() => auth.can('employee.manage'))
    const canViewDepartments = computed(() => auth.can('department.view'))

    const STATUS = {
      active: { label: 'Active', color: 'positive' },
      on_leave: { label: 'On Leave', color: 'warning' },
      resigned: { label: 'Resigned', color: 'grey' },
      retired: { label: 'Retired', color: 'blue-grey' },
      terminated: { label: 'Terminated', color: 'negative' },
    }
    const statusOptions = Object.entries(STATUS).map(([value, s]) => ({ value, label: s.label }))
    const statusMeta = (v) => STATUS[v] || { label: v, color: 'grey' }

    const columns = [
      {
        name: 'employee_no',
        label: 'Employee No.',
        field: 'employee_no',
        align: 'left',
        sortable: true,
      },
      { name: 'full_name', label: 'Name', field: 'full_name', align: 'left', sortable: true },
      {
        name: 'position',
        label: 'Position',
        field: (r) => r.position || '—',
        align: 'left',
        sortable: true,
      },
      {
        name: 'department_name',
        label: 'Department',
        field: (r) => r.department_name || '—',
        align: 'left',
        sortable: true,
      },
      {
        name: 'location_name',
        label: 'Location',
        field: (r) => r.location_name || '—',
        align: 'left',
        sortable: true,
      },
      {
        name: 'employment_status',
        label: 'Status',
        field: 'employment_status',
        align: 'center',
        sortable: true,
      },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    const filters = reactive({
      search: '',
      department_id: null,
      location_id: null,
      employment_status: null,
    })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'employees',
      filters,
      'full_name',
    )

    const departments = ref([])
    const locations = ref([])

    // Form
    const FIELDS = [
      'employee_no',
      'first_name',
      'middle_name',
      'last_name',
      'suffix',
      'email',
      'contact_no',
      'position',
      'department_id',
      'location_id',
      'employment_status',
    ]
    const blank = () => ({
      id: null,
      employee_no: '',
      first_name: '',
      middle_name: '',
      last_name: '',
      suffix: '',
      email: '',
      contact_no: '',
      position: '',
      department_id: null,
      location_id: null,
      employment_status: 'active',
    })
    const dialog = ref(false)
    const saving = ref(false)
    const form = reactive(blank())
    const errors = reactive({})

    // Show shared locations plus those belonging to the selected department
    const formLocations = computed(() =>
      locations.value.filter(
        (l) => !l.department_id || !form.department_id || l.department_id === form.department_id,
      ),
    )

    const openForm = (row = null) => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank(), row || {})
      dialog.value = true
    }

    const onSave = async () => {
      saving.value = true
      const payload = Object.fromEntries(FIELDS.map((f) => [f, form[f]]))
      const saved = await saveRecord('employees', form.id, payload, errors)
      saving.value = false

      if (saved) {
        dialog.value = false
        reload()
      }
    }

    const onArchive = async (row) => {
      if (await archiveRecord($q, 'employees', row.id, row.full_name)) reload()
    }

    onMounted(async () => {
      reload()
      const [depts, locs] = await Promise.all([
        canViewDepartments.value ? fetchOptions('departments') : [],
        auth.can('location.view') ? fetchOptions('locations') : [],
      ])
      departments.value = depts
      locations.value = locs
    })

    return {
      canManage,
      canViewDepartments,
      statusOptions,
      statusMeta,
      columns,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      departments,
      locations,
      dialog,
      saving,
      form,
      errors,
      formLocations,
      openForm,
      onSave,
      onArchive,
    }
  },
})
