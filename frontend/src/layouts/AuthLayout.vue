<template>
  <q-layout view="hHh lpR fFf">
    <q-page-container>
      <q-page class="auth-page flex flex-center q-pa-md">
        <router-view />
      </q-page>
    </q-page-container>
  </q-layout>
</template>

<style scoped>
.auth-page {
  background: linear-gradient(135deg, #0d47a1 0%, #1976d2 55%, #26a69a 100%);
}
</style>
