<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Employees</div>
        <div class="text-caption text-grey-7">
          People who can be assigned assets and given system accounts
        </div>
      </div>
      <q-btn
        v-if="canManage"
        color="primary"
        icon="person_add"
        label="Add Employee"
        unelevated
        no-caps
        @click="openForm()"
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
            placeholder="Search no., name, email or position"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div v-if="canViewDepartments" class="col-12 col-sm-4 col-md-3">
          <q-select
            v-model="filters.department_id"
            dense
            outlined
            clearable
            emit-value
            map-options
            option-value="id"
            option-label="department_name"
            :options="departments"
            label="Department"
          />
        </div>
        <div class="col-12 col-sm-4 col-md-3">
          <q-select
            v-model="filters.location_id"
            dense
            outlined
            clearable
            emit-value
            map-options
            option-value="id"
            option-label="location_name"
            :options="locations"
            label="Location"
          />
        </div>
        <div class="col-12 col-sm-4 col-md-2">
          <q-select
            v-model="filters.employment_status"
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
        <template #body-cell-full_name="props">
          <q-td :props="props">
            <div class="text-weight-medium">
              {{ props.value }}
              <q-icon
                v-if="props.row.has_account"
                name="verified_user"
                color="primary"
                size="xs"
                class="q-ml-xs"
              >
                <q-tooltip>Has a system account</q-tooltip>
              </q-icon>
            </div>
            <div class="text-caption text-grey-7">{{ props.row.email || 'No email' }}</div>
          </q-td>
        </template>

        <template #body-cell-employment_status="props">
          <q-td :props="props">
            <q-badge
              :color="statusMeta(props.value).color"
              :label="statusMeta(props.value).label"
            />
          </q-td>
        </template>

        <template #body-cell-actions="props">
          <q-td :props="props" auto-width>
            <q-btn
              v-if="canManage"
              flat
              round
              dense
              icon="edit"
              color="primary"
              @click="openForm(props.row)"
            >
              <q-tooltip>Edit</q-tooltip>
            </q-btn>
            <q-btn
              v-if="canManage"
              flat
              round
              dense
              icon="archive"
              color="negative"
              @click="onArchive(props.row)"
            >
              <q-tooltip>Archive</q-tooltip>
            </q-btn>
          </q-td>
        </template>

        <template #no-data>
          <div class="full-width text-center text-grey-6 q-pa-lg">No employees found.</div>
        </template>
      </q-table>
    </q-card>

    <q-dialog v-model="dialog" persistent>
      <q-card style="width: 640px; max-width: 95vw">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">{{ form.id ? 'Edit Employee' : 'Add Employee' }}</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.employee_no"
                  label="Employee no. *"
                  outlined
                  dense
                  maxlength="30"
                  hide-bottom-space
                  :error="!!errors.employee_no"
                  :error-message="errors.employee_no"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.employment_status"
                  label="Employment status *"
                  outlined
                  dense
                  emit-value
                  map-options
                  :options="statusOptions"
                  hide-bottom-space
                  :error="!!errors.employment_status"
                  :error-message="errors.employment_status"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.first_name"
                  label="First name *"
                  outlined
                  dense
                  maxlength="60"
                  hide-bottom-space
                  :error="!!errors.first_name"
                  :error-message="errors.first_name"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.middle_name"
                  label="Middle name"
                  outlined
                  dense
                  maxlength="60"
                  hide-bottom-space
                  :error="!!errors.middle_name"
                  :error-message="errors.middle_name"
                />
              </div>
              <div class="col-8 col-sm-9">
                <q-input
                  v-model="form.last_name"
                  label="Last name *"
                  outlined
                  dense
                  maxlength="60"
                  hide-bottom-space
                  :error="!!errors.last_name"
                  :error-message="errors.last_name"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-4 col-sm-3">
                <q-input
                  v-model="form.suffix"
                  label="Suffix"
                  outlined
                  dense
                  maxlength="10"
                  hide-bottom-space
                  :error="!!errors.suffix"
                  :error-message="errors.suffix"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.email"
                  type="email"
                  label="Email"
                  outlined
                  dense
                  maxlength="120"
                  hide-bottom-space
                  :error="!!errors.email"
                  :error-message="errors.email"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.contact_no"
                  label="Contact no."
                  outlined
                  dense
                  maxlength="30"
                  hide-bottom-space
                  :error="!!errors.contact_no"
                  :error-message="errors.contact_no"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="form.position"
                  label="Position"
                  outlined
                  dense
                  maxlength="100"
                  hide-bottom-space
                  :error="!!errors.position"
                  :error-message="errors.position"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.department_id"
                  label="Department"
                  outlined
                  dense
                  clearable
                  emit-value
                  map-options
                  option-value="id"
                  option-label="department_name"
                  :options="departments"
                  hide-bottom-space
                  :error="!!errors.department_id"
                  :error-message="errors.department_id"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.location_id"
                  label="Location"
                  outlined
                  dense
                  clearable
                  emit-value
                  map-options
                  option-value="id"
                  option-label="location_name"
                  :options="formLocations"
                  hide-bottom-space
                  :error="!!errors.location_id"
                  :error-message="errors.location_id"
                />
              </div>
            </div>
          </q-card-section>

          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              label="Save"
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
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import {
  archiveRecord,
  fetchOptions,
  saveRecord,
  useServerTable,
} from '@/composables/useServerTable'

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
</script>
