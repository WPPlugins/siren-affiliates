import { useEffect, useId, useLayoutEffect, useRef, useState, type ReactNode } from 'react'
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
  RadioGroup,
  RadioGroupItem,
} from '@service/components/ui'
import {
  DataTable,
  type ColumnDef,
} from '@service/components/data-table'
import { fill, useTranslation } from '@service/i18n'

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
  /** Shown under the search, above the rows: what the list leaves out and why. */
  notice?: ReactNode
  /**
   * Where focus goes when the modal closes, for a caller whose opener can
   * be gone or off by then, such as an Add button that a full list turns
   * off. Return null to fall back to the element that had focus when the
   * modal opened.
   */
  returnFocusTo?: () => HTMLElement | null
  /**
   * Shown under the table when the list is empty, such as a link that makes
   * the first record of a kind the org has none of.
   */
  emptyAction?: ReactNode
  /**
   * 'many' (the default) keeps today's checkbox table. 'one' draws the rows
   * as a radio group named by `title`: a click replaces the pick, the "You
   * can add N more." line is hidden, and `onAdd` receives one id. Packet F3
   * builds it for the recipe import's records step. Every caller today
   * leaves it out and keeps its behavior.
   */
  selection?: 'many' | 'one'
  /** Rows picked when the modal opens, such as the current answer. Selection still resets on close. */
  initialSelectedIds?: number[]
  /** The search box's label and placeholder, such as "Search programs". Defaults to "Search...". */
  searchLabel?: string
  /** What the table shows when the search finds nothing. Defaults to "No matches.". */
  emptyMessage?: string
  /**
   * The name of the record picked now, for a single pick reopened on an
   * answer, such as "Creator Program". A line under the search reads
   * "Chosen now: Creator Program", whatever page the list is on.
   */
  currentLabel?: string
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
  notice,
  returnFocusTo,
  emptyAction,
  selection = 'many',
  initialSelectedIds,
  searchLabel,
  emptyMessage,
  currentLabel,
}: BulkPickerModalProps<T>) {
  const { translate } = useTranslation()
  const single = selection === 'one'
  const [search, setSearch] = useState('')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(() => new Set(open ? (initialSelectedIds ?? []) : []))

  // The rows picked when the modal opens, read once per open cycle.
  const initialSelectedIdsRef = useRef(initialSelectedIds)
  initialSelectedIdsRef.current = initialSelectedIds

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
      if (initialSelectedIdsRef.current) setSelectedIds(new Set(initialSelectedIdsRef.current))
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

  // The element that had focus as the modal opened. A layout effect reads it
  // before the dialog's own effect moves focus inside. The dialog has no
  // trigger to give focus back to, so the modal hands it back itself.
  const opener = useRef<HTMLElement | null>(null)
  useLayoutEffect(() => {
    if (open) opener.current = document.activeElement instanceof HTMLElement ? document.activeElement : null
  }, [open])
  const giveFocusBack = (event: Event) => {
    const target = returnFocusTo?.() ?? opener.current
    opener.current = null
    if (!target || !target.isConnected || (target as HTMLButtonElement).disabled) return
    event.preventDefault()
    target.focus()
  }

  // One pick can't go over a limit, and the "You can add" line would read as a quota.
  const overLimit = !single && maxSelected !== undefined && selectedIds.size > maxSelected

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
      {/* A picker with no description says so, so the dialog doesn't point at a description that isn't there. */}
      <DialogContent className="max-w-3xl" onCloseAutoFocus={giveFocusBack} {...(description ? {} : { 'aria-describedby': undefined })}>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          {description && <DialogDescription>{description}</DialogDescription>}
        </DialogHeader>

        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <Input
            placeholder={searchLabel ?? translate('Search...')}
            aria-label={searchLabel}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="pl-9"
            autoFocus
          />
        </div>

        {notice}

        {currentLabel ? <p className="text-sm text-muted-foreground">{fill(translate('Chosen now: {name}'), { name: currentLabel })}</p> : null}

        {/* A single pick shows its page whole, so paging is the one way through the list. */}
        <div className={single ? undefined : 'max-h-96 overflow-auto'}>
          {single ? (
            <SinglePickRows
              label={title}
              columns={columns}
              items={visibleItems}
              isLoading={isLoading}
              emptyMessage={emptyMessage ?? translate('No matches.')}
              selectedId={selectedIds.values().next().value}
              onSelect={(id) => setSelectedIds(new Set([id]))}
            />
          ) : (
            <DataTable
              columns={columns}
              data={visibleItems}
              isLoading={isLoading}
              emptyMessage={emptyMessage ?? translate('No matches.')}
              selectable
              selectedIds={selectedIds}
              onSelectionChange={setSelectedIds}
            />
          )}
        </div>

        {emptyAction && !isLoading && items.length === 0 && <div data-testid="bulk-picker-empty-action">{emptyAction}</div>}

        {totalPages > 1 && (
          <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
            <span className="text-muted-foreground">
              {single
                ? fill(translate('Page {page} of {pages}'), { page, pages: totalPages })
                : <>{translate('Page')} {page} {translate('of')} {totalPages} ({total} {translate('results')})</>}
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

        {!single && maxSelected !== undefined && (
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

interface SinglePickRowsProps<T extends { id: number }> {
  /** The group's accessible name, the modal's title. */
  label: string
  columns: ColumnDef<T>[]
  items: T[]
  isLoading?: boolean
  emptyMessage: string
  selectedId: number | undefined
  onSelect: (id: number) => void
}

/**
 * The rows of a single-pick modal as a radio group, since DataTable has no
 * radio mode. Each row is one radio named by its cells, and the whole row is
 * the click target. Arrow keys move between rows, as in any radio group.
 */
function SinglePickRows<T extends { id: number }>({
  label,
  columns,
  items,
  isLoading,
  emptyMessage,
  selectedId,
  onSelect,
}: SinglePickRowsProps<T>): ReactNode {
  const { translate } = useTranslation()
  const idPrefix = useId()

  if (items.length === 0) {
    return (
      <div className="rounded-lg border px-4 py-8 text-center text-sm text-muted-foreground">
        {isLoading ? translate('Loading...') : emptyMessage}
      </div>
    )
  }

  return (
    <RadioGroup
      aria-label={label}
      value={selectedId === undefined ? '' : String(selectedId)}
      onValueChange={(value) => onSelect(Number(value))}
      className="gap-0 overflow-hidden rounded-lg border"
    >
      {items.map((item) => {
        const radioId = `${idPrefix}-row-${item.id}`
        const labelId = `${radioId}-label`
        const checked = selectedId === item.id

        return (
          <div
            key={item.id}
            className={
              'flex cursor-pointer items-center gap-3 border-b px-3 py-2.5 text-sm last:border-b-0 hover:bg-accent/40' +
              (checked ? ' bg-accent/60' : '')
            }
            onClick={(event) => {
              if ((event.target as HTMLElement).closest('[role="radio"]')) return
              onSelect(item.id)
            }}
          >
            <RadioGroupItem id={radioId} value={String(item.id)} aria-labelledby={labelId} className="shrink-0" />
            <span id={labelId} className="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1">
              {columns.map((column, index) => (
                <span key={column.id} className={index === 0 ? 'min-w-0 flex-1 break-words font-medium' : 'shrink-0'}>
                  {column.cell(item)}
                </span>
              ))}
            </span>
          </div>
        )
      })}
    </RadioGroup>
  )
}
