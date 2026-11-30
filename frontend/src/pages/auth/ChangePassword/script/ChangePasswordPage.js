import { computed, defineComponent, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Notify } from 'quasar'
import { useAuthStore } from '@/stores/auth'

export default defineComponent({
  name: 'ChangePasswordPage',

  setup() {
    const auth = useAuthStore()
    const router = useRouter()

    const forced = computed(() => auth.mustChangePassword)
    const form = reactive({ current_password: '', new_password: '', confirm_password: '' })
    const errors = reactive({})
    const show = reactive({ current_password: false, new_password: false, confirm_password: false })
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

    return {
      router,
      forced,
      form,
      errors,
      show,
      loading,
      passwordRule,
      onSubmit,
      onLogout,
    }
  },
})
