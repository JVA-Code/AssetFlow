<template>
  <q-page class="q-pa-md">
    <q-card v-if="user" flat bordered class="q-mb-md">
      <q-card-section class="row items-center no-wrap">
        <q-avatar color="primary" text-color="white" size="52px">{{ initials }}</q-avatar>
        <div class="q-ml-md">
          <div class="text-subtitle1 text-weight-bold">{{ user.full_name || user.username }}</div>
          <div class="text-caption text-grey-7">{{ user.role_name }}</div>
        </div>
      </q-card-section>
      <q-separator />
      <q-list separator>
        <q-item>
          <q-item-section>
            <q-item-label caption>Username</q-item-label>
            <q-item-label>{{ user.username }}</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section>
            <q-item-label caption>Department</q-item-label>
            <q-item-label>{{ user.department_name || '—' }}</q-item-label>
          </q-item-section>
        </q-item>
        <q-item>
          <q-item-section>
            <q-item-label caption>Server</q-item-label>
            <q-item-label>{{ serverUrl }}</q-item-label>
          </q-item-section>
        </q-item>
      </q-list>
    </q-card>

    <q-btn
      color="negative"
      outline
      no-caps
      icon="logout"
      label="Sign out"
      class="full-width"
      :loading="loading"
      @click="onLogout"
    />
  </q-page>
</template>

<script src="./script/AccountPage.js"></script>

<style lang="scss" scoped src="./css/AccountPage.scss"></style>
