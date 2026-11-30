<template>
  <q-page class="q-pa-md">
    <div class="row items-center q-mb-md">
      <div class="col">
        <div class="text-h6 text-weight-bold">Roles &amp; Permissions</div>
        <div class="text-caption text-grey-7">What each role can see and do</div>
      </div>
      <q-btn
        v-if="canManage"
        color="primary"
        icon="add"
        label="Add Role"
        unelevated
        no-caps
        @click="createDialog = true"
      />
    </div>

    <div class="row q-col-gutter-md">
      <!-- Role list -->
      <div class="col-12 col-md-4 col-lg-3">
        <q-card flat bordered>
          <q-list separator>
            <q-item
              v-for="role in roles"
              :key="role.id"
              clickable
              :active="selected?.id === role.id"
              active-class="bg-blue-1 text-primary"
              @click="select(role.id)"
            >
              <q-item-section>
                <q-item-label class="text-weight-medium">{{ role.role_name }}</q-item-label>
                <q-item-label caption>
                  {{ role.user_count }} user{{ role.user_count === 1 ? '' : 's' }} ·
                  {{ scopeLabel(role.data_scope) }}
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <q-badge v-if="!role.is_system" color="teal-1" text-color="teal-9" label="Custom" />
              </q-item-section>
            </q-item>
          </q-list>
          <q-inner-loading :showing="loadingRoles" />
        </q-card>
      </div>

      <!-- Role detail -->
      <div class="col-12 col-md-8 col-lg-9">
        <q-card v-if="selected" flat bordered>
          <q-form @submit.prevent="onSave">
            <q-card-section>
              <div class="row items-center q-mb-sm">
                <div class="col">
                  <div class="text-subtitle1 text-weight-bold">{{ selected.role_name }}</div>
                  <div class="text-caption text-grey-7">
                    <code>{{ selected.role_code }}</code> · {{ form.permissions.length }} of
                    {{ catalog.length }} permissions
                  </div>
                </div>
                <q-btn
                  v-if="canManage && !selected.is_system"
                  flat
                  no-caps
                  color="negative"
                  icon="delete"
                  label="Delete role"
                  :disable="selected.user_count > 0"
                  @click="onDelete"
                >
                  <q-tooltip v-if="selected.user_count > 0"
                    >Move its users to another role first</q-tooltip
                  >
                </q-btn>
              </div>

              <q-banner
                v-if="lockedReason"
                dense
                class="bg-grey-2 text-grey-8 rounded-borders q-mb-md"
              >
                <template #avatar><q-icon name="lock" color="grey-7" /></template>
                {{ lockedReason }}
              </q-banner>

              <div class="row q-col-gutter-sm">
                <div class="col-12 col-sm-6">
                  <q-input
                    v-model="form.role_name"
                    label="Role name *"
                    outlined
                    dense
                    maxlength="60"
                    :readonly="readonly"
                    hide-bottom-space
                    :error="!!errors.role_name"
                    :error-message="errors.role_name"
                    :rules="[(v) => !!v || 'Required']"
                  />
                </div>
                <div class="col-12 col-sm-6">
                  <q-select
                    v-model="form.data_scope"
                    label="Data scope"
                    outlined
                    dense
                    emit-value
                    map-options
                    :options="scopeOptions"
                    :readonly="readonly || !!selected.is_system"
                    :hint="selected.is_system && !readonly ? 'Fixed for built-in roles' : ''"
                    hide-bottom-space
                    :error="!!errors.data_scope"
                    :error-message="errors.data_scope"
                  />
                </div>
                <div class="col-12">
                  <q-input
                    v-model="form.description"
                    label="Description"
                    outlined
                    dense
                    maxlength="255"
                    :readonly="readonly"
                    hide-bottom-space
                    :error="!!errors.description"
                    :error-message="errors.description"
                  />
                </div>
              </div>
            </q-card-section>

            <q-separator />

            <q-card-section>
              <div class="text-subtitle2 q-mb-sm">Permissions</div>
              <div v-if="errors.permissions" class="text-negative text-caption q-mb-sm">
                {{ errors.permissions }}
              </div>

              <div class="permission-grid">
                <div v-for="group in groups" :key="group.module" class="permission-group">
                  <q-checkbox
                    :model-value="groupState(group)"
                    :label="moduleLabel(group.module)"
                    :disable="readonly"
                    dense
                    class="text-weight-medium q-mb-xs"
                    @update:model-value="toggleGroup(group, $event)"
                  />
                  <div class="q-pl-lg column">
                    <q-checkbox
                      v-for="p in group.items"
                      :key="p.permission_code"
                      v-model="form.permissions"
                      :val="p.permission_code"
                      :label="actionLabel(p)"
                      :disable="readonly"
                      dense
                      size="sm"
                      class="text-body2"
                    />
                  </div>
                </div>
              </div>
            </q-card-section>

            <q-card-actions v-if="!readonly" align="right" class="q-pa-md">
              <q-btn
                flat
                no-caps
                label="Discard changes"
                color="grey-8"
                :disable="!dirty"
                @click="select(selected.id)"
              />
              <q-btn
                type="submit"
                unelevated
                no-caps
                color="primary"
                label="Save"
                :loading="saving"
                :disable="!dirty"
              />
            </q-card-actions>
          </q-form>
        </q-card>

        <q-card v-else flat bordered class="text-center text-grey-6 q-pa-xl"
          >Select a role to see its permissions.</q-card
        >
      </div>
    </div>

    <!-- New custom role -->
    <q-dialog v-model="createDialog" persistent @hide="resetCreate">
      <q-card class="dialog-card">
        <q-form @submit.prevent="onCreate">
          <q-card-section class="row items-center">
            <div class="text-h6">Add Role</div>
            <q-space />
            <q-btn v-close-popup flat round dense icon="close" />
          </q-card-section>
          <q-card-section class="q-pt-none q-gutter-y-sm">
            <q-input
              v-model="newRole.role_name"
              label="Role name *"
              outlined
              dense
              maxlength="60"
              hide-bottom-space
              :error="!!createErrors.role_name"
              :error-message="createErrors.role_name"
              :rules="[(v) => !!v || 'Required']"
              @update:model-value="suggestCode"
            />
            <q-input
              v-model="newRole.role_code"
              label="Role code *"
              outlined
              dense
              maxlength="30"
              hint="Lowercase, e.g. auditor"
              hide-bottom-space
              :error="!!createErrors.role_code"
              :error-message="createErrors.role_code"
              :rules="[(v) => !!v || 'Required']"
              @update:model-value="codeTouched = true"
            />
            <q-select
              v-model="newRole.data_scope"
              label="Data scope *"
              outlined
              dense
              emit-value
              map-options
              :options="scopeOptions"
              hide-bottom-space
              :error="!!createErrors.data_scope"
              :error-message="createErrors.data_scope"
            />
            <div class="text-caption text-grey-7">
              You can tick its permissions after creating it.
            </div>
          </q-card-section>
          <q-card-actions align="right" class="q-pa-md">
            <q-btn v-close-popup flat no-caps label="Cancel" color="grey-8" />
            <q-btn
              type="submit"
              unelevated
              no-caps
              color="primary"
              label="Create"
              :loading="saving"
            />
          </q-card-actions>
        </q-form>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script src="./script/RolesPage.js"></script>

<style lang="scss" scoped src="./css/RolesPage.scss"></style>
