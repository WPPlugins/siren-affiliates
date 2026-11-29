import { useEffect, useRef, useState } from 'react'
import { getJob, type JobSnapshot } from '@service/api/jobs'

const POLL_INTERVAL_MS = 1000
/** Give up polling after this long — something is wrong if a job hasn't terminated. */
const POLL_TIMEOUT_MS = 30 * 60 * 1000

interface JobPollingResult {
  snapshot: JobSnapshot | null
  isPolling: boolean
  error: string | null
}

/**
 * Poll a background job until it reaches a terminal state (complete | failed).
 *
 * Uses the generic GET /jobs/{jobId} endpoint, so this works for any
 * registered job type (repair, recipe_import, future telemetry...).
 * For job types that ship richer per-domain projections, callers may
 * still want a domain-specific hook — see useImportJobPolling for the
 * recipe-import equivalent that hits /recipes/imports/{jobId}.
 */
export function useJobPolling(jobId: string | null): JobPollingResult {
  const [snapshot, setSnapshot] = useState<JobSnapshot | null>(null)
  const [isPolling, setIsPolling] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const cancelledRef = useRef(false)

  useEffect(() => {
    if (!jobId) {
      setSnapshot(null)
      setError(null)
      setIsPolling(false)
      return
    }

    cancelledRef.current = false
    setSnapshot(null)
    setIsPolling(true)
    setError(null)

    const deadline = Date.now() + POLL_TIMEOUT_MS

    const tick = async () => {
      try {
        const next = await getJob(jobId)
        if (cancelledRef.current) return
        setSnapshot(next)
        if (next.status === 'complete' || next.status === 'failed') {
          setIsPolling(false)
          return
        }
        if (Date.now() >= deadline) {
          setError('Timed out waiting for the job to finish.')
          setIsPolling(false)
          return
        }
        setTimeout(tick, POLL_INTERVAL_MS)
      } catch (err) {
        if (cancelledRef.current) return
        setError(err instanceof Error ? err.message : 'Failed to fetch job progress.')
        setIsPolling(false)
      }
    }

    void tick()

    return () => {
      cancelledRef.current = true
    }
  }, [jobId])

  return { snapshot, isPolling, error }
}
