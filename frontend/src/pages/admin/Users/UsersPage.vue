<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Users</div>
        <div class="text-caption text-grey-7">System accounts, their roles and sign-in status</div>
      </div>
      <q-btn
        v-if="canManage"
        color="primary"
        icon="person_add"
        label="Create Account"
        unelevated
        no-caps
        @click="openCreate"
      />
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
            placeholder="Search username, name, no. or email"
          >
            <template #prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
          <q-select
            v-model="filters.role_id"
            dense
            outlined
            clearable
            emit-value
            map-options
            option-value="id"
            option-label="role_name"
            :options="roles"
            label="Role"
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
        <template #body-cell-username="props">
          <q-td :props="props">
            <div class="text-weight-medium">
              {{ props.value }}
              <q-badge
                v-if="props.row.id === auth.user?.id"
                color="blue-1"
                text-color="primary"
                label="You"
                class="q-ml-xs"
              />
            </div>
            <div class="text-caption text-grey-7">
              {{ props.row.full_name
              }}<span v-if="props.row.employee_no"> · {{ props.row.employee_no }}</span>
            </div>
          </q-td>
        </template>

        <template #body-cell-role_name="props">
          <q-td :props="props">
            <q-chip
              dense
              square
              :color="props.row.role_code === 'super_admin' ? 'deep-purple-1' : 'grey-3'"
              class="q-ma-none"
            >
              {{ props.value }}
            </q-chip>
          </q-td>
        </template>

        <template #body-cell-is_active="props">
          <q-td :props="props">
            <div class="row q-gutter-xs justify-center">
              <q-badge
                :color="props.row.is_active ? 'positive' : 'grey'"
                :label="props.row.is_active ? 'Active' : 'Inactive'"
              />
              <q-badge v-if="props.row.is_locked" color="negative" label="Locked" />
              <q-badge
                v-if="props.row.must_change_password"
                color="orange-1"
                text-color="orange-10"
                label="Temp password"
              >
                <q-tooltip>Must change password at next login</q-tooltip>
              </q-badge>
            </div>
          </q-td>
        </template>

        <template #body-cell-actions="props">
          <q-td :props="props" auto-width>
            <template v-if="canManage && canTouch(props.row)">
              <q-btn
                v-if="props.row.is_locked"
                flat
                round
                dense
                icon="lock_open"
                color="orange-8"
                @click="onUnlock(props.row)"
              >
                <q-tooltip>Unlock</q-tooltip>
              </q-btn>
              <q-btn flat round dense icon="edit" color="primary" @click="openEdit(props.row)">
                <q-tooltip>Edit</q-tooltip>
              </q-btn>
              <q-btn
                v-if="!isSelf(props.row)"
                flat
                round
                dense
                icon="key"
                color="grey-8"
                @click="onReset(props.row)"
              >
                <q-tooltip>Reset password</q-tooltip>
              </q-btn>
              <q-btn
                v-if="!isSelf(props.row)"
                flat
                round
                dense
                icon="archive"
                color="negative"
                @click="onArchive(props.row)"
              >
                <q-tooltip>Archive</q-tooltip>
              </q-btn>
            </template>
          </q-td>
        </template>

        <template #no-data>
          <div class="full-width text-center text-grey-6 q-pa-lg">No accounts found.</div>
        </template>
      </q-table>
    </q-card>

    <!-- Create / edit -->
    <q-dialog v-model="dialog" persistent>
      <q-card class="dialog-card">
        <q-form @submit.prevent="onSave">
          <q-card-section class="row items-center">
            <div class="text-h6">{{ form.id ? 'Edit Account' : 'Create Account' }}</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>

          <q-card-section class="q-pt-none q-gutter-y-sm">
            <q-select
              v-if="!form.id"
              v-model="form.employee_id"
              label="Employee *"
              outlined
              dense
              use-input
              emit-value
              map-options
              option-value="id"
              option-label="full_name"
              :options="filteredEmployees"
              hide-bottom-space
              :error="!!errors.employee_id"
              :error-message="errors.employee_id"
              :rules="[(v) => !!v || 'Required']"
              @filter="filterEmployees"
              @update:model-value="suggestUsername"
            >
              <template #option="scope">
                <q-item v-bind="scope.itemProps">
                  <q-item-section>
                    <q-item-label>{{ scope.opt.full_name }}</q-item-label>
                    <q-item-label caption
                      >{{ scope.opt.employee_no
                      }}<span v-if="scope.opt.email"> · {{ scope.opt.email }}</span></q-item-label
                    >
                  </q-item-section>
                </q-item>
              </template>
              <template #no-option>
                <q-item
                  ><q-item-section class="text-grey-7"
                    >No employees without an account.</q-item-section
                  ></q-item
                >
              </template>
            </q-select>
            <q-input
              v-else
              :model-value="form.full_name"
              label="Employee"
              outlined
              dense
              readonly
            />

            <q-input
              v-model="form.username"
              label="Username *"
              outlined
              dense
              maxlength="60"
              hint="Letters, numbers, dot, dash or underscore"
              hide-bottom-space
              :error="!!errors.username"
              :error-message="errors.username"
              :rules="[(v) => !!v || 'Required']"
            />

            <q-select
              v-model="form.role_id"
              label="Role *"
              outlined
              dense
              emit-value
              map-options
              option-value="id"
              option-label="role_name"
              :options="roles"
              :disable="editingSelf"
              :hint="editingSelf ? 'You cannot change your own role' : ''"
              hide-bottom-space
              :error="!!errors.role_id"
              :error-message="errors.role_id"
              :rules="[(v) => !!v || 'Required']"
            />

            <div v-if="form.id">
              <q-toggle v-model="form.is_active" label="Active" :disable="editingSelf" />
              <div v-if="errors.is_active" class="text-negative text-caption">
                {{ errors.is_active }}
              </div>
            </div>
            <div v-else class="text-caption text-grey-7">
              <q-icon name="info" /> A temporary password will be generated. The user must change it
              on first login.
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

    <TempPasswordDialog
      v-model="credentials.show"
      :title="credentials.title"
      :username="credentials.username"
      :password="credentials.password"
    />
  </q-page>
</template>

<script src="./script/UsersPage.js"></script>

<style lang="scss" scoped src="./css/UsersPage.scss"></style>
