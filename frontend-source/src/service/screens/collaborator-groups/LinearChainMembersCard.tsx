import { useState } from 'react'
import { Plus, X } from 'lucide-react'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@service/components/ui'
import { type ColumnDef } from '@service/components/data-table'
import { BulkPickerModal } from '@service/components/bulk-picker-modal'
import { SortablePositionList } from '@service/components/SortablePositionList'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { cn } from '@service/components/lib/utils'
import type { Collaborator } from '@core/types/collaborator'
import type { OrderedLinearChainMember } from './useLinearChainMembersState'

export interface LinearChainMembersCardProps {
  /** Ordered chain rows. Display order; position 1 is the top. */
  ordered: OrderedLinearChainMember[]
  /** Fires when the user drags a row to a new slot. */
  onReorder: (next: OrderedLinearChainMember[]) => void
  /** Fires when the user accepts candidates in the picker. */
  onAddCandidates: (candidates: Collaborator[]) => void
  /** Fires when the user clicks the row's remove button. */
  onRemove: (collaboratorId: number) => void

  /** Whether the parent is in the middle of saving — disables interactions. */
  isSubmitting?: boolean
  /** Whether the chain has any unsaved changes — shown as a hint banner. */
  isDirty?: boolean
  /** Count of staged additions plus removals; reorder-only is excluded. */
  pendingCount?: number

  // ─── Candidate picker ───
  candidates: Collaborator[]
  candidatesLoading?: boolean
  candidatePagination: {
    page: number
    perPage: number
    total: number
    totalPages: number
  }
  onCandidateParamsChange: (params: { search: string; page: number; perPage: number }) => void
  onOpenPicker?: () => void
}

/**
 * Members card for linearChain groups. Renders each member as a
 * sortable row whose position is its display index; drag-reorder
 * restacks the chain, and the parent's save handler fires a single
 * full-replace PUT with 1-indexed positions.
 *
 * Distinct from {@see StagedMembershipManager} because the linear-chain
 * mental model is "ordered list of cards" rather than "set membership"
 * — the table-style add/remove UX doesn't carry position.
 */
export function LinearChainMembersCard({
  ordered,
  onReorder,
  onAddCandidates,
  onRemove,
  isSubmitting = false,
  isDirty = false,
  pendingCount = 0,
  candidates,
  candidatesLoading,
  candidatePagination,
  onCandidateParamsChange,
  onOpenPicker,
}: LinearChainMembersCardProps) {
  const { translate } = useTranslation()
  const [pickerOpen, setPickerOpen] = useState(false)

  const handleOpenPicker = () => {
    onOpenPicker?.()
    setPickerOpen(true)
  }

  const handlePickerAdd = (pickedIds: number[]) => {
    const picked = candidates.filter((c) => pickedIds.includes(c.id))
    onAddCandidates(picked)
  }

  // The picker hides anyone already in the chain so the operator can't
  // double-add. Removals aren't possible from the picker — the row's X
  // button is the affordance.
  const excludedFromPicker = new Set(ordered.map((m) => m.collaboratorId))

  const candidateColumns: ColumnDef<Collaborator>[] = [
    { id: 'fullName', header: translate('Name'), cell: (c) => c.fullName },
    { id: 'email', header: translate('Email'), cell: (c) => c.email },
    { id: 'status', header: translate('Status'), cell: (c) => c.status },
  ]

  return (
    <Card>
      <CardHeader className="flex flex-row items-start justify-between">
        <div className="space-y-1.5">
          <CardTitle className="inline-flex items-center">
            {translate('Members')}
            <HelpTooltip topic="collaborator-group-members" side="right" />
          </CardTitle>
          <CardDescription>
            {translate(
              'Drag rows to set position. Position 1 sits at the top of the chain.'
            )}
          </CardDescription>
          {isDirty && (
            <p className="text-xs text-amber-600">
              {pendingCount > 0
                ? pendingCount === 1
                  ? translate('1 unsaved membership change. Click Update to save.')
                  : `${pendingCount} ${translate('unsaved membership changes. Click Update to save.')}`
                : translate('Unsaved reorder. Click Update to save.')}
            </p>
          )}
        </div>
        <Button type="button" size="sm" onClick={handleOpenPicker} disabled={isSubmitting}>
          <Plus className="h-4 w-4 mr-1" />
          {translate('Add Members')}
        </Button>
      </CardHeader>

      <CardContent>
        {ordered.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            {translate('No members yet. Click Add Members to stage some.')}
          </p>
        ) : (
          <SortablePositionList
            items={ordered.map((m) => ({ ...m, id: m.collaboratorId }))}
            onReorder={(next) =>
              onReorder(
                // Strip the id alias we added for SortablePositionList — it
                // expects each item to carry an `id`, but our state model
                // keys on collaboratorId. The cast back is safe because
                // every field on the source shape carried through.
                next.map(({ id: _id, ...rest }) => rest as OrderedLinearChainMember)
              )
            }
            disabled={isSubmitting}
            renderRow={(item, index) => (
              <div className="flex items-center gap-3">
                <span className="text-xs font-mono text-muted-foreground w-8 text-right">
                  #{index + 1}
                </span>
                <div className="flex-1 min-w-0">
                  <div className="font-medium truncate">
                    {item.collaboratorName ?? `Collaborator #${item.collaboratorId}`}
                  </div>
                  <div className="text-xs text-muted-foreground truncate">
                    {item.collaboratorEmail ?? '—'}
                  </div>
                </div>
                {item.collaboratorStatus && (
                  <span
                    className={cn(
                      'text-xs px-2 py-0.5 rounded-full',
                      item.collaboratorStatus === 'active'
                        ? 'bg-green-100 text-green-700'
                        : 'bg-muted text-muted-foreground'
                    )}
                  >
                    {item.collaboratorStatus}
                  </span>
                )}
                {item.isPending && (
                  <span className="text-xs px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">
                    {translate('pending')}
                  </span>
                )}
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="h-8 w-8"
                  disabled={isSubmitting}
                  onClick={() => onRemove(item.collaboratorId)}
                  title={translate('Remove from chain')}
                >
                  <X className="h-4 w-4" />
                </Button>
              </div>
            )}
          />
        )}
      </CardContent>

      <BulkPickerModal
        open={pickerOpen}
        onOpenChange={setPickerOpen}
        title={translate('Add Collaborators to Chain')}
        description={translate(
          'Search and select collaborators. New members append at the bottom of the chain — you can drag them into position before saving.'
        )}
        excludedIds={excludedFromPicker}
        items={candidates}
        isLoading={candidatesLoading}
        total={candidatePagination.total}
        page={candidatePagination.page}
        perPage={candidatePagination.perPage}
        totalPages={candidatePagination.totalPages}
        onParamsChange={onCandidateParamsChange}
        columns={candidateColumns}
        onAdd={(ids) => {
          handlePickerAdd(ids)
        }}
        addButtonLabel={translate('Stage')}
      />
    </Card>
  )
}
