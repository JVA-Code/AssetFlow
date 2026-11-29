<template>
  <q-card class="auth-card" flat>
    <q-card-section>
      <div class="text-h6 text-weight-bold">Change Password</div>
      <div class="text-caption text-grey-7">
        Use at least 8 characters with an uppercase letter, a lowercase letter and a number.
      </div>
    </q-card-section>

    <q-card-section class="q-pt-none">
      <q-banner v-if="forced" dense rounded class="bg-blue-1 text-primary q-mb-md">
        <template #avatar><q-icon name="info" /></template>
        You need to change your password before continuing.
      </q-banner>

      <q-form ref="formRef" class="q-gutter-sm" @submit.prevent="onSubmit">
        <q-input
          v-model="form.current_password"
          label="Current password"
          type="password"
          outlined
          autocomplete="current-password"
          :error="!!errors.current_password"
          :error-message="errors.current_password"
          :rules="[(v) => !!v || 'Required']"
        />
        <q-input
          v-model="form.new_password"
          label="New password"
          type="password"
          outlined
          autocomplete="new-password"
          :error="!!errors.new_password"
          :error-message="errors.new_password"
          :rules="[(v) => !!v || 'Required', passwordRule]"
        />
        <q-input
          v-model="form.confirm_password"
          label="Confirm new password"
          type="password"
          outlined
          autocomplete="new-password"
          :error="!!errors.confirm_password"
          :error-message="errors.confirm_password"
          :rules="[(v) => v === form.new_password || 'Passwords do not match']"
        />

        <div class="row q-gutter-sm justify-end q-pt-sm">
          <q-btn v-if="forced" flat no-caps label="Log out" color="grey-8" @click="onLogout" />
          <q-btn v-else flat no-caps label="Cancel" color="grey-8" @click="router.back()" />
          <q-btn
            type="submit"
            label="Update password"
            color="primary"
            unelevated
            no-caps
            :loading="loading"
          />
        </div>
      </q-form>
    </q-card-section>
  </q-card>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Notify } from 'quasar'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const router = useRouter()

const forced = computed(() => auth.mustChangePassword)
const form = reactive({ current_password: '', new_password: '', confirm_password: '' })
const errors = reactive({})
const loading = ref(false)

// Lists exactly what the new password is missing
const passwordRule = (v = '') => {
  const missing = []
  if (v.length < 8) missing.push('8 characters')
  if (!/[A-Z]/.test(v)) missing.push('an uppercase letter')
  if (!/[a-z]/.test(v)) missing.push('a lowercase letter')
  if (!/\d/.test(v)) missing.push('a number')
  return missing.length === 0 || `Needs ${missing.join(', ')}`
}

const onSubmit = async () => {
  Object.keys(errors).forEach((k) => delete errors[k])
  loading.value = true

  try {
    await auth.changePassword(form)
    Notify.create({ type: 'positive', message: 'Password changed successfully.' })
    router.replace('/')
  } catch (e) {
    const data = e.response?.data
    if (data?.data?.errors) {
      Object.assign(errors, data.data.errors)
    } else {
      Notify.create({ type: 'negative', message: data?.message || e.message })
    }
  } finally {
    loading.value = false
  }
}

const onLogout = async () => {
  await auth.logout()
  router.replace({ name: 'login' })
}
</script>

<style scoped>
.auth-card {
  width: 100%;
  max-width: 420px;
  border-radius: 12px;
}
</style>
