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
      <q-card class="dialog-card">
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

<script src="./script/LocationsPage.js"></script>

<style lang="scss" scoped src="./css/LocationsPage.scss"></style>
