import { computed, defineComponent, onMounted, reactive, ref } from 'vue'
import { Notify, useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import {
  archiveRecord,
  confirmAction,
  fetchOptions,
  saveRecord,
  useServerTable,
} from '@/composables/useServerTable'
import TempPasswordDialog from '@/components/TempPasswordDialog/TempPasswordDialog.vue'

export default defineComponent({
  name: 'UsersPage',
  components: { TempPasswordDialog },

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canManage = computed(() => auth.can('user.manage'))
    const isSuperAdmin = computed(() => auth.role === 'super_admin')

    const isSelf = (row) => row.id === auth.user?.id
    // Only a Super Admin can manage Super Admin accounts
    const canTouch = (row) => row.role_code !== 'super_admin' || isSuperAdmin.value

    const statusOptions = [
      { label: 'Active', value: 'active' },
      { label: 'Inactive', value: 'inactive' },
      { label: 'Locked', value: 'locked' },
    ]

    const formatDate = (v) =>
      v
        ? new Date(v.replace(' ', 'T')).toLocaleString('en-PH', {
            dateStyle: 'medium',
            timeStyle: 'short',
          })
        : 'Never'

    const columns = [
      { name: 'username', label: 'User', field: 'username', align: 'left', sortable: true },
      { name: 'role_name', label: 'Role', field: 'role_name', align: 'left', sortable: true },
      {
        name: 'department_name',
        label: 'Department',
        field: (r) => r.department_name || '—',
        align: 'left',
        sortable: true,
      },
      { name: 'is_active', label: 'Status', field: 'is_active', align: 'center', sortable: true },
      {
        name: 'last_login_at',
        label: 'Last login',
        field: 'last_login_at',
        format: formatDate,
        align: 'left',
        sortable: true,
      },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    const filters = reactive({ search: '', role_id: null, status: null })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'users',
      filters,
      'username',
    )

    const roles = ref([])

    // Create / edit
    const blank = () => ({
      id: null,
      employee_id: null,
      full_name: '',
      username: '',
      role_id: null,
      is_active: true,
    })
    const dialog = ref(false)
    const saving = ref(false)
    const form = reactive(blank())
    const errors = reactive({})
    const editingSelf = computed(() => !!form.id && form.id === auth.user?.id)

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

    // juan.delacruz@x.com -> juan.delacruz; otherwise first.last
    const suggestUsername = (id) => {
      const emp = employees.value.find((e) => e.id === id)
      if (!emp) return
      const base = emp.email ? emp.email.split('@')[0] : `${emp.first_name}.${emp.last_name}`
      form.username = base.toLowerCase().replace(/[^a-z0-9._-]/g, '')
    }

    const resetErrors = () => Object.keys(errors).forEach((k) => delete errors[k])

    const openCreate = async () => {
      resetErrors()
      Object.assign(form, blank())
      dialog.value = true
      employees.value = await fetchOptions('users', { options: undefined, available_employees: 1 })
      filteredEmployees.value = employees.value
    }

    const openEdit = (row) => {
      resetErrors()
      Object.assign(form, blank(), {
        id: row.id,
        full_name: row.full_name,
        username: row.username,
        role_id: row.role_id,
        is_active: !!row.is_active,
      })
      dialog.value = true
    }

    const credentials = reactive({ show: false, title: '', username: '', password: '' })
    const showCredentials = (title, username, password) =>
      Object.assign(credentials, { show: true, title, username, password })

    const onSave = async () => {
      saving.value = true
      const payload = form.id
        ? { username: form.username, role_id: form.role_id, is_active: form.is_active }
        : { employee_id: form.employee_id, username: form.username, role_id: form.role_id }
      const saved = await saveRecord('users', form.id, payload, errors)
      saving.value = false

      if (!saved) return

      dialog.value = false
      reload()

      if (saved.temporary_password) {
        showCredentials('Account created', saved.user.username, saved.temporary_password)
      }
    }

    const onReset = async (row) => {
      const ok = await confirmAction($q, {
        title: 'Reset password',
        message:
          'Reset the password of {bold}? They will be signed out and must set a new password at next login.',
        bold: row.username,
        okLabel: 'Reset',
      })
      if (!ok) return

      try {
        const { data } = await api.post('resetPassword', { user_id: row.id })
        reload()
        showCredentials('Password reset', data.data.username, data.data.temporary_password)
      } catch (e) {
        if (!e.sessionExpired)
          Notify.create({ type: 'negative', message: e.response?.data?.message || e.message })
      }
    }

    const onUnlock = async (row) => {
      try {
        const { data } = await api.put(`users/${row.id}`, { unlock: true })
        Notify.create({ type: 'positive', message: data.message })
        reload()
      } catch (e) {
        if (!e.sessionExpired)
          Notify.create({ type: 'negative', message: e.response?.data?.message || e.message })
      }
    }

    const onArchive = async (row) => {
      if (await archiveRecord($q, 'users', row.id, row.username)) reload()
    }

    onMounted(async () => {
      reload()
      roles.value = await fetchOptions('roles')
    })

    return {
      auth,
      canManage,
      isSelf,
      canTouch,
      statusOptions,
      columns,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      roles,
      dialog,
      saving,
      form,
      errors,
      editingSelf,
      filteredEmployees,
      filterEmployees,
      suggestUsername,
      openCreate,
      openEdit,
      credentials,
      onSave,
      onReset,
      onUnlock,
      onArchive,
    }
  },
})
