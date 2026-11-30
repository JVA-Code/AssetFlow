import { defineComponent, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

export default defineComponent({
  name: 'LoginPage',

  setup() {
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

    return {
      form,
      showPassword,
      loading,
      error,
      onSubmit,
    }
  },
})
