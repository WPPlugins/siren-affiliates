import type { Autofulfiller, FulfillmentMethod } from '@core/types/autofulfiller'
import type { Fulfillment, Payout } from '@core/types/fulfillment'
import { isWaitingOnCollaborator } from './payout-waiting'

/**
 * The payout method that sends a currency automatically, the way the server
 * decides it: an autofulfiller for the currency, a method that is installed,
 * and a plan that includes it.
 */
export function automaticMethodFor(
  currency: string | null | undefined,
  autofulfillers: Autofulfiller[],
  methods: FulfillmentMethod[],
): FulfillmentMethod | null {
  if (!currency) return null
  const autofulfiller = autofulfillers.find(
    (candidate) => candidate.currency.toUpperCase() === currency.toUpperCase(),
  )
  if (!autofulfiller) return null
  const method = methods.find((candidate) => candidate.id === autofulfiller.method)
  if (!method || method.entitled === false) return null
  return method
}

/**
 * Whether the background worker may be about to change this payout: it is on
 * its way, or unpaid in a currency that pays automatically. A payout waiting
 * on its collaborator stays as it is until they finish their setup.
 */
export function payoutMaySendSoon(
  payout: Payout,
  autofulfillers: Autofulfiller[],
  methods: FulfillmentMethod[],
): boolean {
  if (payout.status === 'processing') return true
  return (
    payout.status === 'unpaid' &&
    !isWaitingOnCollaborator(payout) &&
    automaticMethodFor(payout.currency, autofulfillers, methods) !== null
  )
}

/**
 * A list row's payouts that are neither paid, failed nor waiting. The API's
 * unpaidCount holds every payout that is not paid, including those last two.
 */
export function unsentPayoutCount(fulfillment: Fulfillment): number {
  return (fulfillment.unpaidCount ?? 0) - (fulfillment.failedCount ?? 0) - (fulfillment.waitingCount ?? 0)
}

/** The list's version of payoutMaySendSoon, which has counts and no payouts. */
export function fulfillmentMaySendSoon(
  fulfillment: Fulfillment,
  autofulfillers: Autofulfiller[],
  methods: FulfillmentMethod[],
): boolean {
  return (
    unsentPayoutCount(fulfillment) > 0 &&
    automaticMethodFor(fulfillment.currency, autofulfillers, methods) !== null
  )
}
