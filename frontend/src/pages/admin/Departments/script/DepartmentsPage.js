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
  name: 'DepartmentsPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canManage = computed(() => auth.can('department.manage'))

    const statusOptions = [
      { label: 'All', value: '' },
      { label: 'Active', value: 1 },
      { label: 'Inactive', value: 0 },
    ]

    const columns = [
      {
        name: 'department_code',
        label: 'Code',
        field: 'department_code',
        align: 'left',
        sortable: true,
      },
      {
        name: 'department_name',
        label: 'Name',
        field: 'department_name',
        align: 'left',
        sortable: true,
      },
      { name: 'head_name', label: 'Head', field: 'head_name', align: 'left', sortable: true },
      {
        name: 'employee_count',
        label: 'Employees',
        field: 'employee_count',
        align: 'center',
        sortable: true,
      },
      { name: 'is_active', label: 'Status', field: 'is_active', align: 'center', sortable: true },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    const filters = reactive({ search: '', is_active: '' })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'departments',
      filters,
      'department_name',
    )

    // Form
    const blank = () => ({
      id: null,
      department_code: '',
      department_name: '',
      head_employee_id: null,
      is_active: true,
    })
    const dialog = ref(false)
    const saving = ref(false)
    const form = reactive(blank())
    const errors = reactive({})

    const employees = ref([])
    const filteredEmployees = ref([])

    const filterEmployees = (val, update) => {
      update(() => {
        const needle = val.toLowerCase()
        filteredEmployees.value = employees.value.filter(
          (e) =>
            e.full_name.toLowerCase().includes(needle) ||
            e.employee_no.toLowerCase().includes(needle),
        )
      })
    }

    const openForm = async (row = null) => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank(), row ? { ...row, is_active: !!row.is_active } : {})
      dialog.value = true

      if (auth.can('employee.view')) {
        employees.value = await fetchOptions('employees')
        filteredEmployees.value = employees.value
      }
    }

    const onSave = async () => {
      saving.value = true
      const { id, department_code, department_name, head_employee_id, is_active } = form
      const saved = await saveRecord(
        'departments',
        id,
        { department_code, department_name, head_employee_id, is_active },
        errors,
      )
      saving.value = false

      if (saved) {
        dialog.value = false
        reload()
      }
    }

    const onArchive = async (row) => {
      if (await archiveRecord($q, 'departments', row.id, row.department_name)) reload()
    }

    onMounted(reload)

    return {
      canManage,
      statusOptions,
      columns,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      dialog,
      saving,
      form,
      errors,
      filteredEmployees,
      filterEmployees,
      openForm,
      onSave,
      onArchive,
    }
  },
})
