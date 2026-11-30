import { computed, defineComponent } from 'vue'
import { copyToClipboard, Notify } from 'quasar'

export default defineComponent({
  name: 'TempPasswordDialog',

  props: {
    modelValue: { type: Boolean, default: false },
    title: { type: String, default: 'Temporary password' },
    username: { type: String, default: '' },
    password: { type: String, default: '' },
  },

  emits: ['update:modelValue'],

  setup(props, { emit }) {
    const model = computed({
      get: () => props.modelValue,
      set: (value) => emit('update:modelValue', value),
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

    return { model, copy }
  },
})
