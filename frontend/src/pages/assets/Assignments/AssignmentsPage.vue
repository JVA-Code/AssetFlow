<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Assignments</div>
        <div class="text-caption text-grey-7">Who holds which asset, and when it is due back</div>
      </div>
      <q-btn
        v-if="canProcess"
        color="primary"
        icon="assignment_ind"
        label="Assign Asset"
        unelevated
        no-caps
        @click="openAssign()"
      />
    </div>

    <!-- Summary; click to filter -->
    <div class="row q-col-gutter-sm q-mb-md">
      <div v-for="s in summaryCards" :key="s.key" class="col-12 col-sm-4">
        <q-card
          flat
          bordered
          class="summary-card cursor-pointer"
          :class="{ 'summary-card--active': (filters.state || '') === s.value }"
          @click="filters.state = s.value"
        >
          <q-card-section class="q-py-sm">
            <div class="text-caption text-grey-7">{{ s.label }}</div>
            <div class="text-h6 text-weight-bold" :class="s.class">
              {{ summary[s.key] ?? 0 }}
            </div>
          </q-card-section>
        </q-card>
      </div>
    </div>

    <q-card flat bordered>
      <q-card-section class="row q-col-gutter-sm">
        <div class="col-12 col-md-8">
          <q-input
            v-model="filters.search"
            dense
            outlined
            clearable
            debounce="400"
            placeholder="Search asset code, asset name, employee name or number"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div class="col-12 col-md-4">
          <q-select
            v-model="filters.state"
            dense
            outlined
            clearable
            emit-value
            map-options
            :options="stateOptions"
            label="Show"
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
        <template #body-cell-asset_code="props">
          <q-td :props="props">
            <div class="text-weight-medium">{{ props.row.asset_name }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ props.row.asset_code }}</code> · {{ props.row.category_name }}
            </div>
          </q-td>
        </template>

        <template #body-cell-employee_name="props">
          <q-td :props="props">
            <div>{{ props.value }}</div>
            <div class="text-caption text-grey-7">
              {{ props.row.department_name || 'No department' }}
            </div>
          </q-td>
        </template>

        <template #body-cell-state="props">
          <q-td :props="props">
            <q-badge :color="stateMeta(props.row).color" :label="stateMeta(props.row).label" />
            <div v-if="props.row.returned_at" class="text-caption text-grey-7 q-mt-xs">
              {{ formatDate(props.row.returned_at) }}
            </div>
          </q-td>
        </template>

        <template #body-cell-actions="props">
          <q-td :props="props" auto-width>
            <q-btn flat round dense icon="visibility" color="grey-8" @click="openDetail(props.row)">
              <q-tooltip>Details</q-tooltip>
            </q-btn>
            <q-btn
              v-if="canProcess && !props.row.returned_at"
              flat
              round
              dense
              icon="assignment_return"
              color="primary"
              @click="openReturn(props.row)"
            >
              <q-tooltip>Return</q-tooltip>
            </q-btn>
          </q-td>
        </template>

        <template #no-data>
          <div class="full-width text-center text-grey-6 q-pa-lg">No assignments found.</div>
        </template>
      </q-table>
    </q-card>

    <!-- Assign -->
    <q-dialog v-model="assignDialog" persistent>
      <q-card class="dialog-card">
        <q-form @submit.prevent="onAssign">
          <q-card-section class="row items-center">
            <div class="text-h6">Assign Asset</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <div class="col-12">
                <q-select
                  v-model="form.asset_id"
                  label="Asset *"
                  hint="Only available assets are listed"
                  outlined
                  dense
                  use-input
                  input-debounce="0"
                  emit-value
                  map-options
                  option-value="id"
                  option-label="label"
                  :options="assetChoices"
                  hide-bottom-space
                  :error="!!errors.asset_id"
                  :error-message="errors.asset_id"
                  :rules="[(v) => !!v || 'Required']"
                  @filter="filterAssets"
                >
                  <template #no-option>
                    <q-item
                      ><q-item-section class="text-grey"
                        >No available assets</q-item-section
                      ></q-item
                    >
                  </template>
                </q-select>
              </div>
              <div class="col-12">
                <q-select
                  v-model="form.employee_id"
                  label="Assign to *"
                  outlined
                  dense
                  use-input
                  input-debounce="0"
                  emit-value
                  map-options
                  option-value="id"
                  option-label="label"
                  :options="employeeChoices"
                  hide-bottom-space
                  :error="!!errors.employee_id"
                  :error-message="errors.employee_id"
                  :rules="[(v) => !!v || 'Required']"
                  @filter="filterEmployees"
                >
                  <template #no-option>
                    <q-item
                      ><q-item-section class="text-grey">No employees found</q-item-section></q-item
                    >
                  </template>
                </q-select>
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.expected_return"
                  type="date"
                  label="Expected return"
                  stack-label
                  hint="Leave empty if open-ended"
                  :min="today"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.expected_return"
                  :error-message="errors.expected_return"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.remarks"
                  label="Remarks"
                  outlined
                  dense
                  maxlength="255"
                  hide-bottom-space
                  :error="!!errors.remarks"
                  :error-message="errors.remarks"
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
              label="Assign"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Return -->
    <q-dialog v-model="returnDialog" persistent>
      <q-card v-if="target" class="return-card">
        <q-form @submit.prevent="onReturn">
          <q-card-section class="row items-start">
            <div>
              <div class="text-h6">Return {{ target.asset_code }}</div>
              <div class="text-caption text-grey-7">
                {{ target.asset_name }} · held by {{ target.employee_name }}
              </div>
            </div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <div class="col-12">
                <q-select
                  v-model="returnForm.return_condition"
                  label="Condition on return *"
                  outlined
                  dense
                  emit-value
                  map-options
                  :options="conditionOptions"
                  hide-bottom-space
                  :error="!!returnErrors.return_condition"
                  :error-message="returnErrors.return_condition"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="returnForm.return_remarks"
                  label="Remarks"
                  outlined
                  dense
                  maxlength="255"
                  hide-bottom-space
                  :error="!!returnErrors.return_remarks"
                  :error-message="returnErrors.return_remarks"
                />
              </div>
            </div>
            <q-banner
              v-if="['poor', 'damaged'].includes(returnForm.return_condition)"
              dense
              rounded
              class="bg-orange-1 text-orange-10 q-mt-md"
            >
              The asset will be marked Under Maintenance instead of Available.
            </q-banner>
          </q-card-section>

          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              label="Confirm return"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Details -->
    <q-dialog v-model="detailDialog">
      <q-card v-if="detail" class="return-card">
        <q-card-section class="row items-start">
          <div>
            <div class="text-h6">{{ detail.asset_name }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ detail.asset_code }}</code> · {{ detail.employee_name }}
            </div>
          </div>
          <q-space />
          <q-btn v-close-popup flat round dense icon="close" />
        </q-card-section>
        <q-card-section class="q-pt-none">
          <q-badge
            :color="stateMeta(detail).color"
            :label="stateMeta(detail).label"
            class="q-mb-md"
          />
          <div class="row q-col-gutter-md">
            <div v-for="f in detailFields" :key="f.label" class="col-6">
              <div class="text-caption text-grey-7">{{ f.label }}</div>
              <div>{{ f.value }}</div>
            </div>
          </div>
        </q-card-section>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script src="./script/AssignmentsPage.js"></script>

<style lang="scss" scoped src="./css/AssignmentsPage.scss"></style>
