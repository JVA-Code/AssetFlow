<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Maintenance</div>
        <div class="text-caption text-grey-7">Repair and servicing tickets for assets</div>
      </div>
      <q-btn
        v-if="canManage"
        color="primary"
        icon="build"
        label="New Ticket"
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
          :class="{ 'summary-card--active': activeCard === s.key }"
          @click="pickCard(s)"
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
        <div class="col-12 col-md-6">
          <q-input
            v-model="filters.search"
            dense
            outlined
            clearable
            debounce="400"
            placeholder="Search asset, ticket title or technician"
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
            @update:model-value="filters.state = null"
          />
        </div>
        <div class="col-12 col-sm-6 col-md-3">
          <q-select
            v-model="filters.maintenance_type"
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
        <template #body-cell-title="props">
          <q-td :props="props">
            <div class="text-weight-medium">{{ props.value }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ props.row.ticket_no }}</code> · {{ typeLabel(props.row.maintenance_type) }}
            </div>
          </q-td>
        </template>

        <template #body-cell-asset_code="props">
          <q-td :props="props">
            <div>{{ props.row.asset_name }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ props.row.asset_code }}</code>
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
            <template v-if="canManage && isLive(props.row)">
              <q-btn
                v-if="props.row.status === 'open'"
                flat
                round
                dense
                icon="play_arrow"
                color="positive"
                @click="onStart(props.row)"
              >
                <q-tooltip>Start work</q-tooltip>
              </q-btn>
              <q-btn
                flat
                round
                dense
                icon="task_alt"
                color="primary"
                @click="openComplete(props.row)"
              >
                <q-tooltip>Complete</q-tooltip>
              </q-btn>
              <q-btn flat round dense icon="edit" color="primary" @click="openForm(props.row)">
                <q-tooltip>Edit</q-tooltip>
              </q-btn>
              <q-btn flat round dense icon="cancel" color="negative" @click="onCancel(props.row)">
                <q-tooltip>Cancel ticket</q-tooltip>
              </q-btn>
            </template>
          </q-td>
        </template>

        <template #no-data>
          <div class="full-width text-center text-grey-6 q-pa-lg">No tickets found.</div>
        </template>
      </q-table>
    </q-card>

    <!-- Create / edit -->
    <q-dialog v-model="dialog" persistent>
      <q-card class="dialog-card">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">{{ form.id ? `Edit ${form.ticket_no}` : 'New Ticket' }}</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <div class="col-12">
                <q-select
                  v-model="form.asset_id"
                  label="Asset *"
                  outlined
                  dense
                  use-input
                  input-debounce="0"
                  emit-value
                  map-options
                  option-value="id"
                  option-label="label"
                  :options="assetChoices"
                  :readonly="!!form.id"
                  :hint="form.id ? 'Cannot change after the ticket is created' : ''"
                  hide-bottom-space
                  :error="!!errors.asset_id"
                  :error-message="errors.asset_id"
                  :rules="[(v) => !!v || 'Required']"
                  @filter="filterAssets"
                >
                  <template #no-option>
                    <q-item
                      ><q-item-section class="text-grey">No assets found</q-item-section></q-item
                    >
                  </template>
                </q-select>
              </div>
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.maintenance_type"
                  label="Type *"
                  outlined
                  dense
                  emit-value
                  map-options
                  :options="typeOptions"
                  hide-bottom-space
                  :error="!!errors.maintenance_type"
                  :error-message="errors.maintenance_type"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.scheduled_date"
                  type="date"
                  label="Scheduled date"
                  stack-label
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.scheduled_date"
                  :error-message="errors.scheduled_date"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="form.title"
                  label="Issue / work to do *"
                  outlined
                  dense
                  maxlength="150"
                  hide-bottom-space
                  :error="!!errors.title"
                  :error-message="errors.title"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.technician"
                  label="Technician / vendor"
                  outlined
                  dense
                  maxlength="120"
                  hide-bottom-space
                  :error="!!errors.technician"
                  :error-message="errors.technician"
                />
              </div>
              <div v-if="form.id" class="col-12 col-sm-6">
                <q-input
                  v-model="form.cost"
                  type="number"
                  min="0"
                  step="0.01"
                  label="Estimated cost"
                  prefix="₱"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.cost"
                  :error-message="errors.cost"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="form.description"
                  type="textarea"
                  autogrow
                  label="Details"
                  outlined
                  dense
                  maxlength="500"
                  hide-bottom-space
                  :error="!!errors.description"
                  :error-message="errors.description"
                />
              </div>
            </div>
            <div v-if="!form.id" class="text-caption text-grey-7 q-mt-sm">
              The asset stays as it is until you start the work.
            </div>
          </q-card-section>

          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              :label="form.id ? 'Save' : 'Create'"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Complete -->
    <q-dialog v-model="completeDialog" persistent>
      <q-card v-if="target" class="small-card">
        <q-form @submit.prevent="onComplete">
          <q-card-section class="row items-start">
            <div>
              <div class="text-h6">Complete {{ target.ticket_no }}</div>
              <div class="text-caption text-grey-7">
                {{ target.asset_code }} · {{ target.title }}
              </div>
            </div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <div class="col-12">
                <q-input
                  v-model="completeForm.resolution"
                  label="What was done *"
                  outlined
                  dense
                  maxlength="500"
                  hide-bottom-space
                  :error="!!completeErrors.resolution"
                  :error-message="completeErrors.resolution"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="completeForm.cost"
                  type="number"
                  min="0"
                  step="0.01"
                  label="Final cost"
                  prefix="₱"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!completeErrors.cost"
                  :error-message="completeErrors.cost"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="completeForm.asset_condition"
                  label="Asset condition now *"
                  outlined
                  dense
                  emit-value
                  map-options
                  :options="conditionOptions"
                  hide-bottom-space
                  :error="!!completeErrors.asset_condition"
                  :error-message="completeErrors.asset_condition"
                />
              </div>
            </div>
            <div class="text-caption text-grey-7 q-mt-sm">The asset goes back to Available.</div>
          </q-card-section>

          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              label="Complete"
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
            <div class="text-h6">{{ detail.title }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ detail.ticket_no }}</code> · {{ detail.asset_code }} {{ detail.asset_name }}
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
          <div v-if="detail.description" class="q-mt-md">
            <div class="text-caption text-grey-7">Details</div>
            <div class="detail-notes">{{ detail.description }}</div>
          </div>
          <div v-if="detail.resolution" class="q-mt-md">
            <div class="text-caption text-grey-7">Resolution</div>
            <div class="detail-notes">{{ detail.resolution }}</div>
          </div>
        </q-card-section>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script src="./script/MaintenancePage.js"></script>

<style lang="scss" scoped src="./css/MaintenancePage.scss"></style>
