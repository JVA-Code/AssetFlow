<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Locations</div>
        <div class="text-caption text-grey-7">
          Buildings, floors and rooms where assets are kept
        </div>
      </div>
      <q-btn
        v-if="canManage"
        color="primary"
        icon="add"
        label="Add Location"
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
            placeholder="Search code, name, building or room"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div v-if="canViewDepartments" class="col-12 col-sm-6 col-md-3">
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
        <template #body-cell-place="props">
          <q-td :props="props">
            <span v-if="props.value">{{ props.value }}</span>
            <span v-else class="text-grey-5">—</span>
          </q-td>
        </template>

        <template #body-cell-department_name="props">
          <q-td :props="props">
            <span v-if="props.value">{{ props.value }}</span>
            <span v-else class="text-grey-5">Shared</span>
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
          <div class="full-width text-center text-grey-6 q-pa-lg">No locations found.</div>
        </template>
      </q-table>
    </q-card>

    <q-dialog v-model="dialog" persistent>
      <q-card style="width: 520px; max-width: 95vw">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">{{ form.id ? 'Edit Location' : 'Add Location' }}</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <div class="col-12 col-sm-4">
                <q-input
                  v-model="form.location_code"
                  label="Code *"
                  outlined
                  dense
                  maxlength="20"
                  hide-bottom-space
                  :error="!!errors.location_code"
                  :error-message="errors.location_code"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-8">
                <q-input
                  v-model="form.location_name"
                  label="Name *"
                  outlined
                  dense
                  maxlength="120"
                  hide-bottom-space
                  :error="!!errors.location_name"
                  :error-message="errors.location_name"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.building"
                  label="Building"
                  outlined
                  dense
                  maxlength="80"
                  hide-bottom-space
                  :error="!!errors.building"
                  :error-message="errors.building"
                />
              </div>
              <div class="col-6 col-sm-3">
                <q-input
                  v-model="form.floor"
                  label="Floor"
                  outlined
                  dense
                  maxlength="20"
                  hide-bottom-space
                  :error="!!errors.floor"
                  :error-message="errors.floor"
                />
              </div>
              <div class="col-6 col-sm-3">
                <q-input
                  v-model="form.room"
                  label="Room"
                  outlined
                  dense
                  maxlength="40"
                  hide-bottom-space
                  :error="!!errors.room"
                  :error-message="errors.room"
                />
              </div>
              <div class="col-12">
                <q-select
                  v-model="form.department_id"
                  label="Department"
                  hint="Leave empty for shared locations"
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
              <div class="col-12">
                <q-toggle v-model="form.is_active" label="Active" />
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
  { name: 'location_code', label: 'Code', field: 'location_code', align: 'left', sortable: true },
  { name: 'location_name', label: 'Name', field: 'location_name', align: 'left', sortable: true },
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
  const { id, location_code, location_name, building, floor, room, department_id, is_active } = form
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
</script>
