import { useState, type ComponentProps, type ReactNode } from 'react'
import { Plus, Undo2, X } from 'lucide-react'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@service/components/ui'
import {
  DataTable,
  BulkActionBar,
  type ColumnDef,
} from '@service/components/data-table'
import { BulkPickerModal } from '@service/components/bulk-picker-modal'
import { HelpTooltip, type HelpTopic } from '@service/components/help'
import { fill, useTranslation } from '@service/i18n'
import { allowsAll, usePermits, type Permission } from '@service/components/permissions'
import { cn } from '@service/components/lib/utils'
import type { UseStagedMembershipApi } from './useStagedMembership'

/** What the manager keeps for a person's staged changes while it edits directly: none. */
const NO_STAGED_CHANGES = {
  pendingAdditions: [],
  pendingRemovalIds: new Set<number>(),
  isDirty: false,
  pendingCount: 0,
  stageAdd: () => {},
  stageRemove: () => {},
  unstageAdd: () => {},
  unstageRemove: () => {},
  reset: () => {},
}

/**
 * How the manager changes the memberships.
 *
 * - `staged`, the default, is for an edit screen. A pick or a removal waits
 *   in `staged` until the form's Update flushes it, and the card shows the
 *   pending additions, an undo and a line that says to click Update.
 * - `direct` is for a walkthrough, which has no Update. A pick goes to
 *   `onDirectAdd` and a removal to `onDirectRemove` as it happens, the parent
 *   changes the list it passes as `currentItems`, and the card shows nothing
 *   pending.
 */
export type StagedMembershipManagerMode<TCandidate> =
  | {
      mode?: 'staged'
      /** The staged adds and removals, from `useStagedMembership`. */
      staged: UseStagedMembershipApi<TCandidate>
      onDirectAdd?: undefined
      onDirectRemove?: undefined
    }
  | {
      mode: 'direct'
      staged?: undefined
      /** Called with the candidates the person picked. */
      onDirectAdd: (items: TCandidate[]) => void
      /** Called with the staging ids of the rows the person removed. */
      onDirectRemove: (ids: number[]) => void
    }

interface StagedMembershipManagerBaseProps<TCurrent extends { id: number }, TCandidate extends { id: number }> {
  /** Card title — e.g. "Members", "Programs". */
  title: string
  /** Subtitle under the title. */
  description?: string
  /** Optional HelpTopic for the title tooltip. */
  helpTopic?: HelpTopic

  // ─── Current items (server state) ───
  currentItems: TCurrent[]
  isLoadingCurrent?: boolean
  currentColumns: ColumnDef<TCurrent>[]
  emptyCurrentMessage?: string
  /**
   * Extract the staging identity from a current-item row.
   * For programs that's `program.id`; for collaborator-group members
   * that's `member.collaboratorId` (the FK, not the row PK).
   */
  getCurrentStagingId: (item: TCurrent) => number
  /** Optional pagination controls for the current-items table. */
  currentPagination?: {
    page: number
    perPage: number
    total: number
    totalPages: number
    onChange: (page: number) => void
  }

  // ─── Pending-addition rendering ───
  /** Columns used to render rows in the "Pending additions" section. */
  pendingAdditionColumns: ColumnDef<TCandidate>[]
  /** Identity extractor for candidate rows. Must match the hook's extractor. */
  getCandidateStagingId: (item: TCandidate) => number

  // ─── Picker modal config ───
  pickerTitle: string
  pickerDescription?: string
  pickerCandidates: TCandidate[]
  pickerColumns: ColumnDef<TCandidate>[]
  pickerIsLoading?: boolean
  pickerPagination: {
    page: number
    perPage: number
    total: number
    totalPages: number
  }
  /** Called when the modal needs a new page or search of candidates. */
  onPickerParamsChange: (params: { search: string; page: number; perPage: number }) => void
  /** Called when the user clicks "Add Members" to open the modal. */
  onOpenPicker?: () => void

  /** Label for the "open picker" button (defaults to "Add"). */
  addButtonLabel?: string
  /** Button treatment for opening the picker. The filled button remains the default. */
  addButtonVariant?: ComponentProps<typeof Button>['variant']
  /** Words after the number of staged changes. The Update hint remains the default. */
  pendingHint?: string
  /** Draw the manager inside its parent's panel, without another card or title. */
  embedded?: boolean

  /**
   * What the person's role needs to change these memberships, such as
   * `update` on `collaborator_group`. A role without it sees the current
   * items with no way to add or remove one. An empty list allows nobody, so
   * a caller that names no permission shows the card read only.
   */
  requires: Permission | Permission[]

  /**
   * Let the parent open and close the picker, for a parent that opens it
   * from a button of its own. Without these the manager keeps its own state.
   */
  pickerOpen?: boolean
  onPickerOpenChange?: (open: boolean) => void
  /**
   * Draw only the picker, with no card. For a parent that shows its own
   * button while nothing is added and brings the card in once something is.
   */
  hideCard?: boolean
  /** Shown at the end of the card, under the current items. */
  footer?: ReactNode
}

export type StagedMembershipManagerProps<TCurrent extends { id: number }, TCandidate extends { id: number }> =
  StagedMembershipManagerBaseProps<TCurrent, TCandidate> & StagedMembershipManagerMode<TCandidate>

/**
 * Renders a paginated DataTable of current memberships alongside a staged
 * additions preview, an Add modal, and bulk-remove. By default all mutations
 * stage locally via the supplied hook; persistence is the parent's job (the
 * form's Update button flushes the staged sets). With `mode="direct"` they go
 * to the parent as they happen and nothing is staged. See
 * {@link StagedMembershipManagerMode}.
 */
export function StagedMembershipManager<
  TCurrent extends { id: number },
  TCandidate extends { id: number },
>({
  title,
  description,
  helpTopic,
  currentItems,
  isLoadingCurrent,
  currentColumns,
  emptyCurrentMessage,
  getCurrentStagingId,
  currentPagination,
  pendingAdditionColumns,
  getCandidateStagingId,
  pickerTitle,
  pickerDescription,
  pickerCandidates,
  pickerColumns,
  pickerIsLoading,
  pickerPagination,
  onPickerParamsChange,
  onOpenPicker,
  addButtonLabel,
  addButtonVariant,
  pendingHint,
  embedded = false,
  requires,
  pickerOpen: controlledOpen,
  onPickerOpenChange,
  hideCard = false,
  footer,
  ...changes
}: StagedMembershipManagerProps<TCurrent, TCandidate>) {
  const { translate, translatePlural } = useTranslation()
  const direct = changes.mode === 'direct'
  const staged: UseStagedMembershipApi<TCandidate> = changes.mode === 'direct' ? (NO_STAGED_CHANGES as UseStagedMembershipApi<TCandidate>) : changes.staged
  const permits = usePermits()
  const required = Array.isArray(requires) ? requires : [requires]
  // Deny by default: a card that names no permission changes nothing.
  const canChange = required.length > 0 && allowsAll(permits, required)
  const [ownOpen, setOwnOpen] = useState(false)
  const pickerOpen = controlledOpen ?? ownOpen
  const setPickerOpen = (open: boolean) => {
    setOwnOpen(open)
    onPickerOpenChange?.(open)
  }
  const [selectedRowIds, setSelectedRowIds] = useState<Set<number>>(new Set())

  const handleOpenPicker = () => {
    onOpenPicker?.()
    setPickerOpen(true)
  }

  const handlePickerAdd = (candidateRowIds: number[]) => {
    const picked = pickerCandidates.filter((c) =>
      candidateRowIds.includes(c.id)
    )
    if (changes.mode === 'direct') changes.onDirectAdd(picked)
    else changes.staged.stageAdd(picked)
  }

  const removeIds = (ids: number[]) => {
    if (changes.mode === 'direct') changes.onDirectRemove(ids)
    else changes.staged.stageRemove(ids)
  }

  const handleRowRemove = (item: TCurrent) => {
    removeIds([getCurrentStagingId(item)])
  }

  const handleBulkRemove = () => {
    const ids = currentItems
      .filter((item) => selectedRowIds.has(item.id))
      .map(getCurrentStagingId)
    removeIds(ids)
    setSelectedRowIds(new Set())
  }

  // Items already-pending-or-currently-bound. These get hidden from the
  // picker so the user only sees rows they can actually add.
  const excludedFromPicker = new Set<number>([
    ...currentItems.map(getCurrentStagingId),
    ...staged.pendingAdditions.map(getCandidateStagingId),
  ])
  // Removed members are eligible to re-add, so drop them from the excluded set.
  for (const id of staged.pendingRemovalIds) {
    excludedFromPicker.delete(id)
  }

  // Decorate the current-items columns: if the row is staged for removal,
  // render the cells with strikethrough + an undo affordance in the actions
  // column. We don't mutate the parent's columns — we wrap them.
  const decoratedCurrentColumns: ColumnDef<TCurrent>[] = currentColumns.map(
    (col) => ({
      ...col,
      cell: (item) => {
        const isStagedForRemoval = staged.pendingRemovalIds.has(
          getCurrentStagingId(item)
        )
        return (
          <span
            className={cn(
              isStagedForRemoval && 'line-through text-destructive/70'
            )}
          >
            {col.cell(item)}
          </span>
        )
      },
    })
  )

  const undoColumn: ColumnDef<TCurrent> = {
    id: '_undoRemoval',
    header: '',
    className: 'w-12',
    cell: (item) => {
      const isStagedForRemoval = staged.pendingRemovalIds.has(
        getCurrentStagingId(item)
      )
      if (!isStagedForRemoval) return null
      return (
        <Button
          type="button"
          variant="ghost"
          size="icon"
          onClick={(e) => {
            e.stopPropagation()
            staged.unstageRemove(getCurrentStagingId(item))
          }}
          className="h-8 w-8"
          title={translate('Undo remove')}
        >
          <Undo2 className="h-4 w-4" />
        </Button>
      )
    },
  }

  const bulkActions = [
    {
      label: translate('Remove selected'),
      requires: required,
      onClick: handleBulkRemove,
      variant: 'destructive' as const,
    },
  ]

  const picker = (
    <BulkPickerModal
      open={pickerOpen}
      onOpenChange={setPickerOpen}
      title={pickerTitle}
      description={pickerDescription}
      excludedIds={excludedFromPicker}
      items={pickerCandidates}
      isLoading={pickerIsLoading}
      total={pickerPagination.total}
      page={pickerPagination.page}
      perPage={pickerPagination.perPage}
      totalPages={pickerPagination.totalPages}
      onParamsChange={onPickerParamsChange}
      columns={pickerColumns}
      onAdd={handlePickerAdd}
      addButtonLabel={direct ? translate('Add') : translate('Stage')}
    />
  )

  // The picker is a sibling of the card, so it stays mounted while the card
  // comes and goes.
  if (hideCard) return picker

  const Shell = embedded ? 'div' : Card
  const Header = embedded ? 'div' : CardHeader
  const Content = embedded ? 'div' : CardContent
  const pendingCount = fill(translatePlural('{count} unsaved change.', '{count} unsaved changes.', staged.pendingCount), { count: staged.pendingCount })
  const pendingCopy = pendingHint === undefined
    ? `${pendingCount} ${translate('Click Update to save.')}`
    : `${pendingCount} ${pendingHint}`

  return (
    <>
    <Shell className={embedded ? 'min-w-0 space-y-4' : undefined}>
      <Header className={embedded ? 'flex flex-wrap items-center justify-between gap-2' : 'flex flex-row items-start justify-between'}>
        <div className="space-y-1.5">
          {!embedded && (
            <CardTitle className="inline-flex items-center">
              {title}
              {helpTopic && <HelpTooltip topic={helpTopic} side="right" />}
            </CardTitle>
          )}
          {!embedded && description && <CardDescription>{description}</CardDescription>}
          {staged.isDirty && (
            <p className="text-xs text-amber-700 dark:text-amber-400">
              {pendingCopy}
            </p>
          )}
        </div>
        {canChange && (
          <Button type="button" variant={addButtonVariant} size="sm" onClick={handleOpenPicker}>
            <Plus className="h-4 w-4 mr-1" />
            {addButtonLabel ?? translate('Add')}
          </Button>
        )}
      </Header>

      <Content className="space-y-4">
        {staged.pendingAdditions.length > 0 && (
          <div className="rounded-md border border-green-300 bg-green-50/50 p-3 dark:border-green-800 dark:bg-green-950/30">
            <p className="text-xs font-medium text-green-700 mb-2 dark:text-green-400">
              {staged.pendingAdditions.length === 1
                ? translate('Pending addition')
                : `${staged.pendingAdditions.length} ${translate('pending additions')}`}
            </p>
            <DataTable
              columns={[
                ...pendingAdditionColumns,
                {
                  id: '_unstageAdd',
                  header: '',
                  className: 'w-12',
                  cell: (item) => (
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      onClick={() =>
                        staged.unstageAdd(getCandidateStagingId(item))
                      }
                      className="h-8 w-8"
                      title={translate('Undo add')}
                    >
                      <X className="h-4 w-4" />
                    </Button>
                  ),
                },
              ]}
              data={staged.pendingAdditions}
              emptyMessage=""
            />
          </div>
        )}

        <BulkActionBar
          selectedCount={selectedRowIds.size}
          actions={bulkActions}
          onClear={() => setSelectedRowIds(new Set())}
        />

        {embedded && !isLoadingCurrent && currentItems.length === 0 ? (
          staged.pendingAdditions.length === 0 ? (
            <p className="text-sm text-muted-foreground">{emptyCurrentMessage ?? translate('No items.')}</p>
          ) : null
        ) : (
          <DataTable
            columns={[...decoratedCurrentColumns, undoColumn]}
            data={currentItems}
            isLoading={isLoadingCurrent}
            emptyMessage={emptyCurrentMessage ?? translate('No items.')}
            selectable={canChange}
            selectedIds={selectedRowIds}
            onSelectionChange={setSelectedRowIds}
            onDelete={canChange ? handleRowRemove : undefined}
          />
        )}

        {currentPagination && currentPagination.totalPages > 1 && (
          <div className="flex items-center justify-between text-sm">
            <span className="text-muted-foreground">
              {translate('Showing')}{' '}
              {(currentPagination.page - 1) * currentPagination.perPage + 1}–
              {Math.min(
                currentPagination.page * currentPagination.perPage,
                currentPagination.total
              )}{' '}
              {translate('of')} {currentPagination.total}
            </span>
            <div className="flex gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={currentPagination.page === 1}
                onClick={() => currentPagination.onChange(currentPagination.page - 1)}
              >
                {translate('Previous')}
              </Button>
              <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={currentPagination.page === currentPagination.totalPages}
                onClick={() => currentPagination.onChange(currentPagination.page + 1)}
              >
                {translate('Next')}
              </Button>
            </div>
          </div>
        )}

        {footer}
      </Content>
    </Shell>
    {picker}
    </>
  )
}
