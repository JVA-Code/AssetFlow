<template>
  <q-page class="q-pa-md">
    <q-input
      v-model="search"
      outlined
      dense
      clearable
      debounce="400"
      placeholder="Search code, name, serial or brand"
    >
      <template #prepend><q-icon name="search" /></template>
    </q-input>

    <q-list separator class="q-mt-sm">
      <q-item v-for="a in rows" :key="a.id" clickable @click="open(a)">
        <q-item-section>
          <q-item-label lines="1">{{ a.asset_name }}</q-item-label>
          <q-item-label caption
            >{{ a.asset_code }} · {{ a.location_name || 'No location' }}</q-item-label
          >
        </q-item-section>
        <q-item-section side>
          <q-badge :color="statusMeta(a.status).color" :label="statusMeta(a.status).label" />
        </q-item-section>
      </q-item>
    </q-list>

    <div v-if="loading" class="text-center q-pa-md"><q-spinner color="primary" size="28px" /></div>

    <div v-else-if="!rows.length" class="text-center text-grey-6 q-pa-lg">No assets found.</div>

    <div v-else-if="rows.length < total" class="text-center q-pa-md">
      <q-btn flat no-caps color="primary" label="Load more" @click="loadMore" />
    </div>
  </q-page>
</template>

<script src="./script/AssetsPage.js"></script>

<style lang="scss" scoped src="./css/AssetsPage.scss"></style>
