import { api } from './client'
import type { JobStatus } from './jobs'

export interface UtilitiesInfoSection {
  key: string
  label: string
  rows: Record<string, string | number | boolean | null | unknown[]>
}

export interface UtilitiesInfoResponse {
  success: boolean
  generatedAt: string
  sections: UtilitiesInfoSection[]
}

export type StatusLevel = 'ok' | 'warn' | 'error' | 'info'

export interface StatusRow {
  label: string
  value: string
  status: StatusLevel
  detail?: string | null
  repairId?: string | null
}

export interface StatusSection {
  key: string
  label: string
  rows: StatusRow[]
}

export interface StatusReportResponse {
  success: boolean
  generatedAt: string
  sections: StatusSection[]
}

export type LogLevel =
  | 'debug'
  | 'info'
  | 'notice'
  | 'warning'
  | 'error'
  | 'critical'
  | 'alert'
  | 'emergency'

export interface LogEntry {
  id: number
  timestamp: string | null
  level: LogLevel
  severity: number
  message: string
  context: Record<string, unknown>
}

export interface LogResponse {
  success: boolean
  total: number
  limit: number
  offset: number
  entries: LogEntry[]
  levels: LogLevel[]
}

export interface LogFilters {
  level?: string | null
  search?: string | null
  since?: string | null
  limit?: number
  offset?: number
}

export function getUtilitiesInfo(): Promise<UtilitiesInfoResponse> {
  return api.get<UtilitiesInfoResponse>('/utilities/info')
}

export function getUtilitiesStatus(): Promise<StatusReportResponse> {
  return api.get<StatusReportResponse>('/utilities/status')
}

export interface RepairArg {
  label: string
  description: string
  type: 'int' | 'string' | 'bool'
  default: string | number | boolean | null
}

export interface RepairActionDefinition {
  id: string
  label: string
  description: string
  args: Record<string, RepairArg>
  /** JobId of a queued/running job for this repair on this tenant, or null. */
  activeJobId: string | null
}

export interface RepairActionsResponse {
  success: boolean
  actions: RepairActionDefinition[]
}

/** 202 Accepted when the repair job is enqueued, 409 if one is already live. */
export interface RepairDispatchResponse {
  success: boolean
  id: string
  jobId?: string
  status?: JobStatus
  message: string | null
}

/**
 * List available repair actions with their argument schemas and the
 * jobId of any queued/running job per action (so the UI can disable
 * "Run" for in-flight repairs).
 */
export function listRepairActions(): Promise<RepairActionsResponse> {
  return api.get<RepairActionsResponse>('/utilities/repairs')
}

/**
 * Dispatch a repair action. Returns 202 with the jobId of the enqueued
 * Job, or 409 when a repair of the same id is already queued/running
 * for the tenant. The actual work runs under the Jobs framework; poll
 * the generic /jobs/{jobId} endpoint (see ./jobs) for status.
 */
export function runRepairAction(
  id: string,
  args: Record<string, string | number | boolean> = {}
): Promise<RepairDispatchResponse> {
  return api.post<RepairDispatchResponse>(`/utilities/repairs/${encodeURIComponent(id)}`, args)
}

export function getUtilitiesLogs(filters: LogFilters = {}): Promise<LogResponse> {
  const params: Record<string, string | number> = {
    limit: filters.limit ?? 200,
  }
  if (filters.level) params.level = filters.level
  if (filters.search) params.search = filters.search
  if (filters.since) params.since = filters.since
  if (filters.offset && filters.offset > 0) params.offset = filters.offset
  return api.get<LogResponse>('/utilities/logs', params)
}

export interface LogExportResponse {
  success: boolean
  exportedAt: string
  filters: {
    level: string | null
    search: string | null
    since: string | null
    limit: number
  }
  totalReturned: number
  entries: LogEntry[]
}

export function exportUtilitiesLogs(
  filters: Omit<LogFilters, 'offset'> = {}
): Promise<LogExportResponse> {
  const params: Record<string, string | number> = {}
  if (filters.level) params.level = filters.level
  if (filters.search) params.search = filters.search
  if (filters.since) params.since = filters.since
  if (filters.limit && filters.limit > 0) params.limit = filters.limit
  return api.get<LogExportResponse>('/utilities/logs/export', params)
}
