import { useState } from 'react'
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
import { useTranslation } from '@service/i18n'
import { cn } from '@service/components/lib/utils'
import type { UseStagedMembershipApi } from './useStagedMembership'

export interface StagedMembershipManagerProps<TCurrent extends { id: number }, TCandidate extends { id: number }> {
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

  // ─── Staged state (from useStagedMembership) ───
  staged: UseStagedMembershipApi<TCandidate>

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
}

/**
 * Renders a paginated DataTable of current memberships alongside a staged
 * additions preview, an Add modal, and bulk-remove. All mutations stage
 * locally via the supplied hook; persistence is the parent's job (the form's
 * Update button flushes the staged sets).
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
  staged,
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
}: StagedMembershipManagerProps<TCurrent, TCandidate>) {
  const { translate } = useTranslation()
  const [pickerOpen, setPickerOpen] = useState(false)
  const [selectedRowIds, setSelectedRowIds] = useState<Set<number>>(new Set())

  const handleOpenPicker = () => {
    onOpenPicker?.()
    setPickerOpen(true)
  }

  const handlePickerAdd = (candidateRowIds: number[]) => {
    const picked = pickerCandidates.filter((c) =>
      candidateRowIds.includes(c.id)
    )
    staged.stageAdd(picked)
  }

  const handleRowRemove = (item: TCurrent) => {
    staged.stageRemove([getCurrentStagingId(item)])
  }

  const handleBulkRemove = () => {
    const ids = currentItems
      .filter((item) => selectedRowIds.has(item.id))
      .map(getCurrentStagingId)
    staged.stageRemove(ids)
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
      onClick: handleBulkRemove,
      variant: 'destructive' as const,
    },
  ]

  return (
    <Card>
      <CardHeader className="flex flex-row items-start justify-between">
        <div className="space-y-1.5">
          <CardTitle className="inline-flex items-center">
            {title}
            {helpTopic && <HelpTooltip topic={helpTopic} side="right" />}
          </CardTitle>
          {description && <CardDescription>{description}</CardDescription>}
          {staged.isDirty && (
            <p className="text-xs text-amber-700 dark:text-amber-400">
              {staged.pendingCount === 1
                ? translate('1 unsaved change. Click Update to save.')
                : `${staged.pendingCount} ${translate('unsaved changes. Click Update to save.')}`}
            </p>
          )}
        </div>
        <Button type="button" size="sm" onClick={handleOpenPicker}>
          <Plus className="h-4 w-4 mr-1" />
          {addButtonLabel ?? translate('Add')}
        </Button>
      </CardHeader>

      <CardContent className="space-y-4">
        {staged.pendingAdditions.length > 0 && (
          <div className="rounded-md border border-green-300 bg-green-50/50 p-3">
            <p className="text-xs font-medium text-green-700 mb-2">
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

        <DataTable
          columns={[...decoratedCurrentColumns, undoColumn]}
          data={currentItems}
          isLoading={isLoadingCurrent}
          emptyMessage={emptyCurrentMessage ?? translate('No items.')}
          selectable
          selectedIds={selectedRowIds}
          onSelectionChange={setSelectedRowIds}
          onDelete={handleRowRemove}
        />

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
      </CardContent>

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
        addButtonLabel={translate('Stage')}
      />
    </Card>
  )
}
