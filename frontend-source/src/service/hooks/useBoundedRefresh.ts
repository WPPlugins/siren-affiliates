import { useEffect, useRef } from 'react'

/** Often enough to catch a payout the background worker sends within seconds. */
export const REFRESH_EVERY_MS = 3000

/**
 * How long one period lasts. An unpaid payout in an automatic currency may
 * never send on its own, such as one created before the method was set.
 */
export const REFRESH_LIMIT_MS = 30000

/**
 * Calls `refresh` every few seconds while `active` is true, and stops when it
 * turns false, when the limit passes, or on unmount. Each time `active` turns
 * true a new period begins. The next call waits for the last one to finish, so
 * a slow server never has requests piling up.
 */
export function useBoundedRefresh(active: boolean, refresh: () => Promise<void> | void): void {
  const latestRefresh = useRef(refresh)
  latestRefresh.current = refresh

  useEffect(() => {
    if (!active) return

    const stopAt = Date.now() + REFRESH_LIMIT_MS
    let stopped = false
    let timer: ReturnType<typeof setTimeout>

    const scheduleNext = () => {
      if (stopped || Date.now() + REFRESH_EVERY_MS > stopAt) return
      timer = setTimeout(() => {
        void Promise.resolve(latestRefresh.current()).then(scheduleNext, scheduleNext)
      }, REFRESH_EVERY_MS)
    }

    scheduleNext()

    return () => {
      stopped = true
      clearTimeout(timer)
    }
  }, [active])
}
