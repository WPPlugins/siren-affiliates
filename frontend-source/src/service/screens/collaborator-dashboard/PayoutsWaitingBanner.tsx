import { Link as RouterLink } from 'react-router-dom'
import { Wallet } from 'lucide-react'
import type { Payout } from '@core/types/fulfillment'
import { Button } from '@service/components/ui/button'
import { useTranslation } from '@service/i18n'
import { isWaitingOnCollaborator, waitingMethodNames } from '@service/utils/payout-waiting'
import { usePortalMoney } from './usePortalMoney'
import { PAYOUT_SETUP_ANCHOR } from './CollaboratorProfileScreen'

interface PayoutsWaitingBannerProps {
  /** Every payout of the collaborator. Undefined until they load. */
  payouts?: Payout[]
}

/**
 * Tells a collaborator that money is waiting for them to set up Stripe or
 * PayPal, and takes them to the setup on their profile. It shows while any
 * of their payouts waits, and goes away once the payouts are sent.
 */
export function PayoutsWaitingBanner({ payouts }: PayoutsWaitingBannerProps) {
  const { translate } = useTranslation()
  const { formatMoney } = usePortalMoney()
  const waiting = (payouts ?? []).filter(isWaitingOnCollaborator)

  if (waiting.length === 0) {
    return null
  }

  const totals = new Map<string, number>()
  for (const payout of waiting) {
    totals.set(payout.currency, (totals.get(payout.currency) ?? 0) + payout.value)
  }
  const amount = Array.from(totals, ([currency, value]) => formatMoney(value, currency)).join(', ')
  const methods = waitingMethodNames(waiting)
  const method = methods.length > 1 ? `${methods.slice(0, -1).join(', ')} ${translate('and')} ${methods[methods.length - 1]}` : methods[0]

  return (
    <div
      role="status"
      data-testid="payouts-waiting-banner"
      className="flex flex-col gap-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-900 sm:flex-row sm:items-center sm:justify-between dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100"
    >
      <div className="flex items-start gap-3">
        <Wallet className="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
        <div>
          <p className="font-medium">{translate('%s is waiting for you').replace('%s', amount)}</p>
          <p className="text-sm">
            {translate('Set up %s to receive it. Your payout is sent as soon as you finish.').replace('%s', method)}
          </p>
        </div>
      </div>
      <Button asChild size="sm">
        <RouterLink to={`profile#${PAYOUT_SETUP_ANCHOR}`}>{translate('Set up payouts')}</RouterLink>
      </Button>
    </div>
  )
}
