import { Card, CardHeader, CardTitle, CardContent } from '@service/components/ui/card'
import { LoadingSpinner } from '@service/components/ui/loading-spinner'
import { useTranslation } from '@service/i18n'
import type { CollaboratorStats } from '@core/types/collaborator-dashboard'

interface CollaboratorStatsCardProps {
  stats: CollaboratorStats | null
  isLoading: boolean
}

interface StatItemProps {
  label: string
  value: number | string
  description?: string
}

function StatItem({ label, value, description }: StatItemProps) {
  return (
    <div className="flex flex-col">
      <span className="text-2xl font-bold">{value}</span>
      <span className="text-sm font-medium">{label}</span>
      {description && (
        <span className="text-xs text-muted-foreground">{description}</span>
      )}
    </div>
  )
}

/**
 * Dashboard statistics card showing key metrics for a collaborator.
 */
export function CollaboratorStatsCard({ stats, isLoading }: CollaboratorStatsCardProps) {
  const { translate } = useTranslation()

  if (isLoading) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>{translate('Your Stats')}</CardTitle>
        </CardHeader>
        <CardContent className="flex items-center justify-center py-8">
          <LoadingSpinner />
        </CardContent>
      </Card>
    )
  }

  if (!stats) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>{translate('Your Stats')}</CardTitle>
        </CardHeader>
        <CardContent>
          <p className="text-muted-foreground">{translate('Unable to load statistics.')}</p>
        </CardContent>
      </Card>
    )
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>{translate('Your Stats')}</CardTitle>
      </CardHeader>
      <CardContent>
        <div className="grid grid-cols-2 gap-6 md:grid-cols-4">
          <StatItem
            label={translate('Pending Rewards')}
            value={stats.pendingRewardsCount}
            description={translate('Awaiting payout')}
          />
          <StatItem
            label={translate('Completed Rewards')}
            value={stats.completedRewardsCount}
            description={translate('Paid out')}
          />
          <StatItem
            label={translate('Engagements')}
            value={stats.engagementsCount}
            description={translate('Total referrals')}
          />
          <StatItem
            label={translate('Conversions')}
            value={stats.conversionsCount}
            description={translate('Successful referrals')}
          />
        </div>
      </CardContent>
    </Card>
  )
}
