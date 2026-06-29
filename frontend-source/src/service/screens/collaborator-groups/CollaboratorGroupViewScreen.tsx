import { useEffect, useMemo } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft, Pencil, Users } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useCollaboratorGroupsStore } from '@service/stores/collaborator-groups'
import { useCollaboratorGroupMembersStore } from '@service/stores/collaborator-group-members'
import { useProgramsStore } from '@service/stores/programs'
import { useDistributorsStore } from '@service/stores/distributors'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { DataTable, type ColumnDef } from '@service/components/data-table'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { useTranslation } from '@service/i18n'
import type { CollaboratorGroupMember } from '@core/types/collaborator-group'
import type { Program } from '@core/types/program'
import type { Distributor } from '@core/types/distributor'

function formatRelativeDate(input: string | null | undefined): string | null {
  if (!input) return null
  const date = new Date(input)
  if (Number.isNaN(date.getTime())) return null
  return date.toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}

export function CollaboratorGroupViewScreen() {
  const { translate } = useTranslation()
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()

  const {
    current,
    structures,
    isLoading,
    error,
    fetchOne,
    fetchStructures,
    clearCurrent,
  } = useCollaboratorGroupsStore()

  const {
    items: members,
    total: memberTotal,
    page: memberPage,
    perPage: memberPerPage,
    totalPages: memberTotalPages,
    isLoading: membersLoading,
    fetch: fetchMembers,
    reset: resetMembers,
  } = useCollaboratorGroupMembersStore()

  const {
    items: allPrograms,
    fetchList: fetchPrograms,
  } = useProgramsStore()

  const {
    items: allDistributors,
    fetchList: fetchDistributors,
  } = useDistributorsStore()

  useEffect(() => {
    if (id) {
      const numericId = parseInt(id)
      fetchOne(numericId)
      fetchMembers(numericId, { page: 1, perPage: 10 })
      fetchStructures()
      // Pre-fetch the program + distributor catalogs so we can label any
      // bound rows by name without doing one fetch per id.
      fetchPrograms({ page: 1, perPage: 200, status: 'active,inactive,pending,draft' })
      fetchDistributors({ page: 1, perPage: 200 })
    }
    return () => {
      clearCurrent()
      resetMembers()
    }
  }, [id, fetchOne, fetchMembers, fetchStructures, fetchPrograms, fetchDistributors, clearCurrent, resetMembers])

  // Derive view-state values BEFORE any conditional returns so React's hook
  // order stays stable across renders (React error #310). The early-return
  // branches below render without these values.
  const structureLabel = current
    ? structures.find((s) => s.id === current.structure)?.name ?? current.structure
    : ''
  const createdLabel = current ? formatRelativeDate(current.dateCreated) : null

  const memberColumns: ColumnDef<CollaboratorGroupMember>[] = useMemo(
    () => [
      {
        id: 'collaboratorName',
        header: translate('Name'),
        cell: (m) => m.collaboratorName ?? `Collaborator #${m.collaboratorId}`,
      },
      {
        id: 'collaboratorEmail',
        header: translate('Email'),
        cell: (m) => m.collaboratorEmail ?? '—',
      },
      {
        id: 'collaboratorStatus',
        header: translate('Status'),
        cell: (m) => m.collaboratorStatus ?? '—',
      },
    ],
    [translate]
  )

  const statCards = useMemo(
    () => [
      {
        label: translate('Members'),
        value: memberTotal,
        icon: Users,
      },
      {
        label: translate('Structure'),
        value: structureLabel,
      },
      {
        label: translate('Created'),
        value: createdLabel ?? '—',
      },
    ],
    [memberTotal, structureLabel, createdLabel, translate]
  )

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner label={translate('Loading collaborator group...')} />
      </div>
    )
  }

  if (error) {
    return (
      <div className="p-4 bg-destructive/10 text-destructive rounded-md">
        {error}
      </div>
    )
  }

  if (!current) {
    return (
      <div className="flex items-center justify-center py-12">
        <p className="text-muted-foreground">
          {translate('Collaborator group not found.')}
        </p>
      </div>
    )
  }

  return (
    <div>
      <div className="flex items-start gap-4 mb-6">
        {!isWordPress && (
          <Button
            variant="ghost"
            size="icon"
            onClick={() => navigate('/collaborator-groups')}
          >
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div className="flex-1">
          <h1 className="text-2xl font-semibold">{current.name}</h1>
          {current.description && (
            <p className="text-muted-foreground mt-1">{current.description}</p>
          )}
        </div>
        <div className="flex items-center gap-2">
          <ActivityDrawer
            sourceType="collaborator_group"
            sourceId={current.id}
            contextLabel={current.name}
          />
          <Button asChild>
            <Link to={`/collaborator-groups/${current.id}`}>
              <Pencil className="h-4 w-4" />
              {translate('Edit')}
            </Link>
          </Button>
        </div>
      </div>

      {/* Header stats row */}
      <div className="grid gap-4 md:grid-cols-3 mb-6">
        {statCards.map((stat) => (
          <Card key={stat.label}>
            <CardContent className="pt-6">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-sm text-muted-foreground">{stat.label}</p>
                  <p className="text-2xl font-semibold mt-1">{stat.value}</p>
                </div>
                {stat.icon && (
                  <stat.icon className="h-8 w-8 text-muted-foreground/40" />
                )}
              </div>
            </CardContent>
          </Card>
        ))}
      </div>

      {/* Members */}
      <Card className="mb-6">
        <CardHeader>
          <CardTitle>{translate('Members')}</CardTitle>
          <CardDescription>
            {translate('Collaborators that belong to this group.')}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <DataTable
            columns={memberColumns}
            data={members}
            isLoading={membersLoading}
            emptyMessage={translate('No members yet.')}
          />

          {memberTotalPages > 1 && (
            <div className="flex items-center justify-between mt-4 text-sm">
              <span className="text-muted-foreground">
                {translate('Showing')} {(memberPage - 1) * memberPerPage + 1}–
                {Math.min(memberPage * memberPerPage, memberTotal)}{' '}
                {translate('of')} {memberTotal}
              </span>
              <div className="flex gap-2">
                <Button
                  variant="outline"
                  size="sm"
                  disabled={memberPage === 1}
                  onClick={() =>
                    fetchMembers(current.id, {
                      page: memberPage - 1,
                      perPage: memberPerPage,
                    })
                  }
                >
                  {translate('Previous')}
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  disabled={memberPage === memberTotalPages}
                  onClick={() =>
                    fetchMembers(current.id, {
                      page: memberPage + 1,
                      perPage: memberPerPage,
                    })
                  }
                >
                  {translate('Next')}
                </Button>
              </div>
            </div>
          )}
        </CardContent>
      </Card>

      {/* Bound Programs */}
      <Card className="mb-6">
        <CardHeader>
          <CardTitle>{translate('Programs Using This Group')}</CardTitle>
          <CardDescription>
            {translate('Programs that route credit through this group.')}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <BoundProgramsTable
            programIds={current.boundProgramIds ?? []}
            allPrograms={allPrograms}
            translate={translate}
          />
        </CardContent>
      </Card>

      {/* Bound Distributors */}
      <Card className="mb-6">
        <CardHeader>
          <CardTitle>{translate('Distributors Using This Group')}</CardTitle>
          <CardDescription>
            {translate('Distributors that route distribution through this group.')}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <BoundDistributorsTable
            distributorIds={current.boundDistributorIds ?? []}
            allDistributors={allDistributors}
            translate={translate}
          />
        </CardContent>
      </Card>
    </div>
  )
}

interface BoundProgramsTableProps {
  programIds: number[]
  allPrograms: Program[]
  translate: (key: string) => string
}

function BoundProgramsTable({ programIds, allPrograms, translate }: BoundProgramsTableProps) {
  const rows = programIds
    .map((id) => allPrograms.find((p) => p.id === id))
    .filter((p): p is Program => Boolean(p))

  if (programIds.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {translate('No programs are bound to this group yet.')}
      </p>
    )
  }

  const columns: ColumnDef<Program>[] = [
    {
      id: 'name',
      header: translate('Name'),
      cell: (p) => (
        <Link
          to={`/programs/${p.id}/view`}
          className="text-primary hover:underline"
        >
          {p.name}
        </Link>
      ),
    },
    {
      id: 'description',
      header: translate('Description'),
      cell: (p) => p.description,
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (p) => p.status,
    },
  ]

  return (
    <DataTable
      columns={columns}
      data={rows}
      emptyMessage={translate('Loading programs...')}
    />
  )
}

interface BoundDistributorsTableProps {
  distributorIds: number[]
  allDistributors: Distributor[]
  translate: (key: string) => string
}

function BoundDistributorsTable({ distributorIds, allDistributors, translate }: BoundDistributorsTableProps) {
  const rows = distributorIds
    .map((id) => allDistributors.find((d) => d.id === id))
    .filter((d): d is Distributor => Boolean(d))

  if (distributorIds.length === 0) {
    return (
      <p className="text-sm text-muted-foreground">
        {translate('No distributors are bound to this group yet.')}
      </p>
    )
  }

  const columns: ColumnDef<Distributor>[] = [
    {
      id: 'name',
      header: translate('Name'),
      cell: (d) => (
        <Link
          to={`/distributors/${d.id}/view`}
          className="text-primary hover:underline"
        >
          {d.name}
        </Link>
      ),
    },
    {
      id: 'description',
      header: translate('Description'),
      cell: (d) => d.description ?? '',
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (d) => d.status,
    },
  ]

  return (
    <DataTable
      columns={columns}
      data={rows}
      emptyMessage={translate('Loading distributors...')}
    />
  )
}
