<template>
  <q-page class="q-pa-md">
    <div class="text-h5 text-weight-bold">Welcome, {{ firstName }}</div>
    <div class="text-grey-7 q-mb-lg">{{ today }}</div>

    <div class="row q-col-gutter-md">
      <div v-for="card in cards" :key="card.label" class="col-12 col-sm-6 col-md-3">
        <q-card flat bordered>
          <q-card-section class="row items-center no-wrap">
            <q-avatar :color="card.color" text-color="white" :icon="card.icon" />
            <div class="q-ml-md">
              <div class="text-caption text-grey-7">{{ card.label }}</div>
              <div class="text-h6">{{ card.value }}</div>
            </div>
          </q-card-section>
        </q-card>
      </div>
    </div>

    <q-card flat bordered class="q-mt-md">
      <q-card-section>
        <div class="text-subtitle1 text-weight-medium">Your access</div>
        <div class="text-caption text-grey-7 q-mb-sm">
          {{ auth.user?.role_name }} · {{ scopeLabel }}
        </div>
        <q-chip
          v-for="p in auth.permissions"
          :key="p"
          dense
          square
          color="blue-1"
          text-color="primary"
          :label="p"
        />
      </q-card-section>
    </q-card>
  </q-page>
</template>

<script setup>
import { computed } from 'vue'
import { date } from 'quasar'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const firstName = computed(() => (auth.user?.full_name || '').split(' ')[0])
const today = date.formatDate(Date.now(), 'dddd, MMMM D, YYYY')

const scopeLabel = computed(
  () =>
    ({
      all: 'Organization-wide access',
      department: 'Department access',
      self: 'Personal access',
    })[auth.user?.data_scope] || '',
)

// Placeholder values until the asset modules are built
const cards = [
  { label: 'Total Assets', value: '—', icon: 'inventory_2', color: 'primary' },
  { label: 'Assigned', value: '—', icon: 'assignment_ind', color: 'teal' },
  { label: 'Under Maintenance', value: '—', icon: 'build', color: 'orange' },
  { label: 'Pending Requests', value: '—', icon: 'pending_actions', color: 'purple' },
]
</script>
