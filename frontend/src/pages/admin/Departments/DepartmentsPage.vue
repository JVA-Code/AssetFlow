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
      <q-card class="dialog-card">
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

<script src="./script/DepartmentsPage.js"></script>

<style lang="scss" scoped src="./css/DepartmentsPage.scss"></style>
