<template>
  <q-page class="q-pa-md">
    <div class="text-center q-py-lg">
      <q-btn
        round
        unelevated
        color="primary"
        icon="qr_code_scanner"
        class="scan-button"
        :loading="scanning"
        :disable="!scannable"
        @click="onScan"
      />
      <div class="text-subtitle1 text-weight-medium q-mt-md">Scan QR label</div>
      <div v-if="scannable" class="text-caption text-grey-7">Point the camera at an asset tag</div>
    </div>

    <q-banner v-if="!scannable" dense rounded class="bg-orange-1 text-orange-10 q-mb-md">
      Camera scanning works in the installed Android app. You can still type the asset code below.
    </q-banner>

    <q-form class="row q-col-gutter-sm items-start" @submit.prevent="openCode(code)">
      <div class="col">
        <q-input
          v-model="code"
          label="Or enter the asset code"
          placeholder="LAP-2026-00001"
          outlined
          dense
          autocapitalize="characters"
          autocorrect="off"
          hide-bottom-space
        />
      </div>
      <div class="col-auto">
        <q-btn
          type="submit"
          color="primary"
          icon="arrow_forward"
          unelevated
          :disable="!code.trim()"
        />
      </div>
    </q-form>

    <div v-if="recent.length" class="q-mt-lg">
      <div class="row items-center">
        <div class="text-subtitle2 col">Recently viewed</div>
        <q-btn flat dense no-caps size="sm" color="grey-7" label="Clear" @click="clearRecent" />
      </div>
      <q-list separator>
        <q-item v-for="r in recent" :key="r.asset_code" clickable @click="openCode(r.asset_code)">
          <q-item-section>
            <q-item-label>{{ r.asset_name }}</q-item-label>
            <q-item-label caption>{{ r.asset_code }}</q-item-label>
          </q-item-section>
          <q-item-section side><q-icon name="chevron_right" /></q-item-section>
        </q-item>
      </q-list>
    </div>
  </q-page>
</template>

<script src="./script/ScanPage.js"></script>

<style lang="scss" scoped src="./css/ScanPage.scss"></style>
