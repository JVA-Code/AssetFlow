<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Departments</div>
        <div class="text-caption text-grey-7">
          Organizational units that own employees and assets
        </div>
      </div>
      <q-btn
        v-if="canManage"
        color="primary"
        icon="add"
        label="Add Department"
        unelevated
        no-caps
        @click="openForm()"
      />
    </div>

    <q-card flat bordered>
      <q-card-section class="row q-col-gutter-sm">
        <div class="col-12 col-sm-6 col-md-4">
          <q-input
            v-model="filters.search"
            dense
            outlined
            clearable
            debounce="400"
            placeholder="Search code or name"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div class="col-12 col-sm-4 col-md-2">
          <q-select
            v-model="filters.is_active"
            dense
            outlined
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
        <template #body-cell-head_name="props">
          <q-td :props="props">
            <span v-if="props.value">{{ props.value }}</span>
            <span v-else class="text-grey-5">Not set</span>
          </q-td>
        </template>

        <template #body-cell-is_active="props">
          <q-td :props="props">
            <q-badge
              :color="props.value ? 'positive' : 'grey'"
              :label="props.value ? 'Active' : 'Inactive'"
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
          <div class="full-width text-center text-grey-6 q-pa-lg">No departments found.</div>
        </template>
      </q-table>
    </q-card>

    <q-dialog v-model="dialog" persistent>
      <q-card style="width: 480px; max-width: 95vw">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">{{ form.id ? 'Edit Department' : 'Add Department' }}</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none q-gutter-y-sm">
            <q-input
              v-model="form.department_code"
              label="Code *"
              outlined
              dense
              maxlength="20"
              hint="Short unique code, e.g. IT, HR, FIN"
              hide-bottom-space
              :error="!!errors.department_code"
              :error-message="errors.department_code"
              :rules="[(v) => !!v || 'Required']"
            />
            <q-input
              v-model="form.department_name"
              label="Name *"
              outlined
              dense
              maxlength="120"
              hide-bottom-space
              :error="!!errors.department_name"
              :error-message="errors.department_name"
              :rules="[(v) => !!v || 'Required']"
            />
            <q-select
              v-model="form.head_employee_id"
              label="Department head"
              outlined
              dense
              clearable
              use-input
              emit-value
              map-options
              option-value="id"
              option-label="full_name"
              :options="filteredEmployees"
              hide-bottom-space
              :error="!!errors.head_employee_id"
              :error-message="errors.head_employee_id"
              @filter="filterEmployees"
            >
              <template #option="scope">
                <q-item v-bind="scope.itemProps">
                  <q-item-section>
                    <q-item-label>{{ scope.opt.full_name }}</q-item-label>
                    <q-item-label caption>{{ scope.opt.employee_no }}</q-item-label>
                  </q-item-section>
                </q-item>
              </template>
            </q-select>
            <q-toggle v-model="form.is_active" label="Active" />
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
        e.full_name.toLowerCase().includes(needle) || e.employee_no.toLowerCase().includes(needle),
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
</script>
