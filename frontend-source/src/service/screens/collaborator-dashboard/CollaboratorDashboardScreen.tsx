import { useEffect, useState } from 'react'
import { YourProductsCard } from '@service/screens/products/YourProductsCard'
import {
  DollarSign,
  TrendingUp,
  Clock,
  CheckCircle2,
  ArrowUpRight,
  ArrowDownRight,
  Coins,
  Wallet,
} from 'lucide-react'
import { useCollaboratorDashboardStore } from '@service/stores/collaborator-dashboard'
import { ReferralUrlGenerator } from '@service/components/collaborator-dashboard'
import {
  Card,
  CardContent,
  LoadingSpinner,
} from '@service/components/ui'
import { HelpTooltip } from '@service/components/help/HelpTooltip'
import { HelpDrawer } from '@service/components/help/HelpDrawer'
import type { HelpTopic } from '@service/components/help/help-content'
import { useTranslation } from '@service/i18n'
import { usePortalMoney } from './usePortalMoney'
import { useFirstVisit } from './useFirstVisit'
import { PayoutsWaitingBanner } from './PayoutsWaitingBanner'
import { CreditRedeemHint } from './CreditRedeemHint'

// =============================================================================
// HELPER FUNCTIONS
// =============================================================================

// =============================================================================
// SUB-COMPONENTS
// =============================================================================

interface EarningsCardProps {
  label: string
  amounts: Array<{ value: number; currency: string; symbol: string }>
  icon: React.ReactNode
  description?: string
  trend?: {
    value: number
    isPositive: boolean
  }
  helpTopic?: HelpTopic
  onLearnMore?: (topic: HelpTopic) => void
}

function EarningsCard({ label, amounts, icon, description, trend, helpTopic, onLearnMore }: EarningsCardProps) {
  const { translate } = useTranslation()
  const { formatMoney } = usePortalMoney()
  return (
    <Card>
      <CardContent className="pt-6">
        <div className="flex items-start justify-between">
          <div className="space-y-1">
            <p className="text-sm font-medium text-muted-foreground">
              {label}
              {helpTopic && <HelpTooltip topic={helpTopic} onLearnMore={onLearnMore} />}
            </p>
            {amounts.length === 0 ? (
              <p className="text-2xl font-bold">&mdash;</p>
            ) : amounts.length === 1 ? (
              <p className="text-2xl font-bold">
                {formatMoney(amounts[0].value, amounts[0].currency)}
              </p>
            ) : (
              <div className="space-y-0.5">
                {amounts.map((a) => (
                  <p key={a.currency} className="text-lg font-bold">
                    {formatMoney(a.value, a.currency)}
                  </p>
                ))}
              </div>
            )}
            {description && (
              <p className="text-xs text-muted-foreground">{description}</p>
            )}
            {trend && (
              <div className={`flex items-center text-xs ${trend.isPositive ? 'text-green-600' : 'text-red-600'}`}>
                {trend.isPositive ? (
                  <ArrowUpRight className="h-3 w-3 mr-1" />
                ) : (
                  <ArrowDownRight className="h-3 w-3 mr-1" />
                )}
                {trend.value}% {translate('vs last month')}
              </div>
            )}
          </div>
          <div className="p-2 rounded-lg bg-muted">
            {icon}
          </div>
        </div>
      </CardContent>
    </Card>
  )
}


// =============================================================================
// MAIN COMPONENT
// =============================================================================

/**
 * Main dashboard screen for collaborators.
 * Shows a quick overview with earnings summary, recent activity, and referral tools.
 */
export function CollaboratorDashboardScreen() {
  const { formatMoney } = usePortalMoney()
  const {
    collaboratorId,
    referralConfig,
    profile,
    isLoadingProfile,
    balanceSummary,
    payouts,
    moneyTruncated,
    isLoadingReporting,
    error,
    fetchProfile,
    fetchDashboardSummary,
  } = useCollaboratorDashboardStore()
  const { translate } = useTranslation()

  const isFirstVisit = useFirstVisit(collaboratorId, balanceSummary.length > 0)

  const [drawerTopic, setDrawerTopic] = useState<HelpTopic | null>(null)
  const handleLearnMore = (topic: HelpTopic) => setDrawerTopic(topic)

  useEffect(() => {
    if (collaboratorId) {
      fetchProfile()
      fetchDashboardSummary()
    }
  }, [collaboratorId, fetchProfile, fetchDashboardSummary])

  if (!collaboratorId) {
    return (
      <div className="flex items-center justify-center py-8">
        <p className="text-muted-foreground">{translate('Unable to load dashboard. Please try again.')}</p>
      </div>
    )
  }

  if ((isLoadingProfile && !profile) || (isLoadingReporting && balanceSummary.length === 0)) {
    return (
      <div className="flex items-center justify-center py-8">
        <LoadingSpinner />
      </div>
    )
  }

  // Calculate trend from primary currency
  const primaryCurrency = balanceSummary[0]
  // A change needs a month to compare with. With nothing earned last month
  // there is no percentage to show, so the card shows none.
  const monthTrend = primaryCurrency?.lastMonth > 0
    ? Math.round(((primaryCurrency.thisMonth - primaryCurrency.lastMonth) / primaryCurrency.lastMonth) * 100)
    : null

  // Every amount below comes from the same summary, which is added up from the
  // collaborator's rewards through the status mapping in collaborator-money.
  const getAmounts = (key: 'payable' | 'awaiting' | 'paid' | 'earned' | 'thisMonth') =>
    balanceSummary.map((e) => ({
      value: e[key],
      currency: e.currency,
      symbol: e.currency,
    }))

  return (
    <div className="space-y-6">
      {/* Header */}
      <div>
        <h1 className="text-2xl font-semibold">
          {isFirstVisit ? translate('Welcome') : translate('Welcome back')}{profile?.fullName ? `, ${profile.fullName.split(' ')[0]}` : ''}!
        </h1>
        <p className="text-muted-foreground">
          {translate('Here\'s how your referrals are performing.')}
        </p>
        {(profile?.linkedCustomerCount ?? 0) > 0 && (
          <p className="mt-1 text-sm">
            {profile?.linkedCustomerCount === 1
              ? translate('1 customer credits you on every purchase.')
              : `${profile?.linkedCustomerCount} ${translate('customers credit you on every purchase.')}`}
          </p>
        )}
      </div>

      {/* Money waiting for the collaborator to set up Stripe or PayPal. */}
      <PayoutsWaitingBanner payouts={payouts} />

      {error && (
        <div className="p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      {/* Earnings Summary */}
      <div>
        <h2 className="text-lg font-medium mb-3">{translate('Earnings')}</h2>
        {moneyTruncated && (
          <p className="mb-3 text-sm text-muted-foreground">
            {translate('You have more rewards than this page can add up. The totals below cover your most recent rewards only.')}
          </p>
        )}
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-5">
          <EarningsCard
            label={translate('Payable')}
            amounts={getAmounts('payable')}
            icon={<DollarSign className="h-5 w-5" />}
            description={translate('Approved, not paid yet')}
            helpTopic="collab-available-balance"
            onLearnMore={handleLearnMore}
          />
          <EarningsCard
            label={translate('Awaiting approval')}
            amounts={getAmounts('awaiting')}
            icon={<Clock className="h-5 w-5" />}
            description={translate('Sales not approved yet')}
            helpTopic="collab-pending-balance"
            onLearnMore={handleLearnMore}
          />
          <EarningsCard
            label={translate('Paid')}
            amounts={getAmounts('paid')}
            icon={<Wallet className="h-5 w-5" />}
            description={translate('Paid out to you')}
          />
          <EarningsCard
            label={translate('This Month')}
            amounts={getAmounts('thisMonth')}
            icon={<TrendingUp className="h-5 w-5" />}
            trend={monthTrend === null ? undefined : {
              value: Math.abs(monthTrend),
              isPositive: monthTrend >= 0,
            }}
            helpTopic="collab-this-month"
            onLearnMore={handleLearnMore}
          />
          <EarningsCard
            label={translate('Lifetime Earnings')}
            amounts={getAmounts('earned')}
            icon={<CheckCircle2 className="h-5 w-5" />}
            description={translate('Payable plus paid')}
            helpTopic="collab-lifetime-earnings"
            onLearnMore={handleLearnMore}
          />
        </div>
      </div>

      {/* The products this collaborator earns from, when they own any. */}
      <YourProductsCard collaboratorId={collaboratorId} />

      {/* Credit Balances */}
      {profile?.creditBalances && profile.creditBalances.length > 0 && (
        <div>
          <h2 className="text-lg font-medium mb-3">{translate('Credit Balances')}</h2>
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            {profile.creditBalances.map((cb) => (
              <EarningsCard
                key={cb.currency}
                label={cb.name}
                amounts={[{
                  value: cb.balance,
                  currency: cb.currency,
                  symbol: cb.symbol,
                }]}
                icon={<Coins className="h-5 w-5" />}
                description={
                  cb.onHold && cb.onHold > 0
                    ? `${formatMoney(cb.available ?? 0, cb.currency)} ${translate('available')} · ${formatMoney(cb.onHold, cb.currency)} ${translate('on hold')}`
                    : formatMoney(cb.balance, cb.currency)
                }
              />
            ))}
          </div>
          {/* Where and how to spend it. */}
          <CreditRedeemHint balances={profile.creditBalances} />
        </div>
      )}

      {/* Referral URL Generator */}
      {referralConfig && referralConfig.trackingId && !referralConfig.inPersonOnly && (
        <ReferralUrlGenerator config={referralConfig} />
      )}
      {referralConfig?.inPersonOnly && (
        <p className="rounded-md border bg-muted/40 px-4 py-3 text-sm text-muted-foreground" data-testid="in-person-only">
          {translate('This business sells in person, so there’s no link to share. Share your coupon code instead, and each sale with it counts for you.')}
        </p>
      )}

      {/* Help Drawer */}
      <HelpDrawer
        topic={drawerTopic}
        open={!!drawerTopic}
        onOpenChange={(open) => !open && setDrawerTopic(null)}
      />
    </div>
  )
}
