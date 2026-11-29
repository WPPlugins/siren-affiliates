import { useEffect, useState } from 'react'
import type { NotPaidUntilActive, WaitingPayoutPreview } from '@core/types/fulfillment'
import { fulfillmentsApi } from '@service/api/fulfillments'
import { useTranslation } from '@service/i18n'
import { useMoneyFormatter } from '@service/hooks/useMoneyFormatter'
import { linkedRecordName } from '@service/utils/linked-record'
import { methodNameById } from '@service/utils/payout-waiting'

interface WaitingPayoutsWarningProps {
  /** The approved obligations the fulfillment would be made from. */
  obligationIds: number[]
  /**
   * Told which of those obligations the run will leave unpaid, those of
   * people on their way in and of people turned away, so the dialog's count
   * and total leave them out too. Told none when the check can't be made.
   */
  onLeftOut?: (obligationIds: number[]) => void
}

/**
 * Warns, before a fulfillment is generated, which of its payouts will wait on
 * their collaborators because they have not set up Stripe or PayPal, and
 * names each collaborator. It also names each person on their way in whose
 * rewards the fulfillment leaves unpaid until they are active, and each person
 * turned away before they were ever active, whose rewards it won't pay. Shows nothing
 * when every payout can be sent, when automatic payouts do not ship, or when
 * the check cannot be made, since the fulfillment can be generated either way.
 */
export function WaitingPayoutsWarning({ obligationIds, onLeftOut }: WaitingPayoutsWarningProps) {
  const { translate } = useTranslation()
  const { formatMoney } = useMoneyFormatter()
  const [waiting, setWaiting] = useState<WaitingPayoutPreview[]>([])
  const [notActive, setNotActive] = useState<NotPaidUntilActive[]>([])
  const [turnedAway, setTurnedAway] = useState<NotPaidUntilActive[]>([])
  const key = obligationIds.join(',')

  useEffect(() => {
    if (!import.meta.env.FEATURE_AUTOFULFILLERS || obligationIds.length === 0) {
      setWaiting([])
      setNotActive([])
      setTurnedAway([])
      onLeftOut?.([])
      return
    }

    let cancelled = false

    fulfillmentsApi
      .previewWaitingPayouts(obligationIds)
      .then((result) => {
        if (cancelled) return
        setWaiting(result.waiting ?? [])
        setNotActive(result.notActive ?? [])
        setTurnedAway(result.turnedAway ?? [])
        onLeftOut?.([...(result.notActive ?? []), ...(result.turnedAway ?? [])].flatMap((entry) => entry.obligationIds ?? []))
      })
      .catch(() => {
        if (cancelled) return
        setWaiting([])
        setNotActive([])
        setTurnedAway([])
        onLeftOut?.([])
      })

    return () => {
      cancelled = true
    }
    // The ids are compared by value, through their key.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key])

  if (waiting.length === 0 && notActive.length === 0 && turnedAway.length === 0) {
    return null
  }

  return (
    <>
      {notActive.length > 0 && (
        <div role="status" data-testid="not-active-payouts-warning" className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
          <ul className="list-disc space-y-1 pl-5">
            {notActive.map((entry) => (
              <li key={`${entry.collaboratorId}-${entry.currency}`}>
                {translate("%1$s isn't active yet, so %2$s won't be paid now. It will be once they're active.")
                  .replace('%1$s', linkedRecordName(entry.collaboratorName, 'collaborator', translate))
                  .replace('%2$s', formatMoney(entry.value, entry.currency))}
              </li>
            ))}
          </ul>
        </div>
      )}
      {turnedAway.length > 0 && (
        <div role="status" data-testid="turned-away-payouts-warning" className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
          <ul className="list-disc space-y-1 pl-5">
            {turnedAway.map((entry) => (
              <li key={`${entry.collaboratorId}-${entry.currency}`}>
                {translate("%1$s was turned away before they were ever active, so %2$s won't be paid.")
                  .replace('%1$s', linkedRecordName(entry.collaboratorName, 'collaborator', translate))
                  .replace('%2$s', formatMoney(entry.value, entry.currency))}
              </li>
            ))}
          </ul>
        </div>
      )}
      {waiting.length > 0 && (
        <div role="status" data-testid="waiting-payouts-warning" className="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
          <p className="font-medium">
            {waiting.length === 1
              ? translate('1 payout will wait for its collaborator to set up payouts.')
              : translate('%d payouts will wait for their collaborators to set up payouts.').replace('%d', String(waiting.length))}
          </p>
          <ul className="mt-2 list-disc space-y-1 pl-5">
            {waiting.map((payout) => (
              <li key={`${payout.collaboratorId}-${payout.currency}`}>
                {translate('%1$s needs to set up %2$s for %3$s.')
                  .replace('%1$s', linkedRecordName(payout.collaboratorName, 'collaborator', translate))
                  .replace('%2$s', methodNameById(payout.method))
                  .replace('%3$s', formatMoney(payout.value, payout.currency))}
              </li>
            ))}
          </ul>
          <p className="mt-2">
            {translate('The fulfillment can still be generated. Siren sends each of these payouts as soon as its collaborator finishes.')}
          </p>
        </div>
      )}
    </>
  )
}
