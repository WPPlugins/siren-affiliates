/** A trigger a program or distributor holds, as the API returns it. */
export interface HeldTrigger {
  type: string
  calculationType?: string
  calculationArgs?: Record<string, unknown>
}

/**
 * The held triggers this setup doesn't offer, such as a coupon trigger while
 * no store integration with coupons is connected.
 *
 * The server keeps these on save unless the save names them for removal, so
 * the editor shows them without letting anyone change them. Until the
 * registry has loaded there is nothing to compare against, so none count.
 */
export function unavailableTriggers(
  held: HeldTrigger[] | undefined,
  available: { id: string }[]
): HeldTrigger[] {
  if (!held || available.length === 0) return []
  const ids = new Set(available.map((t) => t.id))
  return held.filter((t) => !ids.has(t.type))
}

/**
 * Whether the person chose to remove a kept trigger. Only a trigger the form
 * holds and has switched off counts. One the form doesn't hold yet, such as
 * while the record is still being read into it, stays kept.
 */
export function isRemovedIn(form: Record<string, { enabled: boolean } | undefined>, type: string): boolean {
  return form[type]?.enabled === false
}

/** The kept triggers a save names for removal. */
export function removedTriggers(
  kept: HeldTrigger[],
  form: Record<string, { enabled: boolean } | undefined>
): string[] {
  return kept.filter((t) => isRemovedIn(form, t.type)).map((t) => t.type)
}
