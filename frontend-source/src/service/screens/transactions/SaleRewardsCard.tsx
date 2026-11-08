import { Link } from '@service/components/Link'
import { Card, CardContent, CardHeader, CardTitle } from '@service/components/ui'
import { DataTable, type ColumnDef } from '@service/components/data-table'
import { endingStatus, obligationStatus, payoutStatus } from '@service/components/RecordFlowChart'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { useTranslation } from '@service/i18n'
import { linkedRecordName } from '@service/utils/linked-record'
import { standingTotals, type SaleReward } from './sale-rewards'

const LINK = 'text-primary hover:underline'

/**
 * What this sale earned and for whom. A reward reads paid only once its payout
 * is, and one that no longer stands says how it ended and leaves the total.
 */
export function SaleRewardsCard({ rewards }: { rewards: SaleReward[] }) {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()

  if (rewards.length === 0) return null

  const columns: ColumnDef<SaleReward>[] = [
    {
      id: 'collaborator',
      header: translate('Collaborator'),
      cell: ({ collaborator }) =>
        collaborator.name ? (
          <Link to={`/collaborators/${collaborator.id}/view`} className={LINK}>{collaborator.name}</Link>
        ) : (
          linkedRecordName(collaborator.name, 'collaborator', translate)
        ),
    },
    {
      id: 'reward',
      header: translate('Reward'),
      cell: ({ obligation }) => (
        <Link to={`/obligations/${obligation.id}`} className={LINK}>
          {obligation.value === undefined ? `#${obligation.id}` : formatMoney(obligation.value, obligation.currency)}
        </Link>
      ),
    },
    {
      id: 'status',
      header: translate('Status'),
      cell: ({ conversion, obligation, payout }) =>
        conversion.reversed
          ? endingStatus(conversion.ending, conversion.orderEnd, translate)
          : obligationStatus(obligation.status, payout?.status === 'paid', translate).text,
    },
    {
      id: 'payout',
      header: translate('Payout'),
      cell: ({ payout }) =>
        payout ? (
          <Link to={`/fulfillments/${payout.fulfillmentId}`} className={LINK}>
            {`#${payout.id}, ${payoutStatus(payout.status, Boolean(payout.waitingReason), translate).text.toLowerCase()}`}
          </Link>
        ) : null,
    },
  ]

  const totals = standingTotals(rewards)

  return (
    <Card data-testid="sale-rewards">
      <CardHeader>
        <CardTitle>{translate('Rewards from this sale')}</CardTitle>
      </CardHeader>
      <CardContent>
        <DataTable columns={columns} data={rewards.map((reward) => ({ ...reward, id: reward.obligation.id }))} />
        {totals.length > 0 && (
          <div className="mt-4 flex justify-between border-t pt-3 font-semibold">
            <span>{translate('Total rewards')}</span>
            <span>
              {totals.map(([currency, value]) => (
                <span key={currency} className="block text-right">{formatMoney(value, currency)}</span>
              ))}
            </span>
          </div>
        )}
      </CardContent>
    </Card>
  )
}
