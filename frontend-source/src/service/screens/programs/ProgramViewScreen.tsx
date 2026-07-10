import { useEffect, useMemo } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft, Pencil } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useProgramsStore } from '@service/stores/programs'
import { useConversionsStore } from '@service/stores/conversions'
import { useEngagementsStore } from '@service/stores/engagements'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import { useRegistryStore } from '@service/stores/registries'
import { formatCurrency } from '@core/utils/format'
import type { ProgramStatus, ProgramEngagementType } from '@core/types/program'

/**
 * Normalize engagement types from API format.
 * API can return either:
 * - Array: [{type: 'referredSiteVisit', value: 10}]
 * - Object: {referredSiteVisit: 10}
 * Returns array of engagement type IDs.
 */
function getEngagementTypeIds(engagementTypes: ProgramEngagementType[] | Record<string, { value: number }> | undefined): string[] {
  if (!engagementTypes) return []
  if (Array.isArray(engagementTypes)) {
    return engagementTypes.map((et) => et.type)
  }
  // Object format from API
  return Object.keys(engagementTypes)
}
import type { Conversion } from '@core/types/conversion'
import type { Engagement } from '@core/types/engagement'
import type { Collaborator } from '@core/types/collaborator'
import { DataTable } from '@service/components/data-table'
import type { ColumnDef } from '@service/components/data-table'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'
import { ProgramFlowDiagram } from '@service/components/help/ProgramFlowDiagram'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { useTranslation } from '@service/i18n'

const statusColors: Record<ProgramStatus, string> = {
  active: 'status-badge status-green',
  inactive: 'status-badge status-gray',
  draft: 'status-badge status-yellow',
  deleted: 'status-badge status-red',
}

const incentiveTypeLabels: Record<string, string> = {
  saleFixedPerTransaction: 'Fixed per Transaction',
  saleTransactionPercentage: 'Percentage of Transaction',
  saleFixedPerProduct: 'Fixed per Product',
  leadFixed: 'Fixed per Lead',
}

const resolverTypeLabels: Record<string, string> = {
  newestBindingWins: 'Newest Engagement Wins',
  oldestBindingWins: 'Oldest Engagement Wins',
  evenlySharedPool: 'Even Split',
  performanceSharedPool: 'Performance Weighted',
  EveryBindingWins: 'All Get Paid',
  topScoreWins: 'Top Score Wins',
}

const conversionStatusColors: Record<string, string> = {
  pending: 'status-badge status-yellow',
  approved: 'status-badge status-blue',
  complete: 'status-badge status-green',
  rejected: 'status-badge status-red',
}

const engagementStatusColors: Record<string, string> = {
  active: 'status-badge status-green',
  expired: 'status-badge status-gray',
  converted: 'status-badge status-blue',
}

const collaboratorStatusColors: Record<string, string> = {
  active: 'status-badge status-green',
  pending: 'status-badge status-yellow',
  inactive: 'status-badge status-gray',
  rejected: 'status-badge status-red',
}

export function ProgramViewScreen() {
  const { translate } = useTranslation()

  const statusLabels: Record<ProgramStatus, string> = {
  active: translate('Active'),
  inactive: translate('Inactive'),
  draft: translate('Draft'),
  deleted: translate('Trashed'),
}
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()
  const { current, isLoading, error, fetchOne, clearCurrent } = useProgramsStore()

  const {
    items: conversions,
    isLoading: conversionsLoading,
    fetchList: fetchConversions,
  } = useConversionsStore()

  const {
    items: engagements,
    isLoading: engagementsLoading,
    fetchList: fetchEngagements,
  } = useEngagementsStore()

  const {
    items: collaborators,
    isLoading: collaboratorsLoading,
    fetchList: fetchCollaborators,
  } = useCollaboratorsStore()

  const { currencies, fetchCurrencies } = useRegistryStore()

  useEffect(() => {
    if (id) {
      const programId = parseInt(id)
      fetchOne(programId)
      fetchConversions({ programId, perPage: 10, status: 'pending,approved,complete,rejected' })
      fetchEngagements({ programId, perPage: 10, status: 'active,expired,converted' })
      fetchCollaborators({ programId, perPage: 10, status: 'active,pending,inactive,rejected' })
    }
    // Fetch currencies for symbol lookup
    if (currencies.length === 0) {
      fetchCurrencies()
    }
    return () => clearCurrent()
  }, [id, fetchOne, clearCurrent, fetchConversions, fetchEngagements, fetchCollaborators, currencies.length, fetchCurrencies])

  // Get currency symbol from registry
  const currencySymbol = useMemo(() => {
    if (!current?.units) return '$'
    const currency = currencies.find((c) => c.code === current.units)
    return currency?.symbol || currency?.code || '$'
  }, [current?.units, currencies])

  const formatDate = (dateString?: string) => {
    if (!dateString) return '—'
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    })
  }

  const formatAmount = (amount?: number, units?: string) => {
    return formatCurrency(amount, units)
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
      id: 'collaborator',
      header: translate('Collaborator'),
      cell: (conversion) => conversion.collaboratorName || '—',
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

  const engagementColumns: ColumnDef<Engagement>[] = [
    {
      id: 'id',
      header: translate('ID'),
      cell: (engagement) => (
        <Link to={`/engagements/${engagement.id}`} className="font-mono text-primary hover:underline">
          #{engagement.id}
        </Link>
      ),
    },
    {
      id: 'collaborator',
      header: translate('Collaborator'),
      cell: (engagement) => engagement.collaboratorName || '—',
    },
    {
      id: 'score',
      header: translate('Score'),
      cell: (engagement) => engagement.score,
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (engagement) => (
        <span className={engagementStatusColors[engagement.status]}>
          {engagement.status}
        </span>
      ),
    },
    {
      id: 'date',
      header: translate('Date'),
      cell: (engagement) => formatDate(engagement.dateCreated),
    },
  ]

  const collaboratorColumns: ColumnDef<Collaborator>[] = [
    {
      id: 'name',
      header: translate('Name'),
      cell: (collaborator) => (
        <Link to={`/collaborators/${collaborator.id}/view`} className="text-primary hover:underline">
          {collaborator.fullName}
        </Link>
      ),
    },
    {
      id: 'email',
      header: translate('Email'),
      cell: (collaborator) => collaborator.email,
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: (collaborator) => (
        <span className={collaboratorStatusColors[collaborator.status]}>
          {collaborator.status}
        </span>
      ),
    },
  ]

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner label={translate('Loading program...')} />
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
        <p className="text-muted-foreground">{translate('Program not found.')}</p>
      </div>
    )
  }

  return (
    <div>
      <div className="flex items-center gap-4 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/programs')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div className="flex-1">
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-semibold">{current.name}</h1>
            <span className={statusColors[current.status]}>
              {statusLabels[current.status]}
            </span>
          </div>
          <p className="text-muted-foreground mt-1">{current.description}</p>
        </div>
        <div className="flex items-center gap-2">
          <ActivityDrawer sourceType="program" sourceId={current.id} contextLabel={current.name} />
          <Button asChild>
            <Link to={`/programs/${current.id}`}>
              <Pencil className="h-4 w-4 mr-2" />
              {translate('Edit Program')}
            </Link>
          </Button>
        </div>
      </div>

      <div className="grid gap-6 md:grid-cols-3">
        {/* Flow Diagram */}
        <ProgramFlowDiagram
          engagementTypes={getEngagementTypeIds(current.engagementTypes)}
          resolverType={current.incentiveResolverType}
          incentiveType={current.incentiveType}
          transactionCompilers={current.transactionCompilers || []}
          lineItemFilters={
            current.lineItemFilters
              ? {
                  hasCategories: (current.lineItemFilters.inCategories?.length ?? 0) > 0,
                  hasSkus: (current.lineItemFilters.withSkus?.length ?? 0) > 0,
                  hasTypes: (current.lineItemFilters.withTypes?.length ?? 0) > 0,
                  productTypes: current.lineItemFilters.withTypes,
                  collaboratorOwned: current.lineItemFilters.collaboratorOwned,
                  categoryIds: current.lineItemFilters.inCategories?.join(', ') || '',
                  skuList: current.lineItemFilters.withSkus?.join(', ') || '',
                }
              : undefined
          }
          commissionConfig={current.incentiveCalculation || current.incentiveConfig}
          currency={current.units}
          currencySymbol={currencySymbol}
          conversionTypes={current.incentiveCalculation?.activeConversionTypes || current.incentiveConfig?.activeConversionTypes}
          postConversionActions={current.postConversionActions}
          engagementFilters={current.engagementFilters}
        />

        <Card>
          <CardHeader>
            <CardTitle>{translate('Configuration')}</CardTitle>
            <CardDescription>{translate('Program settings and incentive structure')}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="grid grid-cols-2 gap-4">
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Incentive Type')}</dt>
                <dd className="font-medium">
                  {incentiveTypeLabels[current.incentiveType] || current.incentiveType}
                </dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Credit Split')}</dt>
                <dd className="font-medium">
                  {resolverTypeLabels[current.incentiveResolverType] || current.incentiveResolverType}
                </dd>
              </div>
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Currency')}</dt>
                <dd className="font-medium">{current.units}</dd>
              </div>
              {current.expirationDays !== undefined && (
                <div>
                  <dt className="text-sm text-muted-foreground">{translate('Engagement Expiration')}</dt>
                  <dd className="font-medium">{current.expirationDays} days</dd>
                </div>
              )}
            </div>
            {(current.incentiveCalculation || current.incentiveConfig) && (() => {
              const config = current.incentiveCalculation || current.incentiveConfig
              return (
              <div className="pt-4 border-t space-y-2">
                {config?.transactionPercent !== undefined && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Commission Rate')}</span>
                    <span className="font-medium">{config.transactionPercent}%</span>
                  </div>
                )}
                {config?.payoutPerTransaction !== undefined && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Payout per Transaction')}</span>
                    <span className="font-medium">
                      {formatAmount(config.payoutPerTransaction, current.units)}
                    </span>
                  </div>
                )}
                {config?.payoutPerProduct !== undefined && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Payout per Product')}</span>
                    <span className="font-medium">
                      {formatAmount(config.payoutPerProduct, current.units)}
                    </span>
                  </div>
                )}
                {config?.payoutPerLead !== undefined && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Payout per Lead')}</span>
                    <span className="font-medium">
                      {formatAmount(config.payoutPerLead, current.units)}
                    </span>
                  </div>
                )}
                {config?.autoApprove !== undefined && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Auto-Approve')}</span>
                    <span className="font-medium">{config.autoApprove ? 'Yes' : 'No'}</span>
                  </div>
                )}
              </div>
              )
            })()}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{translate('Statistics')}</CardTitle>
            <CardDescription>{translate('Program performance metrics')}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div>
              <dt className="text-sm text-muted-foreground">{translate('Collaborators')}</dt>
              <dd className="font-medium">
                <Link
                  to={`/collaborators?programId=${current.id}`}
                  className="text-primary hover:underline"
                >
                  {current.collaboratorCount ?? 0} enrolled
                </Link>
              </dd>
            </div>
            <div>
              <dt className="text-sm text-muted-foreground">{translate('Engagements')}</dt>
              <dd className="font-medium">
                {current.engagementsCount ?? 0} total
              </dd>
            </div>
            {current.programGroupId && (
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Program Group')}</dt>
                <dd className="font-medium">
                  <Link
                    to={`/program-groups/${current.programGroupId}/view`}
                    className="text-primary hover:underline"
                  >
                    {translate('View Group')}
                  </Link>
                </dd>
              </div>
            )}
            {current.engagementTypes && current.engagementTypes.length > 0 && (
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Tracked Engagement Types')}</dt>
                <dd className="font-medium text-sm">
                  {current.engagementTypes.map((et) => et.type.replace(/([A-Z])/g, ' $1').trim()).join(', ')}
                </dd>
              </div>
            )}
            {current.createdDate && (
              <div>
                <dt className="text-sm text-muted-foreground">{translate('Created')}</dt>
                <dd className="font-medium">{formatDate(current.createdDate)}</dd>
              </div>
            )}
          </CardContent>
        </Card>
      </div>

      {/* Conversions Table */}
      <div className="mt-8">
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <div>
              <CardTitle>{translate('Recent Conversions')}</CardTitle>
              <CardDescription>{translate('Latest conversions for this program')}</CardDescription>
            </div>
            <Button variant="outline" size="sm" asChild>
              <Link to={`/conversions?programId=${current.id}`}>{translate('View All')}</Link>
            </Button>
          </CardHeader>
          <CardContent>
            <DataTable
              columns={conversionColumns}
              data={conversions}
              isLoading={conversionsLoading}
              emptyMessage={translate('No conversions yet for this program.')}
              getRowHref={(conversion) => `/conversions/${conversion.id}`}
            />
          </CardContent>
        </Card>
      </div>

      {/* Engagements Table */}
      <div className="mt-6">
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <div>
              <CardTitle>{translate('Recent Engagements')}</CardTitle>
              <CardDescription>{translate('Latest engagements for this program')}</CardDescription>
            </div>
            <Button variant="outline" size="sm" asChild>
              <Link to={`/engagements?programId=${current.id}`}>{translate('View All')}</Link>
            </Button>
          </CardHeader>
          <CardContent>
            <DataTable
              columns={engagementColumns}
              data={engagements}
              isLoading={engagementsLoading}
              emptyMessage={translate('No engagements yet for this program.')}
              getRowHref={(engagement) => `/engagements/${engagement.id}`}
            />
          </CardContent>
        </Card>
      </div>

      {/* Collaborators Table */}
      <div className="mt-6">
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <div>
              <CardTitle>{translate('Enrolled Collaborators')}</CardTitle>
              <CardDescription>{translate('Collaborators participating in this program')}</CardDescription>
            </div>
            <Button variant="outline" size="sm" asChild>
              <Link to={`/collaborators?programId=${current.id}`}>{translate('View All')}</Link>
            </Button>
          </CardHeader>
          <CardContent>
            <DataTable
              columns={collaboratorColumns}
              data={collaborators}
              isLoading={collaboratorsLoading}
              emptyMessage={translate('No collaborators enrolled yet.')}
              getRowHref={(collaborator) => `/collaborators/${collaborator.id}/view`}
            />
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
