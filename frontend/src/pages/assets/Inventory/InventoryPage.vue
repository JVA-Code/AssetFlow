<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Inventory</div>
        <div class="text-caption text-grey-7">
          Consumables and supplies, tracked by stock on hand
        </div>
      </div>
      <q-btn
        v-if="canCreate"
        color="primary"
        icon="add"
        label="Add Item"
        unelevated
        no-caps
        @click="openForm()"
      />
    </div>

    <!-- Stock summary; click to filter -->
    <div class="row q-col-gutter-sm q-mb-md">
      <div v-for="s in summaryCards" :key="s.key" class="col-12 col-sm-4">
        <q-card
          flat
          bordered
          class="summary-card cursor-pointer"
          :class="{ 'summary-card--active': (filters.stock || '') === s.value }"
          @click="filters.stock = s.value"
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
        <div class="col-12 col-md-5">
          <q-input
            v-model="filters.search"
            dense
            outlined
            clearable
            debounce="400"
            placeholder="Search code, name or category"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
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
        <div class="col-12 col-sm-6 col-md-4">
          <q-select
            v-model="filters.stock"
            dense
            outlined
            clearable
            emit-value
            map-options
            :options="stockOptions"
            label="Stock level"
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
        <template #body-cell-item_name="props">
          <q-td :props="props">
            <div class="text-weight-medium">{{ props.value }}</div>
            <div class="text-caption text-grey-7">
              {{ props.row.location_name || 'No location' }}
            </div>
          </q-td>
        </template>

        <template #body-cell-on_hand="props">
          <q-td :props="props">
            <span class="text-weight-bold">{{ props.value }}</span>
            <span class="text-grey-7"> {{ props.row.unit }}</span>
          </q-td>
        </template>

        <template #body-cell-level="props">
          <q-td :props="props">
            <q-badge :color="stockMeta(props.row).color" :label="stockMeta(props.row).label" />
          </q-td>
        </template>

        <template #body-cell-actions="props">
          <q-td :props="props" auto-width>
            <q-btn
              v-if="canUpdate"
              flat
              round
              dense
              icon="sync_alt"
              color="primary"
              @click="openStock(props.row)"
            >
              <q-tooltip>Stock in / out</q-tooltip>
            </q-btn>
            <q-btn flat round dense icon="history" color="grey-8" @click="openHistory(props.row)">
              <q-tooltip>Movement history</q-tooltip>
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
          <div class="full-width text-center text-grey-6 q-pa-lg">No items found.</div>
        </template>
      </q-table>
    </q-card>

    <!-- Add / edit item -->
    <q-dialog v-model="dialog" persistent>
      <q-card class="dialog-card">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">{{ form.id ? `Edit ${form.item_code}` : 'Add Item' }}</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <div class="row q-col-gutter-sm">
              <div class="col-12">
                <q-input
                  v-model="form.item_name"
                  label="Item name *"
                  outlined
                  dense
                  maxlength="150"
                  hide-bottom-space
                  :error="!!errors.item_name"
                  :error-message="errors.item_name"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-select
                  v-model="form.category_id"
                  label="Category"
                  outlined
                  dense
                  clearable
                  emit-value
                  map-options
                  option-value="id"
                  option-label="category_name"
                  :options="categories"
                  hide-bottom-space
                  :error="!!errors.category_id"
                  :error-message="errors.category_id"
                />
              </div>
              <div v-if="canViewLocations" class="col-12 col-sm-6">
                <q-select
                  v-model="form.location_id"
                  label="Storage location"
                  outlined
                  dense
                  clearable
                  emit-value
                  map-options
                  option-value="id"
                  option-label="location_name"
                  :options="locations"
                  hide-bottom-space
                  :error="!!errors.location_id"
                  :error-message="errors.location_id"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.unit"
                  label="Unit *"
                  hint="e.g. pcs, ream, box"
                  outlined
                  dense
                  maxlength="20"
                  hide-bottom-space
                  :error="!!errors.unit"
                  :error-message="errors.unit"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="form.reorder_level"
                  type="number"
                  min="0"
                  label="Reorder level *"
                  hint="Flagged as low at or below this"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!errors.reorder_level"
                  :error-message="errors.reorder_level"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="form.description"
                  label="Notes"
                  outlined
                  dense
                  maxlength="255"
                  hide-bottom-space
                  :error="!!errors.description"
                  :error-message="errors.description"
                />
              </div>
            </div>
            <div v-if="!form.id" class="text-caption text-grey-7 q-mt-sm">
              Stock starts at 0. Use Stock in to record the first delivery.
            </div>
          </q-card-section>

          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              :label="form.id ? 'Save' : 'Add'"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Stock in / out / adjust -->
    <q-dialog v-model="stockDialog" persistent>
      <q-card v-if="stockItem" class="stock-card">
        <q-form @submit.prevent="onStockSave">
          <q-card-section class="row items-start">
            <div>
              <div class="text-h6">{{ stockItem.item_name }}</div>
              <div class="text-caption text-grey-7">
                <code>{{ stockItem.item_code }}</code> · On hand: <b>{{ stockItem.on_hand }}</b>
                {{ stockItem.unit }}
              </div>
            </div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none">
            <q-btn-toggle
              v-model="stock.movement_type"
              class="q-mb-md"
              spread
              no-caps
              unelevated
              toggle-color="primary"
              :options="movementOptions"
            />

            <div class="row q-col-gutter-sm">
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="stock.quantity"
                  type="number"
                  :min="stock.movement_type === 'adjust' ? undefined : 1"
                  :label="stock.movement_type === 'adjust' ? 'Change (+ / −) *' : 'Quantity *'"
                  :hint="stock.movement_type === 'adjust' ? 'e.g. -2 after a recount' : ''"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!stockErrors.quantity"
                  :error-message="stockErrors.quantity"
                  :rules="[(v) => !!v || 'Required']"
                />
              </div>
              <div v-if="stock.movement_type === 'in'" class="col-12 col-sm-6">
                <q-input
                  v-model="stock.unit_cost"
                  type="number"
                  min="0"
                  step="0.01"
                  label="Unit cost"
                  prefix="₱"
                  outlined
                  dense
                  hide-bottom-space
                  :error="!!stockErrors.unit_cost"
                  :error-message="stockErrors.unit_cost"
                />
              </div>
              <div
                v-if="stock.movement_type === 'out' && canViewDepartments"
                class="col-12 col-sm-6"
              >
                <q-select
                  v-model="stock.department_id"
                  label="Issued to"
                  outlined
                  dense
                  clearable
                  emit-value
                  map-options
                  option-value="id"
                  option-label="department_name"
                  :options="departments"
                  hide-bottom-space
                  :error="!!stockErrors.department_id"
                  :error-message="stockErrors.department_id"
                />
              </div>
              <div class="col-12 col-sm-6">
                <q-input
                  v-model="stock.reference_no"
                  label="Reference no."
                  hint="PO, requisition slip, etc."
                  outlined
                  dense
                  maxlength="60"
                  hide-bottom-space
                  :error="!!stockErrors.reference_no"
                  :error-message="stockErrors.reference_no"
                />
              </div>
              <div class="col-12">
                <q-input
                  v-model="stock.remarks"
                  :label="stock.movement_type === 'adjust' ? 'Reason *' : 'Remarks'"
                  outlined
                  dense
                  maxlength="255"
                  hide-bottom-space
                  :error="!!stockErrors.remarks"
                  :error-message="stockErrors.remarks"
                  :rules="stock.movement_type === 'adjust' ? [(v) => !!v || 'Required'] : []"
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
              label="Record"
              :loading="stockSaving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>

    <!-- Movement history -->
    <q-dialog v-model="historyDialog">
      <q-card v-if="historyItem" class="history-card">
        <q-card-section class="row items-start">
          <div>
            <div class="text-h6">{{ historyItem.item_name }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ historyItem.item_code }}</code> · Stock movements
            </div>
          </div>
          <q-space />
          <q-btn v-close-popup flat round dense icon="close" />
        </q-card-section>

        <q-table
          flat
          dense
          :rows="history"
          :columns="historyColumns"
          :loading="historyLoading"
          :rows-per-page-options="[0]"
          hide-pagination
          row-key="id"
        >
          <template #body-cell-quantity="props">
            <q-td :props="props">
              <span :class="props.value < 0 ? 'text-negative' : 'text-positive'">
                {{ props.value > 0 ? `+${props.value}` : props.value }}
              </span>
            </q-td>
          </template>
          <template #body-cell-movement_type="props">
            <q-td :props="props">
              <q-badge
                :color="movementMeta(props.value).color"
                :label="movementMeta(props.value).label"
              />
            </q-td>
          </template>
          <template #body-cell-details="props">
            <q-td :props="props">
              <div>{{ props.row.remarks || '—' }}</div>
              <div class="text-caption text-grey-7">
                {{
                  [
                    props.row.reference_no,
                    props.row.department_name,
                    props.row.unit_cost !== null ? `₱${props.row.unit_cost}` : null,
                  ]
                    .filter(Boolean)
                    .join(' · ')
                }}
              </div>
            </q-td>
          </template>
          <template #no-data>
            <div class="full-width text-center text-grey-6 q-pa-md">No movements yet.</div>
          </template>
        </q-table>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script src="./script/InventoryPage.js"></script>

<style lang="scss" scoped src="./css/InventoryPage.scss"></style>
