import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { Plus, Search } from 'lucide-react'
import { HelpTooltip } from '@service/components/help'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { useCollaboratorGroupsStore } from '@service/stores/collaborator-groups'
import type { CollaboratorGroup } from '@core/types/collaborator-group'
import { DataTable, BulkActionBar } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import {
  Button,
  Input,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@service/components/ui'
import { useTranslation } from '@service/i18n'

type SortField = 'name' | 'structure'
type SortOrder = 'asc' | 'desc'

export function CollaboratorGroupsListScreen() {
  const { translate } = useTranslation()
  const navigate = useNavigate()

  const {
    items,
    total,
    page,
    perPage,
    totalPages,
    isLoading,
    isSubmitting,
    error,
    structures,
    fetchList,
    fetchStructures,
    delete: deleteGroup,
    bulkDelete,
  } = useCollaboratorGroupsStore()

  const [search, setSearch] = useState('')
  const [deleteId, setDeleteId] = useState<number | null>(null)
  const [localPerPage, setLocalPerPage] = useState(10)
  const [sortField, setSortField] = useState<SortField>('name')
  const [sortOrder, setSortOrder] = useState<SortOrder>('asc')
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set())

  useEffect(() => {
    fetchList({ page: 1, perPage: localPerPage, orderBy: sortField, order: sortOrder })
    fetchStructures()
  }, [fetchList, fetchStructures, localPerPage, sortField, sortOrder])

  const handleSearch = () => {
    fetchList({ page: 1, perPage: localPerPage, search, orderBy: sortField, order: sortOrder })
  }

  const handlePageChange = (newPage: number) => {
    fetchList({ page: newPage, perPage: localPerPage, search, orderBy: sortField, order: sortOrder })
  }

  const handlePerPageChange = (value: string) => {
    const newPerPage = parseInt(value)
    setLocalPerPage(newPerPage)
    fetchList({ page: 1, perPage: newPerPage, search, orderBy: sortField, order: sortOrder })
  }

  const handleSort = (field: string) => {
    const newOrder = sortField === field && sortOrder === 'asc' ? 'desc' : 'asc'
    setSortField(field as SortField)
    setSortOrder(newOrder)
  }

  const handleDelete = async () => {
    if (deleteId !== null) {
      await deleteGroup(deleteId)
      setDeleteId(null)
    }
  }

  const handleEdit = (group: CollaboratorGroup) => {
    navigate(`/collaborator-groups/${group.id}`)
  }

  const handleBulkDelete = async () => {
    await bulkDelete(Array.from(selectedIds))
    setSelectedIds(new Set())
  }

  const structureLabel = (id: string): string =>
    structures.find((s) => s.id === id)?.name ?? id

  const columns: ColumnDef<CollaboratorGroup>[] = [
    {
      id: 'name',
      header: translate('Name'),
      sortable: true,
      cell: (group) => group.name,
    },
    {
      id: 'description',
      header: translate('Description'),
      cell: (group) => (
        <span className="truncate max-w-xs block">{group.description}</span>
      ),
    },
    {
      id: 'structure',
      header: () => (
        <span className="inline-flex items-center">
          {translate('Structure')}
          <HelpTooltip topic="collaborator-group-structure" side="top" />
        </span>
      ),
      sortable: true,
      cell: (group) => structureLabel(group.structure),
    },
    {
      id: 'members',
      header: () => (
        <span className="inline-flex items-center">
          {translate('Members')}
          <HelpTooltip topic="collaborator-group-members" side="top" />
        </span>
      ),
      cell: (group) => group.memberCount ?? 0,
    },
  ]

  const bulkActions = [
    {
      label: translate('Delete'),
      onClick: handleBulkDelete,
      variant: 'destructive' as const,
      confirmMessage: `Are you sure you want to delete ${selectedIds.size} collaborator group(s)? This action cannot be undone.`,
    },
  ]

  return (
    <div>
      <div className="flex items-center justify-between mb-6">
        <h1 className="text-2xl font-semibold inline-flex items-center">
          {translate('Collaborator Groups')}
          <HelpTooltip topic="what-is-collaborator-group" side="right" />
        </h1>
        <div className="flex items-center gap-2">
          <ActivityDrawer sourceType="collaborator_group" />
          <Button asChild>
            <Link to="/collaborator-groups/new">
              <Plus className="h-4 w-4" />
              {translate('Add Collaborator Group')}
            </Link>
          </Button>
        </div>
      </div>

      {error && (
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      <div className="flex gap-2 mb-4">
        <div className="relative flex-1 max-w-sm">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <Input
            placeholder={translate('Search collaborator groups...')}
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => e.key === 'Enter' && handleSearch()}
            className="pl-9"
          />
        </div>
        <Button variant="secondary" onClick={handleSearch}>
          {translate('Search')}
        </Button>
      </div>

      <BulkActionBar
        selectedCount={selectedIds.size}
        actions={bulkActions}
        onClear={() => setSelectedIds(new Set())}
        isProcessing={isSubmitting}
      />

      <DataTable
        columns={columns}
        data={items}
        isLoading={isLoading}
        emptyMessage={translate('No collaborator groups found.')}
        selectable
        selectedIds={selectedIds}
        onSelectionChange={setSelectedIds}
        getRowHref={(group) => `/collaborator-groups/${group.id}/view`}
        onEdit={handleEdit}
        onDelete={(group) => setDeleteId(group.id)}
        sortField={sortField}
        sortOrder={sortOrder}
        onSort={handleSort}
      />

      <div className="flex items-center justify-between mt-4">
        <div className="flex items-center gap-4">
          <p className="text-sm text-muted-foreground">
            Showing {total === 0 ? 0 : (page - 1) * perPage + 1} to{' '}
            {Math.min(page * perPage, total)} of {total} results
          </p>
          <div className="flex items-center gap-2">
            <span className="text-sm text-muted-foreground">{translate('Per page:')}</span>
            <Select value={localPerPage.toString()} onValueChange={handlePerPageChange}>
              <SelectTrigger className="w-[80px] h-8">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="10">10</SelectItem>
                <SelectItem value="25">25</SelectItem>
                <SelectItem value="50">50</SelectItem>
                <SelectItem value="100">100</SelectItem>
              </SelectContent>
            </Select>
          </div>
        </div>
        {totalPages > 1 && (
          <div className="flex gap-2">
            <Button
              variant="outline"
              size="sm"
              disabled={page === 1}
              onClick={() => handlePageChange(page - 1)}
            >
              {translate('Previous')}
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={page === totalPages}
              onClick={() => handlePageChange(page + 1)}
            >
              {translate('Next')}
            </Button>
          </div>
        )}
      </div>

      <Dialog open={deleteId !== null} onOpenChange={() => setDeleteId(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{translate('Delete Collaborator Group')}</DialogTitle>
            <DialogDescription>
              Are you sure you want to delete this collaborator group? This action
              cannot be undone.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDeleteId(null)}>
              {translate('Cancel')}
            </Button>
            <Button
              variant="destructive"
              onClick={handleDelete}
              disabled={isSubmitting}
            >
              {isSubmitting ? 'Deleting...' : 'Delete'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
