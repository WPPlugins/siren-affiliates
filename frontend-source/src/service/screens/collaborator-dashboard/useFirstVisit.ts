import { useEffect, useMemo } from 'react'

const storageKey = (collaboratorId: number | null) => `siren-portal-visited-${collaboratorId}`

/** Whether this browser has opened the portal as this collaborator before. */
function visitedBefore(collaboratorId: number | null): boolean {
  try {
    return window.localStorage.getItem(storageKey(collaboratorId)) !== null
  } catch {
    // Storage is blocked. Treat the visitor as new, since "Welcome" fits anyone.
    return false
  }
}

/**
 * Tells the portal whether to greet a collaborator as a newcomer.
 *
 * The API keeps no sign-in history, so the portal uses two signals. A collaborator
 * with rewards has been here, however this browser looks. Otherwise this browser
 * remembers the first visit and the next ones greet them as returning.
 */
export function useFirstVisit(collaboratorId: number | null, hasActivity: boolean): boolean {
  // Read before the effect below writes the marker, once for each collaborator.
  const seenBefore = useMemo(() => visitedBefore(collaboratorId), [collaboratorId])

  useEffect(() => {
    if (collaboratorId === null) return
    try {
      window.localStorage.setItem(storageKey(collaboratorId), String(Date.now()))
    } catch {
      // Without storage the greeting stays "Welcome", which is harmless.
    }
  }, [collaboratorId])

  return collaboratorId !== null && !seenBefore && !hasActivity
}
