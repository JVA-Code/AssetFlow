<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Asset Categories</div>
        <div class="text-caption text-grey-7">
          Groups for assets. The code becomes the prefix of asset codes, e.g. LAP-2026-00001
        </div>
      </div>
      <q-btn
        v-if="canCreate"
        color="primary"
        icon="add"
        label="Add Category"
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
        <template #body-cell-description="props">
          <q-td :props="props">
            <span v-if="props.value">{{ props.value }}</span>
            <span v-else class="text-grey-5">—</span>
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
              v-if="canUpdate"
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
              v-if="canArchive"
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
          <div class="full-width text-center text-grey-6 q-pa-lg">No categories found.</div>
        </template>
      </q-table>
    </q-card>

    <q-dialog v-model="dialog" persistent>
      <q-card class="dialog-card">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">{{ form.id ? 'Edit Category' : 'Add Category' }}</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none q-gutter-y-sm">
            <q-input
              v-model="form.category_code"
              label="Code *"
              outlined
              dense
              maxlength="10"
              :readonly="codeLocked"
              :hint="
                codeLocked
                  ? 'Locked: assets already use this code'
                  : 'Letters and numbers, e.g. LAP, DSK'
              "
              hide-bottom-space
              :error="!!errors.category_code"
              :error-message="errors.category_code"
              :rules="[(v) => !!v || 'Required']"
            />
            <q-input
              v-model="form.category_name"
              label="Name *"
              outlined
              dense
              maxlength="100"
              hide-bottom-space
              :error="!!errors.category_name"
              :error-message="errors.category_name"
              :rules="[(v) => !!v || 'Required']"
            />
            <q-input
              v-model="form.description"
              label="Description"
              outlined
              dense
              maxlength="255"
              hide-bottom-space
              :error="!!errors.description"
              :error-message="errors.description"
            />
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

<script src="./script/CategoriesPage.js"></script>

<style lang="scss" scoped src="./css/CategoriesPage.scss"></style>
