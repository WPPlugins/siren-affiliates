import { api } from './client'

export type JobStatus = 'queued' | 'running' | 'complete' | 'failed'

/**
 * Generic snapshot of a background job. Mirrors the response shape
 * GET /jobs/{jobId} returns from
 * {@link import('../../../../lib/Jobs/Service/Rest/GetJob.php')}.
 *
 * `type` is the executor type (e.g. `repair`, `recipe_import`) and
 * `subtype` is the executor's per-instance discriminator (e.g. the
 * repair id for repair jobs). Domain-specific polling endpoints —
 * like {@link import('./recipes').getRecipeImport} — return richer
 * projections; this generic envelope is what callers get when they
 * just need framework-level progress.
 */
export interface JobSnapshot {
  success: boolean
  jobId: string
  type: string
  subtype: string | null
  status: JobStatus
  totalItems: number
  processedItems: number
  failedItems: number
  progress: Record<string, unknown>
  message: string | null
  errorMessage: string | null
  dateCreated: string
  completedDate: string | null
}

/**
 * Poll a job by jobId. Tenant-scoped on the server (you can only see
 * jobs belonging to your org) and per-type access-checked (a recipe
 * import jobId requires recipe access; a repair jobId requires
 * Utilities access; etc.).
 */
export function getJob(jobId: string): Promise<JobSnapshot> {
  return api.get<JobSnapshot>(`/jobs/${encodeURIComponent(jobId)}`)
}
