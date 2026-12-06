<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Requests</div>
        <div class="text-caption text-grey-7">
          Asset and supply requests, from approval to hand-over
        </div>
      </div>
      <q-btn
        v-if="canCreate"
        color="primary"
        icon="add"
        label="New Request"
        unelevated
        no-caps
        @click="openForm()"
      />
    </div>

    <!-- Summary; click to filter -->
    <div class="row q-col-gutter-sm q-mb-md">
      <div v-for="s in summaryCards" :key="s.key" class="col-6 col-md-3">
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
        <div class="col-12 col-md-6">
          <q-input
            v-model="filters.search"
            dense
            outlined
            clearable
            debounce="400"
            placeholder="Search requester, purpose, category or item"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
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
        <div class="col-12 col-sm-6 col-md-3">
          <q-select
            v-model="filters.request_type"
            dense
            outlined
            clearable
            emit-value
            map-options
            :options="typeOptions"
            label="Type"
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
        <template #body-cell-request_no="props">
          <q-td :props="props">
            <div class="text-weight-medium">{{ whatText(props.row) }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ props.row.request_no }}</code> · {{ typeLabel(props.row.request_type) }}
            </div>
          </q-td>
        </template>

        <template #body-cell-requester_name="props">
          <q-td :props="props">
            <div>{{ props.value }}</div>
            <div class="text-caption text-grey-7">
              {{ props.row.department_name || 'No department' }}
            </div>
          </q-td>
        </template>

        <template #body-cell-status="props">
          <q-td :props="props">
            <q-badge :color="statusMeta(props.row).color" :label="statusMeta(props.row).label" />
          </q-td>
        </template>

        <template #body-cell-actions="props">
          <q-td :props="props" auto-width>
            <q-btn flat round dense icon="visibility" color="grey-8" @click="openDetail(props.row)">
              <q-tooltip>Details</q-tooltip>
            </q-btn>
            <q-btn
              v-if="canApproveRow(props.row)"
              flat
              round
              dense
              icon="check_circle"
              color="positive"
              @click="onApprove(props.row)"
            >
              <q-tooltip>Approve</q-tooltip>
            </q-btn>
            <q-btn
              v-if="canApproveRow(props.row)"
              flat
              round
              dense
              icon="block"
              color="negative"
              @click="openReject(props.row)"
            >
              <q-tooltip>Reject</q-tooltip>
            </q-btn>
            <q-btn
              v-if="canFulfillRow(props.row)"
              flat
              round
              dense
              icon="local_shipping"
              color="primary"
              @click="openFulfill(props.row)"
            >
              <q-tooltip>Fulfil</q-tooltip>
            </q-btn>
            <q-btn
              v-if="canCancelRow(props.row)"
              flat
              round
              dense
              icon="cancel"
              color="grey-8"
              @click="onCancel(props.row)"
            >
              <q-tooltip>Cancel request</q-tooltip>
            </q-btn>
          </q-td>
        </template>

        <template #no-data>
          <div class="full-width text-center text-grey-6 q-pa-lg">No requests found.</div>
        </template>
      </q-table>
    </q-card>

    <!-- New request -->
    <q-dialog v-model="dialog" persistent>
      <q-card class="dialog-card">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">New Request</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <q-btn-toggle
              v-model="form.request_type"
              class="q-mb-md"
              spread
              no-caps
              unelevated
              toggle-color="primary"
              :options="typeOptions"
            />

            <div class="row q-col-gutter-sm">
              <div v-if="canFileForOthers" class="col-12">
                <q-select
                  v-model="form.employee_id"
                  label="Request for *"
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
                />
              </div>

              <div v-if="form.request_type === 'asset'" class="col-12">
                <q-select
                  v-model="form.category_id"
                  label="Type of asset *"
                  outlined
                  dense
                  emit-value
                  map-options
                  option-value="id"
                  option-label="category_name"
                  :options="categories"
                  hide-bottom-space
                  :error="!!errors.category_id"
                  :error-message="errors.category_id"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <template v-else>
                <div class="col-12 col-sm-8">
                  <q-select
                    v-model="form.item_id"
                    label="Supply item *"
                    outlined
                    dense
                    use-input
                    input-debounce="0"
                    emit-value
                    map-options
                    option-value="id"
                    option-label="label"
                    :options="itemChoices"
                    hide-bottom-space
                    :error="!!errors.item_id"
                    :error-message="errors.item_id"
                    :rules="[(v) => !!v || 'Required']"
                    @filter="filterItems"
                  />
                </div>
                <div class="col-12 col-sm-4">
                  <q-input
                    v-model="form.quantity"
                    type="number"
                    min="1"
                    label="Quantity *"
                    outlined
                    dense
                    hide-bottom-space
                    :error="!!errors.quantity"
                    :error-message="errors.quantity"
                    :rules="[(v) => v > 0 || 'Required']"
                  />
                </div>
              </template>

              <div class="col-12">
                <q-input
                  v-model="form.purpose"
                  label="Purpose *"
                  outlined
                  dense
                  maxlength="255"
                  hide-bottom-space
                  :error="!!errors.purpose"
                  :error-message="errors.purpose"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.needed_by"
                  type="date"
                  label="Needed by"
                  stack-label
                  :min="today"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.needed_by"
                  :error-message="errors.needed_by"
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
              label="Submit"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Reject -->
    <q-dialog v-model="rejectDialog" persistent>
      <q-card v-if="target" class="small-card">
        <q-form @submit.prevent="onReject">
          <q-card-section class="row items-start">
            <div>
              <div class="text-h6">Reject {{ target.request_no }}</div>
              <div class="text-caption text-grey-7">
                {{ whatText(target) }} · {{ target.requester_name }}
              </div>
            </div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>
          <q-card-section class="q-pt-none">
            <q-input
              v-model="rejectForm.remarks"
              label="Reason *"
              outlined
              dense
              maxlength="255"
              hide-bottom-space
              :error="!!rejectErrors.remarks"
              :error-message="rejectErrors.remarks"
              :rules="[(v) => !!v || 'Required']"
            />
          </q-card-section>
          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="negative"
              label="Reject"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Fulfil -->
    <q-dialog v-model="fulfillDialog" persistent>
      <q-card v-if="target" class="small-card">
        <q-form @submit.prevent="onFulfill">
          <q-card-section class="row items-start">
            <div>
              <div class="text-h6">Fulfil {{ target.request_no }}</div>
              <div class="text-caption text-grey-7">
                {{ whatText(target) }} · for {{ target.requester_name }}
              </div>
            </div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <template v-if="target.request_type === 'asset'">
              <q-select
                v-model="fulfillForm.asset_id"
                label="Asset to hand over *"
                :hint="
                  assetChoices.length
                    ? `Available ${target.category_name} assets`
                    : `No available ${target.category_name} assets`
                "
                outlined
                dense
                emit-value
                map-options
                option-value="id"
                option-label="label"
                :options="assetChoices"
                hide-bottom-space
                :error="!!fulfillErrors.asset_id"
                :error-message="fulfillErrors.asset_id"
                :rules="[(v) => !!v || 'Required']"
              />
              <div class="text-caption text-grey-7 q-mt-sm">
                The asset is assigned to {{ target.requester_name }}.
              </div>
            </template>
            <template v-else>
              <div>
                Issue <b>{{ target.quantity }} {{ target.unit }}</b> of {{ target.item_name }} to
                {{ target.department_name || 'the requester' }}. This records a stock out.
              </div>
              <div v-if="fulfillErrors.quantity" class="text-negative q-mt-sm">
                {{ fulfillErrors.quantity }}
              </div>
            </template>
          </q-card-section>

          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              label="Fulfil"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Details -->
    <q-dialog v-model="detailDialog">
      <q-card v-if="detail" class="small-card">
        <q-card-section class="row items-start">
          <div>
            <div class="text-h6">{{ whatText(detail) }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ detail.request_no }}</code> · {{ detail.requester_name }}
            </div>
          </div>
          <q-space />
          <q-btn v-close-popup flat round dense icon="close" />
        </q-card-section>
        <q-card-section class="q-pt-none">
          <q-badge
            :color="statusMeta(detail).color"
            :label="statusMeta(detail).label"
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

<script src="./script/RequestsPage.js"></script>

<style lang="scss" scoped src="./css/RequestsPage.scss"></style>
