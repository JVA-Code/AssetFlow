<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Roles &amp; Permissions</div>
        <div class="text-caption text-grey-7">What each role can see and do</div>
      </div>
      <q-btn
        v-if="canManage"
        color="primary"
        icon="add"
        label="Add Role"
        unelevated
        no-caps
        @click="createDialog = true"
      />
    </div>

    <div class="row q-col-gutter-md">
      <!-- Role list -->
      <div class="col-12 col-md-4 col-lg-3">
        <q-card flat bordered>
          <q-list separator>
            <q-item
              v-for="role in roles"
              :key="role.id"
              clickable
              :active="selected?.id === role.id"
              active-class="bg-blue-1 text-primary"
              @click="select(role.id)"
            >
              <q-item-section>
                <q-item-label class="text-weight-medium">{{ role.role_name }}</q-item-label>
                <q-item-label caption>
                  {{ role.user_count }} user{{ role.user_count === 1 ? '' : 's' }} ·
                  {{ scopeLabel(role.data_scope) }}
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <q-badge v-if="!role.is_system" color="teal-1" text-color="teal-9" label="Custom" />
              </q-item-section>
            </q-item>
          </q-list>
          <q-inner-loading :showing="loadingRoles" />
        </q-card>
      </div>

      <!-- Role detail -->
      <div class="col-12 col-md-8 col-lg-9">
        <q-card v-if="selected" flat bordered>
          <q-form @submit.prevent="onSave">
            <q-card-section>
              <div class="row items-center q-mb-sm">
                <div class="col">
                  <div class="text-subtitle1 text-weight-bold">{{ selected.role_name }}</div>
                  <div class="text-caption text-grey-7">
                    <code>{{ selected.role_code }}</code> · {{ form.permissions.length }} of
                    {{ catalog.length }} permissions
                  </div>
                </div>
                <q-btn
                  v-if="canManage && !selected.is_system"
                  flat
                  no-caps
                  color="negative"
                  icon="delete"
                  label="Delete role"
                  :disable="selected.user_count > 0"
                  @click="onDelete"
                >
                  <q-tooltip v-if="selected.user_count > 0"
                    >Move its users to another role first</q-tooltip
                  >
                </q-btn>
              </div>

              <q-banner
                v-if="lockedReason"
                dense
                class="bg-grey-2 text-grey-8 rounded-borders q-mb-md"
              >
                <template #avatar><q-icon name="lock" color="grey-7" /></template>
                {{ lockedReason }}
              </q-banner>

              <div class="row q-col-gutter-sm">
                <div class="col-12 col-sm-6">
                  <q-input
                    v-model="form.role_name"
                    label="Role name *"
                    outlined
                    dense
                    maxlength="60"
                    :readonly="readonly"
                    hide-bottom-space
                    :error="!!errors.role_name"
                    :error-message="errors.role_name"
                    :rules="[(v) => !!v || 'Required']"
                  />
                </div>
                <div class="col-12 col-sm-6">
                  <q-select
                    v-model="form.data_scope"
                    label="Data scope"
                    outlined
                    dense
                    emit-value
                    map-options
                    :options="scopeOptions"
                    :readonly="readonly || !!selected.is_system"
                    :hint="selected.is_system && !readonly ? 'Fixed for built-in roles' : ''"
                    hide-bottom-space
                    :error="!!errors.data_scope"
                    :error-message="errors.data_scope"
                  />
                </div>
                <div class="col-12">
                  <q-input
                    v-model="form.description"
                    label="Description"
                    outlined
                    dense
                    maxlength="255"
                    :readonly="readonly"
                    hide-bottom-space
                    :error="!!errors.description"
                    :error-message="errors.description"
                  />
                </div>
              </div>
            </q-card-section>

            <q-separator />

            <q-card-section>
              <div class="text-subtitle2 q-mb-sm">Permissions</div>
              <div v-if="errors.permissions" class="text-negative text-caption q-mb-sm">
                {{ errors.permissions }}
              </div>

              <div class="permission-grid">
                <div v-for="group in groups" :key="group.module" class="permission-group">
                  <q-checkbox
                    :model-value="groupState(group)"
                    :label="moduleLabel(group.module)"
                    :disable="readonly"
                    dense
                    class="text-weight-medium q-mb-xs"
                    @update:model-value="toggleGroup(group, $event)"
                  />
                  <div class="q-pl-lg column">
                    <q-checkbox
                      v-for="p in group.items"
                      :key="p.permission_code"
                      v-model="form.permissions"
                      :val="p.permission_code"
                      :label="actionLabel(p)"
                      :disable="readonly"
                      dense
                      size="sm"
                      class="text-body2"
                    />
                  </div>
                </div>
              </div>
            </q-card-section>

            <q-card-actions v-if="!readonly" align="right" class="q-pa-md">
              <q-btn
                flat
                no-caps
                label="Discard changes"
                color="grey-8"
                :disable="!dirty"
                @click="select(selected.id)"
              />
              <q-btn
                type="submit"
                unelevated
                no-caps
                color="primary"
                label="Save"
                :loading="saving"
                :disable="!dirty"
              />
            </q-card-actions>
          </q-form>
        </q-card>

        <q-card v-else flat bordered class="text-center text-grey-6 q-pa-xl"
          >Select a role to see its permissions.</q-card
        >
      </div>
    </div>

    <!-- New custom role -->
    <q-dialog v-model="createDialog" persistent @hide="resetCreate">
      <q-card style="width: 440px; max-width: 95vw">
        <q-form @submit.prevent="onCreate">
          <q-card-section class="row items-center">
            <div class="text-h6">Add Role</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>
          <q-card-section class="q-pt-none q-gutter-y-sm">
            <q-input
              v-model="newRole.role_name"
              label="Role name *"
              outlined
              dense
              maxlength="60"
              hide-bottom-space
              :error="!!createErrors.role_name"
              :error-message="createErrors.role_name"
              :rules="[(v) => !!v || 'Required']"
              @update:model-value="suggestCode"
            />
            <q-input
              v-model="newRole.role_code"
              label="Role code *"
              outlined
              dense
              maxlength="30"
              hint="Lowercase, e.g. auditor"
              hide-bottom-space
              :error="!!createErrors.role_code"
              :error-message="createErrors.role_code"
              :rules="[(v) => !!v || 'Required']"
              @update:model-value="codeTouched = true"
            />
            <q-select
              v-model="newRole.data_scope"
              label="Data scope *"
              outlined
              dense
              emit-value
              map-options
              :options="scopeOptions"
              hide-bottom-space
              :error="!!createErrors.data_scope"
              :error-message="createErrors.data_scope"
            />
            <div class="text-caption text-grey-7">
              You can tick its permissions after creating it.
            </div>
          </q-card-section>
          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              label="Create"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { Notify, useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import { confirmAction, fetchOptions, saveRecord } from '@/composables/useServerTable'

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
  if (selected.value.role_code === 'super_admin') return 'Super Admin always has every permission.'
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
</script>

<style scoped>
.permission-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 16px 24px;
}
</style>
