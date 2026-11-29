<template>
  <q-card class="auth-card" flat>
    <q-card-section class="text-center q-pb-none">
      <q-icon name="inventory_2" size="48px" color="primary" />
      <div class="text-h5 text-weight-bold q-mt-sm">AssetFlow</div>
      <div class="text-caption text-grey-7">Asset Management System</div>
    </q-card-section>

    <q-card-section>
      <q-banner v-if="error" dense rounded class="bg-red-1 text-negative q-mb-md">
        <template #avatar><q-icon name="error_outline" /></template>
        {{ error }}
      </q-banner>

      <q-form @submit.prevent="onSubmit">
        <q-input
          v-model.trim="form.username"
          label="Username"
          outlined
          autofocus
          autocomplete="username"
          class="q-mb-sm"
          :rules="[(v) => !!v || 'Username is required']"
        >
          <template #prepend><q-icon name="person" /></template>
        </q-input>

        <q-input
          v-model="form.password"
          label="Password"
          outlined
          :type="showPassword ? 'text' : 'password'"
          autocomplete="current-password"
          :rules="[(v) => !!v || 'Password is required']"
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

        <q-btn
          type="submit"
          label="Log in"
          color="primary"
          class="full-width q-mt-sm"
          size="md"
          unelevated
          no-caps
          :loading="loading"
        />
      </q-form>
    </q-card-section>
  </q-card>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const form = reactive({ username: '', password: '' })
const showPassword = ref(false)
const loading = ref(false)
const error = ref('')

const onSubmit = async () => {
  loading.value = true
  error.value = ''

  try {
    const user = await auth.login(form.username, form.password)

    if (user.must_change_password) {
      router.replace({ name: 'change-password' })
    } else {
      router.replace(route.query.redirect || '/')
    }
  } catch (e) {
    error.value = e.response?.data?.message || 'Unable to connect to the server.'
    form.password = ''
  } finally {
    loading.value = false
  }
}
</script>

<style scoped>
.auth-card {
  width: 100%;
  max-width: 400px;
  border-radius: 12px;
}
</style>
