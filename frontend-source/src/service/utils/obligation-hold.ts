import type { Obligation } from '@core/types/obligation'

/**
 * Why the engine held a reward for an admin's review, as the server names it.
 * See ObligationHoldReasons on the server.
 */
export const FOREIGN_CURRENCY_HOLD = 'foreign_currency'

/** The reward came from a test sale an admin sent. It is never paid. */
export const TEST_SALE_HOLD = 'test_sale'

/**
 * Whether the reward waits for an admin's review now. A held reward is a draft
 * that carries its reason. Approving or rejecting it, or its conversion, ends
 * the wait, and the reason stays as the record of why it waited.
 */
export function isHeldForReview(obligation: Pick<Obligation, 'status' | 'holdReason'>): boolean {
  return obligation.status === 'draft' && Boolean(obligation.holdReason)
}

/**
 * Why a held reward waits, in words an admin can act on. Pass it through
 * translate() before showing it.
 */
export function holdReasonText(reason?: string | null): string {
  if (reason === FOREIGN_CURRENCY_HOLD) {
    return 'The sale is in a currency this program does not pay in. Siren does not convert currencies, so this reward reads the sale at face value. Approve or reject its conversion to settle it.'
  }

  if (reason === TEST_SALE_HOLD) {
    return 'This reward comes from a test sale, so it is never paid. Delete the test data from the dashboard when you are done.'
  }

  return 'This reward waits for your review. Approve or reject its conversion to settle it.'
}
