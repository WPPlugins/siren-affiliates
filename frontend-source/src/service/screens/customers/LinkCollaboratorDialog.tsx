import { useCallback, useEffect, useState } from 'react'
import { BulkPickerModal } from '@service/components/bulk-picker-modal'
import type { ColumnDef } from '@service/components/data-table'
import { collaboratorsApi } from '@service/api/collaborators'
import { useTranslation } from '@service/i18n'
import type { Collaborator } from '@core/types/collaborator'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'

/**
 * Picks the collaborators to link a customer to. The ones already linked
 * show but can't be picked.
 */
export function LinkCollaboratorDialog({
  open,
  linkedIds,
  onClose,
  onLink,
}: {
  open: boolean
  linkedIds: number[]
  onClose: () => void
  onLink: (collaboratorIds: number[]) => Promise<void>
}) {
  const { translate } = useTranslation()
  const [params, setParams] = useState({ search: '', page: 1, perPage: 10 })
  const [items, setItems] = useState<Collaborator[]>([])
  const [total, setTotal] = useState(0)
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    if (!open) return
    let cancelled = false
    setLoading(true)

    collaboratorsApi
      // Collaborators only: not the trash, and not anyone only invited.
      .list({ search: params.search || undefined, page: params.page, perPage: params.perPage, status: 'active,pending,inactive,rejected' })
      .then((response) => {
        if (cancelled) return
        setItems(response.items)
        setTotal(response.total)
      })
      .catch(() => {
        if (!cancelled) setItems([])
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [open, params])

  const columns: ColumnDef<Collaborator>[] = [
    { id: 'name', header: translate('Collaborator'), cell: (collaborator) => collaboratorDisplayName(collaborator) },
    { id: 'email', header: translate('Email'), cell: (collaborator) => collaborator.email },
  ]

  const add = useCallback(
    async (ids: number[]) => {
      setSaving(true)
      try {
        await onLink(ids)
      } finally {
        setSaving(false)
      }
    },
    [onLink]
  )

  return (
    <BulkPickerModal
      open={open}
      onOpenChange={(next) => !next && onClose()}
      title={translate('Link to collaborator')}
      description={translate('The collaborators you pick earn from every later purchase this customer makes.')}
      excludedIds={new Set(linkedIds)}
      items={items}
      isLoading={loading}
      total={total}
      page={params.page}
      perPage={params.perPage}
      totalPages={Math.max(1, Math.ceil(total / params.perPage))}
      onParamsChange={setParams}
      columns={columns}
      onAdd={add}
      addButtonLabel={translate('Link')}
      isSubmitting={saving}
    />
  )
}
