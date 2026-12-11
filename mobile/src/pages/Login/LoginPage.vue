<template>
  <q-page class="login-page flex flex-center q-pa-md">
    <div class="login-box">
      <div class="text-center q-mb-lg">
        <q-icon name="qr_code_scanner" size="56px" color="primary" />
        <div class="text-h5 text-weight-bold q-mt-sm">AssetFlow</div>
        <div class="text-caption text-grey-7">Scan an asset label to see its details</div>
      </div>

      <q-form class="q-gutter-md" @submit.prevent="onSubmit">
        <q-input
          v-model="form.server"
          label="Server address"
          hint="e.g. 192.168.1.10:8081"
          outlined
          autocapitalize="off"
          autocorrect="off"
          inputmode="url"
          :rules="[(v) => !!v || 'Required']"
        >
          <template #prepend><q-icon name="dns" /></template>
        </q-input>

        <q-input
          v-model="form.username"
          label="Username"
          outlined
          autocomplete="username"
          autocapitalize="off"
          autocorrect="off"
          :rules="[(v) => !!v || 'Required']"
        >
          <template #prepend><q-icon name="person" /></template>
        </q-input>

        <q-input
          v-model="form.password"
          label="Password"
          outlined
          autocomplete="current-password"
          :type="showPassword ? 'text' : 'password'"
          :rules="[(v) => !!v || 'Required']"
        >
          <template #prepend><q-icon name="lock" /></template>
          <template #append>
            <q-icon
              :name="showPassword ? 'visibility_off' : 'visibility'"
              class="cursor-pointer"
              @click="showPassword = !showPassword"
            />
          </template>
        </q-input>

        <q-banner v-if="error" dense rounded class="bg-red-1 text-negative">{{ error }}</q-banner>

        <q-btn
          type="submit"
          color="primary"
          label="Sign in"
          size="lg"
          unelevated
          no-caps
          class="full-width"
          :loading="loading"
        />
      </q-form>
    </div>
  </q-page>
</template>

<script src="./script/LoginPage.js"></script>

<style lang="scss" scoped src="./css/LoginPage.scss"></style>
