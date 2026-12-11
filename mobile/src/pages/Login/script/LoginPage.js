import { defineComponent, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { errorMessage } from '@/boot/axios'
import { server } from '@/utils/server'

export default defineComponent({
  name: 'LoginPage',

  setup() {
    const auth = useAuthStore()
    const router = useRouter()

    const form = reactive({ server: server.get(), username: '', password: '' })
    const showPassword = ref(false)
    const loading = ref(false)
    const error = ref('')

    const onSubmit = async () => {
      loading.value = true
      error.value = ''

      try {
        const user = await auth.login(server.normalize(form.server), form.username, form.password)

        // The password change screen lives in the web app
        if (user.must_change_password) {
          auth.clear()
          error.value =
            'Your password must be changed first. Sign in on the web app, then come back.'
          form.password = ''
          return
        }

        router.replace({ name: 'scan' })
      } catch (e) {
        error.value = errorMessage(e)
        form.password = ''
      } finally {
        loading.value = false
      }
    }

    return { form, showPassword, loading, error, onSubmit }
  },
})
