<template>
  <q-layout view="hHh lpR fFf">
    <q-header class="bg-primary text-white">
      <q-toolbar>
        <q-btn v-if="showBack" flat round dense icon="arrow_back" @click="goBack" />
        <q-toolbar-title class="text-weight-bold">{{ title }}</q-toolbar-title>
      </q-toolbar>
    </q-header>

    <q-page-container>
      <router-view />
    </q-page-container>

    <q-footer elevated class="bg-white text-grey-8">
      <q-tabs no-caps dense active-color="primary" indicator-color="primary" class="nav-tabs">
        <q-route-tab
          v-for="t in tabs"
          :key="t.name"
          :to="{ name: t.name }"
          :icon="t.icon"
          :label="t.label"
          exact
        />
      </q-tabs>
    </q-footer>
  </q-layout>
</template>

<script src="./script/MobileLayout.js"></script>

<style lang="scss" scoped src="./css/MobileLayout.scss"></style>
