<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Asset Registry</div>
        <div class="text-caption text-grey-7">
          Every asset the organization owns, and its current state
        </div>
      </div>
      <q-btn
        v-if="canCreate"
        color="primary"
        icon="add"
        label="Register Asset"
        unelevated
        no-caps
        @click="openForm()"
      />
    </div>

    <!-- Status summary; click to filter -->
    <div class="row q-col-gutter-sm q-mb-md">
      <div v-for="s in summaryCards" :key="s.value" class="col-6 col-sm-4 col-md">
        <q-card
          flat
          bordered
          class="summary-card cursor-pointer"
          :class="{ 'summary-card--active': (filters.status || '') === s.value }"
          @click="filters.status = s.value"
        >
          <q-card-section class="q-py-sm">
            <div class="text-caption text-grey-7">{{ s.label }}</div>
            <div class="text-h6 text-weight-bold">{{ summary[s.key] ?? 0 }}</div>
          </q-card-section>
        </q-card>
      </div>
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
            placeholder="Search code, name, serial, brand or model"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div class="col-12 col-sm-6 col-md-2">
          <q-select
            v-model="filters.category_id"
            dense
            outlined
            clearable
            emit-value
            map-options
            option-value="id"
            option-label="category_name"
            :options="categories"
            label="Category"
          />
        </div>
        <div v-if="canViewDepartments" class="col-12 col-sm-6 col-md-2">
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
        <div class="col-12 col-sm-6 col-md-2">
          <q-select
            v-model="filters.condition_status"
            dense
            outlined
            clearable
            emit-value
            map-options
            :options="conditionOptions"
            label="Condition"
          />
        </div>
      </q-card-section>

      <q-banner v-if="selected.length" dense class="bg-blue-1 text-primary">
        {{ selected.length }} selected
        <template #action>
          <q-btn
            flat
            no-caps
            dense
            icon="qr_code_2"
            label="Print QR labels"
            @click="printLabels(selected)"
          />
          <q-btn flat no-caps dense label="Clear" @click="selected = []" />
        </template>
      </q-banner>

      <q-table
        v-model:pagination="pagination"
        v-model:selected="selected"
        flat
        selection="multiple"
        :rows="rows"
        :columns="columns"
        :loading="loading"
        :rows-per-page-options="[10, 25, 50]"
        row-key="id"
        binary-state-sort
        @request="onRequest"
      >
        <template #body-cell-asset_name="props">
          <q-td :props="props">
            <div class="text-weight-medium">{{ props.value }}</div>
            <div class="text-caption text-grey-7">
              {{
                [props.row.brand, props.row.model].filter(Boolean).join(' ') || 'No brand / model'
              }}
            </div>
          </q-td>
        </template>

        <template #body-cell-place="props">
          <q-td :props="props">
            <div>{{ props.row.location_name || '—' }}</div>
            <div class="text-caption text-grey-7">
              {{ props.row.department_name || 'No department' }}
            </div>
          </q-td>
        </template>

        <template #body-cell-condition_status="props">
          <q-td :props="props">
            <q-badge
              :color="conditionMeta(props.value).color"
              :label="conditionMeta(props.value).label"
            />
          </q-td>
        </template>

        <template #body-cell-status="props">
          <q-td :props="props">
            <q-badge
              :color="statusMeta(props.value).color"
              :label="statusMeta(props.value).label"
            />
          </q-td>
        </template>

        <template #body-cell-actions="props">
          <q-td :props="props" auto-width>
            <q-btn flat round dense icon="visibility" color="grey-8" @click="openDetail(props.row)">
              <q-tooltip>Details</q-tooltip>
            </q-btn>
            <q-btn
              flat
              round
              dense
              icon="qr_code_2"
              color="grey-8"
              @click="printLabels([props.row])"
            >
              <q-tooltip>Print QR label</q-tooltip>
            </q-btn>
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
              v-if="canArchive && props.row.status !== 'assigned'"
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
          <div class="full-width text-center text-grey-6 q-pa-lg">No assets found.</div>
        </template>
      </q-table>
    </q-card>

    <!-- Register / edit -->
    <q-dialog v-model="dialog" persistent>
      <q-card class="dialog-card">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">
              {{ form.id ? `Edit ${form.asset_code}` : 'Register Asset' }}
            </div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.category_id"
                  label="Category *"
                  outlined
                  dense
                  emit-value
                  map-options
                  option-value="id"
                  option-label="category_name"
                  :options="categories"
                  :readonly="!!form.id"
                  :hint="
                    form.id ? 'Cannot change after registration' : 'Sets the asset code prefix'
                  "
                  hide-bottom-space
                  :error="!!errors.category_id"
                  :error-message="errors.category_id"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.condition_status"
                  label="Condition *"
                  outlined
                  dense
                  emit-value
                  map-options
                  :options="conditionOptions"
                  hide-bottom-space
                  :error="!!errors.condition_status"
                  :error-message="errors.condition_status"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="form.asset_name"
                  label="Asset name *"
                  outlined
                  dense
                  maxlength="150"
                  hide-bottom-space
                  :error="!!errors.asset_name"
                  :error-message="errors.asset_name"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-4">
                <q-input
                  v-model="form.brand"
                  label="Brand"
                  outlined
                  dense
                  maxlength="80"
                  hide-bottom-space
                  :error="!!errors.brand"
                  :error-message="errors.brand"
                />
              </div>
              <div class="col-12 col-sm-4">
                <q-input
                  v-model="form.model"
                  label="Model"
                  outlined
                  dense
                  maxlength="80"
                  hide-bottom-space
                  :error="!!errors.model"
                  :error-message="errors.model"
                />
              </div>
              <div class="col-12 col-sm-4">
                <q-input
                  v-model="form.serial_no"
                  label="Serial no."
                  outlined
                  dense
                  maxlength="100"
                  hide-bottom-space
                  :error="!!errors.serial_no"
                  :error-message="errors.serial_no"
                />
              </div>
              <div v-if="canViewDepartments" class="col-12 col-sm-6">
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
              <div v-if="canViewLocations" class="col-12 col-sm-6">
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
              <div class="col-12 col-sm-4">
                <q-input
                  v-model="form.purchase_date"
                  type="date"
                  label="Purchase date"
                  stack-label
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.purchase_date"
                  :error-message="errors.purchase_date"
                />
              </div>
              <div class="col-12 col-sm-4">
                <q-input
                  v-model="form.purchase_cost"
                  type="number"
                  min="0"
                  step="0.01"
                  label="Purchase cost"
                  prefix="₱"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.purchase_cost"
                  :error-message="errors.purchase_cost"
                />
              </div>
              <div class="col-12 col-sm-4">
                <q-input
                  v-model="form.warranty_expiry"
                  type="date"
                  label="Warranty until"
                  stack-label
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.warranty_expiry"
                  :error-message="errors.warranty_expiry"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="form.supplier"
                  label="Supplier"
                  outlined
                  dense
                  maxlength="120"
                  hide-bottom-space
                  :error="!!errors.supplier"
                  :error-message="errors.supplier"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="form.description"
                  type="textarea"
                  autogrow
                  label="Notes"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.description"
                  :error-message="errors.description"
                />
              </div>

              <!-- Status: edit only -->
              <template v-if="form.id">
                <div class="col-12">
                  <q-separator class="q-my-sm" />
                </div>
                <div class="col-12 col-sm-6">
                  <q-select
                    v-model="form.status"
                    label="Status"
                    outlined
                    dense
                    emit-value
                    map-options
                    :options="manualStatusOptions"
                    :readonly="statusLocked"
                    :hint="statusLocked ? statusLockedHint : ''"
                    hide-bottom-space
                    :error="!!errors.status"
                    :error-message="errors.status"
                  />
                </div>
                <div v-if="statusChanged" class="col-12 col-sm-6">
                  <q-input
                    v-model="form.remarks"
                    label="Reason for status change"
                    outlined
                    dense
                    maxlength="255"
                    hide-bottom-space
                    :error="!!errors.remarks"
                    :error-message="errors.remarks"
                  />
                </div>
              </template>
            </div>
          </q-card-section>

          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              :label="form.id ? 'Save' : 'Register'"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Details -->
    <q-dialog v-model="detailDialog">
      <q-card v-if="detail" class="detail-card">
        <q-card-section class="row items-start">
          <div>
            <div class="text-h6">{{ detail.asset_name }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ detail.asset_code }}</code> · {{ detail.category_name }}
            </div>
          </div>
          <q-space />
          <q-btn flat round dense icon="qr_code_2" color="grey-8" @click="printLabels([detail])">
            <q-tooltip>Print QR label</q-tooltip>
          </q-btn>
          <q-btn v-close-popup flat round dense icon="close" />
        </q-card-section>

        <q-card-section class="q-pt-none">
          <div class="q-mb-md">
            <q-badge
              :color="statusMeta(detail.status).color"
              :label="statusMeta(detail.status).label"
            />
            <q-badge
              class="q-ml-xs"
              :color="conditionMeta(detail.condition_status).color"
              :label="conditionMeta(detail.condition_status).label"
            />
          </div>

          <div class="row q-col-gutter-md">
            <div v-for="f in detailFields" :key="f.label" class="col-6">
              <div class="text-caption text-grey-7">{{ f.label }}</div>
              <div>{{ f.value }}</div>
            </div>
          </div>

          <div v-if="detail.description" class="q-mt-md">
            <div class="text-caption text-grey-7">Notes</div>
            <div class="detail-notes">{{ detail.description }}</div>
          </div>

          <q-separator class="q-my-md" />
          <div class="text-subtitle2 q-mb-sm">Status history</div>
          <q-timeline color="primary" layout="dense" class="q-pl-xs">
            <q-timeline-entry
              v-for="h in detail.history"
              :key="h.id"
              :color="statusMeta(h.to_status).color"
              :title="statusMeta(h.to_status).label"
              :subtitle="formatDateTime(h.created_at)"
            >
              <div v-if="h.from_status" class="text-caption text-grey-7">
                from {{ statusMeta(h.from_status).label }}
              </div>
              <div v-if="h.remarks">{{ h.remarks }}</div>
              <div class="text-caption text-grey-6">{{ h.changed_by || 'System' }}</div>
            </q-timeline-entry>
          </q-timeline>
        </q-card-section>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script src="./script/AssetRegistryPage.js"></script>

<style lang="scss" scoped src="./css/AssetRegistryPage.scss"></style>
