import { computed, defineComponent, onMounted, reactive, ref } from 'vue'
import { Notify, useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import { confirmAction, fetchOptions, saveRecord } from '@/composables/useServerTable'

export default defineComponent({
  name: 'RolesPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canManage = computed(() => auth.can('role.manage'))

    const scopeOptions = [
      { label: 'All records', value: 'all', caption: 'Whole organization' },
      { label: 'Own department', value: 'department', caption: 'Records of their department' },
      { label: 'Own records only', value: 'self', caption: 'Only what is theirs' },
    ]
    const scopeLabel = (v) => scopeOptions.find((s) => s.value === v)?.label || v

    const MODULE_LABELS = {
      dashboard: 'Dashboard',
      user: 'Users',
      role: 'Roles',
      employee: 'Employees',
      department: 'Departments',
      location: 'Locations',
      asset: 'Assets',
      assignment: 'Assignments',
      return: 'Returns',
      transfer: 'Transfers',
      request: 'Requests',
      maintenance: 'Maintenance',
      inspection: 'Inspections',
      disposal: 'Disposal',
      report: 'Reports',
      audit: 'Audit Trail',
      settings: 'Settings',
    }
    const moduleLabel = (m) => MODULE_LABELS[m] || m.charAt(0).toUpperCase() + m.slice(1)
    const actionLabel = (p) => {
      if (p.description) return p.description
      const action = p.permission_code.split('.')[1] || p.permission_code
      return action.charAt(0).toUpperCase() + action.slice(1)
    }

    // Data
    const roles = ref([])
    const catalog = ref([])
    const loadingRoles = ref(false)

    const groups = computed(() => {
      const map = new Map()
      catalog.value.forEach((p) => {
        if (!map.has(p.module)) map.set(p.module, { module: p.module, items: [] })
        map.get(p.module).items.push(p)
      })
      return [...map.values()]
    })

    const loadRoles = async () => {
      loadingRoles.value = true
      try {
        const { data } = await api.get('roles')
        roles.value = data.data
      } finally {
        loadingRoles.value = false
      }
    }

    // Selected role
    const selected = ref(null)
    const original = ref('')
    const form = reactive({ role_name: '', description: '', data_scope: 'self', permissions: [] })
    const errors = reactive({})
    const saving = ref(false)

    const snapshot = () => JSON.stringify({ ...form, permissions: [...form.permissions].sort() })
    const dirty = computed(() => !!selected.value && snapshot() !== original.value)

    const lockedReason = computed(() => {
      if (!selected.value) return ''
      if (selected.value.role_code === 'super_admin')
        return 'Super Admin always has every permission.'
      if (!canManage.value) return 'You can view roles but not change them.'
      if (selected.value.id === auth.user?.role_id)
        return 'This is your own role, so you cannot edit it.'
      return ''
    })
    const readonly = computed(() => !!lockedReason.value)

    const select = async (id) => {
      Object.keys(errors).forEach((k) => delete errors[k])
      const { data } = await api.get(`roles/${id}`)
      selected.value = data.data
      const role = data.data
      Object.assign(form, {
        role_name: role.role_name,
        description: role.description || '',
        data_scope: role.data_scope,
        // Super Admin: show everything ticked
        permissions:
          role.role_code === 'super_admin'
            ? catalog.value.map((p) => p.permission_code)
            : [...role.permissions],
      })
      original.value = snapshot()
    }

    const groupState = (group) => {
      const ticked = group.items.filter((p) => form.permissions.includes(p.permission_code)).length
      if (ticked === 0) return false
      return ticked === group.items.length ? true : null
    }

    const toggleGroup = (group, value) => {
      const codes = group.items.map((p) => p.permission_code)
      form.permissions = value
        ? [...new Set([...form.permissions, ...codes])]
        : form.permissions.filter((c) => !codes.includes(c))
    }

    const onSave = async () => {
      saving.value = true
      const saved = await saveRecord('roles', selected.value.id, { ...form }, errors)
      saving.value = false

      if (saved) {
        await loadRoles()
        await select(saved.id)
      }
    }

    const onDelete = async () => {
      const ok = await confirmAction($q, {
        title: 'Delete role',
        message: 'Delete the role {bold}? This cannot be undone.',
        bold: selected.value.role_name,
        okLabel: 'Delete',
        color: 'negative',
      })
      if (!ok) return

      try {
        const { data } = await api.delete(`roles/${selected.value.id}`)
        Notify.create({ type: 'positive', message: data.message })
        selected.value = null
        await loadRoles()
      } catch (e) {
        if (!e.sessionExpired)
          Notify.create({ type: 'negative', message: e.response?.data?.message || e.message })
      }
    }

    // Create
    const createDialog = ref(false)
    const newRole = reactive({ role_name: '', role_code: '', data_scope: 'self' })
    const createErrors = reactive({})
    const codeTouched = ref(false)

    const suggestCode = (name) => {
      if (codeTouched.value && newRole.role_code) return
      newRole.role_code = (name || '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 30)
    }

    const resetCreate = () => {
      Object.assign(newRole, { role_name: '', role_code: '', data_scope: 'self' })
      Object.keys(createErrors).forEach((k) => delete createErrors[k])
      codeTouched.value = false
    }

    const onCreate = async () => {
      saving.value = true
      const saved = await saveRecord('roles', null, { ...newRole, permissions: [] }, createErrors)
      saving.value = false

      if (saved) {
        createDialog.value = false
        await loadRoles()
        await select(saved.id)
      }
    }

    onMounted(async () => {
      const [, perms] = await Promise.all([
        loadRoles(),
        fetchOptions('roles', { options: undefined, permissions: 1 }),
      ])
      catalog.value = perms
      if (roles.value.length) await select(roles.value[0].id)
    })

    return {
      canManage,
      scopeOptions,
      scopeLabel,
      moduleLabel,
      actionLabel,
      roles,
      catalog,
      loadingRoles,
      groups,
      selected,
      form,
      errors,
      saving,
      dirty,
      lockedReason,
      readonly,
      select,
      groupState,
      toggleGroup,
      onSave,
      onDelete,
      createDialog,
      newRole,
      createErrors,
      codeTouched,
      suggestCode,
      resetCreate,
      onCreate,
    }
  },
})
