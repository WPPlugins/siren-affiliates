import { useEffect, useRef, useState } from 'react'
import { getRecipeImport, type ImportJobSnapshot } from '@service/api/recipes'

const POLL_INTERVAL_MS = 1000
/** Give up polling after this long — something is wrong if a job hasn't terminated. */
const POLL_TIMEOUT_MS = 30 * 60 * 1000

interface ImportJobPollingResult {
  snapshot: ImportJobSnapshot | null
  isLoading: boolean
  error: string | null
}

/**
 * Poll a single recipe import job until it reaches a terminal state.
 *
 * Drives the per-stanza progress view on the import detail screen. On the
 * SaaS sync TaskStrategy the first fetch already returns terminal, which
 * keeps the screen single-round-trip.
 */
export function useImportJobPolling(jobId: string | null): ImportJobPollingResult {
  const [snapshot, setSnapshot] = useState<ImportJobSnapshot | null>(null)
  const [isLoading, setIsLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const cancelledRef = useRef(false)

  useEffect(() => {
    if (!jobId) {
      setSnapshot(null)
      setError(null)
      setIsLoading(false)
      return
    }

    cancelledRef.current = false
    setIsLoading(true)
    setError(null)

    const deadline = Date.now() + POLL_TIMEOUT_MS

    const tick = async () => {
      try {
        const next = await getRecipeImport(jobId)
        if (cancelledRef.current) return
        setSnapshot(next)
        if (next.status === 'complete' || next.status === 'failed') {
          setIsLoading(false)
          return
        }
        if (Date.now() >= deadline) {
          setError('Timed out waiting for the import to finish.')
          setIsLoading(false)
          return
        }
        setTimeout(tick, POLL_INTERVAL_MS)
      } catch (err) {
        if (cancelledRef.current) return
        setError(err instanceof Error ? err.message : 'Failed to fetch import progress.')
        setIsLoading(false)
      }
    }

    tick()

    return () => {
      cancelledRef.current = true
    }
  }, [jobId])

  return { snapshot, isLoading, error }
}
