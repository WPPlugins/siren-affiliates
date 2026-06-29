import { useEffect, useState } from 'react'
import {
  DollarSign,
  TrendingUp,
  Clock,
  CheckCircle2,
  ArrowUpRight,
  ArrowDownRight,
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

// =============================================================================
// HELPER FUNCTIONS
// =============================================================================

interface CurrencyData {
  currency: string
  symbol: string
}

function formatCurrency(cents: number, currencyData?: CurrencyData): string {
  const dollars = cents / 100

  if (currencyData?.symbol) {
    try {
      return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: currencyData.currency,
      }).format(dollars)
    } catch {
      // Fall through to manual formatting
    }
  }

  const formatted = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(dollars)

  return currencyData?.currency
    ? `${formatted} ${currencyData.currency}`
    : `$${formatted}`
}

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
                {formatCurrency(amounts[0].value, amounts[0])}
              </p>
            ) : (
              <div className="space-y-0.5">
                {amounts.map((a) => (
                  <p key={a.currency} className="text-lg font-bold">
                    {formatCurrency(a.value, a)}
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
  const {
    collaboratorId,
    referralConfig,
    profile,
    isLoadingProfile,
    balanceSummary,
    isLoadingReporting,
    error,
    fetchProfile,
    fetchDashboardSummary,
  } = useCollaboratorDashboardStore()
  const { translate } = useTranslation()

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
  const monthTrend = primaryCurrency?.lastMonth > 0
    ? Math.round(((primaryCurrency.thisMonth - primaryCurrency.lastMonth) / primaryCurrency.lastMonth) * 100)
    : 0

  const getAmounts = (key: 'availableBalance' | 'pendingBalance' | 'lifetimeEarnings' | 'thisMonth') =>
    balanceSummary.map((e) => ({
      value: e[key],
      currency: e.currency,
      symbol: e.symbol,
    }))

  return (
    <div className="space-y-6">
      {/* Header */}
      <div>
        <h1 className="text-2xl font-semibold">
          {translate('Welcome back')}{profile?.fullName ? `, ${profile.fullName.split(' ')[0]}` : ''}!
        </h1>
        <p className="text-muted-foreground">
          {translate('Here\'s how your referrals are performing.')}
        </p>
      </div>

      {error && (
        <div className="p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
      )}

      {/* Earnings Summary */}
      <div>
        <h2 className="text-lg font-medium mb-3">{translate('Earnings')}</h2>
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
          <EarningsCard
            label={translate('Available Balance')}
            amounts={getAmounts('availableBalance')}
            icon={<DollarSign className="h-5 w-5" />}
            description={translate('Ready for payout')}
            helpTopic="collab-available-balance"
            onLearnMore={handleLearnMore}
          />
          <EarningsCard
            label={translate('Pending')}
            amounts={getAmounts('pendingBalance')}
            icon={<Clock className="h-5 w-5" />}
            description={translate('Awaiting approval')}
            helpTopic="collab-pending-balance"
            onLearnMore={handleLearnMore}
          />
          <EarningsCard
            label={translate('This Month')}
            amounts={getAmounts('thisMonth')}
            icon={<TrendingUp className="h-5 w-5" />}
            trend={{
              value: Math.abs(monthTrend),
              isPositive: monthTrend >= 0,
            }}
            helpTopic="collab-this-month"
            onLearnMore={handleLearnMore}
          />
          <EarningsCard
            label={translate('Lifetime Earnings')}
            amounts={getAmounts('lifetimeEarnings')}
            icon={<CheckCircle2 className="h-5 w-5" />}
            description={translate('Total earned')}
            helpTopic="collab-lifetime-earnings"
            onLearnMore={handleLearnMore}
          />
        </div>
      </div>

      {/* Referral URL Generator */}
      {referralConfig && referralConfig.trackingId && (
        <ReferralUrlGenerator config={referralConfig} />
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
