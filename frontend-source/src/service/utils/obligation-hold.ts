import type { Obligation } from '@core/types/obligation'

/**
 * Why the engine held a reward for an admin's review, as the server names it.
 * See ObligationHoldReasons on the server.
 */
export const FOREIGN_CURRENCY_HOLD = 'foreign_currency'

/** The reward came from a test sale an admin sent. It is never paid. */
export const TEST_SALE_HOLD = 'test_sale'

/**
 * The program's sale rules could not tell who placed the order, so nobody was
 * left out and the program's rewards on it wait for an admin.
 */
export const OWN_PURCHASE_UNCHECKED_HOLD = 'own_purchase_unchecked'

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

  if (reason === OWN_PURCHASE_UNCHECKED_HOLD) {
    return "Siren couldn't check who placed this order, so it couldn't tell whether the collaborator bought it themself. The order's note names everyone this program could have credited. Approve this reward if it stands, or reject it and credit someone else by hand."
  }

  if (reason === TEST_SALE_HOLD) {
    return 'This reward comes from a test sale, so it is never paid. Delete the test data from the dashboard when you are done.'
  }

  return 'This reward waits for your review. Approve or reject its conversion to settle it.'
}

/**
 * Whether the reward is earned and waits for its collaborator to be active
 * before it is paid. A person on their way in, whose email isn't confirmed,
 * who waits for review or who was invited, earns like anyone and is paid
 * once their account is active. The server says so for each reward.
 */
export function isHeldUntilActive(obligation: Pick<Obligation, 'heldUntilActive'>): boolean {
  return obligation.heldUntilActive === true
}

/**
 * What a reward that waits for its collaborator says, with their name. Pass
 * the words through translate() first, then fill in the name.
 */
export const PAID_ONCE_ACTIVE = 'Earned. Paid once %s is active.'

/** {@link PAID_ONCE_ACTIVE} for this collaborator, already translated. */
export function paidOnceActiveText(translate: (text: string) => string, collaboratorName?: string | null): string {
  const name = collaboratorName && collaboratorName.trim() !== '' ? collaboratorName : translate('the collaborator')

  return translate(PAID_ONCE_ACTIVE).replace('%s', name)
}

/**
 * What a reward's status badge reads. A badge is one word. What each word
 * means is in the help beside the Status column ("obligation-status" in
 * help-content.ts) and in the panels on a reward's page. Pass each through
 * translate() before showing it.
 */
export const PENDING_BADGE = 'Pending'

/** The badge of a reward that waits for an admin's review. */
export const HELD_BADGE = 'Held'

/** The badge of a reward that waits for its collaborator to be active. */
export const WAITING_BADGE = 'Waiting'


/** The status filter that keeps the rewards waiting for their collaborator. */
export const HELD_UNTIL_ACTIVE_FILTER = 'heldUntilActive'
