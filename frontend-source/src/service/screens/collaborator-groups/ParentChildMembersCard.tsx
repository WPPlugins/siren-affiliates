import { useState } from 'react'
import { Plus, X } from 'lucide-react'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { type ColumnDef } from '@service/components/data-table'
import { BulkPickerModal } from '@service/components/bulk-picker-modal'
import { SortableTreeList } from '@service/components/SortableTreeList'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { cn } from '@service/components/lib/utils'
import type { Collaborator } from '@core/types/collaborator'
import type { ParentChildTreeMember } from './useParentChildMembersState'

export interface ParentChildMembersCardProps {
  ordered: ParentChildTreeMember[]
  isDirty?: boolean
  pendingCount?: number
  hasCycle?: boolean
  onSetParent: (collaboratorId: number, parentCollaboratorId: number | null) => void
  onAddCandidates: (candidates: Collaborator[]) => void
  onRemove: (collaboratorId: number) => void

  isSubmitting?: boolean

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
 * Members card for parentChild groups. Renders the tree via
 * {@see SortableTreeList} — vertical drag controls where the row
 * lands, horizontal drag delta sets indent depth and therefore the
 * new parent (the nearest preceding row at depth - 1).
 *
 * Sister to {@see LinearChainMembersCard} — same staging contract
 * (parent owns state, card is presentational, full-replace PUT on
 * save), different drop semantics.
 */
export function ParentChildMembersCard({
  ordered,
  isDirty = false,
  pendingCount = 0,
  hasCycle = false,
  onSetParent,
  onAddCandidates,
  onRemove,
  isSubmitting = false,
  candidates,
  candidatesLoading,
  candidatePagination,
  onCandidateParamsChange,
  onOpenPicker,
}: ParentChildMembersCardProps) {
  const { translate } = useTranslation()
  const [pickerOpen, setPickerOpen] = useState(false)

  const handleOpenPicker = () => {
    onOpenPicker?.()
    setPickerOpen(true)
  }
  const handlePickerAdd = (pickedIds: number[]) => {
    onAddCandidates(candidates.filter((c) => pickedIds.includes(c.id)))
  }

  const excludedFromPicker = new Set(ordered.map((m) => m.collaboratorId))

  const candidateColumns: ColumnDef<Collaborator>[] = [
    { id: 'fullName', header: translate('Name'), cell: (c) => c.fullName },
    { id: 'email', header: translate('Email'), cell: (c) => c.email },
    { id: 'status', header: translate('Status'), cell: (c) => c.status },
  ]

  // SortableTreeList wants `{id, depth, parentId}` — adapt our rows.
  // We carry the original row through `data` for the renderer.
  type AdaptedRow = ParentChildTreeMember & {
    id: number
    parentId: number | null
  }
  const adapted: AdaptedRow[] = ordered.map((row) => ({
    ...row,
    id: row.collaboratorId,
    parentId: row.parentCollaboratorId,
  }))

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
              'Drag rows to build the tree — vertical to choose placement, horizontal to set indent (each step = one level deeper under the row above). The per-row dropdown does the same thing for keyboard users. Cascade upline walks parent → parent → root; downline pays every peer at the same depth at the same layer rate.'
            )}
          </CardDescription>
          {hasCycle && (
            <p className="text-xs text-destructive">
              {translate(
                'Tree has a cycle. Fix it before saving — saved cycles will be silently truncated by the cascade walker.'
              )}
            </p>
          )}
          {isDirty && (
            <p className="text-xs text-amber-600">
              {pendingCount > 0
                ? pendingCount === 1
                  ? translate('1 unsaved membership change. Click Update to save.')
                  : `${pendingCount} ${translate('unsaved membership changes. Click Update to save.')}`
                : translate('Unsaved parent changes. Click Update to save.')}
            </p>
          )}
        </div>
        <Button type="button" size="sm" onClick={handleOpenPicker} disabled={isSubmitting}>
          <Plus className="h-4 w-4 mr-1" />
          {translate('Add Members')}
        </Button>
      </CardHeader>

      <CardContent>
        {adapted.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            {translate('No members yet. Click Add Members to stage some.')}
          </p>
        ) : (
          <SortableTreeList<AdaptedRow>
            items={adapted}
            indent={24}
            disabled={isSubmitting}
            dragHandleLabel={translate('Drag to reparent')}
            onMove={(activeId, newParentId) =>
              onSetParent(
                Number(activeId),
                newParentId === null ? null : Number(newParentId)
              )
            }
            renderRow={(row) => (
              <div className="flex items-center gap-3">
                <div className="flex-1 min-w-0">
                  <div className="font-medium truncate">
                    {row.collaboratorName ?? `Collaborator #${row.collaboratorId}`}
                  </div>
                  <div className="text-xs text-muted-foreground truncate">
                    {row.collaboratorEmail ?? '—'}
                  </div>
                </div>
                {row.collaboratorStatus && (
                  <span
                    className={cn(
                      'text-xs px-2 py-0.5 rounded-full shrink-0',
                      row.collaboratorStatus === 'active'
                        ? 'bg-green-100 text-green-700'
                        : 'bg-muted text-muted-foreground'
                    )}
                  >
                    {row.collaboratorStatus}
                  </span>
                )}
                {row.isPending && (
                  <span className="text-xs px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 shrink-0">
                    {translate('pending')}
                  </span>
                )}
                {/* Parent dropdown alongside drag — keyboard / a11y users
                  * (and the deterministic E2E test path) can set parent
                  * without driving a pointer drag. */}
                <Select
                  value={row.parentCollaboratorId === null ? '__root' : String(row.parentCollaboratorId)}
                  onValueChange={(v) =>
                    onSetParent(row.collaboratorId, v === '__root' ? null : Number(v))
                  }
                  disabled={isSubmitting}
                >
                  <SelectTrigger
                    className="w-40 shrink-0"
                    id={`parent-${row.collaboratorId}`}
                    aria-label={translate('Parent for') + ' ' + (row.collaboratorName ?? row.collaboratorId)}
                  >
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="__root">{translate('(root)')}</SelectItem>
                    {ordered
                      .filter((other) => other.collaboratorId !== row.collaboratorId)
                      .map((other) => (
                        <SelectItem key={other.collaboratorId} value={String(other.collaboratorId)}>
                          {other.collaboratorName ?? `Collaborator #${other.collaboratorId}`}
                        </SelectItem>
                      ))}
                  </SelectContent>
                </Select>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  className="h-8 w-8 shrink-0"
                  disabled={isSubmitting}
                  onClick={() => onRemove(row.collaboratorId)}
                  title={translate('Remove from tree')}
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
        title={translate('Add Collaborators to Tree')}
        description={translate(
          'Search and select collaborators. New members are added as roots; drag them into place after staging.'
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
        onAdd={(ids) => handlePickerAdd(ids)}
        addButtonLabel={translate('Stage')}
      />
    </Card>
  )
}
