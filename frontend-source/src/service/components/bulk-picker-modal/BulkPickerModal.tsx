import { useEffect, useRef, useState } from 'react'
import { Search } from 'lucide-react'
import {
  Button,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
} from '@service/components/ui'
import {
  DataTable,
  type ColumnDef,
} from '@service/components/data-table'
import { useTranslation } from '@service/i18n'

export interface BulkPickerModalProps<T extends { id: number }> {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description?: string
  /** IDs that are already associated — they're rendered disabled. */
  excludedIds?: Set<number>
  items: T[]
  isLoading?: boolean
  total: number
  page: number
  perPage: number
  totalPages: number
  /** Called whenever the user changes search, page, or perPage. */
  onParamsChange: (params: { search: string; page: number; perPage: number }) => void
  columns: ColumnDef<T>[]
  onAdd: (selectedIds: number[]) => Promise<void> | void
  addButtonLabel?: string
  isSubmitting?: boolean
  /**
   * The most rows the admin may add at once, such as the owners a product
   * still has room for. Over it, Add is off and the modal says so.
   */
  maxSelected?: number
}

/**
 * A reusable modal that wraps a paginated, selectable DataTable and an
 * "Add" action. Used wherever the admin needs to pick several rows from a
 * potentially large set — adding collaborators to a group, adding programs
 * to a collaborator, etc.
 *
 * The parent owns the fetch — pass items + pagination state + onParamsChange.
 * The modal owns the search input, selection state, and Add submission.
 */
export function BulkPickerModal<T extends { id: number }>({
  open,
  onOpenChange,
  title,
  description,
  excludedIds,
  items,
  isLoading,
  total,
  page,
  perPage,
  totalPages,
  onParamsChange,
  columns,
  onAdd,
  addButtonLabel,
  isSubmitting,
  maxSelected,
}: BulkPickerModalProps<T>) {
  const { translate } = useTranslation()
  const [search, setSearch] = useState('')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())

  // Capture latest onParamsChange in a ref so the debounce effect doesn't
  // re-fire every time the parent passes a fresh closure.
  const onParamsChangeRef = useRef(onParamsChange)
  onParamsChangeRef.current = onParamsChange

  // Track whether the current open cycle has consumed its initial render.
  // The parent already fetches the first page when it opens the modal —
  // firing onParamsChange on initial mount would just double the request.
  const isInitialOpen = useRef(true)

  useEffect(() => {
    if (!open) {
      setSelectedIds(new Set())
      setSearch('')
      isInitialOpen.current = true
      return
    }

    if (isInitialOpen.current) {
      isInitialOpen.current = false
      return
    }

    // Search-as-you-type. Each keystroke schedules a fetch ~250ms out and
    // the next keystroke cancels the pending one, so we only hit the API
    // once the user stops typing.
    const timer = setTimeout(() => {
      onParamsChangeRef.current({ search, page: 1, perPage })
    }, 250)
    return () => clearTimeout(timer)
  }, [open, search, perPage])

  const overLimit = maxSelected !== undefined && selectedIds.size > maxSelected

  const handleAdd = async () => {
    if (selectedIds.size === 0 || overLimit) return
    await onAdd(Array.from(selectedIds))
    onOpenChange(false)
  }

  // Hide already-associated rows from the picker so the user only sees
  // candidates they can actually add. Cheaper than disabling individual
  // checkboxes on every render.
  const visibleItems = excludedIds
    ? items.filter((item) => !excludedIds.has(item.id))
    : items

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-3xl">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          {description && <DialogDescription>{description}</DialogDescription>}
        </DialogHeader>

        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <Input
            placeholder={translate('Search...')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="pl-9"
            autoFocus
          />
        </div>

        <div className="max-h-96 overflow-auto">
          <DataTable
            columns={columns}
            data={visibleItems}
            isLoading={isLoading}
            emptyMessage={translate('No matches.')}
            selectable
            selectedIds={selectedIds}
            onSelectionChange={setSelectedIds}
          />
        </div>

        {totalPages > 1 && (
          <div className="flex items-center justify-between text-sm">
            <span className="text-muted-foreground">
              {translate('Page')} {page} {translate('of')} {totalPages} ({total} {translate('results')})
            </span>
            <div className="flex gap-2">
              <Button
                variant="outline"
                size="sm"
                disabled={page === 1}
                onClick={() => onParamsChange({ search, page: page - 1, perPage })}
              >
                {translate('Previous')}
              </Button>
              <Button
                variant="outline"
                size="sm"
                disabled={page === totalPages}
                onClick={() => onParamsChange({ search, page: page + 1, perPage })}
              >
                {translate('Next')}
              </Button>
            </div>
          </div>
        )}

        {maxSelected !== undefined && (
          <p className={overLimit ? 'text-sm text-destructive' : 'text-sm text-muted-foreground'} role={overLimit ? 'alert' : undefined}>
            {maxSelected === 1
              ? translate('You can add 1 more.')
              : translate('You can add up to {count} more.').replace('{count}', String(maxSelected))}
          </p>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            {translate('Cancel')}
          </Button>
          <Button
            onClick={handleAdd}
            disabled={selectedIds.size === 0 || overLimit || isSubmitting}
          >
            {addButtonLabel ??
              (selectedIds.size === 0
                ? translate('Add')
                : `${translate('Add')} (${selectedIds.size})`)}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
