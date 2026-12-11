<template>
  <q-page class="q-pa-md">
    <q-pull-to-refresh @refresh="onRefresh">
      <div v-if="loading && !asset" class="text-center q-pa-xl">
        <q-spinner color="primary" size="36px" />
      </div>

      <div v-else-if="notFound" class="text-center q-pa-lg">
        <q-icon name="search_off" size="56px" color="grey-5" />
        <div class="text-subtitle1 q-mt-sm">No asset found</div>
        <div class="text-caption text-grey-7 q-mb-md">
          Nothing matches <code>{{ code }}</code> that you are allowed to see.
        </div>
        <q-btn color="primary" no-caps unelevated label="Back to scan" :to="{ name: 'scan' }" />
      </div>

      <div v-else-if="error" class="text-center q-pa-lg">
        <q-icon name="cloud_off" size="56px" color="grey-5" />
        <div class="text-subtitle1 q-mt-sm">{{ error }}</div>
        <q-btn class="q-mt-md" color="primary" no-caps unelevated label="Try again" @click="load" />
      </div>

      <template v-else-if="asset">
        <q-card flat bordered class="q-mb-md">
          <q-card-section>
            <div class="text-h6">{{ asset.asset_name }}</div>
            <div class="text-caption text-grey-7">
              <code>{{ asset.asset_code }}</code> · {{ asset.category_name }}
            </div>
            <div class="q-mt-sm">
              <q-badge
                :color="statusMeta(asset.status).color"
                :label="statusMeta(asset.status).label"
              />
              <q-badge
                class="q-ml-xs"
                :color="conditionMeta(asset.condition_status).color"
                :label="conditionMeta(asset.condition_status).label"
              />
            </div>
          </q-card-section>
        </q-card>

        <q-card flat bordered class="q-mb-md">
          <q-list separator>
            <q-item v-for="f in fields" :key="f.label">
              <q-item-section>
                <q-item-label caption>{{ f.label }}</q-item-label>
                <q-item-label>{{ f.value }}</q-item-label>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>

        <q-card v-if="asset.description" flat bordered class="q-mb-md">
          <q-card-section>
            <div class="text-caption text-grey-7">Notes</div>
            <div class="notes">{{ asset.description }}</div>
          </q-card-section>
        </q-card>

        <div class="text-subtitle2 q-mb-sm">Status history</div>
        <q-timeline v-if="asset.history?.length" color="primary" layout="dense" class="q-pl-xs">
          <q-timeline-entry
            v-for="h in asset.history"
            :key="h.id"
            :color="statusMeta(h.to_status).color"
            :title="statusMeta(h.to_status).label"
            :subtitle="formatDateTime(h.created_at)"
          >
            <div v-if="h.remarks" class="text-body2">{{ h.remarks }}</div>
            <div class="text-caption text-grey-7">by {{ h.changed_by || 'system' }}</div>
          </q-timeline-entry>
        </q-timeline>
        <div v-else class="text-grey-6">No history yet.</div>
      </template>
    </q-pull-to-refresh>
  </q-page>
</template>

<script src="./script/AssetDetailPage.js"></script>

<style lang="scss" scoped src="./css/AssetDetailPage.scss"></style>
