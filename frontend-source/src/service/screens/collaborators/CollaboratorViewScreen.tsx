import { useEffect } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft, Pencil } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import { useConversionsStore } from '@service/stores/conversions'
import { useObligationsStore } from '@service/stores/obligations'
import { useOpportunitiesStore } from '@service/stores/opportunities'
import { supports } from '@core/constants/features'
import type { CollaboratorStatus } from '@core/types/collaborator'
import type { Conversion } from '@core/types/conversion'
import type { Obligation } from '@core/types/obligation'
import { DataTable } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import { useTranslation } from '@service/i18n'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { ActivityDrawer } from '@service/components/ActivityDrawer'

const statusColors: Record<CollaboratorStatus, string> = {
  active: 'status-badge status-green',
  pending: 'status-badge status-yellow',
  inactive: 'status-badge status-gray',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
}

const conversionStatusColors: Record<string, string> = {
  pending: 'status-badge status-yellow',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
}

const obligationStatusColors: Record<string, string> = {
  pending: 'status-badge status-yellow',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
  deleted: 'status-badge status-red',
}

export function CollaboratorViewScreen() {
  const { translate } = useTranslation()

  const statusLabels: Record<CollaboratorStatus, string> = {
  active: translate('Active'),
  pending: translate('Pending'),
  inactive: translate('Inactive'),
  rejected: translate('Rejected'),
  deleted: translate('Trashed'),
}
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()
  const { current, isLoading, error, fetchOne, clearCurrent } = useCollaboratorsStore()

  const {
    items: conversions,
    isLoading: conversionsLoading,
    fetchList: fetchConversions,
  } = useConversionsStore()

  const {
    items: obligations,
    isLoading: obligationsLoading,
    fetchList: fetchObligations,
  } = useObligationsStore()

  const {
    ownedByCollaborator,
    isLoading: ownedCustomersLoading,
    fetchOwnedByCollaborator,
    removeOwner,
    clear: clearOwnedCustomers,
  } = useOpportunitiesStore()

  useEffect(() => {
    if (id) {
      const collaboratorId = parseInt(id)
      fetchOne(collaboratorId)
      // Note: Conversions don't have a collaboratorId column - the field is denormalized
      // from the Engagement for display only. Filter by status only.
      fetchConversions({ perPage: 10, status: 'pending,approved,complete,rejected' })
      fetchObligations({ collaboratorId, perPage: 10, status: 'pending,approved,complete,rejected' })
      if (supports.customerOwnership) {
        fetchOwnedByCollaborator(collaboratorId)
      }
    }
    return () => {
      clearCurrent()
      clearOwnedCustomers()
    }
  }, [id, fetchOne, clearCurrent, fetchConversions, fetchObligations, fetchOwnedByCollaborator, clearOwnedCustomers])

  const formatDate = (dateString?: string) => {
    if (!dateString) return '—'
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    })
  }

  const formatAmount = (amount?: number) => {
    if (amount === undefined) return '—'
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: 'USD',
    }).format(amount / 100)
  }

  const conversionColumns: ColumnDef<Conversion>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (conversion) => (
        <Link to={`/conversions/${conversion.id}`} className="font-mono text-primary hover:underline">
          #{conversion.id}
        </Link>
      ),
    },
    {
      id: 'type',
      header: translate('Type'),
      cell: (conversion) => <span className="capitalize">{conversion.type}</span>,
    },
    {
      id: 'amount',
      header: translate('Amount'),
      cell: (conversion) => formatAmount(conversion.amount),
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (conversion) => (
        <span className={conversionStatusColors[conversion.status]}>
          {conversion.status}
        </span>
      ),
    },
    {
      id: 'date',
      header: translate('Date'),
      cell: (conversion) => formatDate(conversion.dateCreated),
    },
  ]

  const obligationColumns: ColumnDef<Obligation>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (obligation) => (
        <Link to={`/obligations/${obligation.id}`} className="font-mono text-primary hover:underline">
          #{obligation.id}
        </Link>
      ),
    },
    {
      id: 'value',
      header: translate('Value'),
      cell: (obligation) => formatAmount(obligation.value),
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (obligation) => (
        <span className={obligationStatusColors[obligation.status]}>
          {obligation.status}
        </span>
      ),
    },
    {
      id: 'date',
      header: translate('Date'),
      cell: (obligation) => formatDate(obligation.dateCreated),
    },
  ]

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner label={translate('Loading collaborator...')} />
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
        <p className="text-muted-foreground">{translate('Collaborator not found.')}</p>
      </div>
    )
  }

  // Title changes based on distributor support
  const programsTitle = supports.distributors ? 'Programs and Distributors' : 'Programs'

  return (
    <div>
      <div className="flex items-center gap-4 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/collaborators')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div className="flex-1">
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-semibold">{current.fullName}</h1>
            <span className={statusColors[current.status]}>
              {statusLabels[current.status]}
            </span>
          </div>
          <p className="text-muted-foreground mt-1">{current.email}</p>
        </div>
        <div className="flex items-center gap-2">
          <ActivityDrawer sourceType="collaborator" sourceId={current.id} contextLabel={current.fullName} />
          <Button asChild>
            <Link to={`/collaborators/${current.id}/edit`}>
              <Pencil className="h-4 w-4 mr-2" />
              {translate('Edit Collaborator')}
            </Link>
          </Button>
        </div>
      </div>

      <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
        <Card>
          <CardHeader>
            <CardTitle>{translate('Profile')}</CardTitle>
            <CardDescription>{translate('Collaborator information')}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div>
              <dt className="text-sm text-muted-foreground">{translate('Full Name')}</dt>
              <dd className="font-medium">{current.fullName}</dd>
            </div>
            <div>
              <dt className="text-sm text-muted-foreground">{translate('Email')}</dt>
              <dd className="font-medium">{current.email}</dd>
            </div>
            {current.nickname && (
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Nickname')}</dt>
                <dd className="font-medium">{current.nickname}</dd>
              </div>
            )}
            {current.referralCode && (
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Tracking ID')}</dt>
                <dd className="font-medium font-mono">{current.referralCode}</dd>
              </div>
            )}
            <div>
              <dt className="text-sm text-muted-foreground">{translate('ID')}</dt>
              <dd className="font-medium">{current.id}</dd>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{translate('Rewards Statistics')}</CardTitle>
            <CardDescription>{translate('Obligation and payout summary')}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div>
              <dt className="text-sm text-muted-foreground">{translate('Unfulfilled Rewards')}</dt>
              <dd className="font-medium">
                <Link
                  to={`/obligations?collaboratorId=${current.id}&status=pending`}
                  className="text-primary hover:underline"
                >
                  {current.unfulfilledObligationCount ?? 0} pending
                </Link>
              </dd>
            </div>
            <div>
              <dt className="text-sm text-muted-foreground">{translate('Fulfilled Rewards')}</dt>
              <dd className="font-medium">
                <Link
                  to={`/obligations?collaboratorId=${current.id}&status=complete`}
                  className="text-primary hover:underline"
                >
                  {current.fulfilledObligationCount ?? 0} completed
                </Link>
              </dd>
            </div>
            <div>
              <dt className="text-sm text-muted-foreground">{translate('Total Engagements')}</dt>
              <dd className="font-medium">{current.engagementsCount ?? 0}</dd>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{programsTitle}</CardTitle>
            <CardDescription>
              {supports.distributors ? 'Enrolled programs and distributors' : 'Enrolled programs'}
            </CardDescription>
          </CardHeader>
          <CardContent>
            {current.programs && current.programs.length > 0 ? (
              <ul className="space-y-2">
                {current.programs.map((program) => (
                  <li key={program.id}>
                    <Link
                      to={`/programs/${program.id}/view`}
                      className="text-primary hover:underline"
                    >
                      {program.name}
                    </Link>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-muted-foreground text-sm">{translate('Not enrolled in any programs')}</p>
            )}
            {supports.distributors && current.distributorId && (
              <div className="mt-4 pt-4 border-t">
                <p className="text-sm text-muted-foreground mb-1">Distributor</p>
                <Link
                  to={`/distributors/${current.distributorId}/view`}
                  className="text-primary hover:underline"
                >
                  {current.distributorName || `Distributor #${current.distributorId}`}
                </Link>
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{translate('Collaborator Groups')}</CardTitle>
            <CardDescription>{translate('Groups this collaborator belongs to')}</CardDescription>
          </CardHeader>
          <CardContent>
            {current.groupIds && current.groupIds.length > 0 ? (
              <ul className="space-y-2">
                {current.groupIds.map((groupId) => (
                  <li key={groupId}>
                    <Link
                      to={`/collaborator-groups/${groupId}/view`}
                      className="text-primary hover:underline"
                    >
                      {translate('Group')} #{groupId}
                    </Link>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-muted-foreground text-sm">
                {translate('Not in any groups')}
              </p>
            )}
          </CardContent>
        </Card>

        {supports.customerOwnership && (
          <Card>
            <CardHeader>
              <CardTitle>{translate('Lifetime Attribution')}</CardTitle>
              <CardDescription>
                {translate('Customers credited to this collaborator on every future purchase, even without a referral click')}
              </CardDescription>
            </CardHeader>
            <CardContent>
              {ownedCustomersLoading ? (
                <p className="text-muted-foreground text-sm">{translate('Loading…')}</p>
              ) : ownedByCollaborator.length > 0 ? (
                <ul className="space-y-2">
                  {ownedByCollaborator.map((customer) => (
                    <li key={customer.id} className="flex items-center justify-between gap-2">
                      <span className="truncate">
                        {customer.displayLabel || `Customer #${customer.id}`}
                      </span>
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => removeOwner(customer.id, current.id)}
                      >
                        {translate('Remove')}
                      </Button>
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="text-muted-foreground text-sm">{translate('No customers attributed to this collaborator yet')}</p>
              )}
            </CardContent>
          </Card>
        )}
      </div>

      {/* Conversions Table */}
      <div className="mt-8">
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <div>
              <CardTitle>{translate('Recent Conversions')}</CardTitle>
              <CardDescription>{translate('Latest conversions from this collaborator')}</CardDescription>
            </div>
            <Button variant="outline" size="sm" asChild>
              <Link to={`/conversions?collaboratorId=${current.id}`}>{translate('View All')}</Link>
            </Button>
          </CardHeader>
          <CardContent>
            <DataTable
              columns={conversionColumns}
              data={conversions}
              isLoading={conversionsLoading}
              emptyMessage={translate('No conversions yet.')}
              getRowHref={(conversion) => `/conversions/${conversion.id}`}
            />
          </CardContent>
        </Card>
      </div>

      {/* Payouts (Obligations) Table */}
      <div className="mt-6">
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <div>
              <CardTitle>{translate('Payouts')}</CardTitle>
              <CardDescription>{translate('Reward obligations for this collaborator')}</CardDescription>
            </div>
            <Button variant="outline" size="sm" asChild>
              <Link to={`/obligations?collaboratorId=${current.id}`}>{translate('View All')}</Link>
            </Button>
          </CardHeader>
          <CardContent>
            <DataTable
              columns={obligationColumns}
              data={obligations}
              isLoading={obligationsLoading}
              emptyMessage={translate('No payouts yet.')}
              getRowHref={(obligation) => `/obligations/${obligation.id}`}
            />
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
