import type { Payout } from '@core/types/fulfillment'

/**
 * Why an automatic payout waits on its collaborator, as the server names it.
 * See PayoutWaitingReasons on the server.
 */
export const STRIPE_ACCOUNT_MISSING = 'stripe_account_missing'
export const PAYPAL_EMAIL_MISSING = 'paypal_email_missing'
/** A Stripe account is connected, but its onboarding is unfinished. */
export const STRIPE_ACCOUNT_INCOMPLETE = 'stripe_account_incomplete'

/** The payout method each reason waits on, in words a person knows. */
const METHOD_NAMES: Record<string, string> = {
  [STRIPE_ACCOUNT_MISSING]: 'Stripe',
  [PAYPAL_EMAIL_MISSING]: 'PayPal',
  [STRIPE_ACCOUNT_INCOMPLETE]: 'Stripe',
}

/** Each payout method by id, in words a person knows. */
const METHOD_IDS: Record<string, string> = {
  stripe: 'Stripe',
  paypal: 'PayPal',
}

/** A payout method's name by its id, such as "Stripe" for 'stripe'. */
export function methodNameById(methodId: string): string {
  return METHOD_IDS[methodId] ?? methodId
}

/**
 * Whether the payout waits on its collaborator now. A waiting payout is an
 * unpaid payout that carries its reason. Sending it, paying it by hand or a
 * failed send ends the wait.
 */
export function isWaitingOnCollaborator(payout: Pick<Payout, 'status' | 'waitingReason'>): boolean {
  return payout.status === 'unpaid' && Boolean(payout.waitingReason)
}

/**
 * The payout method a waiting payout needs set up, such as "Stripe". A reason
 * this version does not know reads as a payout account.
 */
export function waitingMethodName(reason?: string | null): string {
  return (reason && METHOD_NAMES[reason]) || 'a payout account'
}

/**
 * The payout methods the waiting payouts need set up, each once, in the order
 * the payouts name them.
 */
export function waitingMethodNames(payouts: Pick<Payout, 'status' | 'waitingReason'>[]): string[] {
  const names = payouts.filter(isWaitingOnCollaborator).map((payout) => waitingMethodName(payout.waitingReason))

  return Array.from(new Set(names))
}
