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
  name: 'LocationsPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canManage = computed(() => auth.can('location.manage'))
    const canViewDepartments = computed(() => auth.can('department.view'))

    const statusOptions = [
      { label: 'All', value: '' },
      { label: 'Active', value: 1 },
      { label: 'Inactive', value: 0 },
    ]

    const place = (row) =>
      [row.building, row.floor && `Floor ${row.floor}`, row.room && `Room ${row.room}`]
        .filter(Boolean)
        .join(', ')

    const columns = [
      {
        name: 'location_code',
        label: 'Code',
        field: 'location_code',
        align: 'left',
        sortable: true,
      },
      {
        name: 'location_name',
        label: 'Name',
        field: 'location_name',
        align: 'left',
        sortable: true,
      },
      { name: 'place', label: 'Building / Floor / Room', field: place, align: 'left' },
      {
        name: 'department_name',
        label: 'Department',
        field: 'department_name',
        align: 'left',
        sortable: true,
      },
      { name: 'employee_count', label: 'Employees', field: 'employee_count', align: 'center' },
      { name: 'is_active', label: 'Status', field: 'is_active', align: 'center', sortable: true },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    const filters = reactive({ search: '', department_id: null, is_active: '' })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'locations',
      filters,
      'location_name',
    )

    const departments = ref([])

    // Form
    const blank = () => ({
      id: null,
      location_code: '',
      location_name: '',
      building: '',
      floor: '',
      room: '',
      department_id: null,
      is_active: true,
    })
    const dialog = ref(false)
    const saving = ref(false)
    const form = reactive(blank())
    const errors = reactive({})

    const openForm = (row = null) => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank(), row ? { ...row, is_active: !!row.is_active } : {})
      dialog.value = true
    }

    const onSave = async () => {
      saving.value = true
      const { id, location_code, location_name, building, floor, room, department_id, is_active } =
        form
      const saved = await saveRecord(
        'locations',
        id,
        { location_code, location_name, building, floor, room, department_id, is_active },
        errors,
      )
      saving.value = false

      if (saved) {
        dialog.value = false
        reload()
      }
    }

    const onArchive = async (row) => {
      if (await archiveRecord($q, 'locations', row.id, row.location_name)) reload()
    }

    onMounted(async () => {
      reload()
      if (canViewDepartments.value) departments.value = await fetchOptions('departments')
    })

    return {
      canManage,
      canViewDepartments,
      statusOptions,
      place,
      columns,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      departments,
      dialog,
      saving,
      form,
      errors,
      openForm,
      onSave,
      onArchive,
    }
  },
})
