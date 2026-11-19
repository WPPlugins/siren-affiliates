import { useEffect } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft, Pencil } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { ProgramPropertiesLine } from './ProgramPropertiesCard'
import { useProgramsStore } from '@service/stores/programs'
import { useConversionsStore } from '@service/stores/conversions'
import { useEngagementsStore } from '@service/stores/engagements'
import { useCollaboratorsStore } from '@service/stores/collaborators'
import { useRegistryStore } from '@service/stores/registries'
import { incentiveConfigAsNumbers } from '@core/utils/money'
import type { ProgramEngagementType } from '@core/types/program'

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
import { EventChart } from '@service/components/event-chart'
import { eventNameFromId } from '@service/components/event-chart/read-event-chart'
import { CardColumns } from '@service/components/CardColumns'
import { Permitted } from '@service/components/permissions'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { HelpTooltip } from '@service/components/help'
import { useTranslation } from '@service/i18n'
import { ProgramStatusBadge } from './ProgramStatusBadge'
import { linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { collaboratorDisplayName } from '@core/utils/collaboratorDisplayName'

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
  const { formatMoney, currencyName } = useMoneyFormatter()

  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress, extensions } = usePlatform()
  const AnalyticsButton = extensions?.analyticsButton
  const ApplicationForms = extensions.programApplicationForms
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

  const engagementTypeOptions = useRegistryStore((state) => state.engagementTypes)
  const fetchEngagementTypes = useRegistryStore((state) => state.fetchEngagementTypes)

  useEffect(() => {
    fetchEngagementTypes()
  }, [fetchEngagementTypes])

  // The name the event chart gives a type: the registry's, or the id in words when the registry has none.
  const engagementTypeName = (type: string) => engagementTypeOptions.find((option) => option.id === type)?.name ?? eventNameFromId(type)

  useEffect(() => {
    if (id) {
      const programId = parseInt(id)
      fetchOne(programId)
      fetchConversions({ programId, perPage: 10, status: 'pending,approved,complete,rejected', orderBy: 'dateCreated', order: 'desc' })
      // An engagement is active, complete or expired. A completed one led to a conversion.
      fetchEngagements({ programId, perPage: 10, status: 'active,complete,expired', orderBy: 'dateCreated', order: 'desc' })
      fetchCollaborators({ programId, perPage: 10, status: 'active,pending,inactive,rejected' })
    }
    return () => clearCurrent()
  }, [id, fetchOne, clearCurrent, fetchConversions, fetchEngagements, fetchCollaborators])

  const formatDate = (dateString?: string) => {
    if (!dateString) return '—'
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    })
  }

  const formatAmount = (amount?: number, units?: string) => formatMoney(amount, units)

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
      cell: (conversion) => linkedRecordName(conversion.collaboratorName, 'collaborator', translate),
    },
    {
      id: 'type',
      header: translate('Type'),
      cell: (conversion) => <span className="capitalize">{conversion.type}</span>,
    },
    {
      id: 'amount',
      header: translate('Amount'),
      cell: (conversion) => formatAmount(conversion.amount, conversion.obligationAwardType || current?.units),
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
      cell: (engagement) => linkedRecordName(engagement.collaboratorName, 'collaborator', translate),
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
          {collaboratorDisplayName(collaborator)}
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
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/programs')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div className="flex-1 min-w-[min(100%,14rem)]" data-tour="program-heading">
          <div className="flex flex-wrap items-center gap-3">
            <h1 className="text-2xl font-semibold">{current.name}</h1>
            <ProgramStatusBadge status={current.status} />
          </div>
          <p className="text-muted-foreground mt-1">{current.description}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <ActivityDrawer sourceType="program" sourceId={current.id} contextLabel={current.name} />
          {AnalyticsButton && <AnalyticsButton to={`/programs/${current.id}/analytics`} />}
          <Permitted requires={{ action: 'update', target: 'program' }}>
            {current.status === 'draft' ? (
              <Button asChild data-tour="program-edit">
                <Link to={`/programs/${current.id}/setup`}>
                  <Pencil className="h-4 w-4 mr-2" />
                  {translate('Continue setup')}
                </Link>
              </Button>
            ) : (
              <Button asChild data-tour="program-edit">
                <Link to={`/programs/${current.id}`}>
                  <Pencil className="h-4 w-4 mr-2" />
                  {translate('Edit Program')}
                </Link>
              </Button>
            )}
          </Permitted>
        </div>
      </div>

      {current.status === 'draft' && (
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-md border border-dashed bg-muted/40 p-4">
          <p className="text-sm font-medium">{translate("Setup isn't finished")}</p>
          <Permitted requires={{ action: 'update', target: 'program' }}>
            <Button asChild variant="outline" size="sm">
              <Link to={`/programs/${current.id}/setup`}>{translate('Continue setup')}</Link>
            </Button>
          </Permitted>
        </div>
      )}

      <div className="grid items-start gap-6 md:grid-cols-3">
        {/* How the program works: top left beside the core facts, and last on a phone */}
        <ProgramFlowDiagram
          className="order-last md:order-none"
          engagementTypes={getEngagementTypeIds(current.engagementTypes)}
          engagementTypeNames={Object.fromEntries(getEngagementTypeIds(current.engagementTypes).map((type) => [type, engagementTypeName(type)]))}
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
          commissionConfig={incentiveConfigAsNumbers(current.incentiveCalculation || current.incentiveConfig || {})}
          // The diagram draws each payout the way the Configuration card does.
          formatAmount={(stored) => formatMoney(stored, current.units)}
          conversionTypes={current.incentiveCalculation?.activeConversionTypes || current.incentiveConfig?.activeConversionTypes}
          postConversionActions={current.postConversionActions}
          engagementFilters={current.engagementFilters}
        />

        <Card data-tour="program-rewards">
          <CardHeader>
            <CardTitle>{translate('Configuration')}</CardTitle>
            <CardDescription>{translate('Program settings and incentive structure')}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="grid grid-cols-2 gap-4">
              <dl>
                <dt className="text-sm text-muted-foreground">{translate('Incentive Type')}</dt>
                <dd className="font-medium">
                  {incentiveTypeLabels[current.incentiveType] || current.incentiveType}
                </dd>
              </dl>
              <dl>
                <dt className="text-sm text-muted-foreground">{translate('Credit Split')}</dt>
                <dd className="font-medium">
                  {resolverTypeLabels[current.incentiveResolverType] || current.incentiveResolverType}
                </dd>
              </dl>
              <dl>
                <dt className="text-sm text-muted-foreground">{translate('Currency')}</dt>
                <dd className="font-medium">{currencyName(current.units)}</dd>
              </dl>
              {typeof current.expirationDays === 'number' && current.expirationDays > 0 && (
                <dl>
                  <dt className="text-sm text-muted-foreground">{translate('Engagement Expiration')}</dt>
                  <dd className="font-medium">{current.expirationDays} days</dd>
                </dl>
              )}
              {!isWordPress && (
                <dl className="min-w-0">
                  <dt className="text-sm text-muted-foreground flex items-center">
                    {translate('Runs on')}
                    <HelpTooltip topic="program-properties" side="right" />
                  </dt>
                  <dd className="font-medium break-words">
                    <ProgramPropertiesLine programId={current.id} />
                  </dd>
                </dl>
              )}
            </div>
            {(current.incentiveCalculation || current.incentiveConfig) && (() => {
              const config = current.incentiveCalculation || current.incentiveConfig
              return (
              <div className="pt-4 border-t space-y-2">
                {config?.transactionPercent != null && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Commission Rate')}</span>
                    <span className="font-medium">{config.transactionPercent}%</span>
                  </div>
                )}
                {config?.payoutPerTransaction != null && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Reward per Transaction')}</span>
                    <span className="font-medium">
                      {formatAmount(config.payoutPerTransaction, current.units)}
                    </span>
                  </div>
                )}
                {config?.payoutPerProduct != null && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Reward per Product')}</span>
                    <span className="font-medium">
                      {formatAmount(config.payoutPerProduct, current.units)}
                    </span>
                  </div>
                )}
                {config?.payoutPerLead != null && (
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">{translate('Reward per Lead')}</span>
                    <span className="font-medium">
                      {formatAmount(config.payoutPerLead, current.units)}
                    </span>
                  </div>
                )}
                {/* Auto-approve applies to sales, so a lead program shows no row for it. */}
                {config?.autoApprove !== undefined && current.incentiveType !== 'leadFixed' && (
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

        <Card data-tour="program-stats">
          <CardHeader>
            <CardTitle>{translate('Statistics')}</CardTitle>
            <CardDescription>{translate('Program performance metrics')}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <dl>
              <dt className="text-sm text-muted-foreground">{translate('Collaborators')}</dt>
              <dd className="font-medium">
                <Link
                  to={`/collaborators?programId=${current.id}`}
                  className="text-primary hover:underline"
                >
                  {current.collaboratorCount ?? 0} enrolled
                </Link>
              </dd>
            </dl>
            <dl>
              <dt className="text-sm text-muted-foreground">{translate('Engagements')}</dt>
              <dd className="font-medium">
                {current.engagementsCount ?? 0} total
              </dd>
            </dl>
            {import.meta.env.FEATURE_PROGRAM_GROUPS && current.programGroupId && (
              <dl>
                <dt className="text-sm text-muted-foreground">{translate('Program Group')}</dt>
                <dd className="font-medium">
                  <Link
                    to={`/program-groups/${current.programGroupId}/view`}
                    className="text-primary hover:underline"
                  >
                    {translate('View Group')}
                  </Link>
                </dd>
              </dl>
            )}
            {current.engagementTypes && current.engagementTypes.length > 0 && (
              <dl>
                <dt className="text-sm text-muted-foreground">{translate('Tracked Engagement Types')}</dt>
                <dd className="font-medium text-sm">
                  {current.engagementTypes.map((et) => engagementTypeName(et.type)).join(', ')}
                </dd>
              </dl>
            )}
            {current.createdDate && (
              <dl>
                <dt className="text-sm text-muted-foreground">{translate('Created')}</dt>
                <dd className="font-medium">{formatDate(current.createdDate)}</dd>
              </dl>
            )}
          </CardContent>
        </Card>

        {/* The chart: second after the core facts, on every width */}
        <EventChart className="col-span-full" subject={{ kind: 'program', program: current }} />
      </div>

      <CardColumns columns="wide" className="mt-8">
        {/* Conversions Table */}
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
            />
          </CardContent>
        </Card>

        {/* Engagements Table */}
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
            />
          </CardContent>
        </Card>
      </CardColumns>

      {/* Collaborators Table */}
      <CardColumns columns="pair" className="mt-6">
        <Card data-tour="program-collaborators">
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
            />
          </CardContent>
        </Card>
        {ApplicationForms && current && <ApplicationForms programId={current.id} />}
      </CardColumns>
    </div>
  )
}
