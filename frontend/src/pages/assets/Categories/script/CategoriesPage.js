import { computed, defineComponent, onMounted, reactive, ref } from 'vue'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import { archiveRecord, saveRecord, useServerTable } from '@/composables/useServerTable'

export default defineComponent({
  name: 'CategoriesPage',

  setup() {
    const $q = useQuasar()
    const auth = useAuthStore()
    const canCreate = computed(() => auth.can('asset.create'))
    const canUpdate = computed(() => auth.can('asset.update'))
    const canArchive = computed(() => auth.can('asset.archive'))

    const statusOptions = [
      { label: 'All', value: '' },
      { label: 'Active', value: 1 },
      { label: 'Inactive', value: 0 },
    ]

    const columns = [
      {
        name: 'category_code',
        label: 'Code',
        field: 'category_code',
        align: 'left',
        sortable: true,
      },
      {
        name: 'category_name',
        label: 'Name',
        field: 'category_name',
        align: 'left',
        sortable: true,
      },
      { name: 'description', label: 'Description', field: 'description', align: 'left' },
      {
        name: 'asset_count',
        label: 'Assets',
        field: 'asset_count',
        align: 'center',
        sortable: true,
      },
      { name: 'is_active', label: 'Status', field: 'is_active', align: 'center', sortable: true },
      { name: 'actions', label: '', field: 'id', align: 'right' },
    ]

    const filters = reactive({ search: '', is_active: '' })
    const { rows, loading, pagination, onRequest, reload } = useServerTable(
      'assetCategories',
      filters,
      'category_name',
    )

    // Form
    const blank = () => ({
      id: null,
      category_code: '',
      category_name: '',
      description: '',
      is_active: true,
      asset_count: 0,
    })
    const dialog = ref(false)
    const saving = ref(false)
    const form = reactive(blank())
    const errors = reactive({})
    const codeLocked = computed(() => !!form.id && form.asset_count > 0)

    const openForm = (row = null) => {
      Object.keys(errors).forEach((k) => delete errors[k])
      Object.assign(form, blank(), row ? { ...row, is_active: !!row.is_active } : {})
      dialog.value = true
    }

    const onSave = async () => {
      saving.value = true
      const { id, category_code, category_name, description, is_active } = form
      const saved = await saveRecord(
        'assetCategories',
        id,
        { category_code, category_name, description, is_active },
        errors,
      )
      saving.value = false

      if (saved) {
        dialog.value = false
        reload()
      }
    }

    const onArchive = async (row) => {
      if (await archiveRecord($q, 'assetCategories', row.id, row.category_name)) reload()
    }

    onMounted(reload)

    return {
      canCreate,
      canUpdate,
      canArchive,
      statusOptions,
      columns,
      filters,
      rows,
      loading,
      pagination,
      onRequest,
      dialog,
      saving,
      form,
      errors,
      codeLocked,
      openForm,
      onSave,
      onArchive,
    }
  },
})
