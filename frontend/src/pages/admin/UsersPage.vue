<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Users</div>
        <div class="text-caption text-grey-7">System accounts, their roles and sign-in status</div>
      </div>
      <q-btn
        v-if="canManage"
        color="primary"
        icon="person_add"
        label="Create Account"
        unelevated
        no-caps
        @click="openCreate"
      />
    </div>

    <q-card flat bordered>
      <q-card-section class="row q-col-gutter-sm">
        <div class="col-12 col-md-4">
          <q-input
            v-model="filters.search"
            dense
            outlined
            clearable
            debounce="400"
            placeholder="Search username, name, no. or email"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
          <q-select
            v-model="filters.role_id"
            dense
            outlined
            clearable
            emit-value
            map-options
            option-value="id"
            option-label="role_name"
            :options="roles"
            label="Role"
          />
        </div>
        <div class="col-12 col-sm-6 col-md-2">
          <q-select
            v-model="filters.status"
            dense
            outlined
            clearable
            emit-value
            map-options
            :options="statusOptions"
            label="Status"
          />
        </div>
      </q-card-section>

      <q-table
        v-model:pagination="pagination"
        flat
        :rows="rows"
        :columns="columns"
        :loading="loading"
        :rows-per-page-options="[10, 25, 50]"
        row-key="id"
        binary-state-sort
        @request="onRequest"
      >
        <template #body-cell-username="props">
          <q-td :props="props">
            <div class="text-weight-medium">
              {{ props.value }}
              <q-badge
                v-if="props.row.id === auth.user?.id"
                color="blue-1"
                text-color="primary"
                label="You"
                class="q-ml-xs"
              />
            </div>
            <div class="text-caption text-grey-7">
              {{ props.row.full_name
              }}<span v-if="props.row.employee_no"> · {{ props.row.employee_no }}</span>
            </div>
          </q-td>
        </template>

        <template #body-cell-role_name="props">
          <q-td :props="props">
            <q-chip
              dense
              square
              :color="props.row.role_code === 'super_admin' ? 'deep-purple-1' : 'grey-3'"
              class="q-ma-none"
            >
              {{ props.value }}
            </q-chip>
          </q-td>
        </template>

        <template #body-cell-is_active="props">
          <q-td :props="props">
            <div class="row q-gutter-xs justify-center">
              <q-badge
                :color="props.row.is_active ? 'positive' : 'grey'"
                :label="props.row.is_active ? 'Active' : 'Inactive'"
              />
              <q-badge v-if="props.row.is_locked" color="negative" label="Locked" />
              <q-badge
                v-if="props.row.must_change_password"
                color="orange-1"
                text-color="orange-10"
                label="Temp password"
              >
                <q-tooltip>Must change password at next login</q-tooltip>
              </q-badge>
            </div>
          </q-td>
        </template>

        <template #body-cell-actions="props">
          <q-td :props="props" auto-width>
            <template v-if="canManage && canTouch(props.row)">
              <q-btn
                v-if="props.row.is_locked"
                flat
                round
                dense
                icon="lock_open"
                color="orange-8"
                @click="onUnlock(props.row)"
              >
                <q-tooltip>Unlock</q-tooltip>
              </q-btn>
              <q-btn flat round dense icon="edit" color="primary" @click="openEdit(props.row)">
                <q-tooltip>Edit</q-tooltip>
              </q-btn>
              <q-btn
                v-if="!isSelf(props.row)"
                flat
                round
                dense
                icon="key"
                color="grey-8"
                @click="onReset(props.row)"
              >
                <q-tooltip>Reset password</q-tooltip>
              </q-btn>
              <q-btn
                v-if="!isSelf(props.row)"
                flat
                round
                dense
                icon="archive"
                color="negative"
                @click="onArchive(props.row)"
              >
                <q-tooltip>Archive</q-tooltip>
              </q-btn>
            </template>
          </q-td>
        </template>

        <template #no-data>
          <div class="full-width text-center text-grey-6 q-pa-lg">No accounts found.</div>
        </template>
      </q-table>
    </q-card>

    <!-- Create / edit -->
    <q-dialog v-model="dialog" persistent>
      <q-card style="width: 480px; max-width: 95vw">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">{{ form.id ? 'Edit Account' : 'Create Account' }}</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none q-gutter-y-sm">
            <q-select
              v-if="!form.id"
              v-model="form.employee_id"
              label="Employee *"
              outlined
              dense
              use-input
              emit-value
              map-options
              option-value="id"
              option-label="full_name"
              :options="filteredEmployees"
              hide-bottom-space
              :error="!!errors.employee_id"
              :error-message="errors.employee_id"
              :rules="[(v) => !!v || 'Required']"
              @filter="filterEmployees"
              @update:model-value="suggestUsername"
            >
              <template #option="scope">
                <q-item v-bind="scope.itemProps">
                  <q-item-section>
                    <q-item-label>{{ scope.opt.full_name }}</q-item-label>
                    <q-item-label caption
                      >{{ scope.opt.employee_no
                      }}<span v-if="scope.opt.email"> · {{ scope.opt.email }}</span></q-item-label
                    >
                  </q-item-section>
                </q-item>
              </template>
              <template #no-option>
                <q-item
                  ><q-item-section class="text-grey-7"
                    >No employees without an account.</q-item-section
                  ></q-item
                >
              </template>
            </q-select>
            <q-input
              v-else
              :model-value="form.full_name"
              label="Employee"
              outlined
              dense
              readonly
            />

            <q-input
              v-model="form.username"
              label="Username *"
              outlined
              dense
              maxlength="60"
              hint="Letters, numbers, dot, dash or underscore"
              hide-bottom-space
              :error="!!errors.username"
              :error-message="errors.username"
              :rules="[(v) => !!v || 'Required']"
            />

            <q-select
              v-model="form.role_id"
              label="Role *"
              outlined
              dense
              emit-value
              map-options
              option-value="id"
              option-label="role_name"
              :options="roles"
              :disable="editingSelf"
              :hint="editingSelf ? 'You cannot change your own role' : ''"
              hide-bottom-space
              :error="!!errors.role_id"
              :error-message="errors.role_id"
              :rules="[(v) => !!v || 'Required']"
            />

            <div v-if="form.id">
              <q-toggle v-model="form.is_active" label="Active" :disable="editingSelf" />
              <div v-if="errors.is_active" class="text-negative text-caption">
                {{ errors.is_active }}
              </div>
            </div>
            <div v-else class="text-caption text-grey-7">
              <q-icon name="info" /> A temporary password will be generated. The user must change it
              on first login.
            </div>
          </q-card-section>

          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              :label="form.id ? 'Save' : 'Create'"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <TempPasswordDialog
      v-model="credentials.show"
      :title="credentials.title"
      :username="credentials.username"
      :password="credentials.password"
    />
  </q-page>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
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
import TempPasswordDialog from '@/components/TempPasswordDialog.vue'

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
        e.full_name.toLowerCase().includes(needle) || e.employee_no.toLowerCase().includes(needle),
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
</script>
