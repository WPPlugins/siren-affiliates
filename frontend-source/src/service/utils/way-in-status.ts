/**
 * The statuses of a person on their way in: their email isn't confirmed,
 * they wait for review, or they were invited. They earn like anyone and are
 * paid once active. The server keeps the same list.
 *
 * This lives outside the collaborator portal because the free plugin's
 * source package leaves the portal out, and the collaborator's page, which
 * the free plugin ships, reads it.
 */
export const ON_THEIR_WAY_IN_STATUSES = ['unvalidated', 'pending', 'invited']

/** Whether a collaborator with this status is on their way in. */
export function isOnTheirWayIn(status: string | null | undefined): boolean {
  return status != null && ON_THEIR_WAY_IN_STATUSES.includes(status)
}
