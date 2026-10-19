import { useEffect, useState } from 'react'
import { useParams, useNavigate } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft, Pencil, Coins, PlusCircle } from 'lucide-react'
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
import { linkedRecordName } from '@service/utils/linked-record'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { formatCreditBalance } from '@service/utils/currency-formatter'
import { creditsApi } from '@service/api/credits'
import { toast } from 'sonner'
import {
  Button,
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  Label,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  LoadingSpinner,
} from '@service/components/ui'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { PayPalReceiverCard } from '@service/components/payouts/PayPalReceiverCard'
import { CollaboratorStoresCard } from './CollaboratorStoresCard'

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
  const { formatMoney } = useMoneyFormatter()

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

  // Credit adjustment dialog state
  const [adjustOpen, setAdjustOpen] = useState(false)
  const [adjustCurrency, setAdjustCurrency] = useState('')
  const [adjustAmount, setAdjustAmount] = useState('')
  const [adjustDescription, setAdjustDescription] = useState('')
  const [adjustSubmitting, setAdjustSubmitting] = useState(false)

  const handleAdjustSubmit = async () => {
    if (!id || !adjustCurrency || !adjustAmount) return
    const amount = parseInt(adjustAmount, 10)
    if (isNaN(amount) || amount === 0) return

    setAdjustSubmitting(true)
    try {
      await creditsApi.adjust({
        collaboratorId: parseInt(id),
        currency: adjustCurrency,
        amount,
        description: adjustDescription || undefined,
      })
      toast.success(amount > 0 ? 'Credits issued' : 'Credits deducted')
      setAdjustOpen(false)
      setAdjustAmount('')
      setAdjustDescription('')
      setAdjustCurrency('')
      fetchOne(parseInt(id))
    } catch (err) {
      toast.error(err instanceof Error ? err.message : 'Failed to adjust balance')
    } finally {
      setAdjustSubmitting(false)
    }
  }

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
      // Conversions have no collaboratorId column. The API resolves this filter through
      // the engagement each conversion belongs to.
      fetchConversions({ collaboratorId, perPage: 10, status: 'pending,approved,complete,rejected' })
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
      id: 'type',
      header: translate('Type'),
      cell: (conversion) => <span className="capitalize">{conversion.type}</span>,
    },
    {
      id: 'amount',
      header: translate('Amount'),
      cell: (conversion) => formatAmount(conversion.amount, conversion.obligationAwardType),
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
      cell: (obligation) => formatAmount(obligation.value, obligation.awardType),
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

  // A collaborator can earn from several distributors. The single
  // distributorId field predates that and is only a fallback.
  const distributorLinks: Array<{ id: number; name?: string }> =
    current.distributors && current.distributors.length > 0
      ? current.distributors
      : current.distributorId
        ? [{ id: current.distributorId, name: current.distributorName }]
        : []

  // The API names each group when it can. Older responses carry ids only.
  const groupLinks: Array<{ id: number; name?: string }> =
    current.groups && current.groups.length > 0
      ? current.groups
      : (current.groupIds ?? []).map((groupId) => ({ id: groupId }))

  return (
    <div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/collaborators')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div className="flex-1 min-w-[min(100%,14rem)]">
          <div className="flex flex-wrap items-center gap-3">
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
        {!isWordPress && <CollaboratorStoresCard collaboratorId={current.id} />}
        <Card>
          <CardHeader>
            <CardTitle>{translate('Profile')}</CardTitle>
            <CardDescription>{translate('Collaborator information')}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <dl>
              <dt className="text-sm text-muted-foreground">{translate('Full Name')}</dt>
              <dd className="font-medium">{current.fullName}</dd>
            </dl>
            <dl>
              <dt className="text-sm text-muted-foreground">{translate('Email')}</dt>
              <dd className="font-medium">{current.email}</dd>
            </dl>
            {current.nickname && (
              <dl>
                <dt className="text-sm text-muted-foreground">{translate('Nickname')}</dt>
                <dd className="font-medium">{current.nickname}</dd>
              </dl>
            )}
            {current.referralCode && (
              <dl>
                <dt className="text-sm text-muted-foreground">{translate('Tracking ID')}</dt>
                <dd className="font-medium font-mono">{current.referralCode}</dd>
              </dl>
            )}
            <dl>
              <dt className="text-sm text-muted-foreground">{translate('ID')}</dt>
              <dd className="font-medium">{current.id}</dd>
            </dl>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{translate('Rewards Statistics')}</CardTitle>
            <CardDescription>{translate('Obligation and payout summary')}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <dl>
              <dt className="text-sm text-muted-foreground">{translate('Unfulfilled Rewards')}</dt>
              <dd className="font-medium">
                <Link
                  to={`/obligations?collaboratorId=${current.id}&status=pending`}
                  className="text-primary hover:underline"
                >
                  {current.unfulfilledObligationCount ?? 0} pending
                </Link>
              </dd>
            </dl>
            <dl>
              <dt className="text-sm text-muted-foreground">{translate('Fulfilled Rewards')}</dt>
              <dd className="font-medium">
                <Link
                  to={`/obligations?collaboratorId=${current.id}&status=complete`}
                  className="text-primary hover:underline"
                >
                  {current.fulfilledObligationCount ?? 0} completed
                </Link>
              </dd>
            </dl>
            <dl>
              <dt className="text-sm text-muted-foreground">{translate('Total Engagements')}</dt>
              <dd className="font-medium">
                <Link
                  to={`/engagements?collaboratorId=${current.id}`}
                  className="text-primary hover:underline"
                >
                  {current.engagementsCount ?? 0}
                </Link>
              </dd>
            </dl>
          </CardContent>
        </Card>

        {/* Store credit ships with Essentials and up. */}
        {import.meta.env.FEATURE_STORE_CREDIT && current.creditBalances && current.creditBalances.length > 0 && (
          <Card>
            <CardHeader>
              <div className="flex items-center justify-between">
                <div>
                  <CardTitle className="flex items-center gap-2">
                    <Coins className="h-4 w-4" />
                    {translate('Credit Balances')}
                  </CardTitle>
                  <CardDescription>{translate('Internal currency balances')}</CardDescription>
                </div>
                <Button variant="outline" size="sm" onClick={() => setAdjustOpen(true)}>
                  <PlusCircle className="h-3.5 w-3.5 mr-1" />
                  {translate('Adjust')}
                </Button>
              </div>
            </CardHeader>
            <CardContent className="space-y-4">
              {current.creditBalances.map((cb) => (
                <dl key={cb.currency}>
                  <dt className="text-sm text-muted-foreground">{cb.name}</dt>
                  <dd className="font-medium">
                    {cb.onHold && cb.onHold > 0
                      ? `${formatCreditBalance(cb.available ?? 0, cb)} ${translate('available')} · ${formatCreditBalance(cb.onHold, cb)} ${translate('on hold')}`
                      : formatCreditBalance(cb.balance, cb)}
                  </dd>
                </dl>
              ))}
            </CardContent>
          </Card>
        )}

        {import.meta.env.FEATURE_STORE_CREDIT && (
        <Dialog open={adjustOpen} onOpenChange={setAdjustOpen}>
          <DialogContent className="sm:max-w-md">
            <DialogHeader>
              <DialogTitle>{translate('Adjust Credit Balance')}</DialogTitle>
              <DialogDescription>
                {translate('Issue or deduct credits. Use a negative amount to deduct.')}
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-4">
              <div>
                <Label>{translate('Currency')}</Label>
                <Select value={adjustCurrency} onValueChange={setAdjustCurrency}>
                  <SelectTrigger aria-label={translate('Select currency')}>
                    <SelectValue placeholder={translate('Select currency')} />
                  </SelectTrigger>
                  <SelectContent>
                    {current.creditBalances?.map((cb) => (
                      <SelectItem key={cb.currency} value={cb.currency}>
                        {cb.name} ({cb.currency})
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div>
                <Label>{translate('Amount')}</Label>
                <Input
                  type="number"
                  value={adjustAmount}
                  onChange={(e) => setAdjustAmount(e.target.value)}
                  placeholder={translate('e.g. 500 to credit, -500 to deduct')}
                />
                <p className="text-xs text-muted-foreground mt-1">
                  {translate('In minor units (e.g. 500 = 5.00 display units)')}
                </p>
              </div>
              <div>
                <Label>{translate('Description')}</Label>
                <Input
                  value={adjustDescription}
                  onChange={(e) => setAdjustDescription(e.target.value)}
                  placeholder={translate('Reason for adjustment')}
                />
              </div>
            </div>
            <DialogFooter>
              <Button variant="outline" onClick={() => setAdjustOpen(false)}>
                {translate('Cancel')}
              </Button>
              <Button
                onClick={handleAdjustSubmit}
                disabled={adjustSubmitting || !adjustCurrency || !adjustAmount}
              >
                {adjustSubmitting ? translate('Submitting...') : translate('Submit')}
              </Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
        )}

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
            {supports.distributors && distributorLinks.length > 0 && (
              <div className="mt-4 pt-4 border-t">
                <p className="text-sm text-muted-foreground mb-1">
                  {distributorLinks.length === 1 ? translate('Distributor') : translate('Distributors')}
                </p>
                <ul className="space-y-2">
                  {distributorLinks.map((distributor) => (
                    <li key={distributor.id}>
                      <Link to={`/distributors/${distributor.id}/view`} className="text-primary hover:underline">
                        {linkedRecordName(distributor.name, 'distributor', translate)}
                      </Link>
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </CardContent>
        </Card>

        {/* Collaborator groups ship with Plus and up. */}
        {import.meta.env.FEATURE_COLLABORATOR_GROUPS && (
        <Card>
          <CardHeader>
            <CardTitle>{translate('Collaborator Groups')}</CardTitle>
            <CardDescription>{translate('Groups this collaborator belongs to')}</CardDescription>
          </CardHeader>
          <CardContent>
            {groupLinks.length > 0 ? (
              <ul className="space-y-2">
                {groupLinks.map((group) => (
                  <li key={group.id}>
                    <Link
                      to={`/collaborator-groups/${group.id}/view`}
                      className="text-primary hover:underline"
                    >
                      {group.name || `${translate('Group')} #${group.id}`}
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
        )}

        {/* Where PayPal payouts go. PayPal payouts ship with Plus and up. */}
        {import.meta.env.FEATURE_PAYPAL_PAYOUTS && <PayPalReceiverCard collaboratorId={current.id} audience="admin" />}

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
            />
          </CardContent>
        </Card>
      </div>

      {/* Payouts (Obligations) Table */}
      <div className="mt-6">
        <Card>
          <CardHeader className="flex flex-row items-center justify-between">
            <div>
              <CardTitle>{translate('Rewards')}</CardTitle>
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
              emptyMessage={translate('No rewards yet.')}
            />
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
