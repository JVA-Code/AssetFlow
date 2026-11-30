<template>
  <q-layout view="lHh Lpr lFf">
    <q-header elevated class="bg-white text-grey-9">
      <q-toolbar>
        <q-btn flat dense round icon="menu" aria-label="Menu" @click="drawer = !drawer" />

        <q-toolbar-title class="text-subtitle1 text-weight-medium">
          {{ route.meta.title || 'AssetFlow' }}
        </q-toolbar-title>

        <q-btn flat no-caps class="q-px-sm">
          <q-avatar size="32px" color="primary" text-color="white">{{ initials }}</q-avatar>
          <div class="column items-start q-ml-sm gt-xs">
            <div class="text-body2 text-weight-medium">{{ auth.user?.full_name }}</div>
            <div class="text-caption text-grey-7 role-caption">
              {{ auth.user?.role_name }}
            </div>
          </div>
          <q-icon name="expand_more" class="q-ml-xs" />

          <q-menu anchor="bottom right" self="top right">
            <q-list class="user-menu">
              <q-item>
                <q-item-section>
                  <q-item-label>{{ auth.user?.username }}</q-item-label>
                  <q-item-label caption>{{
                    auth.user?.department_name || 'No department'
                  }}</q-item-label>
                </q-item-section>
              </q-item>
              <q-separator />
              <q-item v-close-popup clickable :to="{ name: 'change-password' }">
                <q-item-section avatar><q-icon name="key" /></q-item-section>
                <q-item-section>Change password</q-item-section>
              </q-item>
              <q-item v-close-popup clickable @click="onLogout">
                <q-item-section avatar><q-icon name="logout" color="negative" /></q-item-section>
                <q-item-section class="text-negative">Log out</q-item-section>
              </q-item>
            </q-list>
          </q-menu>
        </q-btn>
      </q-toolbar>
    </q-header>

    <q-drawer v-model="drawer" show-if-above bordered :width="260" class="bg-grey-1 column no-wrap">
      <div class="row items-center q-px-md q-py-md">
        <q-icon name="inventory_2" size="28px" color="primary" />
        <div class="text-h6 text-weight-bold q-ml-sm text-primary">AssetFlow</div>
      </div>

      <q-scroll-area class="col" :thumb-style="thumbStyle" :bar-style="barStyle">
        <q-list padding>
          <template v-for="(group, i) in menu" :key="i">
            <q-item-label v-if="group.header" header class="text-uppercase text-caption q-pb-xs">
              {{ group.header }}
            </q-item-label>

            <q-item
              v-for="item in group.items"
              :key="item.label"
              v-ripple
              clickable
              :to="item.soon ? undefined : item.to"
              :disable="item.soon"
              exact
              active-class="text-primary bg-blue-1 text-weight-medium"
              class="q-mx-sm rounded-borders"
            >
              <q-item-section avatar><q-icon :name="item.icon" /></q-item-section>
              <q-item-section>{{ item.label }}</q-item-section>
              <q-item-section v-if="item.soon" side>
                <q-badge outline color="grey-6" label="Soon" />
              </q-item-section>
            </q-item>
          </template>
        </q-list>
      </q-scroll-area>
    </q-drawer>

    <q-page-container>
      <router-view />
    </q-page-container>
  </q-layout>
</template>

<script src="./script/MainLayout.js"></script>

<style lang="scss" scoped src="./css/MainLayout.scss"></style>
