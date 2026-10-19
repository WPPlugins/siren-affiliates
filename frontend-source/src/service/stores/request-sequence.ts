/**
 * Tells a store which of its list requests is the newest.
 *
 * A list can have two requests in flight at once: the page loads, and the
 * person searches before the first answer is back. The answers can arrive in
 * either order. Without this the slower one wins, so an unfiltered list can
 * overwrite the filtered one while the search box still shows the search.
 *
 * A store calls `begin()` when it sends a request and checks `isCurrent()`
 * when the answer arrives. An answer that is no longer current is dropped.
 */
export interface RequestSequence {
  /** Marks a new request as the newest and returns its ticket. */
  begin: () => number
  /** True while no newer request has begun. */
  isCurrent: (ticket: number) => boolean
}

export function createRequestSequence(): RequestSequence {
  let newest = 0

  return {
    begin: () => ++newest,
    isCurrent: (ticket) => ticket === newest,
  }
}
