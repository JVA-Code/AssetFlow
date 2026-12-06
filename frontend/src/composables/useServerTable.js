import { ref, watch } from 'vue'
import { Notify } from 'quasar'
import { api } from '@/boot/axios'

/**
 * Server-side QTable state for list endpoints that return { rows, total }.
 *
 * Pass descending = true to start with the newest first.
 *
 * Usage:
 *   const filters = reactive({ search: '', department_id: null })
 *   const { rows, loading, pagination, onRequest, reload } = useServerTable('employees', filters, 'full_name')
 *   <q-table :rows="rows" :loading="loading" v-model:pagination="pagination" @request="onRequest" />
 */
export function useServerTable(resource, filters = {}, sortBy = null, descending = false) {
  const rows = ref([])
  const loading = ref(false)
  const pagination = ref({
    sortBy,
    descending,
    page: 1,
    rowsPerPage: 10,
    rowsNumber: 0,
  })

  const onRequest = async (props = { pagination: pagination.value }) => {
    const { page, rowsPerPage, sortBy: sort, descending } = props.pagination
    loading.value = true

    try {
      const params = {
        page,
        rows_per_page: rowsPerPage,
        sort_by: sort,
        descending,
      }

      Object.entries(filters).forEach(([key, value]) => {
        if (value !== null && value !== '' && value !== undefined) params[key] = value
      })

      const { data } = await api.get(resource, { params })

      rows.value = data.data.rows
      pagination.value = { ...props.pagination, rowsNumber: data.data.total }
    } catch (e) {
      if (!e.sessionExpired) {
        Notify.create({ type: 'negative', message: e.response?.data?.message || e.message })
      }
    } finally {
      loading.value = false
    }
  }

  const reload = () => onRequest({ pagination: pagination.value })

  // Back to page 1 whenever a filter changes
  watch(
    () => ({ ...filters }),
    () => onRequest({ pagination: { ...pagination.value, page: 1 } }),
    { deep: true },
  )

  return { rows, loading, pagination, onRequest, reload }
}

/**
 * Load dropdown options from `GET /{resource}?options=1`
 */
export async function fetchOptions(resource, params = {}) {
  try {
    const { data } = await api.get(resource, { params: { options: 1, ...params } })
    return data.data
  } catch {
    return []
  }
}

/**
 * Save handler for create/edit dialogs.
 * Returns the response data, or null and fills `errors` on 422.
 */
export async function saveRecord(resource, id, payload, errors) {
  Object.keys(errors).forEach((k) => delete errors[k])

  try {
    const { data } = id
      ? await api.put(`${resource}/${id}`, payload)
      : await api.post(resource, payload)
    Notify.create({ type: 'positive', message: data.message || 'Saved.' })
    return data.data
  } catch (e) {
    const res = e.response?.data
    if (res?.data?.errors) {
      Object.assign(errors, res.data.errors)
    } else if (!e.sessionExpired) {
      Notify.create({ type: 'negative', message: res?.message || e.message })
    }
    return null
  }
}

const escapeHtml = (text) =>
  String(text).replace(
    /[&<>"']/g,
    (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c],
  )

/**
 * Archive with confirmation dialog. Resolves true when archived.
 */
export function archiveRecord($q, resource, id, label) {
  return new Promise((resolve) => {
    $q.dialog({
      title: 'Archive',
      message: `Archive <b>${escapeHtml(label)}</b>? It will be hidden from lists but kept in history.`,
      html: true,
      cancel: { flat: true, noCaps: true, color: 'grey-8' },
      ok: { label: 'Archive', color: 'negative', unelevated: true, noCaps: true },
      persistent: true,
    })
      .onOk(async () => {
        try {
          const { data } = await api.delete(`${resource}/${id}`)
          Notify.create({ type: 'positive', message: data.message || 'Archived.' })
          resolve(true)
        } catch (e) {
          if (!e.sessionExpired) {
            Notify.create({ type: 'negative', message: e.response?.data?.message || e.message })
          }
          resolve(false)
        }
      })
      .onCancel(() => resolve(false))
  })
}

/**
 * Yes/No confirmation dialog. Resolves true on OK.
 * `message` is plain text; `bold` (optional) is shown in bold and escaped.
 */
export function confirmAction(
  $q,
  { title, message, bold = '', okLabel = 'OK', color = 'primary' },
) {
  return new Promise((resolve) => {
    $q.dialog({
      title,
      message: escapeHtml(message).replace('{bold}', `<b>${escapeHtml(bold)}</b>`),
      html: true,
      cancel: { flat: true, noCaps: true, color: 'grey-8' },
      ok: { label: okLabel, color, unelevated: true, noCaps: true },
      persistent: true,
    })
      .onOk(() => resolve(true))
      .onCancel(() => resolve(false))
  })
}
