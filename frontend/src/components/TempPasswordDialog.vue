<template>
  <q-dialog v-model="model" persistent>
    <q-card style="width: 440px; max-width: 95vw">
      <q-card-section class="row items-center q-pb-sm">
        <q-icon name="key" color="primary" size="sm" class="q-mr-sm" />
        <div class="text-h6">{{ title }}</div>
      </q-card-section>

      <q-card-section class="q-pt-none">
        <p class="text-body2 text-grey-8">
          Give these to <b>{{ username }}</b>. They'll be asked to set their own password on first
          login.
        </p>

        <q-input :model-value="username" label="Username" outlined dense readonly class="q-mb-sm">
          <template #append>
            <q-btn flat round dense icon="content_copy" @click="copy(username)"
              ><q-tooltip>Copy</q-tooltip></q-btn
            >
          </template>
        </q-input>

        <q-input
          :model-value="password"
          label="Temporary password"
          outlined
          dense
          readonly
          input-class="text-weight-bold"
          input-style="font-family: monospace; letter-spacing: 1px"
        >
          <template #append>
            <q-btn flat round dense icon="content_copy" @click="copy(password)"
              ><q-tooltip>Copy</q-tooltip></q-btn
            >
          </template>
        </q-input>

        <q-banner dense class="bg-orange-1 text-orange-10 q-mt-md rounded-borders">
          <template #avatar><q-icon name="warning" color="orange-8" /></template>
          This password is shown only once. Copy it before closing.
        </q-banner>
      </q-card-section>

      <q-card-actions align="right" class="q-pa-md">
        <q-btn unelevated no-caps color="primary" label="Done" @click="model = false" />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>

<script setup>
import { copyToClipboard, Notify } from 'quasar'

const model = defineModel({ type: Boolean, default: false })

defineProps({
  title: { type: String, default: 'Temporary password' },
  username: { type: String, default: '' },
  password: { type: String, default: '' },
})

const copy = async (text) => {
  try {
    await copyToClipboard(text)
    Notify.create({ type: 'positive', message: 'Copied.', timeout: 1200 })
  } catch {
    Notify.create({
      type: 'negative',
      message: 'Copy failed. Select the text and copy it manually.',
    })
  }
}
</script>
