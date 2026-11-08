/**
 * Says payouts changed, so the menu's count of failed payouts reads again.
 * The fulfillments store sends it after anything that can fail, retry or pay a payout.
 */
export const PAYOUTS_CHANGED = 'siren:payouts-changed'

export function announcePayoutsChanged(): void {
  window.dispatchEvent(new Event(PAYOUTS_CHANGED))
}
