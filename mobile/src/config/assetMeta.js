export const STATUS = {
  available: { label: 'Available', color: 'positive' },
  assigned: { label: 'Assigned', color: 'primary' },
  under_maintenance: { label: 'Under Maintenance', color: 'orange-8' },
  lost: { label: 'Lost', color: 'negative' },
  disposed: { label: 'Disposed', color: 'grey' },
}

export const CONDITION = {
  new: { label: 'New', color: 'teal' },
  good: { label: 'Good', color: 'positive' },
  fair: { label: 'Fair', color: 'amber-8' },
  poor: { label: 'Poor', color: 'deep-orange' },
  damaged: { label: 'Damaged', color: 'negative' },
}

export const statusMeta = (v) => STATUS[v] || { label: v || '—', color: 'grey' }
export const conditionMeta = (v) => CONDITION[v] || { label: v || '—', color: 'grey' }

export const formatDate = (v) =>
  v ? new Date(`${v}T00:00:00`).toLocaleDateString('en-PH', { dateStyle: 'medium' }) : '—'

export const formatDateTime = (v) =>
  v
    ? new Date(v.replace(' ', 'T')).toLocaleString('en-PH', {
        dateStyle: 'medium',
        timeStyle: 'short',
      })
    : ''
