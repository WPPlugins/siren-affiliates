import { useCallback, useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { toast } from 'sonner'
import { ArrowLeft, Merge, UserPlus } from 'lucide-react'
import { Button, Card, CardContent, CardHeader, CardTitle, LoadingSpinner } from '@service/components/ui'
import { ConfirmDialog } from '@service/components/confirm-dialog'
import { PlanUpgradeNotice } from '@service/components/plan-upgrade-notice'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { usePlatform } from '@service/contexts/platform'
import type { TransactionStatus } from '@core/types/transaction'
import { transactionStatusColors, transactionStatusLabels } from '@service/screens/transactions/transaction-status'
import { HelpTooltip } from '@service/components/help'
import { IntegrationPreviewNotice } from '@service/components/IntegrationPreview'
import { useTranslation } from '@service/i18n'
import { useCan } from '@service/components/permissions'
import { customersApi, customerTitle, type Customer, type CustomerIdentity, type CustomerPage } from '@service/api/customers'
import { identityDescription, integrationName, useCollaboratorNames, usePropertyNames } from './helpers'
import { CustomersBanner } from './CustomersBanner'
import { LinkCollaboratorDialog } from './LinkCollaboratorDialog'
import { MergeCustomersDialog } from './MergeCustomersDialog'
import { MergeWithDialog } from './MergeWithDialog'
import { formatDate } from '@service/utils/format-date'

/**
 * One customer: its identities, each with "Split off", the collaborators it
 * is linked to, its possible matches, the sales Siren credited from its
 * visits, and its activity in the header's drawer. A merged customer opens the one it was merged
 * into.
 */
export function CustomerViewScreen() {
  const { translate } = useTranslation()
  const navigate = useNavigate()
  const { id } = useParams()
  const customerId = Number(id)
  const [page, setPage] = useState<CustomerPage | null>(null)
  const [failed, setFailed] = useState<string | null>(null)
  const [reload, setReload] = useState(0)
  const [linking, setLinking] = useState(false)
  const [unlinking, setUnlinking] = useState<number | null>(null)
  const [splitting, setSplitting] = useState<CustomerIdentity | null>(null)
  const [mergeWith, setMergeWith] = useState(false)
  const [mergingWith, setMergingWith] = useState<Customer | null>(null)
  const { isWordPress, planAllows } = usePlatform()
  // Recording customers is open to every plan. Linking one to a collaborator
  // for life is Plus. A plan without it sees the upgrade notice in place of
  // the link controls, and the links it already has stay listed, because they
  // keep crediting. An edition whose plugin does not ship the links shows the
  // notice on the paid editions and nothing on the free plugin.
  const planLinks = Boolean(import.meta.env.FEATURE_CUSTOMER_OWNERSHIP) && planAllows('customer-linking')
  // Merging, splitting, linking and dismissing a match change the customer's
  // lifetime links, which need update on opportunity. A role that only reads
  // them sees the customer without those buttons.
  const mayChange = useCan('update', 'opportunity')
  const canLink = planLinks && mayChange
  const showsLinkPrompt = Boolean(import.meta.env.FEATURE_CUSTOMER_OWNERSHIP_PROMPT) && !planLinks
  const properties = usePropertyNames()
  const nameOf = useCollaboratorNames(page?.customer.collaboratorIds ?? [])

  useEffect(() => {
    let cancelled = false
    customersApi
      .get(customerId)
      .then((found) => {
        if (cancelled) return
        if (found.customer.mergedIntoId) {
          navigate(`/customers/${found.customer.mergedIntoId}`, { replace: true })
          return
        }
        setPage(found)
        setFailed(null)
      })
      .catch((err) => {
        if (!cancelled) setFailed(err instanceof Error ? err.message : translate('The customer could not be loaded.'))
      })
    return () => {
      cancelled = true
    }
  }, [customerId, reload, navigate, translate])

  const refresh = useCallback(() => setReload((count) => count + 1), [])

  const link = async (collaboratorIds: number[]) => {
    try {
      for (const collaboratorId of collaboratorIds) {
        await customersApi.link(customerId, collaboratorId)
      }
      toast.success(translate('Linked.'))
      setLinking(false)
      refresh()
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The customer could not be linked.'))
    }
  }

  const unlink = async (collaboratorId: number) => {
    try {
      await customersApi.unlink(customerId, collaboratorId)
      toast.success(translate('Unlinked.'))
      refresh()
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The customer could not be unlinked.'))
    } finally {
      setUnlinking(null)
    }
  }

  const split = async (identity: CustomerIdentity) => {
    try {
      const result = await customersApi.split(customerId, identity.id)
      toast.success(translate('Split off into a new customer.'))
      setSplitting(null)
      navigate(`/customers/${result.split.id}`)
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The identity could not be split off.'))
      setSplitting(null)
    }
  }

  const dismiss = async (suggestionId: number) => {
    try {
      await customersApi.dismissSuggestion(suggestionId)
      refresh()
    } catch (err) {
      toast.error(err instanceof Error ? err.message : translate('The suggestion could not be dismissed.'))
    }
  }

  const afterMerge = (survivor: Customer) => {
    setMergeWith(false)
    setMergingWith(null)
    if (survivor.id === customerId) refresh()
    else navigate(`/customers/${survivor.id}`)
  }

  if (failed) {
    return (
      <div className="p-4 bg-destructive/10 text-destructive rounded-md" role="alert">
        {failed}
      </div>
    )
  }

  if (!page) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner label={translate('Loading customer...')} />
      </div>
    )
  }

  const { customer, suggestions, sales } = page

  return (
    <div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/customers')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div className="flex-1 min-w-[min(100%,14rem)]">
          <h1 className="text-2xl font-semibold">{customerTitle(customer)}</h1>
          {customer.name !== null && <p className="text-muted-foreground mt-1">{customer.label}</p>}
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <ActivityDrawer sourceType="customer" sourceId={customer.id} contextLabel={customerTitle(customer)} />
          {mayChange && (
            <Button variant="outline" onClick={() => setMergeWith(true)}>
              <Merge className="h-4 w-4" aria-hidden="true" />
              {translate('Merge with…')}
            </Button>
          )}
        </div>
      </div>

      <CustomersBanner />
      <IntegrationPreviewNotice className="mb-4" />

      <div className="grid gap-6 md:grid-cols-2 [&>*]:min-w-0">

      <Card>
        <CardHeader>
          <CardTitle className="flex items-center">
            {translate('Identities')}
            <HelpTooltip topic="customer-identities" side="right" />
          </CardTitle>
        </CardHeader>
        <CardContent>
          {customer.identities.length === 0 ? (
            <p className="text-sm text-muted-foreground">{translate('No store has named this customer yet.')}</p>
          ) : (
            <ul className="divide-y">
              {customer.identities.map((identity) => (
                <li key={identity.id} className="flex flex-col gap-2 py-2 sm:flex-row sm:items-center sm:justify-between">
                  <span className="min-w-0">
                    <span className="block text-sm font-medium">
                      {identityDescription(identity)}
                      {identity.deleted && <span className="status-badge status-gray ml-2">{translate('Deleted at the store')}</span>}
                    </span>
                    <span className="block text-xs text-muted-foreground">
                      {[
                        identity.name,
                        properties.nameOf(identity.propertyId),
                        identity.hasEmail ? translate('Email on file as a keyed hash') : null,
                        identity.lastSeenAt ? `${translate('Last seen')} ${formatDate(identity.lastSeenAt)}` : null,
                      ]
                        .filter(Boolean)
                        .join(' · ')}
                    </span>
                  </span>
                  {customer.identities.length > 1 && mayChange && (
                    <Button size="sm" variant="outline" onClick={() => setSplitting(identity)}>
                      {translate('Split off')}
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>

      {(canLink || (showsLinkPrompt && mayChange) || customer.collaboratorIds.length > 0) && (
        <Card>
          <CardHeader>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <CardTitle className="flex items-center">
                {translate('Linked collaborators')}
                <HelpTooltip topic="customer-links" side="right" />
              </CardTitle>
              {canLink && (
                <Button size="sm" variant="outline" onClick={() => setLinking(true)}>
                  <UserPlus className="h-4 w-4" aria-hidden="true" />
                  {customer.collaboratorIds.length === 0 ? translate('Link to collaborator') : translate('Link another')}
                </Button>
              )}
            </div>
          </CardHeader>
          <CardContent className="space-y-3">
            {customer.collaboratorIds.length === 0 ? (
              <p className="text-sm text-muted-foreground">{translate('Not linked. A linked collaborator earns from every later purchase.')}</p>
            ) : (
              <ul className="divide-y">
                {customer.collaboratorIds.map((collaboratorId) => (
                  <li key={collaboratorId} className="flex items-center justify-between py-2">
                    <Link to={`/collaborators/${collaboratorId}/view`} className="text-primary hover:underline">
                      {nameOf(collaboratorId)}
                    </Link>
                    {canLink && (
                      <Button size="sm" variant="outline" onClick={() => setUnlinking(collaboratorId)}>
                        {translate('Unlink')}
                      </Button>
                    )}
                  </li>
                ))}
              </ul>
            )}
            {showsLinkPrompt && mayChange && <PlanUpgradeNotice feature={translate('lifetime customer links')} plan="plus" />}
          </CardContent>
        </Card>
      )}

      {suggestions.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center">
              {translate('Possible matches')}
              <HelpTooltip topic="customer-suggestions" side="right" />
            </CardTitle>
          </CardHeader>
          <CardContent>
            <ul className="divide-y">
              {suggestions.map((suggestion) => (
                <li key={suggestion.id} className="flex flex-col gap-2 py-2 sm:flex-row sm:items-center sm:justify-between">
                  <Link to={`/customers/${suggestion.customer.id}`} className="text-sm text-primary hover:underline">
                    {customerTitle(suggestion.customer)} ({suggestion.customer.label}) ·{' '}
                    {suggestion.customer.identities.map((identity) => integrationName(identity.integration)).join(', ')}
                  </Link>
                  {mayChange && (
                    <span className="flex gap-2">
                      <Button size="sm" onClick={() => setMergingWith(suggestion.customer)}>
                        {translate('Merge')}
                      </Button>
                      <Button size="sm" variant="outline" onClick={() => dismiss(suggestion.id)}>
                        {translate('Not the same')}
                      </Button>
                    </span>
                  )}
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}

      <Card>
        <CardHeader>
          <CardTitle>{translate('Sales')}</CardTitle>
        </CardHeader>
        <CardContent>
          {sales.length === 0 ? (
            <p className="text-sm text-muted-foreground">{translate('No sales credited from this customer’s visits yet.')}</p>
          ) : (
            <ul className="divide-y">
              {sales.map((sale) => (
                <li key={sale.id} className="flex items-center justify-between py-2 text-sm">
                  <Link to={`/transactions/${sale.id}`} className="text-primary hover:underline">
                    {translate('Transaction')} #{sale.id}
                  </Link>
                  <span className="flex items-center gap-2 text-muted-foreground">
                    {formatDate(sale.date)}
                    <span className={transactionStatusColors[sale.status as TransactionStatus] ?? 'status-badge status-gray'}>
                      {translate(transactionStatusLabels[sale.status as TransactionStatus] ?? sale.status)}
                    </span>
                  </span>
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>

      </div>

      <LinkCollaboratorDialog open={linking} linkedIds={customer.collaboratorIds} onClose={() => setLinking(false)} onLink={link} />

      <ConfirmDialog
        open={unlinking !== null}
        onOpenChange={(open) => !open && setUnlinking(null)}
        title={translate('Unlink this customer?')}
        description={
          unlinking !== null
            ? `${nameOf(unlinking)} ${translate('won’t earn from this customer’s future purchases. Rewards already earned stay.')}`
            : ''
        }
        confirmLabel={translate('Unlink')}
        busyLabel={translate('Unlinking...')}
        onConfirm={() => (unlinking !== null ? unlink(unlinking) : undefined)}
      />

      <ConfirmDialog
        open={splitting !== null}
        onOpenChange={(open) => !open && setSplitting(null)}
        title={
          <span className="flex items-center">
            {translate('Split off this identity?')}
            <HelpTooltip topic="customer-split" side="right" />
          </span>
        }
        description={
          splitting
            ? `${identityDescription(splitting)} ${translate('becomes a new customer with the visits and sales that came through it, and no collaborator linked.')}`
            : ''
        }
        confirmLabel={translate('Split off')}
        busyLabel={translate('Splitting...')}
        destructive={false}
        onConfirm={() => (splitting ? split(splitting) : undefined)}
      />

      {mergeWith && <MergeWithDialog customer={customer} onClose={() => setMergeWith(false)} onMerged={afterMerge} />}
      {mergingWith && (
        <MergeCustomersDialog customers={[customer, mergingWith]} defaultSurvivorId={customer.id} onClose={() => setMergingWith(null)} onMerged={afterMerge} />
      )}
    </div>
  )
}
